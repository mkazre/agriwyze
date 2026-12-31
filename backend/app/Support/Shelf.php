<?php

namespace App\Support;

use App\Models\Farm;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Every photo and file that people send. Photos are made small before they are kept. A new file is kept on this
 * server first, so nothing waits for another service, and moves to the photo storage a little later when there is one.
 */
class Shelf
{
    /** name => [longest side, wanted size in KB, small copy]. The Doctor needs detail, a list does not. */
    public const SIZES = ['photo' => [1280, 150, true], 'doctor' => [1568, 420, false], 'paper' => [1800, 420, false]];

    /** What photo boxes accept. They leave here far smaller. */
    public const RULE = 'image|mimes:jpg,jpeg,png,webp|max:10240|dimensions:max_width=9000,max_height=9000';

    /** Redrawing a picture also drops the GPS position and other details phones hide in photos. */
    public static function photo(UploadedFile $file, string $folder, string $kind = 'photo', string $box = 'photos'): string
    {
        [$side, $kb, $thumb] = self::SIZES[$kind];
        ini_set('memory_limit', '384M');
        $size = @getimagesize($file->getRealPath());
        // A small file can unpack into a huge picture, so check before opening it.
        $img = $size && $size[0] * $size[1] <= 50_000_000 ? @imagecreatefromstring($file->get()) : false;
        if (! $img) {
            throw ValidationException::withMessages([$box => 'That photo could not be read. Try a smaller JPG or PNG.']);
        }
        $img = self::fit($img, $side);
        $turn = $size[2] === IMAGETYPE_JPEG && function_exists('exif_read_data') ? (@exif_read_data($file->getRealPath())['Orientation'] ?? 1) : 1;
        if ($angle = [3 => 180, 6 => 270, 8 => 90][$turn] ?? 0) {
            $img = imagerotate($img, $angle, 0);
        }
        $ext = function_exists('imagewebp') ? 'webp' : 'jpg';
        $path = trim($folder, '/').'/'.Str::random(40).'.'.$ext;
        $bytes = self::press($img, $ext, $kb);
        self::keep($path, $bytes);
        if ($thumb) {
            self::keep(self::small($path), self::press(self::fit($img, 400), $ext, 24));
        }

        return $path;
    }

    private static function fit(\GdImage $img, int $side): \GdImage
    {
        [$w, $h] = [imagesx($img), imagesy($img)];
        if (max($w, $h) > $side) {
            $img = imagescale($img, max(1, (int) round($w * $side / max($w, $h))), max(1, (int) round($h * $side / max($w, $h))));
        }
        if (! imageistruecolor($img)) {
            imagepalettetotruecolor($img);
        }
        // A see-through PNG gets a white ground.
        $flat = imagecreatetruecolor(imagesx($img), imagesy($img));
        imagefill($flat, 0, 0, imagecolorallocate($flat, 255, 255, 255));
        imagecopy($flat, $img, 0, 0, 0, 0, imagesx($img), imagesy($img));

        return $flat;
    }

    /** Starts at good quality and steps down only while the file is bigger than wanted. */
    private static function press(\GdImage $img, string $ext, int $kb): string
    {
        foreach ([80, 68, 56, 46] as $q) {
            ob_start();
            $ext === 'webp' ? imagewebp($img, null, $q) : imagejpeg($img, null, $q);
            $bytes = ob_get_clean();
            if (strlen($bytes) <= $kb * 1024) {
                break;
            }
        }

        return $bytes;
    }

    /** A paper that may also be a PDF. Those are kept as they are. */
    public static function paper(UploadedFile $file, string $folder, string $box): string
    {
        if ($file->getMimeType() !== 'application/pdf') {
            return self::photo($file, $folder, 'paper', $box);
        }
        self::keep($path = trim($folder, '/').'/'.Str::random(40).'.pdf', $file->get());

        return $path;
    }

    public static function keep(string $path, string $bytes): void
    {
        if (! Storage::put($path, $bytes)) {
            throw new \RuntimeException('The file could not be saved.');
        }
        $farm = app(CurrentFarm::class)->id();
        DB::table('stored_files')->updateOrInsert(['path' => $path], ['farm_id' => $farm, 'bytes' => strlen($bytes), 'away' => false, 'created_at' => now()]);
        if ($farm) {
            Farm::whereKey($farm)->increment('storage_bytes', strlen($bytes));
        }
    }

    public static function small(string $path): string
    {
        return preg_replace('/\.(\w+)$/', '-s.$1', $path);
    }

    public static function get(string $path): ?string
    {
        return Storage::exists($path) ? Storage::get($path) : Bunny::make()?->get($path);
    }

    public static function mime(string $path): string
    {
        return ['webp' => 'image/webp', 'png' => 'image/png', 'pdf' => 'application/pdf'][strtolower(pathinfo($path, PATHINFO_EXTENSION))] ?? 'image/jpeg';
    }

    /** $open: photos that everyone may see can come straight from the edge. Private ones always pass through here. */
    public static function show(string $path, bool $open = false, bool $small = false, string $cache = 'private, max-age=43200')
    {
        if ($small && DB::table('stored_files')->where('path', self::small($path))->exists()) {
            $path = self::small($path);
        }
        if (! Storage::exists($path)) {
            if ($open && ($link = Bunny::make()?->link($path))) {
                return redirect()->away($link)->withHeaders(['Cache-Control' => 'private, max-age=3600']);
            }
        }
        $bytes = self::get($path) ?? abort(404);

        return response($bytes, 200, ['Content-Type' => self::mime($path), 'Content-Length' => (string) strlen($bytes), 'Cache-Control' => $cache, 'X-Content-Type-Options' => 'nosniff', 'Content-Disposition' => 'inline']);
    }

    public static function delete(?array $paths): void
    {
        $paths = array_values(array_filter($paths ?? []));
        $all = [...$paths, ...array_map(self::small(...), $paths)];
        foreach (DB::table('stored_files')->whereIn('path', $all)->get() as $f) {
            if ($f->away) {
                rescue(fn () => Bunny::make()?->delete($f->path));
            }
            if ($f->farm_id) {
                Farm::whereKey($f->farm_id)->where('storage_bytes', '>=', $f->bytes)->decrement('storage_bytes', $f->bytes);
            }
        }
        DB::table('stored_files')->whereIn('path', $all)->delete();
        Storage::delete($all);
    }

    /**
     * Sends waiting files to the photo storage. The copy here is removed after two days, and only once the nightly
     * backup has taken it, when there is one.
     */
    public static function move(int $seconds = 40): array
    {
        $bunny = Bunny::make();
        if (! $bunny) {
            return [0, 0];
        }
        $until = microtime(true) + $seconds;
        $sent = $cleared = 0;
        foreach (DB::table('stored_files')->where('away', false)->orderBy('id')->limit(300)->get() as $f) {
            if (microtime(true) > $until) {
                return [$sent, $cleared];
            }
            if (! Storage::exists($f->path)) {
                DB::table('stored_files')->where('id', $f->id)->delete();

                continue;
            }
            $bunny->put($f->path, Storage::get($f->path));
            DB::table('stored_files')->where('id', $f->id)->update(['away' => true, 'away_at' => now()]);
            $sent++;
        }
        $saved = Bucket::make() ? (int) \App\Models\PlatformSetting::get('backup_files_at', '0') : PHP_INT_MAX;
        foreach (DB::table('stored_files')->where('away', true)->where('here', true)->where('away_at', '<', now()->subDays(2))->limit(1000)->get() as $f) {
            if (Storage::exists($f->path)) {
                if (Storage::lastModified($f->path) > $saved) {
                    continue;
                }
                Storage::delete($f->path);
                $cleared++;
            }
            DB::table('stored_files')->where('id', $f->id)->update(['here' => false]);
        }

        return [$sent, $cleared];
    }
}
