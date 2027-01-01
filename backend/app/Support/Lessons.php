<?php

namespace App\Support;

use Illuminate\Support\Facades\Cache;

/**
 * The courses. One file for each thing people farm, in resources/lessons:
 *   @ what the course is about
 *   # theme | name | what the lesson is about
 *   ## heading, then paragraphs, one on each line
 *   ? question | right answer | wrong | wrong | why
 * The right answer is written first. People see the answers in an order that is mixed but always the same.
 * Doses are never written here: they come only from config/medicines.php, through the treatment programme.
 */
class Lessons
{
    /** The lessons that fit every farm, in config/lessons.php. */
    public const BASICS = 'basics';

    /** What each lesson is about, in order, and where to do it in the app: crops first, then animals. */
    public const THEMES = [
        'plan' => ['Plan', '/admin/tools', 'Work out your figures'], 'home' => ['Place', '/admin/builder', 'Design it in the farm builder'], 'start' => ['Start', '/admin/enterprises', 'Start a batch or field'],
        'feed' => ['Feed', '/admin/feeding', 'See what to feed'], 'water' => ['Water and weather', '/admin/weather', 'See the weather for your farm'], 'care' => ['Daily care', '/admin/season', 'See the jobs of this month'],
        'health' => ['Health', '/admin/health', 'See treatments and doses'], 'sell' => ['Harvest and sell', '/admin/market', 'Put it up for sale'],
    ];

    private static function path(string $course): string
    {
        return resource_path("lessons/$course.txt");
    }

    public static function parse(string $text): array
    {
        $about = '';
        $out = [];
        $k = null;
        foreach (preg_split('/\R/', $text) as $line) {
            $line = trim($line);
            if ($line === '') {
                continue;
            }
            $cut = fn (int $n) => array_map('trim', explode('|', substr($line, $n)));
            if (str_starts_with($line, '## ')) {
                $out[$k]['parts'][] = [trim(substr($line, 3)), []];
            } elseif (str_starts_with($line, '# ')) {
                [$k, $name, $what] = $cut(2);
                $out[$k] = ['name' => $name, 'about' => $what, 'parts' => [], 'quiz' => []];
            } elseif (str_starts_with($line, '? ')) {
                $x = $cut(2);
                [$q, $why] = [array_shift($x), array_pop($x)];
                $right = $x[0];
                usort($x, fn ($a, $b) => crc32($q.$a) <=> crc32($q.$b));
                $out[$k]['quiz'][] = [$q, $x, array_search($right, $x, true), $why];
            } elseif (str_starts_with($line, '@ ')) {
                $about = substr($line, 2);
            } else {
                $out[$k]['parts'][count($out[$k]['parts']) - 1][1][] = $line;
            }
        }

        return ['about' => $about, 'lessons' => $out];
    }

    /** Every course with the names of its lessons, without the texts. */
    public static function courses(): array
    {
        static $here = null;
        if ($here) {
            return $here;
        }
        $stamp = collect(glob(self::path('*')))->max(fn ($f) => filemtime($f)).'-'.filemtime(config_path('lessons.php')).'-'.filemtime(config_path('enterprises.php'));

        return $here = Cache::remember("lessons:$stamp", now()->addDays(30), function () {
            $out = [self::BASICS => ['name' => 'Good farming', 'group' => 'For every farm', 'icon' => 'book', 'about' => 'Clean water, clear records, safe medicine and fair prices. Twelve lessons for everyone.', 'free' => true,
                'lessons' => collect(config('lessons'))->map(fn ($l) => ['name' => $l['name'], 'about' => $l['about'], 'icon' => $l['icon']])->all()]];
            foreach (config('enterprises.types') as $k => $t) {
                if (! is_file(self::path($k))) {
                    continue;
                }
                $c = self::parse(file_get_contents(self::path($k)));
                $out[$k] = ['name' => $t['name'], 'group' => $t['group'], 'icon' => $t['icon'], 'about' => $c['about'], 'free' => false, 'lessons' => collect($c['lessons'])->mapWithKeys(fn ($l, $theme) => ["$k.$theme" => ['name' => $l['name'], 'about' => $l['about'], 'icon' => $t['icon']]])->all()];
            }

            return $out;
        });
    }

    public static function course(string $key): ?array
    {
        return self::courses()[$key] ?? null;
    }

    public static function courseOf(string $lesson): string
    {
        return str_contains($lesson, '.') ? strstr($lesson, '.', true) : self::BASICS;
    }

    /** One whole lesson, or null. */
    public static function find(string $key): ?array
    {
        $course = self::courseOf($key);
        if (! isset(self::courses()[$course]['lessons'][$key])) {
            return null;
        }
        if ($course === self::BASICS) {
            return config("lessons.$key") + ['theme' => null];
        }
        $theme = substr(strstr($key, '.'), 1);

        return self::parse(file_get_contents(self::path($course)))['lessons'][$theme] + ['icon' => self::courses()[$course]['icon'], 'theme' => $theme];
    }

    public static function count(): int
    {
        return array_sum(array_map(fn ($c) => count($c['lessons']), self::courses()));
    }

    /** A drawing of ours, or null when it has not been drawn. */
    public static function art(string $name): ?string
    {
        return is_file(public_path("img/art/$name.svg")) ? "/img/art/$name.svg?v=".filemtime(public_path("img/art/$name.svg")) : null;
    }
}
