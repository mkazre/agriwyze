<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\Confirm;
use Illuminate\Http\Request;

class ConfirmController extends Controller
{
    /** The page has a button, because mail programs open links by themselves to check them. */
    public function open(Request $request, int $user, string $hash)
    {
        $u = User::findOrFail($user);
        abort_unless(hash_equals(Confirm::hash($u), $hash), 404);
        if ($request->isMethod('post')) {
            Confirm::done($u);
        }

        return view('site.confirm', ['done' => (bool) $u->email_verified_at, 'email' => $u->email, 'buyer' => ! $u->farms()->exists()]);
    }

    public function again(Request $request)
    {
        Confirm::send($request->user());

        return back()->with('ok', "We sent the email again to {$request->user()->email}. Look in your spam folder too.");
    }
}
