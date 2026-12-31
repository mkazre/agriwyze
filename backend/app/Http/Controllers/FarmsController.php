<?php

namespace App\Http\Controllers;

use App\Models\Farm;
use App\Models\Package;
use App\Models\Task;
use App\Models\User;
use App\Services\FarmSetup;
use App\Support\Instance;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** All the farms one person can open. Each is a world of its own: only this page shows them side by side. */
class FarmsController extends Controller
{
    /** Farms one person may own that are not paid for yet, so free trials cannot be opened without end. */
    public const UNPAID = 3;

    public static function short(User $u): array
    {
        return $u->farms()->orderBy('farms.id')->get()->map(fn ($f) => ['id' => $f->id, 'name' => $f->name, 'role' => $f->pivot->role, 'address' => Instance::shown($f)])->values()->all();
    }

    public function index(Request $request)
    {
        if ($request->is('api/*')) {
            return ['farms' => self::short($request->user()), 'packages' => Package::where('public', true)->orderBy('sort')->get()->map(fn ($p) => $p->only('slug', 'name', 'price_month', 'trial_days', 'highlight'))];
        }
        $farms = $request->user()->farms()->with('subscription.package')->orderBy('farms.id')->get();
        $due = Task::withoutGlobalScope('farm')->whereIn('farm_id', $farms->modelKeys())->whereNull('completed_at')->whereDate('due_on', '<=', today())->selectRaw('farm_id, COUNT(*) AS n')->groupBy('farm_id')->pluck('n', 'farm_id');

        return view('admin.farms', ['farms' => $farms, 'due' => $due, 'packages' => Package::where('public', true)->orderBy('sort')->get()]);
    }

    public function store(Request $request, FarmSetup $setup)
    {
        $d = $request->validate(['name' => 'required|string|max:120', 'package' => ['nullable', Rule::exists('packages', 'slug')->where('public', true)]]);
        $u = $request->user();
        $farm = DB::transaction(function () use ($d, $u, $setup) {
            User::whereKey($u->id)->lockForUpdate()->first(); // two taps cannot pass the check together
            $mine = $u->farms()->wherePivot('role', 'owner')->where(fn ($q) => $q->whereNull('kind')->orWhere('kind', '!=', 'platform'))->with('subscription.package')->get();
            if ($mine->contains(fn ($f) => strcasecmp($f->name, trim($d['name'])) === 0)) {
                throw ValidationException::withMessages(['name' => 'You already have a farm with that name. Give this one its own name.']);
            }
            if ($mine->filter(fn ($f) => in_array($f->subscription?->state(), ['trial', 'ended', null], true))->count() >= self::UNPAID) {
                throw ValidationException::withMessages(['name' => 'You have '.self::UNPAID.' farms that are not paid for yet. Pay for one of them first, then add another.']);
            }

            return $setup->create($u, ['name' => trim($d['name'])] + (($zone = $u->farms()->value('timezone')) ? ['timezone' => $zone] : []), isset($d['package']) ? Package::where('slug', $d['package'])->first() : null);
        });

        return $request->is('api/*') ? response()->json(['id' => $farm->id, 'farms' => self::short($u)], 201) : AuthController::change($request, $u, $farm);
    }

    public function open(Request $request, int $id)
    {
        return AuthController::change($request, $request->user(), $request->user()->farms()->findOrFail($id));
    }
}
