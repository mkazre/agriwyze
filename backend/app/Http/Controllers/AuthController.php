<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\FarmSetup;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rules\Password;

class AuthController extends Controller
{
    public static function rules(): array
    {
        return ['name' => 'required|string|max:120', 'email' => 'required|email|max:190|unique:users', 'password' => ['required', Password::min(8)], 'farm' => 'required|string|max:120', 'region' => 'nullable|string|max:120'];
    }

    public function login(Request $request)
    {
        $credentials = $request->validate(['email' => 'required|email', 'password' => 'required']);
        if (! Auth::attempt($credentials, $request->boolean('remember'))) {
            return back()->withInput($request->only('email'))->withErrors(['email' => 'That email and password do not match.']);
        }
        $request->session()->regenerate();

        return redirect()->intended('/admin');
    }

    public function register(Request $request, FarmSetup $setup)
    {
        $data = $request->validate(self::rules());
        $user = User::create(['name' => $data['name'], 'email' => $data['email'], 'password' => $data['password']]);
        $setup->create($user, ['name' => $data['farm'], 'region' => $data['region'] ?? null]);
        Auth::login($user);
        $request->session()->regenerate();

        return redirect('/admin/enterprises')->with('ok', 'Your farm is ready. Choose what you farm.');
    }

    public function logout(Request $request)
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect('/');
    }
}
