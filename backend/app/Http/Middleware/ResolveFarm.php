<?php

namespace App\Http\Middleware;

use App\Http\Controllers\AuthController;
use App\Support\Access;
use App\Support\CurrentFarm;
use App\Support\Instance;
use App\Support\Journey;
use Closure;
use Illuminate\Http\Request;

/**
 * Opens the farm for this request and checks membership, then the package.
 * Web: the customer's own address decides. Phone: the X-Farm-Id header, or the only farm.
 */
class ResolveFarm
{
    public function __construct(private CurrentFarm $current) {}

    public function handle(Request $request, Closure $next)
    {
        $user = $request->user();
        $farms = $user->farms();
        $web = $request->hasSession();
        if ($web && Instance::on()) {
            $name = Instance::fromHost($request->getHost());
            if ($name === null) {
                // Signed in on the main address: go to their own.
                return AuthController::send($request, $user);
            }
            $farm = $farms->where('subdomain', $name)->first();
        } else {
            // A page stays with the farm it was opened for, also when another tab has changed farm.
            if ($web && ! $request->isMethod('GET') && ($page = $request->integer('_farm')) && $user->farms()->whereKey($page)->exists()) {
                $request->session()->put('farm_id', $page);
            }
            $wanted = $request->header('X-Farm-Id') ?: ($web ? $request->session()->get('farm_id') : null);
            $farm = $wanted ? $farms->whereKey($wanted)->first() : $farms->first();
            if (! $farm && $wanted && $web) {
                $farm = $user->farms()->first();
            }
        }
        abort_unless($farm, 403, 'You do not have access to this farm.');
        $this->current->set($farm, $farm->pivot->role);
        app(Access::class)->guard($request);

        if ($web && $request->isMethod('GET')) {
            if (! $farm->onboarded_at && $farm->pivot->role === 'owner' && ! $request->is('admin/welcome', 'admin/billing*')) {
                return redirect('/admin/welcome');
            }
            app(Journey::class)->visit($user, '/'.$request->path());
        }

        return $next($request);
    }
}
