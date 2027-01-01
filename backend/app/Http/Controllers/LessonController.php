<?php

namespace App\Http\Controllers;

use App\Models\Cycle;
use App\Models\Farm;
use App\Models\LessonPass;
use App\Models\LessonSale;
use App\Models\PlatformSetting;
use App\Services\Billing;
use App\Services\Courses;
use App\Services\Notify;
use App\Support\Lessons;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** Courses for everything people farm: reading, questions, certificates and buying. */
class LessonController extends Controller
{
    public function __construct(private Courses $courses) {}

    private function passes()
    {
        return LessonPass::where('user_id', auth()->id())->whereNotNull('passed_at')->get()->keyBy('lesson');
    }

    public function index(Request $request)
    {
        $all = Lessons::courses();
        $farmed = Cycle::where('status', 'active')->pluck('enterprise')->unique()->filter(fn ($k) => isset($all[$k]))->values();
        $q = trim(Str::limit((string) $request->query('q'), 60, ''));
        $found = $q === '' ? null : collect($all)->flatMap(fn ($c, $k) => collect($c['lessons'])->filter(fn ($l) => collect(preg_split('/\s+/', Str::lower($q)))->every(fn ($w) => str_contains(Str::lower("{$c['name']} {$l['name']} {$l['about']}"), $w)))->map(fn ($l) => $l + ['course' => $c['name']]))->take(40);

        return view('lessons.index', ['all' => collect($all), 'farmed' => $farmed, 'q' => $q, 'found' => $found, 'passes' => $this->passes(), 'count' => Lessons::count(), 'courses' => $this->courses, 'price' => Courses::prices(), 'tax' => (float) PlatformSetting::get('tax_rate', '0')]);
    }

    public function course(string $course)
    {
        $c = Lessons::course($course) ?? abort(404);

        return view('lessons.course', ['key' => $course, 'c' => $c, 'passes' => $this->passes(), 'courses' => $this->courses, 'owns' => $this->courses->owns($course), 'price' => Courses::prices(), 'tax' => (float) PlatformSetting::get('tax_rate', '0')]);
    }

    public function show(string $key)
    {
        $l = Lessons::find($key) ?? abort(404);
        $course = Lessons::courseOf($key);
        $keys = array_keys(Lessons::course($course)['lessons']);
        $at = array_search($key, $keys, true);

        return view('lessons.show', ['key' => $key, 'l' => $l, 'may' => $this->courses->may($key), 'course' => $course, 'c' => Lessons::course($course), 'n' => $at + 1, 'of' => count($keys), 'next' => $keys[$at + 1] ?? null,
            'pass' => $this->passes()[$key] ?? null, 'whole' => $this->passes()["course:$course"] ?? null, 'price' => Courses::prices(), 'tax' => (float) PlatformSetting::get('tax_rate', '0')]);
    }

    public function quiz(Request $request, string $key)
    {
        $l = Lessons::find($key) ?? abort(404);
        abort_unless($this->courses->may($key), 403, 'This lesson belongs to a course you do not have yet.');
        $n = count($l['quiz']);
        $request->validate(['a' => "required|array|size:$n", 'a.*' => 'required|integer|between:0,5'], ['a.*' => 'Answer every question.', 'a.required' => 'Answer every question.', 'a.size' => 'Answer every question.']);
        $right = 0;
        $wrong = [];
        foreach ($l['quiz'] as $i => [$q, , $ok, $why]) {
            (int) $request->input("a.$i") === $ok ? $right++ : $wrong[] = [$q, $why];
        }
        $percent = (int) round($right / $n * 100);
        $good = $right >= $n - 1; // one mistake is allowed
        $p = LessonPass::firstOrNew(['user_id' => auth()->id(), 'lesson' => $key]);
        $p->fill(['tries' => $p->tries + 1, 'best' => max((int) $p->best, $percent)]);
        if ($good && ! $p->passed_at) {
            $p->fill(['passed_at' => now(), 'name' => $request->user()->name, 'code' => strtoupper(Str::random(10))]);
        }
        $p->save();
        $whole = $good ? $this->courses->finish($request->user(), Lessons::courseOf($key)) : null;

        return redirect("/admin/lessons/$key")->with(['quiz' => $percent, 'good' => $good, 'wrong' => $wrong] + ($good ? ['ok' => $whole?->wasRecentlyCreated ? 'You finished the whole course. Your certificate is ready.' : "You passed with {$percent}%."] : []));
    }

    /** One course, or all of them. */
    public function buy(Request $request, string $what)
    {
        $course = $what === 'all' ? null : $what;
        abort_if($course && (! ($c = Lessons::course($course)) || $c['free']), 404);
        if (Courses::prices()[$course ? 'one' : 'all'] <= 0 || ($course && $this->courses->owns($course))) {
            return redirect('/admin/lessons'.($course ? "/course/$course" : ''))->with('ok', 'You can open this already.');
        }

        return redirect()->away(BillingController::link($this->courses->buy($request->user(), $course)));
    }

    /** Anyone with the code can check that a certificate is real. */
    public function certificate(string $code)
    {
        $p = LessonPass::where('code', strtoupper($code))->whereNotNull('passed_at')->first();
        $course = $p && str_starts_with($p->lesson, 'course:') ? Lessons::course(substr($p->lesson, 7)) : null;
        $name = $course['name'] ?? ($p ? Lessons::find($p->lesson)['name'] ?? null : null);

        return response()->view('site.certificate', ['p' => $name ? $p : null, 'name' => $name, 'course' => $course], $name ? 200 : 404)->header('X-Robots-Tag', 'noindex');
    }

    // ---- Our own desk ------------------------------------------------------------------------------

    public function desk()
    {
        $paid = LessonSale::whereNotNull('starts_at')->whereNotNull('charge_id');

        return view('platform.lessons', ['price' => Courses::prices(), 'sales' => LessonSale::with(['user', 'farm', 'charge'])->whereNotNull('starts_at')->latest('starts_at')->paginate(30), 'names' => collect(Lessons::courses())->map(fn ($c) => $c['name']),
            'sold' => (clone $paid)->count(), 'money' => (float) LessonSale::join('charges', 'charges.id', '=', 'lesson_sales.charge_id')->where('charges.status', 'paid')->sum('charges.net'), 'passed' => LessonPass::whereNotNull('passed_at')->where('lesson', 'not like', 'course:%')->count(), 'whole' => LessonPass::where('lesson', 'like', 'course:%')->count(),
            'farms' => Farm::where('kind', 'farm')->orderBy('name')->limit(500)->get(['id', 'name'])]);
    }

    public function prices(Request $request)
    {
        $d = $request->validate(['course_price' => 'required|numeric|between:0,1000', 'courses_price' => 'required|numeric|between:0,5000']);
        foreach ($d as $k => $v) {
            PlatformSetting::put($k, (string) round((float) $v, 2));
        }

        return back()->with('ok', 'Saved. Bills that were already made keep their price.');
    }

    public function give(Request $request)
    {
        $d = $request->validate(['farm' => 'required|integer', 'course' => 'nullable|string|max:40', 'note' => 'nullable|string|max:160']);
        $farm = Farm::where('kind', 'farm')->findOrFail($d['farm']);
        $c = filled($d['course'] ?? null) ? Lessons::course($d['course']) : null;
        if (filled($d['course'] ?? null) && (! $c || $c['free'])) {
            throw ValidationException::withMessages(['course' => 'Choose a course from the list.']);
        }
        $owner = $farm->users()->wherePivot('role', 'owner')->first() ?? abort(422, 'This farm has no owner.');
        LessonSale::create(['user_id' => $owner->id, 'farm_id' => $farm->id, 'course' => $d['course'] ?? null ?: null, 'starts_at' => now(), 'ends_at' => $c ? null : now()->addYearNoOverflow(), 'note' => $d['note'] ?? null]);
        Notify::send($owner, 'money', 'We opened '.($c ? "the course {$c['name']}" : 'all farming courses').' for you', 'It costs you nothing. Everyone on your farm can use it.', '/admin/lessons', $farm);

        return back()->with('ok', 'Opened for '.$farm->name.'.');
    }

    public function stop(Request $request, int $id, Billing $billing)
    {
        $s = LessonSale::with('charge')->open()->findOrFail($id);
        if ($s->charge?->status === 'paid') {
            $billing->refund($s->charge, $request->validate(['reason' => 'required|string|max:160'])['reason']);
        } else {
            $s->update(['ends_at' => now()]);
        }

        return back()->with('ok', $s->charge ? 'Closed, and the refund is in your books. Send the money back to the customer yourself.' : 'Closed.');
    }
}
