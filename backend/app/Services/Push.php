<?php

namespace App\Services;

use App\Models\Bell;
use App\Models\PlatformSetting;
use App\Models\PushDevice;
use App\Models\User;
use App\Support\Instance;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/** Sends notifications to phones, through Expo, and to browsers, straight to the browser maker's own service. */
class Push
{
    private const EXPO = 'https://exp.host/--/api/v2/push/';

    // ---- Devices --------------------------------------------------------------------
    public static function add(User $u, string $kind, string $address, ?string $p256dh = null, ?string $auth = null, ?string $name = null): void
    {
        // A phone that changes hands goes to the person who is signed in now.
        PushDevice::updateOrCreate(['hash' => hash('sha256', $address)], ['user_id' => $u->id, 'kind' => $kind, 'address' => $address, 'p256dh' => $p256dh, 'auth' => $auth, 'name' => $name]);
    }

    public static function remove(User $u, string $address): void
    {
        PushDevice::where('user_id', $u->id)->where('hash', hash('sha256', $address))->delete();
    }

    /** Only the services of browser makers, so that nobody can make our server call an address of their own. */
    public static function known(string $url): bool
    {
        $host = strtolower((string) parse_url($url, PHP_URL_HOST));

        return parse_url($url, PHP_URL_SCHEME) === 'https' && ! parse_url($url, PHP_URL_PORT) && preg_match('/(^|\.)(googleapis\.com|push\.services\.mozilla\.com|push\.apple\.com|notify\.windows\.com)$/', $host) === 1;
    }

    // ---- Sending --------------------------------------------------------------------
    public function send(Bell $b, bool $urgent = false): int
    {
        $n = 0;
        // On a phone the news of all farms comes together, so say which one.
        if ($b->farm && ! str_contains($b->title, $b->farm->name) && DB::table('farm_user')->where('user_id', $b->user_id)->count() > 1) {
            $b->title = $b->farm->name.': '.$b->title;
        }
        $devices = PushDevice::where('user_id', $b->user_id)->get();
        // The phone rings by itself for reminders and the jobs of the morning, also with no signal. It must not ring twice.
        $rings = preg_match('/^(rem|morning)\|/', (string) $b->ref) === 1;
        $phones = $rings ? collect() : $devices->where('kind', 'expo')->values();
        if ($phones->isNotEmpty()) {
            $n += $this->expo($phones, $b, $urgent);
        }
        $url = $b->farm ? Instance::open($b->farm, $b->path ?? '/admin') : Instance::central($b->path ?? '/');
        foreach ($devices->where('kind', 'web') as $d) {
            $n += (int) $this->web($d, ['title' => $b->title, 'body' => (string) $b->body, 'url' => $url, 'tag' => $b->ref ?: "b{$b->id}"], $urgent);
        }

        return $n;
    }

    private function expo($devices, Bell $b, bool $urgent): int
    {
        $say = $devices->map(fn ($d) => ['to' => $d->address, 'title' => $b->title, 'body' => (string) $b->body, 'data' => ['path' => $b->path, 'farm' => $b->farm_id, 'bell' => $b->id], 'channelId' => $urgent ? 'warnings' : 'news', 'sound' => 'default', 'priority' => $urgent ? 'high' : 'default', 'ttl' => 43200])->all();
        $token = PlatformSetting::secret('expo_token');
        $r = Http::acceptJson()->withUserAgent('Agriwyze/1.0')->timeout(20)->when($token, fn ($h) => $h->withToken($token))->post(self::EXPO.'send', $say)->throw();
        $n = 0;
        foreach ($r->json('data') ?? [] as $i => $t) {
            if (($t['status'] ?? '') === 'ok') {
                $n++;
                DB::table('push_tickets')->insertOrIgnore(['id' => $t['id'], 'push_device_id' => $devices[$i]->id, 'created_at' => now()]);
            } elseif (($t['details']['error'] ?? '') === 'DeviceNotRegistered') {
                $devices[$i]->delete();
            } else {
                logger()->warning('Push: '.($t['message'] ?? 'refused'));
            }
        }

        return $n;
    }

    /** A while later Expo knows which phones have removed the app. */
    public function receipts(): void
    {
        DB::table('push_tickets')->where('created_at', '<', now()->subDay())->delete();
        $rows = DB::table('push_tickets')->where('created_at', '<', now()->subMinutes(15))->limit(900)->pluck('push_device_id', 'id');
        if ($rows->isEmpty()) {
            return;
        }
        $token = PlatformSetting::secret('expo_token');
        $r = Http::acceptJson()->withUserAgent('Agriwyze/1.0')->timeout(20)->when($token, fn ($h) => $h->withToken($token))->post(self::EXPO.'getReceipts', ['ids' => $rows->keys()->all()])->throw();
        foreach ($r->json('data') ?? [] as $id => $x) {
            if (($x['details']['error'] ?? '') === 'DeviceNotRegistered') {
                PushDevice::whereKey($rows[$id] ?? 0)->delete();
            } elseif (($x['status'] ?? '') === 'error') {
                logger()->warning('Push receipt: '.($x['details']['error'] ?? '').' '.($x['message'] ?? ''));
            }
            DB::table('push_tickets')->where('id', $id)->delete();
        }
    }

    public function web(PushDevice $d, array $say, bool $urgent = false): bool
    {
        if (! self::known($d->address)) {
            $d->delete();

            return false;
        }
        $body = self::seal(json_encode($say, JSON_UNESCAPED_UNICODE), self::raw($d->p256dh), self::raw($d->auth));
        $r = Http::withHeaders(['Authorization' => self::vapid($d->address), 'Content-Encoding' => 'aes128gcm', 'TTL' => '43200', 'Urgency' => $urgent ? 'high' : 'normal'])->withUserAgent('Agriwyze/1.0')->timeout(15)->withoutRedirecting()->withBody($body, 'application/octet-stream')->post($d->address);
        if (in_array($r->status(), [404, 410], true)) {
            $d->delete(); // switched off in the browser
        }

        return $r->successful();
    }

    public function test(User $u): string
    {
        $devices = PushDevice::where('user_id', $u->id)->count();
        if (! $devices) {
            throw new RuntimeException('None of your devices allows notifications yet. Open the bell at the top, then switch them on.');
        }
        $b = Bell::create(['user_id' => $u->id, 'topic' => 'help', 'title' => 'Notifications work', 'body' => 'This is how your customers are told about things on their farm.', 'path' => '/platform/connections']);
        $n = $this->send($b, true);
        if (! $n) {
            throw new RuntimeException('No device took it. The reason is in the log on the server.');
        }

        return "Sent to {$n} of your {$devices} devices.";
    }

    // ---- Browsers: who we are (VAPID), and a letter only that browser can open (RFC 8291) -------------------
    public static function webReady(): bool
    {
        return (bool) rescue(fn () => self::keys(), null, false);
    }

    /** @return array{0: string, 1: string} our public key, and the private one as PEM. Made once. */
    public static function keys(): array
    {
        $pem = PlatformSetting::secret('vapid_private');
        if (! $pem) {
            [$pem] = self::pair();
            PlatformSetting::putSecret('vapid_private', $pem);
        }

        return [self::point(openssl_pkey_get_private($pem)), $pem];
    }

    /** @return array{0: string, 1: \OpenSSLAsymmetricKey} */
    private static function pair(): array
    {
        $how = ['curve_name' => 'prime256v1', 'private_key_type' => OPENSSL_KEYTYPE_EC];
        // PHP on Windows looks for this file in a place that is often empty.
        $cnf = dirname(PHP_BINARY).'/extras/ssl/openssl.cnf';
        if (PHP_OS_FAMILY === 'Windows' && is_file($cnf)) {
            $how['config'] = $cnf;
        }
        $key = openssl_pkey_new($how);
        if (! $key || ! openssl_pkey_export($key, $pem, null, isset($how['config']) ? ['config' => $how['config']] : null)) {
            throw new RuntimeException('This server could not make a key for notifications.');
        }

        return [$pem, $key];
    }

    private static function point(\OpenSSLAsymmetricKey $key): string
    {
        $ec = openssl_pkey_get_details($key)['ec'];

        return "\x04".str_pad($ec['x'], 32, "\0", STR_PAD_LEFT).str_pad($ec['y'], 32, "\0", STR_PAD_LEFT);
    }

    public static function b64(string $raw): string
    {
        return rtrim(strtr(base64_encode($raw), '+/', '-_'), '=');
    }

    public static function raw(?string $b64): string
    {
        return (string) base64_decode(strtr((string) $b64, '-_', '+/'));
    }

    private static function vapid(string $address): string
    {
        [$public, $pem] = self::keys();
        $u = parse_url($address);
        $mail = PlatformSetting::get('email') ?: PlatformSetting::get('mail_user');
        $claims = ['aud' => "{$u['scheme']}://{$u['host']}", 'exp' => time() + 43000, 'sub' => $mail ? "mailto:$mail" : Instance::central('/')];
        $text = self::b64('{"typ":"JWT","alg":"ES256"}').'.'.self::b64(json_encode($claims, JSON_UNESCAPED_SLASHES));
        openssl_sign($text, $der, $pem, OPENSSL_ALGO_SHA256);
        // From the ASN.1 form of OpenSSL to two plain numbers of 32 bytes.
        $at = 3;
        $sign = '';
        foreach ([0, 1] as $_) {
            $len = ord($der[$at]);
            $sign .= str_pad(ltrim(substr($der, $at + 1, $len), "\0"), 32, "\0", STR_PAD_LEFT);
            $at += $len + 2;
        }

        return 'vapid t='.$text.'.'.self::b64($sign).', k='.self::b64($public);
    }

    /** @param array{0: string, 1: \OpenSSLAsymmetricKey}|null $own only given by the test, to compare with the example in the standard */
    public static function seal(string $text, string $theirs, string $auth, ?string $salt = null, $own = null): string
    {
        if (strlen($theirs) !== 65 || strlen($auth) !== 16) {
            throw new RuntimeException('This browser gave keys we cannot use.');
        }
        $own ??= self::pair()[1];
        $salt ??= random_bytes(16);
        $mine = self::point($own);
        $pem = "-----BEGIN PUBLIC KEY-----\n".chunk_split(base64_encode(hex2bin('3059301306072a8648ce3d020106082a8648ce3d030107034200').$theirs), 64)."-----END PUBLIC KEY-----\n";
        $shared = openssl_pkey_derive(openssl_pkey_get_public($pem), $own, 32);
        if ($shared === false) {
            throw new RuntimeException('This browser gave keys we cannot use.');
        }
        $h = fn (string $key, string $data) => hash_hmac('sha256', $data, $key, true);
        $ikm = $h($h($auth, str_pad($shared, 32, "\0", STR_PAD_LEFT)), "WebPush: info\0".$theirs.$mine."\x01");
        $prk = $h($salt, $ikm);
        $cek = substr($h($prk, "Content-Encoding: aes128gcm\0\x01"), 0, 16);
        $nonce = substr($h($prk, "Content-Encoding: nonce\0\x01"), 0, 12);
        $tag = '';
        $sealed = openssl_encrypt($text."\x02", 'aes-128-gcm', $cek, OPENSSL_RAW_DATA, $nonce, $tag);

        return $salt.pack('N', 4096).chr(65).$mine.$sealed.$tag;
    }
}
