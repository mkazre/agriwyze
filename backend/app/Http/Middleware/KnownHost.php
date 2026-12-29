<?php

namespace App\Http\Middleware;

use App\Models\Farm;
use App\Support\Instance;
use Closure;
use Illuminate\Http\Request;

/** On a customer's address there is only their farm: no public website and no super admin panel. */
class KnownHost
{
    public function handle(Request $request, Closure $next)
    {
        $name = Instance::fromHost($request->getHost());
        if ($name === null) {
            return $next($request);
        }
        $farm = Farm::where('subdomain', $name)->first();
        if (! $farm) {
            return $name === 'www' ? redirect()->away(Instance::central('/'.ltrim($request->path(), '/'))) : response()->view('errors.no-farm', [], 404);
        }
        abort_if($request->is('platform*'), 404);
        if ($request->is('/')) {
            return redirect('/admin');
        }
        if ($request->is('register', 'choose', 'packages', 'features')) {
            return redirect()->away(Instance::central('/'.$request->path()));
        }
        $request->attributes->set('farm', $farm);

        return $next($request);
    }
}
