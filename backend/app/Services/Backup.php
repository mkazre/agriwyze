<?php

namespace App\Services;

use App\Mail\Notice;
use App\Models\PlatformSetting;
use App\Support\Bucket;
use App\Support\Instance;
use App\Support\Postman;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

/**
 * A copy of the whole database each night, made with PHP alone because shared hosting often has nothing else.
 * It is locked with the recovery key before it is stored or leaves the server, in the usual openssl format:
 *   openssl enc -d -aes-256-cbc -pbkdf2 -in FILE -out copy.sql.gz
 */
class Backup
{
    /** Kept as empty tables: they only matter for a moment. */
    private const EMPTY = ['cache', 'cache_locks', 'sessions', 'jobs', 'job_batches', 'failed_jobs'];

    private const NEXT = "\n-- next --\n";

    private const END = '-- complete --';

    public const DAYS_HERE = 14;

    public const DAYS_AWAY = 60;

    public static function folder(): string
    {
        $dir = storage_path('app/backups');
        is_dir($dir) || mkdir($dir, 0700, true);

        return $dir;
    }

    /** The recovery key. Without it nobody can open a copy, so the administrator writes it down. */
    public static function key(): string
    {
        if (! $key = PlatformSetting::secret('backup_key')) {
            if (filled(PlatformSetting::get('backup_key'))) {
                throw new RuntimeException('The recovery key cannot be read, because the app key has changed. Type the old recovery key in again on the Backups page.');
            }
            PlatformSetting::putSecret('backup_key', $key = implode('-', str_split(Str::upper(Str::random(30)), 5)));
        }

        return $key;
    }

    public static function last(): array
    {
        return json_decode(PlatformSetting::get('backup_last') ?? '', true) ?: [];
    }

    /** Whether the newest copy is also somewhere outside this server. */
    public static function away(): bool
    {
        return (bool) (self::last()['away'] ?? false);
    }

    /** @return list<array{name: string, size: int, at: int}> newest first */
    public static function here(): array
    {
        $all = array_map(fn ($f) => ['name' => basename($f), 'size' => filesize($f), 'at' => filemtime($f)], glob(self::folder().'/*.enc') ?: []);
        usort($all, fn ($a, $b) => $b['at'] <=> $a['at']);

        return $all;
    }

    /** Makes a copy, checks that it can be read, sends it away, and clears old ones. */
    public function run(): array
    {
        $note = [];
        $name = 'agriwyze-'.now()->format('Y-m-d-His').'.sql.gz.enc';
        $file = self::folder().'/'.$name;
        // Left by a run that was cut off.
        foreach (glob(self::folder().'/*.part') ?: [] as $f) {
            filemtime($f) < time() - 3600 && unlink($f);
        }
        try {
            $rows = $this->dump($file, self::key());
            $this->check($file, self::key());
        } catch (Throwable $e) {
            @unlink($file);
            $this->fail('The nightly copy could not be made: '.$e->getMessage());
            throw $e;
        }
        $away = false;
        $bucket = Bucket::make();
        if ($bucket) {
            try {
                $bucket->put("database/{$name}", $file);
                $away = true;
                foreach ($bucket->list('database/') as $key => $at) {
                    if ($at < now()->subDays(self::DAYS_AWAY)->timestamp) {
                        $bucket->delete($key);
                    }
                }
                $note[] = $this->photos($bucket);
            } catch (Throwable $e) {
                report($e);
                $note[] = 'Storage outside the server: '.Str::limit($e->getMessage(), 200);
            }
        }
        $to = PlatformSetting::get('backup_email');
        if ($to) {
            if (filesize($file) > 8 * 1048576) {
                $note[] = 'The copy has become too big to email. Set up storage outside the server.';
            } elseif (! Postman::ready()) {
                $note[] = 'The copy was not emailed, because the email address we send from is not set.';
            } else {
                try {
                    Mail::to($to)->sendNow((new Notice('Backup of '.now()->format('j F Y'), ['The locked copy of the database is attached. Keep it, and keep the recovery key somewhere else.', number_format($rows).' records, '.number_format(filesize($file) / 1024).' KB.'], Instance::central('/platform/backups'), 'Open backups'))->attach($file));
                    $away = true;
                } catch (Throwable $e) {
                    report($e);
                    $note[] = 'The copy could not be emailed.';
                }
            }
        }
        foreach (array_slice(self::here(), 1) as $old) { // the newest always stays
            if ($old['at'] < now()->subDays(self::DAYS_HERE)->timestamp) {
                unlink(self::folder().'/'.$old['name']);
            }
        }
        $last = ['at' => now()->toIso8601String(), 'name' => $name, 'size' => filesize($file), 'rows' => $rows, 'away' => $away, 'note' => implode(' ', array_filter($note))];
        PlatformSetting::put('backup_last', json_encode($last));
        if (($bucket || $to) && ! $away) {
            $this->fail('Last night\'s copy stayed on the server only. '.$last['note']);
        } else {
            PlatformSetting::where('key', 'attention.backup')->delete();
        }

        return $last;
    }

    private function fail(string $say): void
    {
        PlatformSetting::put('attention.backup', Str::limit($say, 400));
        if ($to = PlatformSetting::get('email')) {
            Mail::to($to)->queue(new Notice('A backup needs you', [Str::limit($say, 400)], Instance::central('/platform/backups'), 'Open backups'));
        }
    }

    // ---- The copy -----------------------------------------------------------------

    private function dump(string $file, string $key): int
    {
        $plain = $file.'.part';
        $z = gzopen($plain, 'wb6') ?: throw new RuntimeException('The backup folder cannot be written to.');
        $mysql = DB::getDriverName() !== 'sqlite';
        $say = function (string $sql) use ($z) {
            if (gzwrite($z, $sql.";".self::NEXT) === false) {
                throw new RuntimeException('The disk is full.');
            }
        };
        $pdo = DB::connection()->getPdo();
        $rows = 0;
        // One transaction, so that every table shows the same moment.
        DB::beginTransaction();
        try {
            $say($mysql ? 'SET FOREIGN_KEY_CHECKS=0' : 'PRAGMA foreign_keys=OFF');
            foreach (Schema::getTables($mysql ? DB::getDatabaseName() : null) as $t) {
                $name = $t['name'];
                if (str_starts_with($name, 'sqlite_')) {
                    continue;
                }
                $q = $mysql ? '`' : '"';
                $say("DROP TABLE IF EXISTS {$q}{$name}{$q}");
                if ($mysql) {
                    $say(((array) DB::selectOne("SHOW CREATE TABLE `{$name}`"))['Create Table']);
                } else {
                    foreach (DB::select("SELECT sql FROM sqlite_master WHERE tbl_name = ? AND sql IS NOT NULL ORDER BY type = 'table' DESC", [$name]) as $s) {
                        $say($s->sql);
                    }
                }
                if (in_array($name, self::EMPTY, true)) {
                    continue;
                }
                $order = collect(Schema::getIndexes($name))->firstWhere('primary', true)['columns'] ?? [Schema::getColumnListing($name)[0]];
                $query = DB::table($name);
                foreach ($order as $c) {
                    $query->orderBy($c);
                }
                $cells = [];
                $size = 0;
                $head = '';
                $flush = function () use (&$cells, &$size, &$head, $say) {
                    if ($cells) {
                        $say($head.implode(",\n", $cells));
                    }
                    [$cells, $size] = [[], 0];
                };
                foreach ($order === ['id'] ? $query->reorder()->lazyById(500) : $query->lazy(300) as $row) {
                    $row = (array) $row;
                    $head = $head ?: "INSERT INTO {$q}{$name}{$q} (".implode(', ', array_map(fn ($c) => $q.$c.$q, array_keys($row))).") VALUES\n";
                    $cells[] = $line = '('.implode(', ', array_map(fn ($v) => match (true) { $v === null => 'NULL', is_int($v) => (string) $v, is_float($v) => var_export($v, true), is_bool($v) => $v ? '1' : '0', default => $pdo->quote($v) }, $row)).')';
                    $rows++;
                    if (($size += strlen($line)) > 400000 || count($cells) >= 200) {
                        $flush();
                    }
                }
                $flush();
            }
            $say($mysql ? 'SET FOREIGN_KEY_CHECKS=1' : 'PRAGMA foreign_keys=ON');
            gzwrite($z, self::END);
        } finally {
            DB::rollBack();
            gzclose($z);
        }
        self::lock($plain, $file, $key);
        unlink($plain);
        chmod($file, 0600);

        return $rows;
    }

    /** @return \Generator<string> each statement of a copy */
    private function statements(string $gz): \Generator
    {
        $z = gzopen($gz, 'rb');
        $buffer = '';
        try {
            while (! gzeof($z)) {
                $more = gzread($z, 262144);
                if ($more === false) {
                    break;
                }
                $buffer .= $more;
                $parts = explode(';'.self::NEXT, $buffer);
                $buffer = array_pop($parts);
                yield from $parts;
            }
        } finally {
            gzclose($z);
        }
        if ($buffer !== self::END) {
            throw new RuntimeException('This copy is not complete, or the recovery key is not the right one.');
        }
    }

    /** Reads a copy from start to end, as a restore would. */
    public function check(string $file, string $key): int
    {
        $plain = $this->open($file, $key);
        $n = 0;
        try {
            foreach ($this->statements($plain) as $s) {
                $n++;
            }
        } finally {
            @unlink($plain);
        }

        return $n;
    }

    private function open(string $file, string $key): string
    {
        $plain = self::folder().'/open-'.Str::random(8).'.part';
        try {
            self::unlock($file, $plain, $key);
        } catch (Throwable $e) {
            @unlink($plain);
            throw $e;
        }
        // A wrong key gives noise, and PHP would read that as if it were plain text.
        if (file_get_contents($plain, length: 2) !== "\x1f\x8b") {
            unlink($plain);
            throw new RuntimeException('The recovery key is not the right one for this copy.');
        }

        return $plain;
    }

    /** Puts a copy back. Everything that is in the database now is replaced. */
    public function restore(string $file, string $key): int
    {
        $this->check($file, $key); // before anything is touched
        $plain = $this->open($file, $key);
        $n = 0;
        try {
            foreach ($this->statements($plain) as $s) {
                DB::unprepared($s);
                $n++;
            }
        } finally {
            @unlink($plain);
        }

        return $n;
    }

    // ---- Photos -------------------------------------------------------------------

    /** Photos and other private files that are new since last time. Older ones are there already. */
    private function photos(Bucket $bucket): ?string
    {
        $root = storage_path('app/private');
        $since = (int) PlatformSetting::get('backup_files_at', '0');
        $new = [];
        foreach (is_dir($root) ? new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS)) : [] as $f) {
            if ($f->isFile() && $f->getMTime() >= $since && ! str_starts_with($f->getFilename(), '.')) {
                $new[$f->getPathname()] = $f->getMTime();
            }
        }
        asort($new);
        $until = microtime(true) + 480;
        $done = 0;
        foreach ($new as $path => $at) {
            if (microtime(true) > $until) {
                return count($new) - $done.' photos follow tomorrow.';
            }
            $locked = self::folder().'/photo.part';
            self::lock($path, $locked, self::key());
            $bucket->put('files/'.str_replace('\\', '/', substr($path, strlen($root) + 1)).'.enc', $locked);
            unlink($locked);
            PlatformSetting::put('backup_files_at', (string) $at);
            $done++;
        }

        return null;
    }

    /** Brings back photos that are missing here. */
    public function photosBack(Bucket $bucket, string $key): int
    {
        $n = 0;
        foreach (array_keys($bucket->list('files/')) as $name) {
            $path = substr($name, 6, -4);
            if (str_contains($path, '..') || DB::table('stored_files')->where('path', $path)->where('here', false)->exists() || is_file($to = storage_path('app/private/'.$path))) {
                continue;
            }
            is_dir(dirname($to)) || mkdir(dirname($to), 0755, true);
            $bucket->get($name, $locked = self::folder().'/photo.part');
            self::unlock($locked, $to, $key);
            unlink($locked);
            $n++;
        }

        return $n;
    }

    // ---- Locking, in the format of "openssl enc -aes-256-cbc -pbkdf2" ----------------

    private static function lock(string $from, string $to, string $key): void
    {
        $salt = random_bytes(8);
        self::stream($from, $to, $key, $salt, true);
    }

    private static function unlock(string $from, string $to, string $key): void
    {
        $head = (string) file_get_contents($from, length: 16);
        if (! str_starts_with($head, 'Salted__')) {
            throw new RuntimeException('This is not one of our backup files.');
        }
        self::stream($from, $to, $key, substr($head, 8), false);
    }

    private static function stream(string $from, string $to, string $key, string $salt, bool $lock): void
    {
        $k = hash_pbkdf2('sha256', $key, $salt, 10000, 48, true);
        [$k, $iv] = [substr($k, 0, 32), substr($k, 32)];
        $in = fopen($from, 'rb');
        $out = fopen($to, 'wb');
        try {
            if ($lock) {
                fwrite($out, 'Salted__'.$salt);
            } else {
                fseek($in, 16);
            }
            $chunk = self::read($in);
            do {
                $next = self::read($in);
                $last = $next === '';
                $flags = OPENSSL_RAW_DATA | ($last ? 0 : OPENSSL_ZERO_PADDING);
                $done = $lock ? openssl_encrypt($chunk, 'aes-256-cbc', $k, $flags, $iv) : openssl_decrypt($chunk, 'aes-256-cbc', $k, $flags, $iv);
                if ($done === false) {
                    throw new RuntimeException('The recovery key is not the right one for this copy, or the file is damaged.');
                }
                if (fwrite($out, $done) !== strlen($done)) {
                    throw new RuntimeException('The disk is full.');
                }
                $iv = substr($lock ? $done : $chunk, -16);
                $chunk = $next;
            } while (! $last);
        } finally {
            fclose($in);
            fclose($out);
        }
    }

    /** A whole number of blocks, except at the end. */
    private static function read($in): string
    {
        return (string) stream_get_contents($in, 1048576);
    }
}
