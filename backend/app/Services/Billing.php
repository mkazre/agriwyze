<?php

namespace App\Services;

use App\Mail\Notice;
use App\Models\Charge;
use App\Models\Farm;
use App\Models\LessonSale;
use App\Models\Package;
use App\Models\PlatformSetting;
use App\Models\RevenueSchedule;
use App\Models\Subscription;
use App\Models\Supplier;
use App\Support\Access;
use App\Support\Hq;
use App\Support\Instance;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;

/** Subscriptions, payments, and the entries they make in our own books. */
class Billing
{
    public function __construct(private Ledger $ledger) {}

    /** Every new farm starts here. */
    public function trial(Farm $farm, ?Package $package = null): Subscription
    {
        $package ??= Package::where('public', true)->where('highlight', true)->first() ?? Package::orderBy('sort')->firstOrFail();

        return Subscription::create(['farm_id' => $farm->id, 'package_id' => $package->id, 'price' => $package->price('month'), 'trial_ends_at' => now()->addDays($package->trial_days)]);
    }

    /** What choosing a package costs now. Unused days of the present plan count towards a dearer one. */
    public function quote(Subscription $s, Package $p, string $interval): array
    {
        $price = $p->price($interval);
        $running = $s->state() === 'active' && $s->period_end && $s->period_start;
        $change = $running && ($p->id !== $s->package_id || $interval !== $s->interval);
        $credit = 0;
        if ($change) {
            $days = max(1, $s->period_start->diffInDays($s->period_end));
            $credit = round($s->price * max(0, now()->diffInDays($s->period_end, false)) / $days, 2);
        }
        // A cheaper plan, or one the credit already covers, starts when the present period ends.
        $later = $change && $price <= max($credit, $s->price);
        $net = $later ? 0 : round($price - $credit, 2);

        return ['price' => $price, 'credit' => $later ? 0 : $credit, 'net' => $net, 'later' => $later];
    }

    /** Returns the charge to pay, or null when nothing is due now. */
    public function choose(Subscription $s, Package $p, string $interval, ?int $userId = null): ?Charge
    {
        $q = $this->quote($s, $p, $interval);
        if ($q['later']) {
            $s->update(['next_package_id' => $p->id, 'next_interval' => $interval, 'cancelled' => false]);

            return null;
        }
        Charge::where('farm_id', $s->farm_id)->where('purpose', 'subscription')->where('status', 'pending')->update(['status' => 'cancelled']);
        if ($q['price'] <= 0) {
            $s->update(['package_id' => $p->id, 'interval' => $interval, 'price' => 0, 'period_start' => now(), 'period_end' => null, 'free' => true, 'cancelled' => false]);

            return null;
        }

        return $this->charge('subscription', $q['net'], "{$p->name} package, one {$interval}", ['farm_id' => $s->farm_id, 'user_id' => $userId, 'package_id' => $p->id, 'interval' => $interval]);
    }

    public function charge(string $purpose, float $net, string $description, array $more = [], ?float $tax = null): Charge
    {
        $tax ??= round($net * (float) PlatformSetting::get('tax_rate', '0') / 100, 2);

        return Charge::create(['purpose' => $purpose, 'net' => $net, 'tax' => $tax, 'amount' => round($net + $tax, 2), 'description' => $description] + $more);
    }

    /** Marks a charge as paid, once, and does everything that follows from it. */
    public function settle(Charge $charge, string $gateway, ?string $theirReference = null): void
    {
        $done = DB::transaction(function () use ($charge, $gateway, $theirReference) {
            $c = Charge::lockForUpdate()->findOrFail($charge->id);
            if (in_array($c->status, ['paid', 'refunded'], true)) {
                return null;
            }
            // Money that arrives for something already cancelled is kept as a deposit for a person to sort out.
            $stray = $c->status === 'cancelled' || ($c->purpose === 'order' && $c->order->status !== 'placed');
            $c->update(['status' => 'paid', 'gateway' => $gateway, 'gateway_reference' => $theirReference, 'paid_at' => now()]);
            $account = $stray ? '2310' : match ($c->purpose) { 'order' => '2310', 'lessons' => LessonSale::where('charge_id', $c->id)->value('course') ? '4540' : '2300', default => '2300' };
            Hq::books(fn () => $this->ledger->post(today(), "{$c->reference}: {$c->description}".($stray ? ' (paid after it was cancelled)' : ''), $c->purpose === 'order' || $stray
                ? [['account' => $gateway === 'manual' ? '1010' : '1030', 'debit' => $c->amount], ['account' => $account, 'credit' => $c->amount]]
                : [['account' => $gateway === 'manual' ? '1010' : '1030', 'debit' => $c->amount], ['account' => $account, 'credit' => $c->net], ['account' => '2100', 'credit' => $c->tax]], $c));
            if ($stray) {
                PlatformSetting::put("attention.{$c->reference}", "{$c->reference} was paid after it was cancelled. Refund it or apply it.");

                return $c;
            }
            match ($c->purpose) {
                'subscription' => $this->begin($c),
                'order' => app(Store::class)->paid($c->order),
                'partner' => $this->partner($c),
                'lessons' => $this->lessons($c),
            };

            return $c;
        });
        if ($done && $done->user) {
            Notify::send($done->user, 'money', 'Payment received: $'.$this->fmt($done->amount), $done->description, self::page($done), $done->farm, false, "paid|{$done->id}");
            Notify::team('Payment received: $'.$this->fmt($done->amount), $done->description, '/platform/payments');
            Mail::to($done->user->email)->queue(new Notice('Payment received', ["We received \${$this->fmt($done->amount)} for {$done->description}.", "Reference: {$done->reference}."], $done->farm ? Instance::url($done->farm, self::page($done)) : null, 'Open'));
        }
    }

    private function begin(Charge $c): void
    {
        $s = Subscription::where('farm_id', $c->farm_id)->lockForUpdate()->firstOrFail();
        $renewal = $s->package_id === $c->package_id && $s->interval === $c->interval && $s->state() !== 'ended' && $s->period_end;
        $due = $s->period_end && in_array($s->state(), ['active', 'grace'], true) && ($renewal || ($s->next_package_id === $c->package_id && $s->next_interval === $c->interval));
        $start = $due ? $s->period_end->copy() : now();
        $end = $c->interval === 'year' ? $start->copy()->addYearNoOverflow() : $start->copy()->addMonthNoOverflow();
        $amount = $c->net;
        if (! $due) {
            // The unearned part of the plan being replaced carries over into the new one.
            foreach (RevenueSchedule::where('farm_id', $s->farm_id)->where('account', '4500')->whereColumn('recognised', '<', 'amount')->get() as $old) {
                $amount += round($old->amount - $old->recognised, 2);
                $old->update(['amount' => $old->recognised]);
            }
        }
        $s->update(['package_id' => $c->package_id, 'interval' => $c->interval, 'price' => $c->package->price($c->interval), 'period_start' => $start, 'period_end' => $end, 'free' => false, 'cancelled' => false, 'next_package_id' => null, 'next_interval' => null, 'last_notice' => null]);
        $this->earn($c, '4500', $amount, $start, $end);
        app(Access::class)->forget();
    }

    /** Where the customer finds what they paid for. */
    public static function page(Charge $c): string
    {
        return match ($c->purpose) {
            'order' => '/admin/store/orders'.($c->order ? '/'.$c->order->number : ''), 'lessons' => '/admin/lessons', default => '/admin/billing'
        };
    }

    /** One course is theirs at once and for good. All courses are earned over the year they are open. */
    private function lessons(Charge $c): void
    {
        $s = LessonSale::where('charge_id', $c->id)->lockForUpdate()->firstOrFail();
        if ($s->course) {
            $s->update(['starts_at' => now()]);

            return;
        }
        $last = LessonSale::open()->whereNull('course')->where('farm_id', $s->farm_id)->max('ends_at');
        $from = $last ? Carbon::parse($last) : now();
        $end = $from->copy()->addYearNoOverflow();
        $s->update(['starts_at' => now(), 'ends_at' => $end]);
        $this->earn($c, '4540', $c->net, $from, $end);
    }

    private function partner(Charge $c): void
    {
        $s = Supplier::lockForUpdate()->findOrFail($c->supplier_id);
        $start = $s->isPartner() ? $s->partner_until->copy() : today();
        $end = $c->interval === 'year' ? $start->copy()->addYearNoOverflow() : $start->copy()->addMonthNoOverflow();
        $s->update(['partner_until' => $end]);
        $this->earn($c, '4530', $c->net, $start, $end);
    }

    private function earn(Charge $c, string $account, float $amount, Carbon $from, Carbon $to): void
    {
        RevenueSchedule::create(['charge_id' => $c->id, 'farm_id' => $c->farm_id, 'account' => $account, 'amount' => round($amount, 2), 'starts_on' => $from->toDateString(), 'ends_on' => $to->toDateString()]);
    }

    /** Moves what has been earned by a date out of "paid ahead" and into income. Safe to run twice. */
    public function recognise(Carbon $to): float
    {
        return DB::transaction(function () use ($to) {
            $earned = [];
            foreach (RevenueSchedule::whereColumn('recognised', '<', 'amount')->whereDate('starts_on', '<=', $to)->lockForUpdate()->get() as $r) {
                $now = $r->earnedBy($to);
                if (($more = round($now - $r->recognised, 2)) > 0) {
                    $earned[$r->account] = round(($earned[$r->account] ?? 0) + $more, 2);
                    $r->update(['recognised' => $now]);
                }
            }
            $total = round(array_sum($earned), 2);
            if ($total > 0) {
                Hq::books(fn () => $this->ledger->post($to, 'Income earned to '.$to->format('j M Y'), [['account' => '2300', 'debit' => $total], ...array_map(fn ($a, $v) => ['account' => (string) $a, 'credit' => $v], array_keys($earned), $earned)]));
            }

            return $total;
        });
    }

    /** Runs every day: reminders before a plan ends, changes that were booked, and income earned last month. */
    public function daily(): void
    {
        foreach (Subscription::with(['farm.users', 'package'])->where('free', false)->whereNull('suspended_at')->get() as $s) {
            if ($s->next_package_id && $s->period_end?->isPast()) {
                $s->update(['package_id' => $s->next_package_id, 'interval' => $s->next_interval, 'price' => Package::find($s->next_package_id)->price($s->next_interval), 'next_package_id' => null, 'next_interval' => null]);
                $s->load('package');
            }
            $end = $s->endsAt();
            if (! $end || $s->cancelled) {
                continue;
            }
            $days = (int) ceil(now()->diffInDays($end, false));
            $stage = match (true) { $days < 0 => 'ended', $days <= 1 => '1', $days <= 3 => '3', $days <= 7 => '7', default => null };
            $key = $stage ? $stage.':'.$end->toDateString() : null;
            if (! $key || $s->last_notice === $key || $days < -30) {
                continue;
            }
            $s->update(['last_notice' => $key]);
            $what = $s->period_end ? "{$s->package->name} package" : 'free trial';
            foreach ($s->farm->users->where('pivot.role', 'owner') as $u) {
                Notify::send($u, 'money', $stage === 'ended' ? "Your {$what} has ended" : "Your {$what} ends on {$end->format('j F')}", 'You can still read your records. Renew to add new ones.', '/admin/billing', $s->farm, false, "sub|{$s->id}|{$key}");
                Mail::to($u->email)->queue(new Notice($stage === 'ended' ? "Your {$what} has ended" : "Your {$what} ends on {$end->format('j F')}", ["{$s->farm->name}: ".($stage === 'ended' ? 'you can still read all your records. Renew to add new ones.' : 'renew now so nothing is interrupted.')], Instance::url($s->farm, '/admin/billing'), 'Open billing'));
            }
        }
        $this->recognise(now()->subMonthNoOverflow()->endOfMonth()->startOfDay());
    }

    public function refund(Charge $c, string $reason): void
    {
        DB::transaction(function () use ($c, $reason) {
            $c = Charge::lockForUpdate()->findOrFail($c->id);
            if ($c->status !== 'paid') {
                throw ValidationException::withMessages(['charge' => 'Only a paid charge can be refunded.']);
            }
            if ($c->purpose === 'lessons') {
                $this->refundLessons($c, $reason);

                return;
            }
            if ($c->purpose !== 'order') {
                throw ValidationException::withMessages(['charge' => 'Refund part of a subscription with a journal entry in your books, then change the customer\'s dates here.']);
            }
            Hq::books(fn () => $this->ledger->post(today(), "Refund of {$c->reference}: {$reason}", [['account' => '2310', 'debit' => $c->amount], ['account' => $c->gateway === 'manual' ? '1010' : '1030', 'credit' => $c->amount]], $c));
            $c->update(['status' => 'refunded']);
        });
    }

    private function refundLessons(Charge $c, string $reason): void
    {
        $s = LessonSale::where('charge_id', $c->id)->lockForUpdate()->firstOrFail();
        $ahead = 0;
        foreach (RevenueSchedule::where('charge_id', $c->id)->get() as $r) {
            $ahead += round($r->amount - $r->recognised, 2);
            $r->update(['amount' => $r->recognised]);
        }
        $lines = [['account' => '4540', 'debit' => round($c->net - $ahead, 2)], ['account' => '2300', 'debit' => $ahead], ['account' => '2100', 'debit' => $c->tax], ['account' => $c->gateway === 'manual' ? '1010' : '1030', 'credit' => $c->amount]];
        Hq::books(fn () => $this->ledger->post(today(), "Refund of {$c->reference}: {$reason}", array_values(array_filter($lines, fn ($l) => ($l['debit'] ?? $l['credit']) > 0)), $c));
        $c->update(['status' => 'refunded']);
        $s->update(['ends_at' => now()]);
    }

    private function fmt(float $v): string
    {
        return number_format($v, 2);
    }
}
