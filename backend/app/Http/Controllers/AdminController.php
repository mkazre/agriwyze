<?php

namespace App\Http\Controllers;

use App\Jobs\RunDiagnosis;
use App\Models;
use App\Models\Cycle;
use App\Models\Diagnosis;
use App\Services\Advisor;
use App\Services\CycleMetrics;
use App\Services\RationSolver;
use App\Services\Reports;
use App\Services\Stock;
use App\Support\Access;
use App\Support\CurrentFarm;
use App\Support\Tools;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use RuntimeException;

class AdminController extends Controller
{
    public function __construct(private CurrentFarm $current) {}

    private function can(string $area): void
    {
        abort_unless($this->current->allows($area), 403, 'Your role does not include this section.');
    }

    public function dashboard(Reports $reports, CycleMetrics $metrics)
    {
        $finance = $this->current->allows('finance');

        $programme = app(\App\Services\Programme::class);
        $programme->ready();
        $sky = app(\App\Services\Weather\Advice::class);
        $sky->sync();

        return view('admin.dashboard', [
            'sky' => app(\App\Services\Weather\Weather::class), 'advice' => $sky,
            'score' => $programme->score(), 'insights' => array_slice(app(\App\Services\Insights::class)->all($finance), 0, 3),
            'finance' => $finance,
            'month' => $finance ? $reports->profitAndLoss(now()->startOfMonth()->toDateString(), null) : null,
            'cash' => $finance ? $reports->balances(null, null)->where('group', 'cash')->sum('balance') : null,
            'owed' => $finance ? $reports->aged('sale')->sum('total') : null,
            'monthly' => $finance ? $reports->monthly() : null,
            'cycles' => Cycle::where('status', 'active')->latest('started_on')->take(6)->get()->map(fn ($c) => [$c, $metrics->for($c)]),
            'tasks' => Models\Task::with(['cycle', 'item.cycle'])->whereNull('completed_at')->whereDate('due_on', '<=', today()->addDays(7))->orderBy('due_on')->orderByRaw("priority = 'high' DESC")->take(60)->get(),
            'reminders' => Models\Reminder::upcoming(1),
            'season' => \App\Services\Season::month(today()->month, Cycle::where('status', 'active')->distinct()->pluck('enterprise')->all()),
            'alerts' => Models\Alert::whereNull('resolved_at')->latest()->take(6)->get(),
            'low' => Models\Item::where('reorder_level', '>', 0)->whereColumn('on_hand', '<=', 'reorder_level')->get(),
            'expiring' => Models\Item::where('on_hand', '>', 0)->whereNotNull('expires_on')->whereDate('expires_on', '<=', today()->addDays(30))->get(),
        ]);
    }

    public function enterprises()
    {
        $counts = Cycle::where('status', 'active')->selectRaw('enterprise, COUNT(*) AS n')->groupBy('enterprise')->pluck('n', 'enterprise');

        return view('admin.enterprises', ['groups' => collect(config('enterprises.types'))->groupBy('group', true), 'counts' => $counts, 'suits' => collect(config('enterprises.types'))->map(fn ($t, $k) => \App\Support\Place::suits($this->current->farm, $k)), 'place' => \App\Support\Place::of($this->current->farm)]);
    }

    public function enterprise(string $type, Reports $reports, CycleMetrics $metrics)
    {
        $def = config("enterprises.types.{$type}") ?? abort(404);
        $cycles = Cycle::where('enterprise', $type)->latest('started_on')->get();

        return view('admin.enterprise', compact('type', 'def', 'cycles') + [
            'compare' => $cycles->take(8)->map(fn ($c) => [$c, $metrics->for($c)]),
            'plots' => Models\Plot::orderBy('name')->get(), 'suits' => \App\Support\Place::suits($this->current->farm, $type), 'place' => \App\Support\Place::of($this->current->farm),
            'aged' => $def['engine'] !== 'crop' && \App\Services\Programme::byAge($type), 'programme' => app(\App\Services\Programme::class)->preview($type)->whereNull('off'),
            'animals' => in_array($def['engine'], ['herd', 'dairy'], true) ? Models\Animal::whereIn('cycle_id', $cycles->pluck('id'))->where('status', 'active')->count() : null,
        ]);
    }

    /** A choice that must also be switched on in the customer's package. */
    public static function inPackage(string $prefix): \Closure
    {
        return fn (string $a, mixed $v, \Closure $fail) => app(Access::class)->has($prefix.$v) || $fail(\App\Support\Catalog::label($prefix.$v).' is not in your package.');
    }

    public static function sizeLimit(string $key): \Closure
    {
        return function (string $a, mixed $v, \Closure $fail) use ($key) {
            $max = app(Access::class)->limit($key);
            if ($max !== null && $v > $max) {
                $fail('Your package allows up to '.number_format($max).' for '.lcfirst(\App\Support\Catalog::limits()[$key]['label']).'.');
            }
        };
    }

    public static function cycleRules(): array
    {
        return [
            'enterprise' => ['required', Rule::in(array_keys(config('enterprises.types'))), self::inPackage('farm.')], 'name' => 'required|string|max:120', 'started_on' => 'required|date',
            'quantity' => ['nullable', 'integer', 'min:0', 'max:10000000', self::sizeLimit('batch_size')], 'hectares' => 'nullable|numeric|min:0|max:1000000', 'plot_id' => ['nullable', CurrentFarm::owns(Models\Plot::class)],
            'start_age' => 'nullable|integer|between:0,2000', 'breed_variety' => 'nullable|string|max:120', 'target_price' => 'nullable|numeric|min:0',
        ];
    }

    public static function startCycle(array $data, CycleMetrics $metrics): Cycle
    {
        return DB::transaction(function () use ($data, $metrics) {
            $def = config("enterprises.types.{$data['enterprise']}");
            $data['quantity'] = $data['quantity'] ?? 0;
            $data['start_age'] = \App\Services\Programme::byAge($data['enterprise']) && $def['engine'] !== 'crop' ? (int) ($data['start_age'] ?? 0) : 0;
            $cycle = Cycle::create($data + [
                'status' => 'active',
                'expected_end_on' => $def['days'] ? \Illuminate\Support\Carbon::parse($data['started_on'])->addDays(max(1, $def['days'] - $data['start_age'])) : null,
                'target_yield' => isset($def['target_yield_ha'], $data['hectares']) ? $def['target_yield_ha'] * $data['hectares'] : null,
            ]);
            app(Access::class)->without(fn () => $metrics->schedule($cycle));
            app(\App\Services\Programme::class)->build($cycle);
            app(\App\Services\Start::class)->feeding($cycle);

            return $cycle;
        });
    }

    public function storeCycle(Request $request, CycleMetrics $metrics)
    {
        $this->can('production');
        $cycle = self::startCycle($request->validate(self::cycleRules()), $metrics);

        return redirect("/admin/cycles/{$cycle->id}")->with('ok', 'Started. Your jobs, treatments and feeding times are on your list.');
    }

    public function cycle(int $id, CycleMetrics $metrics)
    {
        $cycle = Cycle::with('plot')->findOrFail($id);
        $actual = $metrics->for($cycle);
        $spent = $actual['pl']['direct']->concat($actual['pl']['overhead'])->keyBy('id');

        return view('admin.cycle', [
            'cycle' => $cycle, 'def' => $cycle->definition(), 'm' => $actual, 'finance' => $this->current->allows('finance'),
            'records' => $cycle->dailyRecords()->latest('date')->take(14)->get(), 'tasks' => $cycle->tasks()->with('item.cycle')->orderByRaw('completed_at IS NOT NULL')->orderBy('due_on')->get(),
            'waits' => $metrics->waits($cycle), 'expect' => \App\Support\Growth::today($cycle, $actual['alive']), 'treatments' => $cycle->treatments()->latest('date')->take(8)->get(),
            'budget' => $cycle->budgets()->with('account')->get()->map(fn ($b) => [$b->account->name, $b->amount, $spent[$b->account_id]->amount ?? 0]),
            'feeds' => Models\Item::where('category', 'feed')->orderBy('name')->get(), 'diagnoses' => Diagnosis::where('cycle_id', $id)->latest()->take(5)->get(),
        ]);
    }

    public static function recordRules(): array
    {
        return ['date' => 'required|date|before_or_equal:today', 'deaths' => 'nullable|integer|min:0', 'culls' => 'nullable|integer|min:0', 'feed_kg' => 'nullable|numeric|min:0', 'water_l' => 'nullable|numeric|min:0', 'eggs' => 'nullable|integer|min:0', 'eggs_broken' => 'nullable|integer|min:0', 'milk_l' => 'nullable|numeric|min:0', 'avg_weight_kg' => 'nullable|numeric|min:0', 'temp_min' => 'nullable|numeric|between:-30,60', 'temp_max' => 'nullable|numeric|between:-30,60', 'rain_mm' => 'nullable|numeric|min:0', 'notes' => 'nullable|string|max:2000'];
    }

    /** One record per cycle per day: saving again updates only the fields that were filled in. */
    public static function saveRecord(Cycle $cycle, array $data, ?string $uuid = null): Models\DailyRecord
    {
        $record = $cycle->dailyRecords()->whereDate('date', $data['date'])->first() ?? new Models\DailyRecord(['cycle_id' => $cycle->id]);
        $record->fill(array_filter($data, fn ($v) => $v !== null) + ['user_id' => auth()->id()] + ($uuid ? ['client_uuid' => $uuid] : []))->save();
        app(\App\Services\Links::class)->feed($record);

        return $record;
    }

    public function record(Request $request, int $id)
    {
        $this->can('production');
        self::saveRecord(Cycle::findOrFail($id), $request->validate(self::recordRules()));

        return back()->with('ok', 'Record saved.');
    }

    public function updateCycle(Request $request, int $id)
    {
        $this->can('production');
        $cycle = Cycle::findOrFail($id);
        $data = $request->validate(['target_price' => 'nullable|numeric|min:0', 'status' => 'nullable|in:active,closed', 'passport_public' => 'nullable|boolean', 'feed_item_id' => ['nullable', CurrentFarm::owns(Models\Item::class)]]);
        if (! empty($data['passport_public'])) {
            app(Access::class)->feature('passport');
        }
        if (($data['status'] ?? null) === 'closed') {
            $data['ended_on'] = today();
        } elseif (($data['status'] ?? null) === 'active') {
            $data['ended_on'] = null;
        }
        $cycle->update($data);
        if ($cycle->wasChanged('status')) {
            // A closed batch needs no more reminders.
            $cycle->programme()->with('cycle')->get()->each(fn ($i) => app(\App\Services\Programme::class)->open($i));
        }

        return back()->with('ok', 'Updated.');
    }

    /** The 5-4-4 rainy-season tick control rhythm used in Zimbabwe, as dated tasks. */
    public function dipPlan(Request $request, int $id)
    {
        $this->can('production');
        $data = $request->validate(['from' => 'required|date', 'weeks' => 'required|integer|min:1|max:26']);
        $cycle = Cycle::findOrFail($id);
        $date = \Illuminate\Support\Carbon::parse($data['from']);
        $end = $date->copy()->addWeeks($data['weeks']);
        for ($i = 0; $date->lte($end); $i++) {
            Models\Task::firstOrCreate(['cycle_id' => $cycle->id, 'title' => 'Dip cattle', 'due_on' => $date->toDateString().' 00:00:00'], ['priority' => 'high', 'instructions' => '5-4-4 rhythm. Check dip strength first. Dip every animal, including calves, ears and under the tail.']);
            $date->addDays([5, 4, 4][$i % 3]);
        }

        return back()->with('ok', "{$i} dipping days added.");
    }

    public function resolveAlert(int $id)
    {
        Models\Alert::findOrFail($id)->update(['resolved_at' => now()]);

        return back();
    }

    // ---- Doctor ---------------------------------------------------------
    public function doctor()
    {
        $this->can('doctor');

        return view('admin.doctor', [
            'scans' => Diagnosis::with(['cycle', 'animal'])->latest()->paginate(12), 'cycles' => Cycle::where('status', 'active')->get(),
            'animals' => Models\Animal::where('status', 'active')->orderBy('tag')->take(1000)->get(),
        ]);
    }

    public static function scanRules(): array
    {
        return [
            'subject' => 'required|in:plant,animal', 'species' => 'required|string|max:80', 'symptoms' => 'nullable|string|max:3000',
            'cycle_id' => ['nullable', CurrentFarm::owns(Cycle::class)], 'animal_id' => ['nullable', CurrentFarm::owns(Models\Animal::class)], 'previous_id' => ['nullable', CurrentFarm::owns(Diagnosis::class)],
            'photos' => 'required|array|min:1|max:4', 'photos.*' => 'required|image|mimes:jpg,jpeg,png,webp|max:5120|dimensions:max_width=8000,max_height=8000',
        ];
    }

    public static function startScan(Request $request, array $data, ?string $uuid = null): Diagnosis
    {
        $size = (int) collect($request->file('photos'))->sum(fn ($f) => $f->getSize());
        app(Access::class)->need('scans');
        app(Access::class)->need('storage_mb', $size / 1048576);
        $folder = 'scans/'.app(CurrentFarm::class)->id();
        $images = array_map(fn ($p) => $p->store($folder), $request->file('photos'));
        $scan = Diagnosis::create(collect($data)->except('photos')->all() + ['images' => $images, 'user_id' => auth()->id(), 'client_uuid' => $uuid, 'status' => 'queued']);
        app(CurrentFarm::class)->farm->increment('storage_bytes', $size);
        RunDiagnosis::dispatch($scan->farm_id, $scan->id);

        return $scan;
    }

    public function scan(Request $request)
    {
        $this->can('doctor');

        return redirect('/admin/doctor/'.self::startScan($request, $request->validate(self::scanRules()))->id);
    }

    public function diagnosis(int $id)
    {
        $this->can('doctor');

        return view('admin.diagnosis', ['d' => Diagnosis::with(['cycle', 'animal', 'previous', 'user'])->findOrFail($id)]);
    }

    public function scanPhoto(int $id, int $n)
    {
        $path = Diagnosis::findOrFail($id)->images[$n] ?? abort(404);

        return Storage::response($path, null, ['Cache-Control' => 'private, max-age=86400']);
    }

    public function reviewScan(Request $request, int $id)
    {
        $this->can('doctor');
        $data = $request->validate(['review_status' => 'required|in:confirmed,corrected', 'confirmed_diagnosis' => 'required_if:review_status,corrected|nullable|string|max:255', 'review_notes' => 'nullable|string|max:3000']);
        Diagnosis::findOrFail($id)->update($data);

        return back()->with('ok', 'Thank you. The result now shows a human check.');
    }

    public function retryScan(int $id)
    {
        $this->can('doctor');
        $scan = Diagnosis::where('status', 'failed')->findOrFail($id);
        $scan->update(['status' => 'queued', 'error' => null]);
        RunDiagnosis::dispatch($scan->farm_id, $scan->id);

        return back();
    }

    // ---- Advisor and planner --------------------------------------------
    public function advisor()
    {
        $this->can('finance');

        return view('admin.advisor', ['messages' => Models\AdvisorMessage::latest()->take(20)->get(), 'plan' => session('plan'), 'planInput' => session('planInput')]);
    }

    public function ask(Request $request, Advisor $advisor)
    {
        $this->can('finance');
        $data = $request->validate(['question' => 'required|string|max:2000']);
        app(Access::class)->need('questions');
        set_time_limit(300);
        try {
            $answer = $advisor->answer($data['question']);
        } catch (RuntimeException $e) {
            return back()->withInput()->withErrors(['question' => $e->getMessage()]);
        }
        Models\AdvisorMessage::create($data + ['answer' => $answer, 'user_id' => auth()->id()]);

        return redirect('/admin/advisor');
    }

    public function plan(Request $request, Advisor $advisor)
    {
        $this->can('finance');
        $data = $request->validate(['enterprise' => ['required', Rule::in(array_keys(config('enterprises.types')))], 'size' => 'required|string|max:120', 'start' => 'required|date', 'cash' => 'nullable|numeric|min:0', 'details' => 'nullable|string|max:1000']);
        set_time_limit(300);
        try {
            $plan = $advisor->plan($data['enterprise'], $data);
        } catch (RuntimeException $e) {
            return back()->withInput()->withErrors(['size' => $e->getMessage()]);
        }

        return redirect('/admin/advisor')->with('plan', $plan)->with('planInput', $data);
    }

    // ---- Stock, recipes, rations, tools -----------------------------------
    public function recipe(int $id)
    {
        $this->can('stock');

        return view('admin.recipe', ['recipe' => Models\Recipe::with(['ingredients.item', 'outputItem'])->findOrFail($id), 'items' => Models\Item::orderBy('name')->get()]);
    }

    public function saveIngredients(Request $request, int $id)
    {
        $this->can('stock');
        $recipe = Models\Recipe::findOrFail($id);
        $data = $request->validate(['item_id' => ['required', CurrentFarm::owns(Models\Item::class)], 'quantity' => 'required|numeric|min:0']);
        if ((int) $data['item_id'] === $recipe->output_item_id) {
            return back()->withErrors(['item_id' => 'A recipe cannot use the item it makes.']);
        }
        $data['quantity'] > 0
            ? $recipe->ingredients()->updateOrCreate(['item_id' => $data['item_id']], ['quantity' => $data['quantity']])
            : $recipe->ingredients()->where('item_id', $data['item_id'])->delete();

        return back();
    }

    public function produce(Request $request, int $id, Stock $stock)
    {
        $this->can('stock');
        $data = $request->validate(['batches' => 'required|numeric|gt:0|max:10000', 'date' => 'required|date|before_or_equal:today']);
        $stock->produce(Models\Recipe::findOrFail($id), $data['batches'], $data['date']);

        return back()->with('ok', 'Mixed. Stock and costs are updated.');
    }

    public function stock()
    {
        $this->can('stock');

        return view('admin.stock', ['items' => Models\Item::orderBy('name')->get(), 'moves' => Models\StockMovement::with(['item', 'cycle'])->latest('id')->take(40)->get(), 'cycles' => Cycle::where('status', 'active')->get()]);
    }

    public function moveStock(Request $request, Stock $stock)
    {
        $this->can('stock');
        $data = $request->validate([
            'item_id' => ['required', CurrentFarm::owns(Models\Item::class)], 'kind' => 'required|in:use,opening,adjustment', 'quantity' => 'required|numeric|not_in:0', 'unit_cost' => 'nullable|required_if:kind,opening|numeric|min:0',
            'date' => 'required|date|before_or_equal:today', 'cycle_id' => ['nullable', CurrentFarm::owns(Cycle::class)], 'note' => 'nullable|string|max:255',
        ]);
        $quantity = match ($data['kind']) { 'use' => -abs($data['quantity']), 'opening' => abs($data['quantity']), default => (float) $data['quantity'] };
        $stock->move(Models\Item::findOrFail($data['item_id']), $data['kind'], $quantity, $data['date'], $data['kind'] === 'opening' ? (float) $data['unit_cost'] : null, $data['cycle_id'] ?? null, $data['note'] ?? null);

        return back()->with('ok', 'Stock updated and posted to the accounts.');
    }

    public function ration(Request $request, RationSolver $solver)
    {
        $this->can('stock');
        $feeds = config('feeds.ingredients');
        $targets = config('feeds.targets');
        $target = $request->input('target', array_key_first($targets));
        abort_unless(isset($targets[$target]), 404);
        $result = null;
        if ($request->isMethod('post')) {
            $request->validate(['price.*' => 'nullable|numeric|min:0', 'max.*' => 'nullable|numeric|min:0|max:100', 'kg' => 'nullable|numeric|min:1']);
            $use = [];
            foreach ($feeds as $i => $f) {
                $feeds[$i]['price'] = (float) $request->input("price.$i", $f['price']);
                $feeds[$i]['max'] = (float) $request->input("max.$i", $f['max']);
                $feeds[$i]['on'] = $request->boolean("use.$i");
                if ($feeds[$i]['on']) {
                    $use[] = $feeds[$i];
                }
            }
            $result = $use ? ($solver->solve($use, $targets[$target]['needs']) ?? false) : false;
        }

        return view('admin.ration', compact('feeds', 'targets', 'target', 'result') + ['kg' => (float) $request->input('kg', 100)]);
    }

    public function tools(Request $request, ?string $key = null)
    {
        $tools = Tools::all();
        abort_if($key && ! isset($tools[$key]), 404);

        return view('admin.tools', ['tools' => $tools, 'key' => $key, 'tool' => $key ? $tools[$key] : null, 'result' => $key ? Tools::run($key, $request->query()) : null]);
    }

    // ---- Devices ----------------------------------------------------------
    public function devices()
    {
        $this->can('devices');

        return view('admin.devices', [
            'devices' => Models\Device::with(['cycle', 'plot'])->orderBy('name')->get()->each(fn ($d) => $d->latest = Models\Reading::where('device_id', $d->id)->latest('recorded_at')->take(30)->get()->unique('metric')),
            'cycles' => Cycle::where('status', 'active')->get(), 'plots' => Models\Plot::orderBy('name')->get(),
        ]);
    }

    public static function deviceRules(): array
    {
        return ['name' => 'required|string|max:120', 'profile' => ['required', Rule::in(array_keys(config('devices.profiles'))), self::inPackage('device.')], 'external_id' => ['nullable', 'string', 'max:80', Rule::unique('devices')->where('farm_id', app(CurrentFarm::class)->id())], 'cycle_id' => ['nullable', CurrentFarm::owns(Cycle::class)], 'plot_id' => ['nullable', CurrentFarm::owns(Models\Plot::class)]];
    }

    public function storeDevice(Request $request)
    {
        $this->can('devices');
        $data = $request->validate(self::deviceRules());
        $key = Str::random(40);
        if (config("devices.profiles.{$data['profile']}.path") === 'lorawan' && isset($data['external_id'])) {
            $data['external_id'] = strtoupper(preg_replace('/[^0-9a-f]/i', '', $data['external_id']));
        }
        $device = Models\Device::create($data + ['key_hash' => hash('sha256', $key)]);

        return redirect('/admin/devices')->with('newKey', ['id' => $device->id, 'name' => $device->name, 'key' => $key]);
    }

    public function device(int $id)
    {
        $this->can('devices');
        $device = Models\Device::findOrFail($id);

        return view('admin.device', ['device' => $device, 'series' => Models\Reading::where('device_id', $id)->where('quality', '!=', 'suspect')->latest('recorded_at')->take(1500)->get()->reverse()->groupBy('metric')]);
    }

    // ---- Settings -----------------------------------------------------------
    public function settings()
    {
        $this->can('settings');

        return view('admin.settings', ['farm' => $this->current->farm, 'users' => $this->current->farm->users()->get(), 'usage' => Models\AiUsage::where('created_at', '>=', now()->startOfMonth())->selectRaw('feature, COUNT(*) AS calls, SUM(input_tokens) AS i, SUM(output_tokens) AS o')->groupBy('feature')->get()]);
    }

    public function saveSettings(Request $request)
    {
        $this->can('settings');
        $this->current->farm->update($request->validate(['name' => 'required|string|max:120', 'region' => 'nullable|string|max:120', 'zone' => ['sometimes', 'nullable', Rule::in(array_keys(config('places.zones')))], 'hectares' => ['nullable', 'numeric', 'min:0', self::sizeLimit('hectares')], 'latitude' => 'nullable|numeric|between:-90,90', 'longitude' => 'nullable|numeric|between:-180,180', 'books_locked_until' => 'nullable|date', 'purpose' => ['sometimes', Rule::in(array_keys(config('farm.purposes')))], 'experience' => ['sometimes', Rule::in(array_keys(config('farm.experience')))]]));

        // A new district, without a region chosen by hand, gets the region it lies in.
        $farm = $this->current->farm;
        if ($farm->wasChanged('region') && ! $farm->wasChanged('zone') && ($zone = \App\Support\Place::zone($farm->region))) {
            $farm->update(['zone' => $zone]);
        }

        return back()->with('ok', 'Settings saved.'.($farm->wasChanged('weather_key') && $farm->weather_place ? ' Your weather now comes from '.$farm->weather_place.'.' : ''));
    }

    public function addUser(Request $request)
    {
        $this->can('settings');
        // The same person can help on several farms of one owner. They keep their own password, and each farm its own role.
        $known = Models\User::whereRaw('LOWER(email) = ?', [strtolower(trim((string) $request->input('email')))])->first();
        $mine = $request->user()->farms()->wherePivot('role', 'owner')->pluck('farms.id');
        if ($known && $known->farms()->whereIn('farms.id', $mine)->exists() && ! $this->current->farm->users()->whereKey($known->id)->exists()) {
            $role = $request->validate(['role' => ['required', Rule::in(array_keys(config('farm.roles'))), self::inPackage('role.')]])['role'];
            app(Access::class)->need('users');
            $this->current->farm->users()->attach($known->id, ['role' => $role, 'level' => in_array($role, ['accountant', 'vet'], true) ? 3 : $request->user()->level]);

            return back()->with('ok', "{$known->name} can now open this farm too, with the password they already have.");
        }
        $data = $request->validate(['name' => 'required|string|max:120', 'email' => 'required|email|max:190|unique:users', 'password' => 'required|string|min:8', 'role' => ['required', Rule::in(array_keys(config('farm.roles'))), self::inPackage('role.')]], ['email.unique' => 'That email already has an account.']);
        app(Access::class)->need('users');
        $user = Models\User::create(['name' => $data['name'], 'email' => $data['email'], 'password' => $data['password']]);
        $this->current->farm->users()->attach($user->id, ['role' => $data['role'], 'level' => in_array($data['role'], ['accountant', 'vet'], true) ? 3 : $request->user()->level]);

        return back()->with('ok', "{$user->name} can now sign in.");
    }
}
