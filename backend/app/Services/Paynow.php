<?php

namespace App\Services;

use App\Models\Charge;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Paynow Zimbabwe: EcoCash, OneMoney, InnBucks, ZimSwitch and cards.
 * https://developers.paynow.co.zw/docs/initiate_transaction.html
 */
class Paynow
{
    // "Awaiting Delivery" and "Delivered" are paid too, but held by Paynow for a time.
    private const PAID = ['paid', 'awaiting delivery', 'delivered'];

    public static function ready(): bool
    {
        return filled(config('services.paynow.id')) && filled(config('services.paynow.key'));
    }

    public static function hash(array $values, string $key): string
    {
        unset($values['hash'], $values['Hash']);

        return strtoupper(hash('sha512', implode('', $values).$key));
    }

    /** Starts a payment and returns the page to send the customer to. */
    public function start(Charge $c, string $returnTo): string
    {
        $data = ['id' => config('services.paynow.id'), 'reference' => $c->reference, 'amount' => number_format($c->amount, 2, '.', ''), 'additionalinfo' => $c->description, 'returnurl' => $returnTo, 'resulturl' => \App\Support\Instance::central('/pay/paynow'), 'status' => 'Message'];
        $data['hash'] = self::hash($data, config('services.paynow.key'));
        $answer = $this->read(Http::asForm()->timeout(25)->post('https://www.paynow.co.zw/interface/initiatetransaction', $data)->throw()->body());
        if (strtolower($answer['status'] ?? '') !== 'ok') {
            throw new RuntimeException('Paynow could not start this payment: '.($answer['error'] ?? 'no reason given').'.');
        }
        if (! $this->genuine($answer) || ! $this->theirs($answer['browserurl'] ?? '') || ! $this->theirs($answer['pollurl'] ?? '')) {
            throw new RuntimeException('Paynow sent an answer that could not be checked. Nothing was paid. Please try again.');
        }
        $c->update(['gateway' => 'paynow', 'poll_url' => $answer['pollurl']]);

        return $answer['browserurl'];
    }

    /** Asks Paynow itself, so a forged message can never mark something as paid. */
    public function check(Charge $c): bool
    {
        if (! $c->poll_url || ! $this->theirs($c->poll_url)) {
            return false;
        }
        $answer = $this->read(Http::timeout(25)->post($c->poll_url)->throw()->body());
        if (! $this->genuine($answer) || ($answer['reference'] ?? '') !== $c->reference || ! in_array(strtolower($answer['status'] ?? ''), self::PAID, true) || round((float) ($answer['amount'] ?? 0), 2) < $c->amount) {
            return false;
        }
        app(Billing::class)->settle($c, 'paynow', $answer['paynowreference'] ?? null);

        return true;
    }

    /** Names are compared in lower case: Paynow's own examples use both. */
    private function read(string $body): array
    {
        parse_str($body, $out);

        return array_change_key_case($out);
    }

    private function genuine(array $answer): bool
    {
        return hash_equals(self::hash($answer, config('services.paynow.key')), strtoupper($answer['hash'] ?? ''));
    }

    private function theirs(string $url): bool
    {
        $p = parse_url($url);

        return ($p['scheme'] ?? '') === 'https' && preg_match('/(^|\.)paynow\.co\.zw$/i', $p['host'] ?? '') === 1;
    }
}
