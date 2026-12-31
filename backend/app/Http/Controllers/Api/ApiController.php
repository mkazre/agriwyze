<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\AdminController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\Controller;
use App\Http\Controllers\StartController;
use App\Models;
use App\Models\Cycle;
use App\Models\Device;
use App\Models\Diagnosis;
use App\Models\Farm;
use App\Models\User;
use App\Services\Advisor;
use App\Services\CycleMetrics;
use App\Services\FeedPlan;
use App\Services\Ledger;
use App\Services\Reports;
use App\Services\Season;
use App\Services\Telemetry;
use App\Support\Access;
use App\Support\CurrentFarm;
use App\Support\Instance;
use App\Support\Journey;
use App\Support\Tools;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use RuntimeException;

class ApiController extends Controller
{
    public function __construct(private CurrentFarm $current) {}

    // ---- Sign in ----------------------------------------------------------
    public function login(Request $request)
    {
        $data = $request->validate(['email' => 'required|email', 'password' => 'required', 'device' => 'nullable|string|max:80']);
        $user = AuthController::find($data['email']);
        // The same work for an unknown email, so timing does not reveal who has an account.
        $ok = Hash::check($data['password'], $user->password ?? '$2y$12$Q4bJ0y1v0b8a3n4kq4cS3uE4Yq6yqz1Gm4rj1nQwq4r9Wq6y8u1aK');
        if (! $user || ! $ok) {
            throw ValidationException::withMessages(['email' => 'That email and password do not match.']);
        }

        return $this->session($user, $data['device'] ?? 'mobile');
    }

    /** Sign in without a password: the email is enough, plus the code sent to it. */
    public function loginCode(Request $request)
    {
        AuthController::sendCode($request->validate(['email' => 'required|email'])['email']);

        return ['message' => 'If that email has an account, a code is on its way.'];
    }

    public function loginCheck(Request $request)
    {
        $d = $request->validate(['email' => 'required|email', 'code' => 'required|string|max:10', 'device' => 'nullable|string|max:80']);

        return $this->session(AuthController::checkCode($d['email'], $d['code']), $d['device'] ?? 'mobile');
    }

    public function register(Request $request)
    {
        [$user] = AuthController::join($request->validate(AuthController::rules()));
        \App\Services\Confirm::send($user);

        return response()->json($this->session($user, 'mobile'), 201);
    }

    /** For people who only buy. */
    public function registerBuyer(Request $request)
    {
        return response()->json($this->session(\App\Http\Controllers\MarketController::make($request->validate(\App\Http\Controllers\MarketController::rules())), 'mobile'), 201);
    }

    private function session(User $user, string $device): array
    {
        return ['token' => $user->createToken($device, ['*'], now()->addDays(180))->plainTextToken, 'user' => $user->only('id', 'name', 'email') + ['staff' => (bool) $user->is_super], 'farms' => \App\Http\Controllers\FarmsController::short($user)];
    }

    /** Who is signed in, also for our own team, who may have no farm. */
    public function me(Request $request)
    {
        $user = $request->user();

        return ['user' => $user->only('id', 'name', 'email') + ['staff' => (bool) $user->is_super], 'farms' => \App\Http\Controllers\FarmsController::short($user)];
    }

    public function logout(Request $request)
    {
        $request->user()->currentAccessToken()->delete();

        return response()->noContent();
    }

    // ---- Read ---------------------------------------------------------------
    /** Everything the phone needs to work offline, in one call. */
    public function bootstrap(Reports $reports, CycleMetrics $metrics)
    {
        $finance = $this->current->allows('finance');
        $hide = ['income', 'cost', 'margin', 'unit_cost', 'cost_head', 'cost_ha', 'cost_day', 'cost_tray'];
        $month = $finance ? $reports->profitAndLoss(now()->startOfMonth()->toDateString(), null) : null;

        $user = request()->user();
        $access = app(Access::class);
        $journey = app(Journey::class);
        $asked = ['doctor', 'advisor', 'community', 'community.post', 'feeding', 'feeding.plan', 'store', 'tools', 'devices', 'm.animals', 'm.animal-events', 'records', 'batches', 'finance.cash', 'help.chat', 'season', 'm.tasks', 'm.reminders', 'health', 'insights', 'insights.ai', 'weather', 'weather.ai', 'soil', 'satellite', 'fires', 'prices', 'rates', 'map', 'farms.add', 'builder', 'builder.request'];
        app(\App\Services\Programme::class)->ready();
        $sky = app(\App\Services\Weather\Advice::class);
        $sky->sync();

        return [
            'farm' => $this->current->farm->only('id', 'name', 'region', 'currency', 'purpose', 'experience') + ['address' => Instance::shown($this->current->farm), 'onboarded' => (bool) $this->current->farm->onboarded_at, 'owner' => $this->current->role === 'owner', 'company' => $this->current->farm->kind === 'platform', 'pinned' => $this->current->farm->latitude !== null, 'street' => $this->current->farm->street],
            'user' => $user->only('id', 'name', 'level'), 'farms' => \App\Http\Controllers\FarmsController::short($user),
            'plan' => ['name' => $access->subscription()?->package->name, 'state' => $access->state(), 'ends' => $access->subscription()?->endsAt()?->toDateString()],
            'features' => array_values(array_filter($asked, fn ($k) => $access->has($k))),
            // Tools this person has reached. The rest wait behind "Show every tool".
            'shown' => collect($journey->menu($user)[0])->flatMap(fn ($s) => $s[1])->pluck(0)->values(),
            'toured' => $journey->tourState($user)['done'],
            'setup' => $journey->setup($user),
            'hint' => $journey->next($user),
            'news' => Models\Bell::shown($user->id)->whereNull('read_at')->count(),
            'answers' => Models\Ticket::where('farm_id', $this->current->id())->where('user_id', $user->id)->where('unread', true)->count(),
            'areas' => collect(['production', 'stock', 'people', 'devices', 'doctor', 'finance', 'settings'])->filter(fn ($a) => $this->current->allows($a))->values(),
            'money' => $finance ? ['cash' => round($reports->balances(null, null)->where('group', 'cash')->sum('balance'), 2), 'income' => $month['total_income'], 'cost' => $month['total_cost'], 'profit' => $month['net']] : null,
            'accounts' => $finance ? Models\Account::where('active', true)->orderBy('code')->get(['id', 'code', 'name', 'type', 'group']) : [],
            'cycles' => Cycle::where('status', 'active')->latest('started_on')->get()->map(function ($c) use ($metrics, $finance, $hide) {
                $def = $c->definition();
                $m = $metrics->for($c);
                $kpis = $m['kpis'];

                return $c->only('id', 'name', 'enterprise', 'quantity', 'hectares') + ['started_on' => $c->started_on->toDateString(), 'icon' => $def['icon'] ?? '', 'kind' => $def['name'] ?? '', 'doctor' => $def['doctor'] ?? 'plant', 'feeding' => FeedPlan::has($c->enterprise), 'fields' => $def['fields'] ?? [], 'expect' => (object) \App\Support\Growth::today($c, $m['alive']), 'waits' => array_map(fn ($d) => $d?->toDateString(), $metrics->waits($c)), 'kpis' => array_values($finance ? $kpis : array_diff_key($kpis, array_flip($hide)))];
            }),
            'weather' => $access->has('weather') ? \App\Http\Controllers\WeatherController::small(app(\App\Services\Weather\Weather::class), $sky) : null,
            'urgent' => app(\App\Services\Live\Live::class)->urgent(),
            'score' => app(\App\Services\Programme::class)->score(),
            'insights' => $access->has('insights') ? array_slice(app(\App\Services\Insights::class)->all($finance), 0, 3) : [],
            'tasks' => Models\Task::with('item')->whereNull('completed_at')->whereDate('due_on', '<=', today()->addDays(14))->orderBy('due_on')->take(100)->get()->map(fn ($t) => $t->only('id', 'title', 'instructions', 'priority', 'cycle_id') + ['due_on' => $t->due_on->toDateString(), 'mode' => $t->item?->mode, 'sky' => (bool) $t->weather_key, 'when' => $t->item && $t->item->mode !== 'check' ? $sky->hint($t->item->kind(), $t->due_on) : null, 'uses' => collect($t->item?->uses)->map(fn ($k) => ['key' => $k, 'name' => config("medicines.{$k}.name")])->values()]),
            'alerts' => Models\Alert::whereNull('resolved_at')->latest()->take(20)->get(['id', 'title', 'body', 'level', 'created_at']),
            'reminders' => $this->current->allows('production') ? Models\Reminder::upcoming(14)->take(200)->values() : [],
            'season' => Season::month(today()->month, Cycle::where('status', 'active')->distinct()->pluck('enterprise')->all()),
            'devices' => Device::where('active', true)->get(['id', 'name', 'profile', 'external_id', 'cycle_id']),
        ];
    }

    /** The first questions, answered on the phone. */
    public function welcome(Request $request, CycleMetrics $metrics)
    {
        abort_unless($this->current->role === 'owner', 403, 'Only the owner can set up the farm.');
        StartController::onboard($request->user(), $request->validate(StartController::welcomeRules()), $metrics);

        return ['ok' => true];
    }

    public function enterprises(Access $access)
    {
        return ['feeding' => array_keys(config('feeding.guides')), 'types' => collect(config('enterprises.types'))->filter(fn ($t, $k) => $access->has("farm.$k"))->map(fn ($t, $k) => ['key' => $k, 'name' => $t['name'], 'icon' => $t['icon'], 'group' => $t['group'], 'unit' => $t['unit'] ?? 'hectares', 'crop' => $t['engine'] === 'crop', 'aged' => $t['engine'] !== 'crop' && \App\Services\Programme::byAge($k), 'breeds' => config("breeds.{$k}", []), 'suits' => \App\Support\Place::suits($this->current->farm, $k)])->values()];
    }

    public function startCycle(Request $request, CycleMetrics $metrics)
    {
        abort_unless($this->current->allows('production'), 403, 'Your role cannot start a batch.');

        return response()->json(AdminController::startCycle($request->validate(AdminController::cycleRules()), $metrics)->only('id', 'name'), 201);
    }

    public function information()
    {
        return ['sources' => \App\Http\Controllers\SiteController::sources(), 'email' => Models\PlatformSetting::get('email')];
    }

    public function animal(string $code)
    {
        $animal = Models\Animal::with(['cycle', 'events' => fn ($q) => $q->latest('date')->take(20), 'treatments' => fn ($q) => $q->latest('date')->take(10)])
            ->where(fn ($q) => $q->where('rfid', $code)->orWhere('tag', $code))->firstOrFail();

        return $animal->only('id', 'tag', 'rfid', 'name', 'species', 'breed', 'sex', 'status') + ['born_on' => $animal->born_on?->toDateString(), 'group' => $animal->cycle?->name,
            'events' => $animal->events->map(fn ($e) => $e->only('type', 'value', 'detail') + ['date' => $e->date->toDateString()]),
            'treatments' => $animal->treatments->map(fn ($t) => $t->only('product', 'reason') + ['date' => $t->date->toDateString(), 'clear_on' => $t->date->copy()->addDays(max($t->withdrawal_days, $t->milk_egg_withdrawal_days))->toDateString()])];
    }

    public function tools()
    {
        return collect(Tools::all())->map(fn ($t, $k) => ['key' => $k] + collect($t)->except('run')->all())->values();
    }

    public function runTool(Request $request, string $key)
    {
        return ['result' => Tools::run($key, $request->all()) ?? abort(404)];
    }

    // ---- Offline sync ---------------------------------------------------------
    /**
     * Accepts a queue of actions saved while offline. Each has a client uuid, so a
     * retry never records anything twice. Every action reports its own result.
     */
    public function sync(Request $request, Ledger $ledger, Telemetry $telemetry)
    {
        $data = $request->validate(['actions' => 'required|array|max:200', 'actions.*.uuid' => 'required|uuid', 'actions.*.type' => 'required|string', 'actions.*.data' => 'required|array']);

        return ['results' => array_map(function ($a) use ($ledger, $telemetry) {
            try {
                // The action and its receipt commit together, so a retry cannot double-post.
                DB::transaction(function () use ($a, $ledger, $telemetry) {
                    $claimed = DB::table('sync_receipts')->insertOrIgnore(['farm_id' => $this->current->id(), 'uuid' => $a['uuid'], 'created_at' => now()]);
                    if ($claimed) {
                        $this->apply($a['type'], $a['uuid'], $a['data'], $ledger, $telemetry);
                    }
                });

                return ['uuid' => $a['uuid'], 'ok' => true];
            } catch (ValidationException $e) {
                return ['uuid' => $a['uuid'], 'ok' => false, 'error' => collect($e->errors())->flatten()->first()];
            }
        }, $data['actions'])];
    }

    private function apply(string $type, string $uuid, array $input, Ledger $ledger, Telemetry $telemetry): void
    {
        $check = fn (array $rules) => validator($input, $rules)->validate();
        $area = ['record' => 'production', 'task' => 'production', 'reminder' => 'production', 'animal_event' => 'production', 'money' => 'finance', 'reading' => 'production'][$type] ?? null;
        if (! $area || ! $this->current->allows($area)) {
            throw ValidationException::withMessages(['type' => 'Your role cannot do this.']);
        }
        $access = app(\App\Support\Access::class);
        $feature = \App\Support\Catalog::SYNC[$type];
        if ($access->state() === 'ended' || ! $access->has($feature)) {
            throw ValidationException::withMessages(['type' => $access->state() === 'ended' ? 'Not saved: your subscription has ended.' : \App\Support\Catalog::label($feature).' is not in your package.']);
        }
        switch ($type) {
            case 'record':
                $d = $check(['cycle_id' => ['required', CurrentFarm::owns(Cycle::class)]] + AdminController::recordRules());
                AdminController::saveRecord(Cycle::findOrFail($d['cycle_id']), collect($d)->except('cycle_id')->all(), $uuid);
                break;
            case 'task':
                $d = $check(['task_id' => ['required', CurrentFarm::owns(Models\Task::class)]] + \App\Http\Controllers\HealthController::doneRules());
                app(\App\Services\Programme::class)->complete(Models\Task::with('item')->findOrFail($d['task_id']), $d);
                break;
            case 'reminder':
                $d = $check(['reminder_id' => ['required', CurrentFarm::owns(Models\Reminder::class)], 'date' => 'required|date_format:Y-m-d']);
                Models\Reminder::findOrFail($d['reminder_id'])->tick($d['date']);
                break;
            case 'animal_event':
                $d = $check(['animal_id' => ['required', CurrentFarm::owns(Models\Animal::class)], 'date' => 'required|date|before_or_equal:today', 'type' => 'required|in:weight,milk,mating,pregnancy_check,birth,dip,vaccination,body_condition,movement', 'value' => 'nullable|numeric|min:0', 'detail' => 'nullable|string|max:255']);
                Models\AnimalEvent::create($d + ['client_uuid' => $uuid]);
                break;
            case 'money':
                $d = $check(['direction' => 'required|in:in,out', 'date' => 'required|date|before_or_equal:today', 'account_id' => ['required', CurrentFarm::owns(Models\Account::class)], 'cash_id' => ['required', Rule::exists('accounts', 'id')->where('farm_id', $this->current->id())->where('group', 'cash')], 'amount' => 'required|numeric|min:0.01', 'memo' => 'required|string|max:255', 'cycle_id' => ['nullable', CurrentFarm::owns(Cycle::class)]]);
                $access->need('cash_entries');
                $ledger->cash($d['direction'], $d['date'], (int) $d['account_id'], (int) $d['cash_id'], (float) $d['amount'], $d['memo'], isset($d['cycle_id']) ? (int) $d['cycle_id'] : null);
                break;
            case 'reading':
                $d = $check(['device_id' => ['required', CurrentFarm::owns(Device::class)], 'values' => 'required|array', 'values.*' => 'numeric', 'at' => 'required|date', 'animal_id' => ['nullable', CurrentFarm::owns(Models\Animal::class)]]);
                $telemetry->store(Device::findOrFail($d['device_id']), $d['values'], $d['at'], $uuid, $d['animal_id'] ?? null);
                break;
        }
    }

    public function addDevice(Request $request)
    {
        abort_unless($this->current->allows('devices'), 403, 'Your role cannot add devices.');

        return response()->json(Device::create($request->validate(AdminController::deviceRules()))->only('id', 'name', 'profile', 'external_id', 'cycle_id'), 201);
    }

    // ---- Doctor and adviser -----------------------------------------------------
    public function scan(Request $request)
    {
        abort_unless($this->current->allows('doctor'), 403);
        $uuid = $request->validate(['uuid' => 'required|uuid'])['uuid'];
        $scan = Diagnosis::where('client_uuid', $uuid)->first() ?? AdminController::startScan($request, $request->validate(AdminController::scanRules()), $uuid);

        return response()->json($this->scanData($scan), 202);
    }

    public function scans()
    {
        abort_unless($this->current->allows('doctor'), 403);

        return Diagnosis::latest()->take(30)->get()->map(fn ($d) => $this->scanData($d));
    }

    public function scanResult(int $id)
    {
        abort_unless($this->current->allows('doctor'), 403);

        return $this->scanData(Diagnosis::findOrFail($id));
    }

    private function scanData(Diagnosis $d): array
    {
        return $d->only('id', 'subject', 'species', 'status', 'error', 'result', 'review_status', 'confirmed_diagnosis') + ['created_at' => $d->created_at->toIso8601String(), 'treat' => $this->canTreat($d)];
    }

    /** What the "Start this treatment" form needs, or null when a scan is not linked to a batch or animal. */
    private function canTreat(Diagnosis $d): ?array
    {
        $e = $d->status === 'done' && ($d->cycle_id || $d->animal_id) && ! ($d->result['notifiable'] ?? false) ? \App\Services\Doctor::enterprise($d) : null;
        if (! $e || ! $this->current->allows('production') || ! app(Access::class)->has('health') || ! app(Access::class)->has('doctor.treat')) {
            return null;
        }

        return ['crop' => config("enterprises.types.{$e}.engine") === 'crop', 'heads' => $d->animal_id ? 1 : $d->cycle?->alive(), 'kg' => $d->cycle ? \App\Support\Growth::weight($d->cycle) : null];
    }

    public function ask(Request $request, Advisor $advisor)
    {
        abort_unless($this->current->allows('finance'), 403, 'Your role cannot use the adviser.');
        $q = $request->validate(['question' => 'required|string|max:2000'])['question'];
        app(\App\Support\Access::class)->need('questions');
        set_time_limit(300);
        try {
            $answer = $advisor->answer($q);
        } catch (RuntimeException $e) {
            return response()->json(['message' => $e->getMessage(), 'ticket' => true], 503);
        }
        Models\AdvisorMessage::create(['question' => $q, 'answer' => $answer, 'user_id' => auth()->id()]);

        return ['answer' => $answer];
    }

    // ---- Device webhooks ----------------------------------------------------------
    /** Authenticated by the device's own key, never by a user token. */
    public function ingest(Request $request, int $id, Telemetry $telemetry)
    {
        $device = Device::withoutGlobalScope('farm')->whereKey($id)->where('active', true)->first();
        $key = (string) $request->header('X-Device-Key');
        abort_unless($device?->key_hash && $key !== '' && hash_equals($device->key_hash, hash('sha256', $key)), 401, 'Unknown device or key.');
        $this->current->set(Farm::findOrFail($device->farm_id), 'none');
        $access = app(\App\Support\Access::class);
        abort_if(in_array($access->state(), ['ended', 'suspended'], true) || ! $access->has('devices'), 402, 'This farm\'s subscription does not include devices.');

        if ($device->profile === 'generic_json') {
            $d = $request->validate(['values' => 'required|array|max:40', 'at' => 'nullable|date', 'id' => 'nullable|string|max:80']);

            return ['stored' => count($telemetry->store($device, $d['values'], $d['at'] ?? null, $d['id'] ?? null))];
        }

        $up = $telemetry->parseNetworkServer($request->all());
        if ($device->profile === 'network_server') {
            $device->update(['last_seen_at' => now()]);
            $device = Device::where('external_id', $up['dev_eui'])->where('active', true)->first() ?? abort(404, 'This device is not registered on the farm.');
        }
        try {
            $values = $up['bytes'] !== '' && $device->profile !== 'generic_json' ? $telemetry->decode($device->profile, $up['bytes']) : $up['values'];
        } catch (InvalidArgumentException $e) {
            abort(422, $e->getMessage());
        }

        return ['stored' => count($telemetry->store($device, $values, $up['at'], $up['key']))];
    }
}
