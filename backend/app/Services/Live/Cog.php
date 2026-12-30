<?php

namespace App\Services\Live;

use Illuminate\Http\Client\Pool;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Reads a small window out of very large map pictures (cloud-optimised GeoTIFF) without downloading them:
 * first the table of contents, then only the squares that hold the window. Several files are read together.
 */
class Cog
{
    private const SIZE = [1 => 1, 2 => 1, 3 => 2, 4 => 4, 5 => 8, 11 => 4, 12 => 8, 16 => 8];

    /** @param array<string, string> $urls  @return array<string, array> name => header */
    public static function open(array $urls): array
    {
        $heads = self::ranges(array_map(fn ($u) => [$u, 0, 4096], $urls));

        return array_combine(array_keys($urls), array_map(fn ($k) => self::header($urls[$k], $heads[$k]), array_keys($urls)));
    }

    private static function header(string $url, string $h): array
    {
        $le = str_starts_with($h, 'II');
        if (! $le && ! str_starts_with($h, 'MM')) {
            throw new RuntimeException('Not a map picture: '.$url);
        }
        $int = fn (int $at, int $size) => unpack([2 => $le ? 'v' : 'n', 4 => $le ? 'V' : 'N', 8 => $le ? 'P' : 'J'][$size], $h, $at)[1];
        $big = $int(2, 2) === 43;
        $ifd = $big ? $int(8, 8) : $int(4, 4);
        $n = $big ? $int($ifd, 8) : $int($ifd, 2);
        $t = [];
        for ($i = 0, $p = $ifd + ($big ? 8 : 2); $i < $n; $i++, $p += $big ? 20 : 12) {
            [$tag, $type, $count] = [$int($p, 2), $int($p + 2, 2), $big ? $int($p + 4, 8) : $int($p + 4, 4)];
            $size = self::SIZE[$type] ?? 1;
            $at = $p + ($big ? 12 : 8);
            if ($size * $count > ($big ? 8 : 4)) {
                $at = $big ? $int($at, 8) : $int($at, 4);
            }
            $t[$tag] = ['at' => $at, 'size' => $size, 'type' => $type, 'count' => $count];
        }
        $one = fn (int $tag, int $else) => isset($t[$tag]) ? $int($t[$tag]['at'], $t[$tag]['size']) : $else;
        $real = fn (int $tag, int $i) => unpack($le ? 'e' : 'E', $h, $t[$tag]['at'] + 8 * $i)[1];
        if (! isset($t[322], $t[324], $t[325], $t[33550], $t[33922])) {
            throw new RuntimeException('This map picture is not cut in squares: '.$url);
        }
        $out = ['url' => $url, 'le' => $le, 'head' => $h, 'w' => $one(256, 0), 'h' => $one(257, 0), 'bytes' => intdiv($one(258, 8), 8), 'pack' => $one(259, 1), 'bands' => $one(277, 1), 'diff' => $one(317, 1) === 2,
            'tw' => $one(322, 0), 'th' => $one(323, 0), 'offsets' => $t[324], 'counts' => $t[325], 'step' => $real(33550, 0), 'x' => $real(33922, 3), 'y' => $real(33922, 4)];
        if ($one(284, 1) !== 1 || ! in_array($out['bytes'], [1, 2], true) || ! in_array($out['pack'], [1, 8, 32946], true)) {
            throw new RuntimeException('We cannot read this kind of map picture: '.$url);
        }

        return $out;
    }

    /** The column and row of a place given in the map's own metres. */
    public static function at(array $file, float $x, float $y): array
    {
        return [(int) floor(($x - $file['x']) / $file['step']), (int) floor(($file['y'] - $y) / $file['step'])];
    }

    public static function holds(array $file, int $x, int $y, int $w, int $h): bool
    {
        return $x >= 0 && $y >= 0 && $x + $w <= $file['w'] && $y + $h <= $file['h'];
    }

    /**
     * The same window from files with the same grid.
     *
     * @return array<string, list<list<list<int>>>> name => band => row => values
     */
    public static function window(array $files, int $x, int $y, int $w, int $h): array
    {
        $asks = [];
        $where = [];
        foreach ($files as $k => $f) {
            if (! self::holds($f, $x, $y, $w, $h)) {
                throw new RuntimeException('Outside this map picture.');
            }
            $across = (int) ceil($f['w'] / $f['tw']);
            for ($r = intdiv($y, $f['th']); $r <= intdiv($y + $h - 1, $f['th']); $r++) {
                for ($c = intdiv($x, $f['tw']); $c <= intdiv($x + $w - 1, $f['tw']); $c++) {
                    $id = "$k|$r|$c";
                    $where[$id] = [$k, $r, $c];
                    foreach (['offsets', 'counts'] as $what) {
                        $asks["$id|$what"] = [$f['url'], $f[$what]['at'] + ($r * $across + $c) * $f[$what]['size'], $f[$what]['size'], $f];
                    }
                }
            }
        }
        // Small files have these numbers in the part we already hold.
        $near = array_filter($asks, fn ($a) => $a[1] + $a[2] <= strlen($a[3]['head']));
        $got = array_map(fn ($a) => substr($a[3]['head'], $a[1], $a[2]), $near) + self::ranges(array_diff_key($asks, $near));
        $num = fn (string $s, bool $le) => unpack([2 => $le ? 'v' : 'n', 4 => $le ? 'V' : 'N', 8 => $le ? 'P' : 'J'][strlen($s)], $s)[1];
        $tiles = [];
        foreach ($where as $id => [$k]) {
            $size = $num($got["$id|counts"], $files[$k]['le']);
            if ($size > 0) {
                $tiles[$id] = [$files[$k]['url'], $num($got["$id|offsets"], $files[$k]['le']), $size];
            }
        }
        $data = self::ranges($tiles);
        $out = [];
        foreach ($files as $k => $f) {
            $out[$k] = array_fill(0, $f['bands'], array_fill(0, $h, array_fill(0, $w, 0)));
        }
        foreach ($data as $id => $zip) {
            [$k, $r, $c] = $where[$id];
            $f = $files[$k];
            $raw = $f['pack'] === 1 ? $zip : @zlib_decode($zip);
            if ($raw === false || strlen($raw) < $f['tw'] * $f['th'] * $f['bands'] * $f['bytes']) {
                throw new RuntimeException('A square of the map picture arrived broken.');
            }
            [$n, $line, $top, $left] = [$f['bands'], $f['tw'] * $f['bands'] * $f['bytes'], $r * $f['th'], $c * $f['tw']];
            [$from, $to] = [max($x, $left), min($x + $w, $left + $f['tw'])];
            for ($row = max($y, $top); $row < min($y + $h, $top + $f['th']); $row++) {
                $first = $f['diff'] ? 0 : $from - $left;
                $v = array_values(unpack($f['bytes'] === 1 ? 'C*' : ($f['le'] ? 'v*' : 'n*'), substr($raw, ($row - $top) * $line + $first * $n * $f['bytes'], ($to - $left - $first) * $n * $f['bytes'])));
                if ($f['diff']) {
                    // Each value was stored as the step from the one before it.
                    $mask = $f['bytes'] === 1 ? 0xFF : 0xFFFF;
                    for ($i = $n, $all = count($v); $i < $all; $i++) {
                        $v[$i] = ($v[$i] + $v[$i - $n]) & $mask;
                    }
                }
                for ($col = $from; $col < $to; $col++) {
                    for ($b = 0; $b < $n; $b++) {
                        $out[$k][$b][$row - $y][$col - $x] = $v[($col - $left - $first) * $n + $b];
                    }
                }
            }
        }

        return $out;
    }

    /** @param array<string, array{0: string, 1: int, 2: int}> $asks  @return array<string, string> */
    private static function ranges(array $asks): array
    {
        $out = [];
        foreach (array_chunk($asks, 8, true) as $some) {
            $got = Http::pool(fn (Pool $p) => array_map(fn ($k) => $p->as((string) $k)->withUserAgent('Agriwyze/1.0')->connectTimeout(10)->timeout(30)
                ->withHeaders(['Range' => 'bytes='.$some[$k][1].'-'.($some[$k][1] + $some[$k][2] - 1)])
                // These files are up to 28 GB. If a server ever sends the whole file, stop before the first byte.
                ->withOptions(['decode_content' => false, 'on_headers' => fn ($r) => $r->getStatusCode() === 206 ?: throw new RuntimeException('Expected a part of the file, got '.$r->getStatusCode())])
                ->get($some[$k][0]), array_keys($some)));
            foreach ($some as $k => $a) {
                $r = $got[$k];
                if (! $r instanceof Response || $r->status() !== 206) {
                    throw $r instanceof \Throwable ? $r : new RuntimeException('A map picture could not be read: '.$r->status());
                }
                $out[$k] = $r->body();
            }
        }

        return $out;
    }

    /** Degrees to the metres of web maps. */
    public static function mercator(float $lat, float $lon): array
    {
        return [6378137 * deg2rad($lon), 6378137 * log(tan(M_PI / 4 + deg2rad($lat) / 2))];
    }

    /** Degrees to UTM metres, for a zone given by its number (326xx north, 327xx south). */
    public static function utm(float $lat, float $lon, int $epsg): array
    {
        [$a, $e, $k] = [6378137.0, 0.00669437999014, 0.9996];
        $e2 = $e / (1 - $e);
        $p = deg2rad($lat);
        $n = $a / sqrt(1 - $e * sin($p) ** 2);
        $t = tan($p) ** 2;
        $c = $e2 * cos($p) ** 2;
        $q = cos($p) * deg2rad($lon - (($epsg % 100) * 6 - 183));
        $m = $a * ((1 - $e / 4 - 3 * $e ** 2 / 64 - 5 * $e ** 3 / 256) * $p - (3 * $e / 8 + 3 * $e ** 2 / 32 + 45 * $e ** 3 / 1024) * sin(2 * $p) + (15 * $e ** 2 / 256 + 45 * $e ** 3 / 1024) * sin(4 * $p) - 35 * $e ** 3 / 3072 * sin(6 * $p));

        return [
            $k * $n * ($q + (1 - $t + $c) * $q ** 3 / 6 + (5 - 18 * $t + $t ** 2 + 72 * $c - 58 * $e2) * $q ** 5 / 120) + 500000,
            $k * ($m + $n * tan($p) * ($q ** 2 / 2 + (5 - $t + 9 * $c + 4 * $c ** 2) * $q ** 4 / 24 + (61 - 58 * $t + $t ** 2 + 600 * $c - 330 * $e2) * $q ** 6 / 720)) + ($epsg >= 32700 ? 1e7 : 0),
        ];
    }
}
