<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\AdminController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\Controller;
use App\Models;
use App\Models\Cycle;
use App\Models\Device;
use App\Models\Diagnosis;
use App\Models\Farm;
use App\Models\User;
use App\Services\Advisor;
use App\Services\CycleMetrics;
use App\Services\FarmSetup;
use App\Services\FeedPlan;
use App\Services\Ledger;
use App\Services\Reports;
use App\Services\Season;
use App\Services\Telemetry;
use App\Support\CurrentFarm;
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
        $user = User::where('email', $data['email'])->first();
        if (! $user || ! Hash::check($data['password'], $user->password)) {
            throw ValidationException::withMessages(['email' => 'That email and password do not match.']);
        }

        return $this->session($user, $data['device'] ?? 'mobile');
    }

    public function register(Request $request, FarmSetup $setup)
    {
        $data = $request->validate(AuthController::rules());
        $user = User::create(['name' => $data['name'], 'email' => $data['email'], 'password' => $data['password']]);
        $setup->create($user, ['name' => $data['farm'], 'region' => $data['region'] ?? null, 'purpose' => $data['purpose'] ?? 'both', 'experience' => $data['experience'] ?? 'new']);

        return response()->json($this->session($user, 'mobile'), 201);
    }

    private function session(User $user, string $device): array
    {
        return ['token' => $user->createToken($device, ['*'], now()->addDays(180))->plainTextToken, 'user' => $user->only('id', 'name', 'email'), 'farms' => $user->farms->map(fn ($f) => ['id' => $f->id, 'name' => $f->name, 'role' => $f->pivot->role])];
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

        return [
            'farm' => $this->current->farm->only('id', 'name', 'region', 'currency'),
            'areas' => collect(['production', 'stock', 'people', 'devices', 'doctor', 'finance', 'settings'])->filter(fn ($a) => $this->current->allows($a))->values(),
            'money' => $finance ? ['cash' => round($reports->balances(null, null)->where('group', 'cash')->sum('balance'), 2), 'income' => $month['total_income'], 'cost' => $month['total_cost'], 'profit' => $month['net']] : null,
            'accounts' => $finance ? Models\Account::where('active', true)->orderBy('code')->get(['id', 'code', 'name', 'type', 'group']) : [],
            'cycles' => Cycle::where('status', 'active')->latest('started_on')->get()->map(function ($c) use ($metrics, $finance, $hide) {
                $def = $c->definition();
                $kpis = $metrics->for($c)['kpis'];

                return $c->only('id', 'name', 'enterprise', 'quantity', 'hectares') + ['started_on' => $c->started_on->toDateString(), 'icon' => $def['icon'] ?? '', 'kind' => $def['name'] ?? '', 'doctor' => $def['doctor'] ?? 'plant', 'feeding' => FeedPlan::has($c->enterprise), 'fields' => $def['fields'] ?? [], 'kpis' => array_values($finance ? $kpis : array_diff_key($kpis, array_flip($hide)))];
            }),
            'tasks' => Models\Task::whereNull('completed_at')->whereDate('due_on', '<=', today()->addDays(14))->orderBy('due_on')->take(100)->get()->map(fn ($t) => $t->only('id', 'title', 'instructions', 'priority', 'cycle_id') + ['due_on' => $t->due_on->toDateString()]),
            'alerts' => Models\Alert::whereNull('resolved_at')->latest()->take(20)->get(['id', 'title', 'body', 'level', 'created_at']),
            'reminders' => $this->current->allows('production') ? Models\Reminder::upcoming(14)->take(200)->values() : [],
            'season' => Season::month(today()->month, Cycle::where('status', 'active')->distinct()->pluck('enterprise')->all()),
            'devices' => Device::where('active', true)->get(['id', 'name', 'profile', 'external_id', 'cycle_id']),
        ];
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
        switch ($type) {
            case 'record':
                $d = $check(['cycle_id' => ['required', CurrentFarm::owns(Cycle::class)]] + AdminController::recordRules());
                AdminController::saveRecord(Cycle::findOrFail($d['cycle_id']), collect($d)->except('cycle_id')->all(), $uuid);
                break;
            case 'task':
                $d = $check(['task_id' => ['required', CurrentFarm::owns(Models\Task::class)]]);
                Models\Task::whereKey($d['task_id'])->whereNull('completed_at')->update(['completed_at' => now(), 'completed_by' => auth()->id()]);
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
        return $d->only('id', 'subject', 'species', 'status', 'error', 'result', 'review_status', 'confirmed_diagnosis') + ['created_at' => $d->created_at->toIso8601String()];
    }

    public function ask(Request $request, Advisor $advisor)
    {
        abort_unless($this->current->allows('finance'), 403, 'Your role cannot use the adviser.');
        $q = $request->validate(['question' => 'required|string|max:2000'])['question'];
        set_time_limit(300);
        try {
            $answer = $advisor->answer($q);
        } catch (RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 503);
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
