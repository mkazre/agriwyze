<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

class SuperAdmin
{
    public function handle(Request $request, Closure $next)
    {
        // "Not found" rather than "forbidden", so the panel does not announce itself.
        abort_unless($request->user()?->is_super, 404);

        return $next($request);
    }
}
