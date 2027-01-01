<?php

namespace App\Http\Controllers;

use App\Support\Manual;
use App\Support\Menu;
use Illuminate\Http\Request;

/** How to use the app: for signed-in people beside their farm, and for everybody on the website. */
class ManualController extends Controller
{
    private function look(Request $request): array
    {
        return $request->is('admin*') ? ['layouts.admin', '/admin/guide'] : ['layouts.site', '/how-to'];
    }

    public function index(Request $request)
    {
        [$layout, $base] = $this->look($request);
        $q = mb_substr(trim((string) $request->query('q')), 0, 60);

        return view('manual.index', ['layout' => $layout, 'base' => $base, 'all' => Manual::all(), 'q' => $q, 'found' => $q === '' ? null : Manual::search($q)]);
    }

    public function show(Request $request, string $key)
    {
        [$layout, $base] = $this->look($request);
        $m = Manual::find($key) ?? abort(404);
        $keys = collect(Manual::all())->flatMap(fn ($p) => array_keys($p['pages']))->values();
        $at = $keys->search($key);
        $open = $layout === 'layouts.site' ? null : collect(Menu::allowed())->flatMap(fn ($s) => $s[1])->contains(fn ($l) => str_starts_with($m['page']['url'], $l[0]));

        return view('manual.show', ['layout' => $layout, 'base' => $base, 'key' => $key, 'm' => $m, 'p' => $m['page'], 'open' => $open || $m['page']['url'] === '/market', 'site' => $layout === 'layouts.site', 'before' => $keys[$at - 1] ?? null, 'next' => $keys[$at + 1] ?? null]);
    }
}
