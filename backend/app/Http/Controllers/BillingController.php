<?php

namespace App\Http\Controllers;

use App\Models\Charge;
use App\Models\Package;
use App\Models\PlatformSetting;
use App\Services\Billing;
use App\Services\Paynow;
use App\Support\Access;
use App\Support\Catalog;
use App\Support\CurrentFarm;
use App\Support\Instance;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\URL;
use Illuminate\Validation\Rule;
use RuntimeException;

class BillingController extends Controller
{
    /** A private link to pay one charge. It works in any browser, so the phone app can open it too. */
    public static function link(Charge $c): string
    {
        return Instance::central(URL::temporarySignedRoute('pay', now()->addDays(14), ['reference' => $c->reference], false));
    }

    private function owner(): void
    {
        abort_unless(app(CurrentFarm::class)->allows('settings'), 403, 'Only the owner can see billing.');
        abort_if(app(CurrentFarm::class)->farm->kind === 'platform', 404);
    }

    public function index(Access $access, Billing $billing)
    {
        $this->owner();
        $s = $access->subscription();
        $meters = [];
        foreach (Catalog::limits() as $key => $def) {
            $max = $access->limit($key);
            if ($def['per'] !== 'value' && $def['per'] !== 'each' && $max) {
                $meters[$def['group']][] = [$def['label'].($def['per'] === 'month' ? ' this month' : ''), $access->used($key), $max];
            }
        }

        return view('admin.billing', ['s' => $s, 'state' => $s->state(), 'meters' => $meters, 'packages' => Package::where('public', true)->orWhere('id', $s->package_id)->orderBy('sort')->get(),
            'quotes' => fn ($p, $i) => $billing->quote($s, $p, $i), 'charges' => Charge::where('farm_id', $s->farm_id)->where('purpose', 'subscription')->latest('id')->take(20)->get(), 'tax' => (float) PlatformSetting::get('tax_rate', '0')]);
    }

    public function choose(Request $request, Access $access, Billing $billing)
    {
        $this->owner();
        $s = $access->subscription();
        $d = $request->validate(['package' => 'required|integer', 'interval' => 'required|in:month,year']);
        $p = Package::where(fn ($q) => $q->where('public', true)->orWhere('id', $s->package_id))->findOrFail($d['package']);
        if ($s->free) {
            return back()->withErrors(['package' => 'Your account is free of charge. Contact us to change it.']);
        }
        $charge = $billing->choose($s, $p, $d['interval'], $request->user()->id);

        return $charge ? redirect()->away(self::link($charge)) : back()->with('ok', $s->fresh()->next_package_id ? "{$p->name} starts on {$s->period_end->format('j F Y')}, when your present period ends." : "You are now on {$p->name}.");
    }

    public function cancel(Access $access)
    {
        $this->owner();
        $s = $access->subscription();
        $s->update(['cancelled' => ! $s->cancelled, 'next_package_id' => null, 'next_interval' => null]);

        return back()->with('ok', $s->cancelled ? 'Cancelled. You can keep using everything until '.($s->endsAt()?->format('j F Y') ?? 'the end of the period').', and read your records after that.' : 'Welcome back. Your package will carry on.');
    }

    // ---- Paying (on the main address, by signed link) ---------------------------
    public function pay(string $reference)
    {
        $c = Charge::with(['farm', 'order'])->where('reference', $reference)->firstOrFail();
        if ($c->status === 'pending' && $c->poll_url) {
            try {
                app(Paynow::class)->check($c);
                $c->refresh();
            } catch (\Throwable $e) {
                report($e);
            }
        }

        return view('site.pay', ['c' => $c, 'paynow' => Paynow::ready(), 'details' => PlatformSetting::get('pay_details'), 'test' => app()->isLocal(), 'back' => $c->farm ? Instance::url($c->farm, $c->purpose === 'order' ? "/admin/store/orders/{$c->order?->number}" : '/admin/billing') : null]);
    }

    public function start(Request $request, string $reference, Billing $billing, Paynow $paynow)
    {
        $c = Charge::where('reference', $reference)->firstOrFail();
        $way = $request->validate(['way' => ['required', Rule::in(['paynow', 'manual', 'test'])], 'payer_reference' => 'required_if:way,manual|nullable|string|max:120'])['way'];
        if ($c->status !== 'pending') {
            return redirect()->away(self::link($c));
        }
        if ($way === 'test') {
            abort_unless(app()->isLocal(), 404);
            $billing->settle($c, 'test');
        } elseif ($way === 'manual') {
            $c->update(['status' => 'review', 'gateway' => 'manual', 'payer_reference' => $request->input('payer_reference')]);
            \App\Services\Notify::team('A payment waits for you', "{$c->reference}: {$c->description}", '/platform/payments');
        } else {
            abort_unless(Paynow::ready(), 404);
            try {
                return redirect()->away($paynow->start($c, self::link($c)));
            } catch (RuntimeException|\Illuminate\Http\Client\RequestException|\Illuminate\Http\Client\ConnectionException $e) {
                report($e);

                return back()->withErrors(['way' => $e instanceof RuntimeException && ! $e instanceof \Illuminate\Http\Client\RequestException ? $e->getMessage() : 'Paynow cannot be reached. Please try again in a minute.']);
            }
        }

        return redirect()->away(self::link($c));
    }

    /** Paynow tells us something changed. We do not trust the message: we ask Paynow. */
    public function paynow(Request $request, Paynow $paynow)
    {
        $c = Charge::where('reference', (string) $request->input('reference'))->where('gateway', 'paynow')->first();
        if ($c && $c->status === 'pending' || $c?->status === 'cancelled') {
            $paynow->check($c);
        }

        return response('OK');
    }
}
