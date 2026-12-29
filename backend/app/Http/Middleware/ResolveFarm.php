<?php

namespace App\Http\Middleware;

use App\Support\CurrentFarm;
use Closure;
use Illuminate\Http\Request;

/** Picks the current farm from the session (web) or X-Farm-Id header (API) and checks membership. */
class ResolveFarm
{
    public function __construct(private CurrentFarm $current) {}

    public function handle(Request $request, Closure $next)
    {
        $wanted = $request->header('X-Farm-Id') ?: ($request->hasSession() ? $request->session()->get('farm_id') : null);
        $farms = $request->user()->farms();
        $farm = $wanted ? $farms->whereKey($wanted)->first() : $farms->first();
        if (! $farm && $wanted && $request->hasSession()) {
            $farm = $request->user()->farms()->first();
        }
        abort_unless($farm, 403, 'You do not have access to this farm.');
        $this->current->set($farm, $farm->pivot->role);

        return $next($request);
    }
}
