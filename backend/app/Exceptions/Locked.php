<?php

namespace App\Exceptions;

use App\Models\Package;
use App\Support\Access;
use App\Support\Catalog;
use Exception;
use Illuminate\Http\Request;

/** The customer's package does not include this, or the subscription has ended. */
class Locked extends Exception
{
    public function __construct(public ?string $feature = null, public string $state = 'package', ?string $message = null)
    {
        parent::__construct($message ?? ($feature ? Catalog::label($feature).' is not in your package.' : 'Your subscription has ended. Renew it to keep working. Your records are safe and you can still read them.'));
    }

    public function report(): bool
    {
        return true; // expected, so not logged
    }

    public function render(Request $request)
    {
        if ($request->expectsJson() || $request->is('api/*')) {
            return response()->json(['message' => $this->getMessage(), 'code' => $this->state, 'feature' => $this->feature], $this->state === 'package' ? 403 : 402);
        }
        if ($this->state === 'ended' && ! $request->isMethod('GET')) {
            return redirect('/admin/billing')->withErrors(['subscription' => $this->getMessage()]);
        }
        if ($this->state === 'package') {
            $offers = Package::where('public', true)->orderBy('sort')->get()->filter(fn ($p) => $this->feature && $p->includes($this->feature));
        }

        return response()->view('admin.locked', ['title' => $this->state === 'package' ? 'Not in your package' : 'Subscription', 'message' => $this->getMessage(), 'offers' => $offers ?? collect(), 'state' => $this->state], $this->state === 'package' ? 403 : 402);
    }
}
