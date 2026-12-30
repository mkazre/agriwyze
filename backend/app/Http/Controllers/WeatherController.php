<?php

namespace App\Http\Controllers;

use App\Models\InsightReport;
use App\Models\Task;
use App\Services\Weather\Advice;
use App\Services\Weather\Weather;
use App\Support\Access;
use App\Support\CurrentFarm;
use Illuminate\Http\Request;

/** The weather page: what is coming, what to do about it, and what it means for the season's income. */
class WeatherController extends Controller
{
    public function __construct(private Weather $weather, private Advice $advice, private CurrentFarm $at) {}

    public function index(Request $request)
    {
        $this->advice->sync();
        $f = $this->weather->forecast();
        $h = $this->weather->history();
        $own = array_values(array_intersect($this->advice->names(), Advice::growable()));
        $crop = in_array($request->query('crop'), Advice::growable(), true) ? $request->query('crop') : ($own[0] ?? 'maize');
        // Winter crops are always watered here. For the others the farmer chooses.
        $rainfed = in_array($crop, Advice::plantable(), true);
        $water = ! $rainfed || $request->boolean('water');
        $finance = $this->at->allows('finance');
        $tasks = Task::with('cycle')->whereNotNull('weather_key')->whereNull('completed_at')->orderBy('due_on')->orderByRaw("priority = 'high' DESC")->get();
        $fields = array_map(fn ($x) => $finance ? $x : ['price' => null] + $x, $this->advice->outlook());
        $data = [
            'place' => $this->weather->place(), 'loose' => app(\App\Support\CurrentFarm::class)->farm->latitude === null && app(\App\Support\CurrentFarm::class)->allows('settings'), 'ready' => (bool) $f, 'updated' => $f?->madeAt, 'headline' => $this->advice->headline(),
            'f' => $f, 'h' => $h, 'tasks' => $tasks, 'board' => $this->advice->board(), 'chances' => $this->advice->chances(), 'watering' => $this->advice->watering(),
            'fields' => $fields, 'crop' => $crop, 'official' => $this->advice->official($crop), 'rainfed' => $rainfed, 'water' => $water, 'plan' => $h ? ($water ? $this->advice->watered($crop) : $this->advice->planting($crop)) : null, 'finance' => $finance, 'may' => collect(['jobs', 'water', 'plant'])->mapWithKeys(fn ($k) => [$k => app(Access::class)->has("weather.$k")])->all(),
            'report' => InsightReport::where('theme', 'weather')->when(! $finance, fn ($q) => $q->where('user_id', auth()->id()))->latest('id')->first(),
        ];

        return $request->is('api/*') ? self::phone($data, $this->weather, $this->advice) : view('admin.weather', $data + ['ai' => app(Access::class)->has('weather.ai') && app(Access::class)->has('insights.ai')]);
    }

    /** The same page in plain lists. */
    private static function phone(array $d, Weather $weather, Advice $advice): array
    {
        $h = $d['h'];
        $so = $h?->soFar();

        return self::small($weather, $advice) + [
            'chances' => $d['chances'],
            'watering' => array_map(fn ($w) => ['name' => $w['cycle']->name, 'mm' => (int) round($w['give']), 'litres' => $w['litres']], $d['watering']),
            'season' => $so ? ['mm' => (int) round($so['mm']), 'usual' => (int) round($so['usual']), 'percent' => $so['percent'], 'until' => $so['to']->toDateString()] : null,
            'fields' => array_map(fn ($x) => ['name' => $x['cycle']->name, 'full' => $x['full'], 'share' => $x['share'], 'bad' => $x['bad'], 'good' => $x['good'], 'price' => $x['price']], $d['fields']),
            'parts' => array_keys(array_filter($d['may'])), 'crop' => $d['crop'], 'crops' => array_map(fn ($k) => [$k, config("enterprises.types.{$k}.name")], Advice::growable()), 'rainfed' => $d['rainfed'], 'water' => $d['water'], 'official' => (bool) $d['official'],
            'planting' => ($p = $d['plan']) && $p['best'] ? ['best' => self::date($p['best']), 'kg' => (int) round($p['best']['share'] * config("enterprises.types.{$d['crop']}.target_yield_ha"), -1), 'bad' => (int) round($p['best']['bad'] * config("enterprises.types.{$d['crop']}.target_yield_ha"), -1), 'mm' => (int) round($p['best']['water']), 'week' => (int) round($p['best']['water'] / config("enterprises.types.{$d['crop']}.days") * 7), 'frost' => (int) round($p['best']['frost'] * 10), 'dates' => array_map(fn ($x) => self::date($x), $p['good'])] : null,
        ];
    }

    public static function date(array $x): string
    {
        return ['1' => 'Early', '11' => 'Middle of', '21' => 'Late'][$x['day']].' '.\Illuminate\Support\Carbon::create(2026, $x['month'], 1)->format('F');
    }

    /** For Today on the phone, kept there for use without signal. */
    public static function small(Weather $weather, Advice $advice): array
    {
        $f = $weather->forecast();
        $now = $f->hours[0] ?? null;

        return ['place' => $weather->place(), 'ready' => (bool) $f, 'updated' => $f?->madeAt?->toIso8601String(), 'headline' => $advice->headline(),
            'now' => $now ? ['temp' => (int) round($now['temp']), 'rh' => (int) round($now['rh']), 'wind' => (int) round($now['wind'])] : null,
            'days' => array_map(fn ($d) => ['date' => $d['date']->toDateString(), 'max' => (int) round($d['max']), 'min' => (int) round($d['min']), 'rain' => $d['rain'], 'icon' => $d['icon']], $f->days ?? []),
            'board' => array_map(fn ($r) => ['name' => $r['name'], 'icon' => $r['icon'], 'days' => array_map(fn ($d) => ['level' => $d['level'], 'word' => Advice::WORDS[$d['type']], 'fact' => $d['all'] ? reset($d['all'])[1] : null], $r['days'])], $advice->board()),
            'spray' => $f && app(Access::class)->has('weather.water') ? array_map(fn ($b) => Advice::block($b), array_slice($f->spray(), 0, 3)) : [],
        ];
    }
}
