<?php

namespace App\Http\Controllers;

use App\Services\CycleMetrics;
use App\Support\Access;
use App\Support\CurrentFarm;
use App\Support\Journey;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** First steps, the guided tour, and tools that open up over time. */
class StartController extends Controller
{
    public function __construct(private CurrentFarm $at, private Journey $journey) {}

    private function types(): array
    {
        return array_filter(config('enterprises.types'), fn ($k) => app(Access::class)->has("farm.$k"), ARRAY_FILTER_USE_KEY);
    }

    public function welcome()
    {
        abort_unless($this->at->role === 'owner', 403);

        return view('admin.welcome', ['farm' => $this->at->farm, 'types' => $this->types()]);
    }

    public function saveWelcome(Request $request, CycleMetrics $metrics)
    {
        abort_unless($this->at->role === 'owner', 403);
        self::onboard($request->user(), $request->validate(self::welcomeRules()), $metrics);

        return redirect('/admin?tour=hello');
    }

    public static function welcomeRules(): array
    {
        return ['purpose' => ['required', Rule::in(array_keys(config('farm.purposes')))], 'experience' => ['required', Rule::in(array_keys(config('farm.experience')))], 'region' => 'required|string|max:120', 'hectares' => ['nullable', 'numeric', 'min:0', AdminController::sizeLimit('hectares')],
            'enterprises' => 'nullable|array|max:36', 'enterprises.*' => ['string', Rule::in(array_keys(config('enterprises.types')))], 'running' => 'nullable|array', 'running.*' => 'nullable|numeric|min:0|max:10000000', 'age' => 'nullable|array', 'age.*' => 'nullable|integer|between:0,300'];
    }

    /** Sets the farm up from the answers. Batches already running are started from today. */
    public static function onboard($user, array $d, CycleMetrics $metrics): void
    {
        $at = app(CurrentFarm::class);
        $same = $at->farm->onboarded_at && $at->farm->experience === $d['experience'] && $at->farm->purpose === $d['purpose'];
        $at->farm->update(['purpose' => $d['purpose'], 'experience' => $d['experience'], 'region' => $d['region'], 'zone' => \App\Support\Place::zone($d['region']) ?? $at->farm->zone, 'hectares' => $d['hectares'] ?? $at->farm->hectares, 'enterprises' => isset($d['enterprises']) ? array_values($d['enterprises']) : $at->farm->enterprises, 'onboarded_at' => now()]);
        // Correcting the district later must not take opened tools away again.
        $same || $user->forceFill(['level' => $d['experience'] === 'experienced' ? ($d['purpose'] === 'home' ? 2 : 3) : 1])->save();
        foreach ($d['enterprises'] ?? [] as $type) {
            $n = (float) ($d['running'][$type] ?? 0);
            $def = config("enterprises.types.$type");
            if ($n <= 0 || \App\Models\Cycle::where('enterprise', $type)->exists()) {
                continue;
            }
            $size = $def['engine'] === 'crop' ? ['hectares' => $n] : ['quantity' => (int) $n];
            // Ages are asked in weeks. A crop started when it was planted. Animals keep their age from the day they came to us.
            $days = 7 * (int) ($d['age'][$type] ?? 0);
            $size += $def['engine'] === 'crop' ? [] : ['start_age' => $days];
            $ok = validator($size + ['enterprise' => $type, 'name' => $def['name'], 'started_on' => today()->subDays($def['engine'] === 'crop' ? $days : 0)->toDateString()], AdminController::cycleRules());
            if ($ok->passes() && app(Access::class)->has('batches')) {
                try {
                    AdminController::startCycle($ok->validated(), $metrics);
                } catch (\Illuminate\Validation\ValidationException $e) {
                    session()?->flash('ok', collect($e->errors())->flatten()->first());
                    break;
                }
            }
        }
    }

    public function index(Request $request)
    {
        $u = $request->user();
        [, $waiting] = $this->journey->menu($u);
        $hidden = collect(\App\Support\Menu::allowed())->flatMap(fn ($s) => $s[1])->reject(fn ($l) => $this->journey->shows($u, $l));

        return view('admin.start', ['steps' => $this->journey->setup($u), 'tour' => $this->journey->tourState($u), 'resume' => $this->journey->resume($u), 'hidden' => $hidden, 'waiting' => $waiting, 'user' => $u, 'address' => \App\Support\Instance::url($this->at->farm, '')]);
    }

    public function journey(Request $request)
    {
        $d = $request->validate(['do' => 'required|in:open,later,level,tour-done,see', 'url' => 'required_if:do,open,later|string|max:120', 'level' => 'required_if:do,level|integer|between:1,3']);
        $u = $request->user();
        match ($d['do']) {
            'open' => $this->journey->open($u, $d['url']),
            'later' => $this->journey->later($u, $d['url']),
            'level' => $this->journey->level($u, (int) $d['level']),
            'tour-done' => $this->journey->finishTour($u),
            'see' => null,
        };
        if ($request->is('api/*')) {
            return ['ok' => true];
        }
        // Only addresses from the menu are followed.
        $known = $d['do'] === 'open' && collect(\App\Support\Menu::farm())->flatMap(fn ($s) => $s[1])->contains(0, $d['url']);

        return $known ? redirect($d['url']) : back();
    }
}
