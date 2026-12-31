<?php

namespace App\Support;

use App\Models\PlatformSetting;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/** Our photo storage at Bunny. Set in the super admin panel, under Connections. */
class Bunny
{
    public const REGIONS = ['jh' => 'Johannesburg', '' => 'Frankfurt', 'uk' => 'London', 'se' => 'Stockholm', 'ny' => 'New York', 'la' => 'Los Angeles', 'sg' => 'Singapore', 'syd' => 'Sydney', 'br' => 'Sao Paulo'];

    public function __construct(private string $region, private string $zone, private string $key, private ?string $host = null, private ?string $sign = null) {}

    public static function make(): ?self
    {
        $set = PlatformSetting::whereIn('key', ['bunny_region', 'bunny_zone', 'bunny_host'])->pluck('value', 'key');
        $key = PlatformSetting::secret('bunny_key');

        return ! empty($set['bunny_zone']) && $key ? new self((string) ($set['bunny_region'] ?? ''), $set['bunny_zone'], $key, ($set['bunny_host'] ?? null) ?: null, PlatformSetting::secret('bunny_sign')) : null;
    }

    private function url(string $path): string
    {
        return 'https://'.($this->region ? $this->region.'.' : '').'storage.bunnycdn.com/'.rawurlencode($this->zone).'/'.implode('/', array_map('rawurlencode', explode('/', ltrim($path, '/'))));
    }

    private function http()
    {
        return Http::withHeaders(['AccessKey' => $this->key])->withUserAgent('Agriwyze/1.0')->connectTimeout(10)->timeout(60)->withoutRedirecting();
    }

    private function sure(Response $r): Response
    {
        return $r->successful() ? $r : throw new RuntimeException("The photo storage answered {$r->status()}.");
    }

    /** The storage compares the checksum itself, so a damaged upload is refused. */
    public function put(string $path, string $bytes): void
    {
        $this->sure($this->http()->withHeaders(['Checksum' => strtoupper(hash('sha256', $bytes))])->withBody($bytes, 'application/octet-stream')->put($this->url($path)));
    }

    public function get(string $path): ?string
    {
        $r = $this->http()->get($this->url($path));

        return $r->status() === 404 ? null : $this->sure($r)->body();
    }

    public function delete(string $path): void
    {
        $r = $this->http()->delete($this->url($path));
        $r->status() === 404 || $this->sure($r);
    }

    /** A quick address at the edge for photos that many people see. Works for a day, then needs a new one. */
    public function link(string $path): ?string
    {
        if (! $this->host || ! $this->sign) {
            return null;
        }
        $path = '/'.implode('/', array_map('rawurlencode', explode('/', ltrim($path, '/'))));
        $until = now()->startOfDay()->addDays(2)->timestamp; // the same all day, so that browsers keep the photo
        $token = 'HS256-'.rtrim(strtr(base64_encode(hash_hmac('sha256', $path.$until, $this->sign, true)), '+/', '-_'), '=');

        return "https://{$this->host}{$path}?token={$token}&expires={$until}";
    }
}
