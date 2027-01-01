<?php

namespace App\Support;

/**
 * "How to use the app". resources/manual/guide.txt:
 *   @ key | icon | part | what it is about
 *   # key | page | name | what it is about, then
 *   - a step,  ! a tip,  ? a question | its answer,  or a plain paragraph
 */
class Manual
{
    public static function all(): array
    {
        static $all = null;
        if ($all) {
            return $all;
        }
        $all = [];
        $part = $key = null;
        foreach (preg_split('/\R/', file_get_contents(resource_path('manual/guide.txt'))) as $line) {
            if (($line = trim($line)) === '') {
                continue;
            }
            $x = array_map('trim', explode('|', substr($line, 2)));
            match ($line[0].$line[1]) {
                '@ ' => $all[$part = $x[0]] = ['icon' => $x[1], 'name' => $x[2], 'about' => $x[3], 'pages' => []],
                '# ' => $all[$part]['pages'][$key = $x[0]] = ['url' => $x[1], 'name' => $x[2], 'about' => $x[3], 'intro' => [], 'steps' => [], 'tips' => [], 'asked' => []],
                '- ' => $all[$part]['pages'][$key]['steps'][] = substr($line, 2),
                '! ' => $all[$part]['pages'][$key]['tips'][] = substr($line, 2),
                '? ' => $all[$part]['pages'][$key]['asked'][] = $x,
                default => $all[$part]['pages'][$key]['intro'][] = $line,
            };
        }

        return $all;
    }

    /** The guide page that explains a page of the app, for the "how does this work" link. */
    public static function about(string $url): ?string
    {
        foreach (self::all() as $part) {
            foreach ($part['pages'] as $k => $p) {
                if ($p['url'] === $url) {
                    return "/admin/guide/$k";
                }
            }
        }

        return null;
    }

    public static function find(string $key): ?array
    {
        foreach (self::all() as $k => $part) {
            if (isset($part['pages'][$key])) {
                return ['part' => $k, 'of' => $part, 'page' => $part['pages'][$key]];
            }
        }

        return null;
    }

    public static function search(string $q): array
    {
        $words = preg_split('/\s+/', mb_strtolower(trim($q)));
        $out = [];
        foreach (self::all() as $part) {
            foreach ($part['pages'] as $k => $p) {
                $text = mb_strtolower(implode(' ', [$p['name'], $p['about'], ...$p['intro'], ...$p['steps'], ...$p['tips'], ...array_merge(...array_values($p['asked']) ?: [[]])]));
                if (collect($words)->every(fn ($w) => str_contains($text, $w))) {
                    $out[$k] = $p + ['first' => collect($words)->contains(fn ($w) => str_contains(mb_strtolower($p['name']), $w))];
                }
            }
        }
        uasort($out, fn ($a, $b) => $b['first'] <=> $a['first']);

        return $out;
    }
}
