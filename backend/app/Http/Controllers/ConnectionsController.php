<?php

namespace App\Http\Controllers;

use App\Models\PlatformSetting;
use App\Services\Push;
use App\Services\Speech;
use App\Services\Whatsapp;
use App\Support\Bunny;
use App\Support\Instance;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use RuntimeException;
use Throwable;

/** The accounts of other services, all in one place. Keys are kept locked in the database and never shown again. */
class ConnectionsController extends Controller
{
    private const SECRET = ['bunny_key', 'bunny_sign', 'expo_token', 'wa_token', 'wa_secret', 'speech_key'];

    public function index()
    {
        $verify = PlatformSetting::get('wa_verify');
        if (! $verify) {
            PlatformSetting::put('wa_verify', $verify = \Illuminate\Support\Str::random(32));
        }

        return view('platform.connections', ['set' => PlatformSetting::pluck('value', 'key'), 'hook' => Instance::central('/hooks/whatsapp'), 'verify' => $verify,
            'on' => ['bunny' => (bool) Bunny::make(), 'push' => Push::webReady(), 'whatsapp' => Whatsapp::ready(), 'speech' => Speech::ready()],
            'files' => \Illuminate\Support\Facades\DB::table('stored_files')->selectRaw('COUNT(*) n, COALESCE(SUM(bytes),0) b, COALESCE(SUM(CASE WHEN away = 1 THEN 1 ELSE 0 END),0) away')->first(),
            'legal' => collect(['privacy', 'terms'])->mapWithKeys(fn ($w) => [$w => PlatformSetting::get("legal_$w") ?: file_get_contents(resource_path("legal/$w.md"))])]);
    }

    public function save(Request $request, string $what)
    {
        $name = ['nullable', 'string', 'max:190'];
        $d = $request->validate(match ($what) {
            'bunny' => ['bunny_zone' => ['nullable', 'regex:/^[a-z0-9-]+$/i', 'max:80'], 'bunny_region' => ['nullable', Rule::in(array_keys(Bunny::REGIONS))], 'bunny_key' => $name, 'bunny_host' => ['nullable', 'regex:/^[a-z0-9.-]+$/i', 'max:190'], 'bunny_sign' => $name],
            'push' => ['expo_token' => $name],
            'whatsapp' => ['wa_phone_id' => ['nullable', 'digits_between:5,30'], 'wa_number' => ['nullable', 'regex:/^\+?[0-9 ]{8,20}$/'], 'wa_token' => ['nullable', 'string', 'max:600'], 'wa_secret' => $name, 'wa_template' => ['nullable', 'regex:/^[a-z0-9_]+$/', 'max:120'], 'wa_language' => ['nullable', 'regex:/^[a-z]{2}(_[A-Z]{2})?$/']],
            'speech' => ['speech_url' => ['nullable', 'url:https', 'max:250'], 'speech_model' => $name, 'speech_key' => ['nullable', 'string', 'max:300']],
            'legal' => ['legal_privacy' => ['required', 'string', 'max:60000'], 'legal_terms' => ['required', 'string', 'max:60000']],
        });
        foreach ($d as $k => $v) {
            if (in_array($k, self::SECRET, true)) {
                if ($v) {
                    PlatformSetting::putSecret($k, trim($v));
                }

                continue;
            }
            if ($what === 'legal') {
                $text = trim(str_replace("\r", '', $v));
                if ($text === trim(str_replace("\r", '', file_get_contents(resource_path('legal/'.substr($k, 6).'.md'))))) {
                    PlatformSetting::whereIn('key', [$k, "{$k}_at"])->delete();
                } elseif ($text !== PlatformSetting::get($k)) {
                    PlatformSetting::put($k, $text);
                    PlatformSetting::put("{$k}_at", now()->format('j F Y'));
                }

                continue;
            }
            PlatformSetting::put($k, $v === null ? null : trim($v));
        }

        return redirect("/platform/connections#$what")->with('ok', $what === 'legal' ? 'Saved. The website shows it now.' : 'Saved. Now test it.');
    }

    public function test(Request $request, string $what)
    {
        try {
            $said = match ($what) {
                'bunny' => $this->bunny(),
                'push' => app(Push::class)->test($request->user()),
                'whatsapp' => app(Whatsapp::class)->test($request->validate(['to' => ['required', 'regex:/^\+[0-9 ]{8,20}$/']], ['to.regex' => 'Start with + and the country code.'])['to']),
                'speech' => app(Speech::class)->test(),
            };
        } catch (\Illuminate\Validation\ValidationException $e) {
            throw $e;
        } catch (Throwable $e) {
            report($e);

            return redirect("/platform/connections#$what")->withErrors([$what => 'The test did not work. '.($e instanceof RuntimeException && ! $e instanceof \Illuminate\Http\Client\RequestException ? $e->getMessage() : 'The service did not answer.')]);
        }

        return redirect("/platform/connections#$what")->with('ok', $said);
    }

    private function bunny(): string
    {
        $b = Bunny::make() ?? throw new RuntimeException('Fill in the storage zone and its password first.');
        $b->put('test/agriwyze.txt', 'Agriwyze can write here.');
        $same = $b->get('test/agriwyze.txt') === 'Agriwyze can write here.';
        $link = $b->link('test/agriwyze.txt');
        $edge = $link ? \Illuminate\Support\Facades\Http::timeout(20)->get($link)->status() : null;
        $b->delete('test/agriwyze.txt');
        if (! $same) {
            throw new RuntimeException('A file was written, but could not be read back.');
        }
        if ($link && $edge !== 200) {
            throw new RuntimeException("Storing works, but the pull zone answered {$edge}. Check that it is connected to this storage zone, that token authentication is on, and that the token key is right.");
        }

        return 'Photo storage works.'.($link ? ' The pull zone works too.' : ' Photos pass through our own server until you add a pull zone.');
    }
}
