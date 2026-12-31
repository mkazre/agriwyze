<?php

namespace App\Http\Controllers;

use App\Mail\Notice;
use App\Models\Cycle;
use App\Models\Farm;
use App\Models\Lead;
use App\Models\PlatformSetting;
use App\Services\CycleMetrics;
use App\Support\CurrentFarm;
use App\Support\Instance;
use App\Support\Tools;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;

class SiteController extends Controller
{
    public function home()
    {
        return view('site.home', ['groups' => collect(config('enterprises.types'))->groupBy('group', true), 'inside' => config('inside'), 'packages' => \App\Models\Package::where('public', true)->orderBy('sort')->get()]);
    }

    public function packages()
    {
        return view('site.packages', ['packages' => \App\Models\Package::where('public', true)->orderBy('sort')->get(), 'groups' => \App\Support\Catalog::features(), 'limits' => \App\Support\Catalog::limits()]);
    }

    public function features()
    {
        return view('site.features', ['features' => collect(config('features'))->groupBy('surface')]);
    }

    /** Explains one of the tools, with a small example. The tool itself opens after signing in. */
    public function inside(string $what)
    {
        $page = config("inside.$what");
        $count = ['{feeding}' => count(config('feeding.guides')), '{farming}' => count(config('enterprises.types')), '{tools}' => count(Tools::all())];
        array_walk_recursive($page, function (&$v) use ($count) {
            $v = strtr($v, $count);
        });

        return view('site.inside', ['what' => $what, 'page' => $page, 'others' => collect(config('inside'))->except($what)]);
    }

    /** Old links to one guide, month, design or calculator: straight to it for members, and to the explanation for everyone else. */
    public function within(Request $request)
    {
        [$page, $one] = [config('inside.'.$request->route('what')), (string) $request->route('one')];

        return redirect($request->user() ? $page['open'].($one && preg_match('/^[a-z0-9_-]+$/', $one) ? "/$one" : '') : $page['path']);
    }

    /** Our own text, unless the super admin has typed another one. */
    public function legal(string $what)
    {
        $own = PlatformSetting::get("legal_$what");
        $text = strtr($own ?: file_get_contents(resource_path("legal/$what.md")), ['{brand}' => config('farm.brand'), '{company}' => PlatformSetting::get('company') ?: config('farm.brand')]);

        return view('site.legal', ['what' => $what, 'title' => $what === 'privacy' ? 'Privacy policy' : 'Terms of use', 'date' => $own ? PlatformSetting::get("legal_{$what}_at") : '31 December 2026', 'html' => \Illuminate\Support\Str::markdown($text, ['html_input' => 'strip', 'allow_unsafe_links' => false])]);
    }

    public function contact(Request $request)
    {
        return view('site.contact', ['set' => PlatformSetting::site(), 'about' => $request->string('about')->limit(80)->value()]);
    }

    public function write(Request $request)
    {
        $d = $request->validate(['name' => 'required|string|max:120', 'contact' => 'required|string|max:190', 'about' => 'nullable|string|max:120', 'message' => 'required|string|max:4000']);
        $thanks = back()->with('ok', 'Thank you. Your message is with our team, and we will answer you.');
        // A box that people cannot see. Only programs that fill in every box write in it.
        if ($request->filled('website')) {
            return $thanks;
        }
        $m = Lead::create(['name' => $d['name'], 'contact' => $d['contact'], 'farming' => $d['about'] ?? null, 'message' => $d['message']]);
        \App\Services\Notify::team('New message from the website', "{$m->name}: {$m->message}", '/platform/messages');
        if ($to = PlatformSetting::get('email')) {
            Mail::to($to)->queue(new Notice('New message from the website', ["From {$m->name}, {$m->contact}.", ...($m->farming ? ["About: {$m->farming}."] : []), $m->message], Instance::central('/platform/messages'), 'Open the messages'));
        }

        return $thanks;
    }

    /** Public batch passport. Only shown when the farmer switches it on, and never shows money. */
    public function passport(string $code, CurrentFarm $current, CycleMetrics $metrics)
    {
        $cycle = Cycle::withoutGlobalScope('farm')->where('passport_code', strtoupper($code))->where('passport_public', true)->firstOrFail();
        $current->set(Farm::findOrFail($cycle->farm_id), 'none');

        return view('site.passport', ['cycle' => $cycle, 'farm' => $current->farm, 'def' => $cycle->definition(), 'clearFrom' => $metrics->clearFrom($cycle), 'treatments' => $cycle->treatments()->orderBy('date')->get(), 'harvests' => $cycle->harvests()->orderBy('date')->get(), 'records' => $cycle->dailyRecords()->count()]);
    }

    /** Every source in one place, so that no other page has to name them. */
    public static function sources(): array
    {
        $extra = [
            'feeding' => fn () => collect(config('feeding.guides'))->pluck('sources')->flatten(1)->map(fn ($s) => $s[0])->push('Usual planning figures, where no local trial was found'),
            'devices' => fn () => collect(config('devices.profiles'))->whereNotNull('source')->map(fn ($d) => $d['name'].': the maker\'s own manual or published format'),
        ];

        return array_map(fn ($s) => ['use' => $s['use'], 'list' => is_string($s['list']) ? $extra[$s['list']]()->unique()->values()->all() : $s['list']], config('sources'));
    }

    /** A bare map for the phone app, which has none of its own. It holds nothing about anyone. */
    public function map(\Illuminate\Http\Request $r)
    {
        abort_unless(config('maps.on'), 404);
        $d = $r->validate(['lat' => 'nullable|numeric|between:-90,90', 'lon' => 'nullable|numeric|between:-180,180', 'zoom' => 'nullable|integer|between:1,18', 'pinned' => 'nullable|boolean']);

        return view('site.map', ['lat' => (float) ($d['lat'] ?? -19), 'lon' => (float) ($d['lon'] ?? 29.8), 'zoom' => (int) ($d['zoom'] ?? 5), 'pinned' => (bool) ($d['pinned'] ?? false)]);
    }

    public function information()
    {
        return view('site.information', ['sources' => self::sources(), 'email' => PlatformSetting::get('email')]);
    }

    public function farmInformation()
    {
        return view('admin.information', ['sources' => self::sources(), 'email' => PlatformSetting::get('email')]);
    }
}
