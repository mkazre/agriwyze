<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Crypt;

class PlatformSetting extends Model
{
    protected $guarded = [];

    public $timestamps = false;

    public $incrementing = false;

    protected $primaryKey = 'key';

    protected $keyType = 'string';

    public static function get(string $key, ?string $default = null): ?string
    {
        return static::find($key)?->value ?? $default;
    }

    public static function put(string $key, ?string $value): void
    {
        static::updateOrCreate(['key' => $key], ['value' => $value]);
    }

    /** Kept unreadable in the database, for passwords and keys. */
    public static function secret(string $key): ?string
    {
        $v = static::get($key);
        try {
            return $v ? Crypt::decryptString($v) : null;
        } catch (\Throwable) {
            return null; // the app key has changed since: it has to be typed in again
        }
    }

    public static function putSecret(string $key, ?string $value): void
    {
        static::put($key, $value ? Crypt::encryptString($value) : null);
    }

    /** What the public may know about the company: shown on the website and in emails. */
    public static function site(): array
    {
        $keys = ['company', 'email', 'phone', 'whatsapp', 'address', 'hours'];

        return static::whereIn('key', $keys)->pluck('value', 'key')->all() + array_fill_keys($keys, null);
    }
}
