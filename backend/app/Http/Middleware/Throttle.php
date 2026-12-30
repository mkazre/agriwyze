<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Routing\Middleware\ThrottleRequests;

/**
 * Each limited action counts for itself. Without this, every limit on a person shares one counter,
 * and an ordinary busy minute on the phone would block a photo scan.
 */
class Throttle extends ThrottleRequests
{
    public function handle($request, Closure $next, $maxAttempts = 60, $decayMinutes = 1, $prefix = '')
    {
        // The wide limit over the whole phone API stays one counter.
        $own = is_numeric($maxAttempts) && $maxAttempts < 200 ? $request->method().$request->route()?->uri() : 'all';

        return parent::handle($request, $next, $maxAttempts, $decayMinutes, $prefix ?: $own.'|');
    }
}
