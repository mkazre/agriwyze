<?php

namespace App\Services;

use App\Models\PlatformSetting;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/** Turns a voice note into text with the service set under Connections. Any one with the usual "audio/transcriptions" form will do. */
class Speech
{
    public const RULE = 'file|max:8192|mimetypes:audio/ogg,audio/webm,video/webm,audio/mp4,video/mp4,audio/x-m4a,audio/m4a,audio/aac,audio/mpeg,audio/wav,audio/x-wav,audio/3gpp,video/3gpp,audio/amr,application/ogg,video/ogg';

    public static function ready(): bool
    {
        return (bool) PlatformSetting::get('speech_url') && (bool) PlatformSetting::secret('speech_key');
    }

    public function text(string $bytes, string $name): string
    {
        if (! self::ready()) {
            throw new RuntimeException('Voice notes are not switched on yet. Please type it.');
        }
        $r = Http::timeout(90)->withToken(PlatformSetting::secret('speech_key'))->withUserAgent('Agriwyze/1.0')
            ->attach('file', $bytes, $name)->post(PlatformSetting::get('speech_url'), array_filter(['model' => PlatformSetting::get('speech_model'), 'response_format' => 'json']));
        if (! $r->successful() || ! is_string($r->json('text'))) {
            report(new RuntimeException("Speech to text answered {$r->status()}."));
            throw new RuntimeException('The voice note could not be written down just now. Try again, or type it.');
        }

        return trim($r->json('text'));
    }

    public function test(): string
    {
        // One second of silence.
        $wav = 'RIFF'.pack('V', 36 + 32000).'WAVEfmt '.pack('VvvVVvv', 16, 1, 1, 16000, 32000, 2, 16).'data'.pack('V', 32000).str_repeat("\0", 32000);
        $this->text($wav, 'test.wav');

        return 'Speech to text works.';
    }
}
