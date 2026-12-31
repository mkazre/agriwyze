<?php

namespace App\Support;

use App\Models\PlatformSetting;
use Throwable;

/** The mailbox that everything is sent from. Set in the super admin panel; the .env file is used only when that is empty. */
class Postman
{
    public const KEYS = ['mail_host', 'mail_port', 'mail_user', 'mail_from', 'mail_name', 'mail_reply', 'mail_hourly'];

    /** Runs when the first email of a request or job is about to go. */
    public static function apply(): void
    {
        try {
            $set = PlatformSetting::whereIn('key', self::KEYS)->pluck('value', 'key');
        } catch (Throwable) {
            return; // the tables are not there yet
        }
        if ($reply = $set['mail_reply'] ?? PlatformSetting::get('email')) {
            config(['mail.reply_to' => ['address' => $reply, 'name' => $set['mail_name'] ?? config('farm.brand')]]);
        }
        if (empty($set['mail_host'])) {
            return;
        }
        $port = (int) ($set['mail_port'] ?? 465);
        config([
            'mail.default' => 'smtp',
            'mail.mailers.smtp' => ['transport' => 'smtp', 'scheme' => $port === 465 ? 'smtps' : 'smtp', 'host' => $set['mail_host'], 'port' => $port, 'username' => $set['mail_user'] ?? null, 'password' => PlatformSetting::secret('mail_pass'), 'timeout' => 20, 'local_domain' => parse_url((string) config('app.url'), PHP_URL_HOST),
                // A mailbox password is never sent over an open line.
                'require_tls' => $port !== 465],
            'mail.from' => ['address' => ($set['mail_from'] ?? null) ?: $set['mail_user'], 'name' => ($set['mail_name'] ?? null) ?: config('farm.brand')],
        ]);
    }

    public static function ready(): bool
    {
        return filled(PlatformSetting::get('mail_host')) || ! in_array(config('mail.default'), ['log', 'array'], true);
    }

    /** Most hosting accounts stop an address that sends too many emails in an hour. Farm emails wait their turn; codes and receipts do not. */
    public static function hourly(): int
    {
        return max(1, (int) PlatformSetting::get('mail_hourly', '200'));
    }
}
