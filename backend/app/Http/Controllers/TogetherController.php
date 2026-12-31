<?php

namespace App\Http\Controllers;

use App\Models\Circle;
use App\Models\CircleEntry;
use App\Models\CircleMeeting;
use App\Models\CirclePerson;
use App\Models\Expert;
use App\Models\FarmReport;
use App\Models\LessonPass;
use App\Models\NearbyWarning;
use App\Models\Pool;
use App\Services\CircleBook;
use App\Services\FarmFile;
use App\Services\Notify;
use App\Support\Access;
use App\Support\CurrentFarm;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Disease near you, reports for banks and insurers, savings groups and co-ops, and lessons. */
class TogetherController extends Controller
{
    public function __construct(private CurrentFarm $at) {}

    // ---- Near you ------------------------------------------------------------------------

    public function nearby()
    {
        return view('together.nearby', ['farm' => $this->at->farm, 'list' => NearbyWarning::whereDate('last_on', '>=', today()->subDays(21))->orderByDesc('mine')->orderBy('km')->get(), 'owner' => $this->at->allows('settings')]);
    }

    /** Whether this farm's scans count. The page under Settings shows the same switch. */
    public function signs(Request $request)
    {
        abort_unless($this->at->allows('settings'), 403);
        $this->at->farm->update(['share_signs' => $request->boolean('share_signs')]);

        return back()->with('ok', $request->boolean('share_signs') ? 'Thank you. Your scans help to warn others, without your name.' : 'Your farm is left out from now on.');
    }

    // ---- Reports -----------------------------------------------------------------------------

    private function owner(): void
    {
        abort_unless($this->at->allows('settings'), 403, 'Only the owner can make these.');
    }

    public function reports()
    {
        $this->owner();

        return view('together.reports', ['list' => FarmReport::latest('id')->limit(30)->get(), 'loans' => FarmFile::LOANS]);
    }

    public function makeReport(Request $request, FarmFile $file)
    {
        $this->owner();
        $d = $request->validate(['kind' => 'required|in:loan,insurance', 'about' => 'nullable|string|max:1000', 'for' => ['required_if:kind,loan', 'nullable', Rule::in(array_keys(FarmFile::LOANS))], 'amount' => 'required_if:kind,loan|nullable|numeric|gt:0|max:100000000', 'months' => 'required_if:kind,loan|nullable|integer|between:1,240', 'rate' => 'required_if:kind,loan|nullable|numeric|between:0,300']);
        app(Access::class)->need('farm_reports');

        return redirect('/admin/farm-report/'.$file->make($d['kind'], $d)->id)->with('ok', 'Ready. Read it before you share it.');
    }

    public function report(int $id)
    {
        $this->owner();
        $r = FarmReport::findOrFail($id);

        return view('together.report', ['r' => $r, 'd' => $r->data]);
    }

    public function stopReport(int $id)
    {
        $this->owner();
        FarmReport::findOrFail($id)->update(['stopped_at' => now()]);

        return back()->with('ok', 'Stopped. The link no longer opens.');
    }

    /** What a bank sees with the link. */
    public function openReport(string $code)
    {
        $r = FarmReport::withoutGlobalScope('farm')->where('code', strtoupper($code))->whereNull('stopped_at')->whereDate('until', '>=', today())->first();
        if (! $r) {
            return response()->view('site.farm-report', ['r' => null], 404);
        }
        $r->increment('views');

        return response()->view('site.farm-report', ['r' => $r, 'd' => $r->data, 'whole' => hash_equals($r->mark, FarmReport::markOf($r->data))])->header('X-Robots-Tag', 'noindex')->header('Cache-Control', 'private, no-store');
    }

    // ---- Groups ---------------------------------------------------------------------------------

    private function person(int $circle): CirclePerson
    {
        return CirclePerson::with('circle')->where('circle_id', $circle)->where('user_id', auth()->id())->where('state', '!=', 'left')->firstOrFail();
    }

    private function officer(int $circle): Circle
    {
        $p = $this->person($circle);
        abort_unless($p->officer(), 403, 'Only the officers of the group can do this.');

        return $p->circle;
    }

    public function circles()
    {
        return view('together.circles', ['list' => CirclePerson::with('circle')->where('user_id', auth()->id())->where('state', '!=', 'left')->get()]);
    }

    public function newCircle(Request $request)
    {
        $d = $request->validate(['kind' => 'required|in:savings,coop', 'name' => 'required|string|max:120', 'place' => 'nullable|string|max:160', 'rules' => 'nullable|string|max:4000', 'share' => 'nullable|numeric|min:0', 'every' => 'required|in:week,month', 'rate' => 'required|numeric|between:0,50']);
        abort_if(Circle::where('user_id', auth()->id())->whereNull('closed_at')->count() >= 10, 422, 'You started ten groups already.');
        $c = DB::transaction(function () use ($d, $request) {
            do {
                $code = strtoupper(Str::random(8));
            } while (Circle::where('code', $code)->exists());
            $c = Circle::create($d + ['user_id' => auth()->id(), 'code' => $code]);
            CirclePerson::create(['circle_id' => $c->id, 'user_id' => auth()->id(), 'name' => $request->user()->name, 'phone' => $request->user()->phone, 'role' => 'chair', 'state' => 'in']);

            return $c;
        });

        return redirect("/admin/groups/{$c->id}")->with('ok', 'Your group is ready. Add the members, or give them the code.');
    }

    public function joinCircle(Request $request)
    {
        $d = $request->validate(['code' => 'required|string|max:12']);
        $c = Circle::where('code', strtoupper(trim($d['code'])))->whereNull('closed_at')->first() ?? throw ValidationException::withMessages(['code' => 'No group has this code.']);
        $p = CirclePerson::firstOrNew(['circle_id' => $c->id, 'user_id' => auth()->id()]);
        if ($p->exists && $p->state === 'in') {
            return redirect("/admin/groups/{$c->id}");
        }
        $p->fill(['name' => $request->user()->name, 'phone' => $request->user()->phone, 'state' => 'asked', 'role' => 'member'])->save();
        Notify::send($c->people()->where('state', 'in')->where('role', '!=', 'member')->whereNotNull('user_id')->pluck('user_id'), 'people', "{$request->user()->name} wants to join {$c->name}", null, "/admin/groups/{$c->id}");

        return redirect('/admin/groups')->with('ok', "Asked. An officer of {$c->name} lets you in.");
    }

    public function circle(int $id, CircleBook $book)
    {
        $me = $this->person($id);
        abort_unless($me->state === 'in', 403, 'An officer of the group still has to let you in.');
        $c = $me->circle->load('people');

        return view('together.circle', ['c' => $c, 'me' => $me, 'boss' => $me->officer(), 's' => $book->sums($c), 'entries' => $c->entries()->with(['person', 'user'])->latest('on_day')->latest('id')->paginate(40), 'meetings' => $c->meetings()->latest('at')->limit(10)->get(), 'kinds' => array_filter(CircleEntry::KINDS, fn ($k) => in_array($c->kind, $k[3], true))]);
    }

    public function entry(Request $request, int $id, CircleBook $book)
    {
        $c = $this->officer($id);
        $d = $request->validate(['kind' => ['required', Rule::in(array_keys(array_filter(CircleEntry::KINDS, fn ($k) => in_array($c->kind, $k[3], true))))], 'person_id' => 'nullable|integer', 'amount' => 'required|numeric|min:0.01|max:100000000', 'on_day' => 'required|date|before_or_equal:today', 'months' => 'nullable|integer|between:1,60', 'quantity' => 'nullable|numeric|gt:0', 'unit' => 'nullable|string|max:20', 'note' => 'nullable|string|max:300']);
        $book->add($c, $request->user(), $d);

        return back()->with('ok', 'Written in the book.');
    }

    public function voidEntry(Request $request, int $id, int $entry, CircleBook $book)
    {
        $c = $this->officer($id);
        $book->void($c, $c->entries()->with('person')->findOrFail($entry), $request->user(), $request->validate(['why' => 'required|string|max:120'])['why']);

        return back()->with('ok', 'Taken back. It stays in the book with a line through it.');
    }

    public function member(Request $request, int $id, ?int $person = null)
    {
        $c = $this->officer($id);
        if (! $person) {
            CirclePerson::create($request->validate(['name' => 'required|string|max:120', 'phone' => 'nullable|string|max:40']) + ['circle_id' => $c->id, 'state' => 'in', 'role' => 'member']);

            return back()->with('ok', 'Added.');
        }
        $p = $c->people()->findOrFail($person);
        $do = $request->validate(['do' => 'required|in:role,in,no,left', 'role' => ['required_if:do,role', 'nullable', Rule::in(array_keys(CirclePerson::ROLES))], 'as' => 'nullable|integer'])['do'];
        DB::transaction(function () use ($c, $p, $do, $request) {
            if ($do === 'in') {
                abort_unless($p->state === 'asked', 404);
                // The officers may have written this member by name before.
                $same = $request->integer('as') ? $c->people()->where('state', 'in')->whereNull('user_id')->find($request->integer('as')) : null;
                if ($same) {
                    [$u, $phone] = [$p->user_id, $p->phone];
                    $p->delete();
                    $same->update(['user_id' => $u, 'phone' => $same->phone ?: $phone]);
                } else {
                    $p->update(['state' => 'in']);
                }
                Notify::send([$p->user_id], 'people', "Welcome to {$c->name}", 'You can see the book of the group now.', "/admin/groups/{$c->id}");
            } elseif ($do === 'no') {
                abort_unless($p->state === 'asked', 404);
                $p->delete();
            } else {
                $p->update($do === 'left' ? ['state' => 'left', 'role' => 'member'] : ['role' => $request->input('role')]);
                if (! $c->people()->where('state', 'in')->where('role', '!=', 'member')->whereNotNull('user_id')->exists()) {
                    throw ValidationException::withMessages(['role' => 'The group needs at least one officer who can sign in.']);
                }
            }
        });

        return back()->with('ok', 'Saved.');
    }

    public function meeting(Request $request, int $id, ?int $meeting = null)
    {
        $c = $this->officer($id);
        if ($meeting) {
            $m = $c->meetings()->findOrFail($meeting);
            $d = $request->validate(['notes' => 'nullable|string|max:6000', 'came' => 'array', 'came.*' => 'integer']);
            $m->update(['notes' => $d['notes'] ?? null, 'came' => $c->people()->whereIn('id', $d['came'] ?? [])->pluck('id')->all()]);

            return back()->with('ok', 'Saved.');
        }
        $d = $request->validate(['day' => 'required|date|after_or_equal:today', 'time' => 'required|date_format:H:i', 'place' => 'nullable|string|max:160']);
        $m = CircleMeeting::create(['circle_id' => $c->id, 'at' => "{$d['day']} {$d['time']}", 'place' => $d['place'] ?? null]);
        Notify::send($c->people()->where('state', 'in')->whereNotNull('user_id')->where('user_id', '!=', auth()->id())->pluck('user_id'), 'people', "Meeting of {$c->name}", $m->at->format('l j F, H:i').($m->place ? ", {$m->place}" : ''), "/admin/groups/{$c->id}");

        return back()->with('ok', 'Everyone who uses the app was told.');
    }

    public function changeCircle(Request $request, int $id)
    {
        $c = $this->officer($id);
        if ($request->input('do') === 'close') {
            $c->update(['closed_at' => now()]);

            return back()->with('ok', 'Closed. The book can still be read.');
        }
        $c->update($request->validate(['name' => 'required|string|max:120', 'place' => 'nullable|string|max:160', 'rules' => 'nullable|string|max:4000', 'share' => 'nullable|numeric|min:0', 'every' => 'required|in:week,month', 'rate' => 'required|numeric|between:0,50']));

        return back()->with('ok', 'Saved. Loans that were given before keep their interest.');
    }

    // ---- Lessons -----------------------------------------------------------------------------------

    public function lessons()
    {
        return view('together.lessons', ['lessons' => config('lessons'), 'mine' => LessonPass::where('user_id', auth()->id())->get()->keyBy('lesson')]);
    }

    public function lesson(string $key)
    {
        return view('together.lesson', ['key' => $key, 'l' => config("lessons.$key") ?? abort(404), 'pass' => LessonPass::where('user_id', auth()->id())->where('lesson', $key)->first()]);
    }

    public function quiz(Request $request, string $key)
    {
        $l = config("lessons.$key") ?? abort(404);
        $request->validate(['a' => 'required|array|size:'.count($l['quiz']), 'a.*' => 'required|integer|between:0,5'], ['a.*' => 'Answer every question.', 'a.required' => 'Answer every question.']);
        $right = 0;
        $wrong = [];
        foreach ($l['quiz'] as $n => [$q, , $ok, $why]) {
            (int) $request->input("a.$n") === $ok ? $right++ : $wrong[] = [$q, $why];
        }
        $percent = (int) round($right / count($l['quiz']) * 100);
        $p = LessonPass::firstOrNew(['user_id' => auth()->id(), 'lesson' => $key]);
        $p->fill(['tries' => $p->tries + 1, 'best' => max((int) $p->best, $percent)]);
        if ($percent >= 80 && ! $p->passed_at) {
            $p->fill(['passed_at' => now(), 'name' => $request->user()->name, 'code' => strtoupper(Str::random(10))]);
        }
        $p->save();

        return back()->with(['quiz' => $percent, 'wrong' => $wrong] + ($percent >= 80 ? ['ok' => "You passed with {$percent}%."] : []));
    }

    /** Anyone with the code can check that a certificate is real. */
    public function certificate(string $code)
    {
        $p = LessonPass::where('code', strtoupper($code))->whereNotNull('passed_at')->first();

        return response()->view('site.certificate', ['p' => $p, 'l' => $p ? config("lessons.{$p->lesson}") : null], $p ? 200 : 404)->header('X-Robots-Tag', 'noindex');
    }

    // ---- Our own team -------------------------------------------------------------------------------

    public function desk()
    {
        return view('platform.together', ['ask' => Expert::with('user')->where('status', 'asked')->oldest()->get(), 'experts' => Expert::with('user')->where('status', '!=', 'asked')->orderBy('name')->paginate(40), 'pools' => Pool::with(['farm', 'joins'])->whereIn('status', ['open', 'set'])->latest('id')->limit(100)->get(), 'groups' => Circle::whereNull('closed_at')->count(), 'passed' => LessonPass::whereNotNull('passed_at')->count()]);
    }

    public function decide(Request $request, string $what, int $id)
    {
        if ($what === 'pool') {
            $p = Pool::with('farm')->findOrFail($id);
            $p->update(['status' => 'off']);
            Notify::farm($p->farm, 'stock', 'people', "We closed: {$p->title}", 'It does not follow our terms. Open a help ticket if you have a question.', $p->path());

            return back()->with('ok', 'Closed.');
        }
        $e = Expert::findOrFail($id);
        $why = $request->validate(['answer' => 'nullable|string|max:300'])['answer'] ?? null;
        $e->update(['status' => $what === 'yes' ? 'on' : 'off', 'answer' => $why]);
        Notify::send([$e->user_id], 'people', $what === 'yes' ? 'Farms can book you now' : 'Your expert page is not open', $why, '/buyer/expert');

        return back()->with('ok', 'Saved. They were told.');
    }
}
