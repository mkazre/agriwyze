<?php

namespace App\Http\Controllers;

use App\Mail\Notice;
use App\Models\Farm;
use App\Models\LoginToken;
use App\Models\Package;
use App\Models\User;
use App\Services\FarmSetup;
use App\Support\Instance;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;

/** One sign-in for everyone. The email decides which farm opens, so nobody has to know an address. */
class AuthController extends Controller
{
    public static function rules(): array
    {
        return ['timezone' => 'nullable|string|max:64', 'name' => 'required|string|max:120', 'email' => 'required|email|max:190|unique:users', 'password' => ['required', Password::min(8)], 'farm' => 'required|string|max:120', 'region' => 'nullable|string|max:120', 'purpose' => ['nullable', Rule::in(array_keys(config('farm.purposes')))], 'experience' => ['nullable', Rule::in(array_keys(config('farm.experience')))], 'package' => ['nullable', Rule::exists('packages', 'slug')->where('public', true)]];
    }

    /** Creates the person, their farm, its address and the free trial. */
    public static function join(array $d): array
    {
        return \Illuminate\Support\Facades\DB::transaction(function () use ($d) {
            $user = User::create(['name' => $d['name'], 'email' => strtolower($d['email']), 'password' => $d['password']]);
            $user->forceFill(['level' => ($d['experience'] ?? 'new') === 'experienced' ? 3 : 1, 'terms_at' => now()])->save();
            $farm = app(FarmSetup::class)->create($user, ['name' => $d['farm'], 'region' => $d['region'] ?? null, 'purpose' => $d['purpose'] ?? 'both', 'experience' => $d['experience'] ?? 'new'] + (! in_array($d['timezone'] ?? '', timezone_identifiers_list(\DateTimeZone::ALL_WITH_BC), true) ? [] : ['timezone' => $d['timezone']]), isset($d['package']) ? Package::where('slug', $d['package'])->first() : null);

            return [$user, $farm];
        });
    }

    public static function find(string $email): ?User
    {
        return User::whereRaw('LOWER(email) = ?', [strtolower(trim($email))])->first();
    }

    public function login(Request $request)
    {
        $data = $request->validate(['email' => 'required|email', 'password' => 'required']);
        $user = self::find($data['email']);
        // The same work is done for an unknown email, so timing does not reveal who has an account.
        $ok = Hash::check($data['password'], $user->password ?? '$2y$12$Q4bJ0y1v0b8a3n4kq4cS3uE4Yq6yqz1Gm4rj1nQwq4r9Wq6y8u1aK');
        if (! $user || ! $ok) {
            return back()->withInput($request->only('email'))->withErrors(['email' => 'That email and password do not match.']);
        }

        return self::enter($request, $user, $request->boolean('remember'));
    }

    // ---- Sign in with a code sent by email -----------------------------------
    public static function sendCode(string $email): void
    {
        $user = self::find($email);
        if (! $user) {
            return; // the answer to the visitor is the same either way
        }
        LoginToken::where('user_id', $user->id)->where('kind', 'code')->delete();
        $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        LoginToken::create(['kind' => 'code', 'hash' => hash_hmac('sha256', $code, config('app.key')), 'user_id' => $user->id, 'expires_at' => now()->addMinutes(10)]);
        Mail::to($user->email)->queue(new Notice('Your sign-in code', ['Type this code to sign in. It works once, for 10 minutes.', 'If you did not ask for it, ignore this email. Never give this code to anyone.'], code: $code));
    }

    public static function checkCode(string $email, string $code): User
    {
        $user = self::find($email);
        $row = $user ? LoginToken::where('user_id', $user->id)->where('kind', 'code')->where('expires_at', '>', now())->where('attempts', '<', 5)->first() : null;
        // Counted before the check, so guesses sent at the same moment cannot share an attempt.
        $row?->increment('attempts');
        if (! $row || ! hash_equals($row->hash, hash_hmac('sha256', preg_replace('/\D/', '', $code), config('app.key'))) || LoginToken::whereKey($row->id)->delete() !== 1) {
            throw ValidationException::withMessages(['code' => 'That code is wrong or has expired. Ask for a new one.']);
        }
        // Only someone who reads this address has the code.
        \App\Services\Confirm::done($user);

        return $user;
    }

    public function code(Request $request)
    {
        $email = $request->validate(['email' => 'required|email'])['email'];
        if ($request->filled('code')) {
            return self::enter($request, self::checkCode($email, $request->validate(['code' => 'required|string|max:10'])['code']), $request->boolean('remember'));
        }
        self::sendCode($email);

        return back()->withInput(['email' => $email])->with('code_sent', true)->with('ok', 'If that email has an account, a code is on its way.');
    }

    // ---- Going to the right farm ---------------------------------------------
    /** After the password or code is right. */
    private static function enter(Request $request, User $user, bool $remember = false)
    {
        $here = $request->attributes->get('farm');
        if (! $user->is_super && $user->farms()->doesntExist()) {
            Auth::login($user, $remember);
            $request->session()->regenerate();
            // They only buy.
            $to = (string) $request->session()->pull('url.intended');

            return redirect(preg_match('~^(https?://[^/]+)?(/(market|buyer)(/|$).*)~', $to, $m) ? $m[2] : '/market');
        }
        if (! Instance::on() || ($here && $user->farms()->whereKey($here->id)->exists())) {
            Auth::login($user, $remember);
            $request->session()->regenerate();

            return redirect()->intended($user->is_super && ! Instance::on() ? '/platform' : '/admin');
        }
        if ($user->is_super && ! $here) {
            Auth::login($user, $remember);
            $request->session()->regenerate();

            return redirect('/platform');
        }

        return self::send($request, $user, $remember);
    }

    /** Sends a person to their farm's own address with a single-use pass, or asks which farm. */
    public static function send(Request $request, User $user, bool $remember = false)
    {
        $farms = $user->farms()->get();
        abort_if($farms->isEmpty(), 403, 'You do not have access to this farm.');
        if ($farms->count() > 1 && ! $request->is('choose')) {
            Auth::login($user, $remember);
            $request->session()->regenerate();

            return Instance::isCentral($request) ? redirect('/choose') : redirect()->away(self::pass($user, $farms->first(), $remember));
        }
        $farm = $request->is('choose') ? ($farms->firstWhere('id', $request->integer('farm')) ?? abort(403)) : $farms->first();
        return self::open($request, $user, $farm, $remember);
    }

    public static function open(Request $request, User $user, Farm $farm, bool $remember = false)
    {
        if (! Instance::on()) {
            $request->session()->put('farm_id', $farm->id);

            return redirect('/admin');
        }
        // Where they wanted to go is taken along to the other address.
        $to = preg_match('~^(?:https?://[^/]+)?(/(?:market|buyer)(?:/|$).*)~', (string) $request->session()->get('url.intended'), $m) ? $m[1] : '';
        // No sign-in is left behind on the main address, or signing out of the farm would not last.
        if (! $user->is_super && Auth::check()) {
            Auth::logout();
            $request->session()->invalidate();
        }

        return redirect()->away(self::pass($user, $farm, $remember).($to ? '&to='.rawurlencode($to) : ''));
    }

    /** From one of a person's farms to another, without signing out of the first. */
    public static function change(Request $request, User $user, Farm $farm)
    {
        if (! Instance::on()) {
            $request->session()->put('farm_id', $farm->id);

            return redirect('/admin');
        }

        return redirect()->away(self::pass($user, $farm, false));
    }

    private static function pass(User $user, Farm $farm, bool $remember): string
    {
        $token = Str::random(48);
        LoginToken::where('expires_at', '<', now()->subDay())->delete();
        LoginToken::create(['kind' => 'enter', 'hash' => hash('sha256', $token), 'user_id' => $user->id, 'farm_id' => $farm->id, 'remember' => $remember, 'expires_at' => now()->addMinute()]);

        return Instance::url($farm, '/enter?pass='.$token);
    }

    public function choose(Request $request)
    {
        if (! Instance::on()) {
            $request->session()->put('farm_id', $request->integer('farm') ?: null);

            return $request->isMethod('post') ? redirect('/admin') : view('auth.choose', ['farms' => $request->user()->farms()->get()]);
        }

        return $request->isMethod('post') ? self::send($request, $request->user()) : view('auth.choose', ['farms' => $request->user()->farms()->get()]);
    }

    public function arrive(Request $request)
    {
        $row = LoginToken::with('user')->where('kind', 'enter')->where('hash', hash('sha256', (string) $request->query('pass')))->where('expires_at', '>', now())->first();
        $farm = $request->attributes->get('farm');
        // Deleting it is what uses it up, so two copies of the link cannot both work.
        if (! $row || ! $farm || $row->farm_id !== $farm->id || LoginToken::whereKey($row->id)->delete() !== 1) {
            return redirect('/login')->withErrors(['email' => 'That sign-in link has been used or has expired. Please sign in again.']);
        }
        Auth::login($row->user, $row->remember);
        $request->session()->regenerate();

        $to = preg_match('~^/(market|buyer)(/[\w/-]*)?$~', (string) $request->query('to')) ? $request->query('to') : '/admin';

        return redirect($to)->withHeaders(['Referrer-Policy' => 'no-referrer']);
    }

    public function form(Request $request)
    {
        return view('auth.login', ['farm' => $request->attributes->get('farm')]);
    }

    public function joinForm(Request $request)
    {
        return view('auth.register', ['packages' => Package::where('public', true)->orderBy('sort')->get(), 'chosen' => $request->query('package')]);
    }

    public function register(Request $request)
    {
        [$user] = self::join($request->validate(self::rules() + ['terms' => 'accepted'], ['terms.accepted' => 'Tick the box to agree to the terms and the privacy policy.']));
        \App\Services\Confirm::send($user);

        return self::enter($request, $user);
    }

    public function logout(Request $request)
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->away(Instance::on() ? Instance::central('/login') : '/');
    }
}
