<?php

namespace App\Support;

use App\Models\Farm;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Each customer's own address: name.agriwyze.example */
class Instance
{
    public const RESERVED = ['www', 'app', 'api', 'admin', 'platform', 'mail', 'smtp', 'ftp', 'store', 'shop', 'help', 'support', 'billing', 'status', 'blog', 'docs', 'cdn', 'static', 'assets', 'login', 'test', 'staging', 'dev', 'ns1', 'ns2', 'hq', 'agriwyze', 'webmail', 'cpanel', 'autodiscover'];

    public static function on(): bool
    {
        return (bool) config('farm.subdomains');
    }

    public static function domain(): string
    {
        return config('farm.domain');
    }

    /** The name in front of our domain, or null on the main address. */
    public static function fromHost(string $host): ?string
    {
        $host = strtolower($host);

        return self::on() && str_ends_with($host, '.'.self::domain()) ? substr($host, 0, -strlen('.'.self::domain())) : null;
    }

    public static function url(Farm $farm, string $path = '/admin'): string
    {
        $base = parse_url(config('app.url'));
        $port = isset($base['port']) ? ':'.$base['port'] : '';
        $host = self::on() && $farm->subdomain ? $farm->subdomain.'.'.self::domain() : $base['host'];

        return "{$base['scheme']}://{$host}{$port}{$path}";
    }

    /** A link for emails. It opens the right farm, also for someone who has several. */
    public static function open(Farm $farm, string $path = '/admin'): string
    {
        return self::on() ? self::url($farm, $path) : self::central("/go/{$farm->id}?to=".rawurlencode($path));
    }

    public static function central(string $path = '/'): string
    {
        return rtrim(config('app.url'), '/').$path;
    }

    public static function isCentral(Request $r): bool
    {
        return ! self::on() || self::fromHost($r->getHost()) === null;
    }

    public static function freeName(string $name): string
    {
        $base = trim(substr(Str::slug($name), 0, 30), '-') ?: 'farm';
        if (strlen($base) < 3) {
            $base .= '-farm';
        }
        for ($i = 1; ; $i++) {
            $try = $i === 1 ? $base : "$base-$i";
            if (! in_array($try, self::RESERVED, true) && ! DB::table('farms')->where('subdomain', $try)->exists()) {
                return $try;
            }
        }
    }

    public static function rules(?int $ignore = null): array
    {
        return ['required', 'string', 'min:3', 'max:40', 'regex:/^[a-z0-9]([a-z0-9-]*[a-z0-9])?$/', \Illuminate\Validation\Rule::notIn(self::RESERVED), \Illuminate\Validation\Rule::unique('farms', 'subdomain')->ignore($ignore)];
    }

    /** The address as people read it: no https and no slash. */
    public static function shown(Farm $farm): string
    {
        return rtrim(preg_replace('~^https?://~', '', self::url($farm, '/')), '/');
    }
}
