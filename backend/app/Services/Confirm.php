<?php

namespace App\Services;

use App\Mail\Notice;
use App\Models\User;
use App\Support\Instance;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\URL;

/** Makes sure an email address belongs to the person who typed it, before anything about a farm goes there. */
class Confirm
{
    public static function send(User $u): void
    {
        if ($u->email_verified_at) {
            return;
        }
        $link = Instance::central(URL::temporarySignedRoute('email.confirm', now()->addDays(7), ['user' => $u->id, 'hash' => self::hash($u)], false));
        Mail::to($u->email)->queue(new Notice('Confirm your email address', ['Hello '.strtok($u->name, ' ').'. Press the button to confirm that this address is yours. Then your plans, warnings and reports can come here.', 'If you did not make an account with us, ignore this email. Nothing more will be sent to you.'], $link, 'This is my address'));
    }

    public static function hash(User $u): string
    {
        return substr(hash_hmac('sha256', strtolower($u->email), config('app.key')), 0, 32);
    }

    public static function done(User $u): void
    {
        if (! $u->email_verified_at) {
            $u->forceFill(['email_verified_at' => now()])->save();
        }
    }
}
