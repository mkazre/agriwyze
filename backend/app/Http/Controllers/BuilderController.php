<?php

namespace App\Http\Controllers;

use App\Mail\Notice;
use App\Models\Design;
use App\Models\Farm;
use App\Models\PlatformSetting;
use App\Models\Plot;
use App\Services\Build\Builder;
use App\Support\Access;
use App\Support\CurrentFarm;
use App\Support\Instance;
use App\Support\Place;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\Rule;

/** Farm builder: design it, price it, and ask us to build it. */
class BuilderController extends Controller
{
    public function __construct(private Builder $builder, private CurrentFarm $at) {}

    private function type(string $type): string
    {
        abort_unless(config("enterprises.types.{$type}"), 404);

        return $type;
    }

    private function input(Request $r, string $type): array
    {
        return $r->validate(Builder::rules($type));
    }

    // ---- Website ---------------------------------------------------------------
    public function publicIndex()
    {
        return view('site.builder', ['groups' => collect(config('enterprises.types'))->groupBy('group', true), 'plan' => null, 'type' => null]);
    }

    public function publicShow(Request $request, string $type)
    {
        return view('site.builder', ['groups' => collect(config('enterprises.types'))->groupBy('group', true), 'type' => $this->type($type), 'plan' => $this->builder->make($type, $this->input($request, $type))]);
    }

    // ---- Farm ---------------------------------------------------------------------
    public function index(Request $request)
    {
        $mine = array_values(array_unique([...\App\Models\Cycle::where('status', 'active')->pluck('enterprise')->all(), ...($this->at->farm->enterprises ?? [])]));
        $designs = Design::latest()->take(50)->get();
        if ($request->is('api/*')) {
            return ['mine' => $mine, 'types' => collect(config('enterprises.types'))->map(fn ($t, $k) => ['key' => $k, 'name' => $t['name'], 'icon' => $t['icon'], 'group' => $t['group']])->values(), 'designs' => $designs->map(fn ($d) => $this->brief($d))];
        }
        Design::where('unread', true)->toBase()->update(['unread' => false]);

        return view('admin.builder', ['groups' => collect(config('enterprises.types'))->groupBy('group', true), 'mine' => $mine, 'designs' => $designs, 'farm' => $this->at->farm]);
    }

    private function brief(Design $d): array
    {
        return $d->only('id', 'enterprise', 'name', 'status', 'estimate', 'quote', 'quote_note', 'input') + ['label' => Design::STATUS[$d->status], 'date' => $d->created_at->format('j M Y')];
    }

    public function show(Request $request, string $type)
    {
        $plan = $this->builder->make($this->type($type), $this->input($request, $type));
        if ($request->is('api/*')) {
            return $plan + ['questions' => Builder::questions($type)];
        }
        if ($request->boolean('csv')) {
            return $this->csv($plan);
        }

        return view('admin.build', ['plan' => $plan, 'design' => null, 'suits' => Place::suits($this->at->farm, $type), 'farm' => $this->at->farm]);
    }

    private function csv(array $plan)
    {
        return response()->streamDownload(function () use ($plan) {
            $f = fopen('php://output', 'w');
            fputcsv($f, ['Part', 'Item', 'Quantity', 'Unit', 'Price', 'Cost', 'Note'], escape: '');
            foreach ($plan['bom'] as $b) {
                fputcsv($f, [$b['group'], $b['item'], $b['qty'], $b['unit'], $b['price'], $b['cost'], $b['note']], escape: '');
            }
            fputcsv($f, ['', 'Spare for surprises (10%)', '', '', '', $plan['spare'], ''], escape: '');
            fputcsv($f, ['', 'Total', '', '', '', $plan['grand'], ''], escape: '');
        }, "materials-{$plan['type']}.csv", ['Content-Type' => 'text/csv']);
    }

    public function save(Request $request, string $type)
    {
        $input = $this->input($request, $this->type($type));
        $d = $request->validate(['do' => 'required|in:save,request,place', 'name' => 'nullable|string|max:120', 'phone' => 'required_if:do,request|nullable|string|max:40', 'place' => 'required_if:do,request|nullable|string|max:190', 'message' => 'nullable|string|max:3000']);
        $plan = $this->builder->make($type, $input);
        if ($d['do'] === 'place') {
            abort_unless($this->at->allows('production'), 403);
            $animals = isset($plan['input']['heads']);
            Plot::create(['name' => ($d['name'] ?? null) ?: $plan['name'].($animals ? ' house' : ' field'), 'kind' => match ($plan['kind']) { 'fish' => 'pond', 'orchard' => 'orchard', 'field', 'bees' => 'field', 'beef', 'dairy', 'small' => 'kraal', default => 'house' }, 'capacity' => $animals ? $plan['input']['heads'] : null, 'hectares' => $plan['input']['hectares'] ?? null, 'notes' => 'From the farm builder: '.$plan['facts'][0]['label'].' '.$plan['facts'][0]['value'].'.']);

            return $request->is('api/*') ? ['ok' => true] : back()->with('ok', 'Added to your fields and houses. Choose it when you start a batch.');
        }
        if ($d['do'] === 'request') {
            app(Access::class)->feature('builder.request');
        }
        $design = Design::create(['user_id' => $request->user()->id, 'enterprise' => $type, 'name' => ($d['name'] ?? null) ?: $plan['name'].', '.$plan['facts'][0]['value'], 'input' => $input, 'estimate' => $plan['grand']]);
        if ($d['do'] === 'request') {
            $this->send($design, $d, $request);
        }
        $said = $d['do'] === 'request' ? 'Sent. We look at your plan, may call you, and send a price here.' : 'Saved. You find it under Farm builder.';

        return $request->is('api/*') ? response()->json($this->brief($design->fresh()) + ['message' => $said], 201) : redirect("/admin/designs/{$design->id}")->with('ok', $said);
    }

    private function send(Design $design, array $d, Request $r): void
    {
        $design->update(['status' => 'requested', 'requested_at' => now(), 'phone' => $d['phone'], 'place' => $d['place'], 'message' => $d['message'] ?? null]);
        if ($to = PlatformSetting::get('email')) {
            Mail::to($to)->queue(new Notice("Build request #{$design->id}", [$design->name, 'From '.$r->user()->name.', '.$this->at->farm->name.'. Estimate: $'.number_format($design->estimate).'.'], Instance::central("/platform/builds/{$design->id}"), 'Open the request'));
        }
    }

    public function design(int $id)
    {
        $d = Design::findOrFail($id);
        Design::whereKey($id)->toBase()->update(['unread' => false]);

        return view('admin.build', ['plan' => $this->builder->make($d->enterprise, $d->input), 'design' => $d, 'suits' => Place::suits($this->at->farm, $d->enterprise), 'farm' => $this->at->farm]);
    }

    public function act(Request $request, int $id)
    {
        $design = Design::findOrFail($id);
        $do = $request->validate(['do' => 'required|in:request,accept,decline,delete'])['do'];
        if ($do === 'request') {
            app(Access::class)->feature('builder.request');
            abort_unless($design->status === 'saved', 422, 'This plan was already sent.');
            $this->send($design, $request->validate(['phone' => 'required|string|max:40', 'place' => 'required|string|max:190', 'message' => 'nullable|string|max:3000']), $request);

            return back()->with('ok', 'Sent. We look at your plan, may call you, and send a price here.');
        }
        if ($do === 'delete') {
            abort_unless(in_array($design->status, ['saved', 'declined'], true), 422, 'This one is with our builders. Close it first.');
            $design->delete();

            return redirect('/admin/builder')->with('ok', 'Deleted.');
        }
        if ($do === 'accept') {
            // Agreeing to spend money is for the people who look after it.
            abort_unless($this->at->allows('finance'), 403, 'Ask the owner to accept the price.');
            abort_unless($design->status === 'quoted', 422);
            $design->update(['status' => 'accepted']);
            if ($to = PlatformSetting::get('email')) {
                Mail::to($to)->queue(new Notice("Quote accepted: build #{$design->id}", [$design->name, $this->at->farm->name], Instance::central("/platform/builds/{$design->id}"), 'Open the request'));
            }

            return back()->with('ok', 'Thank you. We call you to agree on a start date.');
        }
        abort_unless(in_array($design->status, ['requested', 'quoted'], true), 422);
        $design->update(['status' => 'declined']);

        return back()->with('ok', 'Closed.');
    }

    // ---- Our team -------------------------------------------------------------------
    private function any()
    {
        return Design::withoutGlobalScope('farm')->with('user')->whereNotNull('requested_at');
    }

    public function requests(Request $request)
    {
        $status = array_key_exists((string) $request->query('status'), Design::STATUS) ? $request->query('status') : 'requested';

        return view('platform.builds', ['status' => $status, 'counts' => $this->any()->selectRaw('status, COUNT(*) AS n')->groupBy('status')->pluck('n', 'status'), 'list' => $this->any()->where('status', $status)->orderBy('requested_at')->paginate(40)->withQueryString(), 'farms' => Farm::pluck('name', 'id')]);
    }

    public function request(int $id)
    {
        $d = $this->any()->findOrFail($id);

        return view('platform.build', ['d' => $d, 'farm' => Farm::findOrFail($d->farm_id), 'plan' => $this->builder->make($d->enterprise, $d->input)]);
    }

    public function answer(Request $request, int $id)
    {
        $d = $this->any()->findOrFail($id);
        $x = $request->validate(['status' => ['required', Rule::in(['requested', 'quoted', 'accepted', 'building', 'built', 'declined'])], 'quote' => 'required_if:status,quoted|nullable|numeric|between:0,100000000', 'quote_note' => 'nullable|string|max:3000']);
        $d->update($x + ['unread' => true]);
        $say = ['quoted' => 'Your price is ready: $'.number_format((float) $d->quote, 2), 'building' => 'Work on your project has started', 'built' => 'Your project is finished', 'declined' => 'We cannot take on this project'][$x['status']] ?? null;
        if ($say && $d->user) {
            Mail::to($d->user->email)->queue(new Notice($say, array_filter([$d->name, $d->quote_note]), Instance::url(Farm::findOrFail($d->farm_id), "/admin/designs/{$d->id}"), 'Open your plan'));
        }

        return back()->with('ok', $say ? 'Saved, and the customer has been told.' : 'Saved.');
    }
}
