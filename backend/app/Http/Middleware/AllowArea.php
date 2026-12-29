<?php

namespace App\Http\Middleware;

use App\Support\CurrentFarm;
use Closure;
use Illuminate\Http\Request;

class AllowArea
{
    public function handle(Request $request, Closure $next, string $area)
    {
        abort_unless(app(CurrentFarm::class)->allows($area), 403, 'Your role does not include this section.');

        return $next($request);
    }
}
