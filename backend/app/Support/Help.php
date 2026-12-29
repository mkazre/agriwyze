<?php

namespace App\Support;

/** Finds the plain-English explanation for an instruction. */
class Help
{
    /** Broad topics, used only when nothing more exact fits. */
    private const BROAD = ['feeding-plan', 'medicine-care', 'planting-time', 'harvest-store', 'water', 'weeding', 'order-early'];

    /** The topic named first in the text, because an instruction starts with what it is about. */
    public static function find(string $text): ?string
    {
        $text = strtolower($text).' ';
        $best = null;
        foreach (config('help') as $key => $t) {
            foreach ($t[1] as $word) {
                // Words must begin where a word begins, so "vat" is not found in "cultivate".
                if (preg_match('/(?<![a-z])'.preg_quote($word, '/').'/', $text, $m, PREG_OFFSET_CAPTURE)) {
                    $rank = [in_array($key, self::BROAD, true) ? 1 : 0, $m[0][1], -strlen($word)];
                    if ($best === null || $rank < $best[0]) {
                        $best = [$rank, $key];
                    }
                }
            }
        }

        return $best[1] ?? null;
    }

    public static function topic(string $key): ?array
    {
        $t = config("help.$key");

        return $t ? ['key' => $key, 'title' => $t[0], 'means' => $t[2], 'why' => $t[3], 'how' => $t[4], 'call' => $t[5]] : null;
    }

    /** For the phone, which keeps them for use without signal. */
    public static function all(): array
    {
        return collect(config('help'))->map(fn ($t, $k) => self::topic($k) + ['words' => $t[1]])->values()->all();
    }
}
