<?php

namespace App\Services;

use App\Models\Charge;
use App\Models\LessonPass;
use App\Models\LessonSale;
use App\Models\PlatformSetting;
use App\Models\User;
use App\Support\Access;
use App\Support\CurrentFarm;
use App\Support\Lessons;
use Illuminate\Support\Str;

/** Who may open which course, and what it costs. Courses are paid apart from the package. */
class Courses
{
    public function __construct(private CurrentFarm $at, private Access $access, private Billing $billing) {}

    /** One course for good, and all courses for a year. 0 means free. */
    public static function prices(): array
    {
        return ['one' => (float) PlatformSetting::get('course_price', '5'), 'all' => (float) PlatformSetting::get('courses_price', '35')];
    }

    /** @return array{all: bool, until: ?\Illuminate\Support\Carbon, courses: list<string>} */
    public function mine(): array
    {
        $key = 'courses:'.$this->at->id().':'.auth()->id();
        if ($known = request()->attributes->get($key)) {
            return $known;
        }
        $sales = LessonSale::open()->where(fn ($q) => $q->where('farm_id', $this->at->id())->orWhere('user_id', auth()->id()))->get();
        $pass = $sales->whereNull('course')->sortByDesc(fn ($s) => $s->ends_at?->timestamp ?? PHP_INT_MAX)->first();

        $mine = ['all' => $this->included() || (bool) $pass, 'until' => $pass?->ends_at, 'courses' => $sales->pluck('course')->filter()->unique()->values()->all()];
        request()->attributes->set($key, $mine);

        return $mine;
    }

    /** Only when we switched it on for this package or customer. "Every feature" does not count: courses are paid apart. */
    private function included(): bool
    {
        $s = $this->access->subscription();

        return $s && ($s->features['courses'] ?? in_array('courses', $s->package->features ?? [], true));
    }

    public function owns(string $course): bool
    {
        return Lessons::course($course)['free'] || self::prices()['one'] <= 0 || $this->mine()['all'] || in_array($course, $this->mine()['courses'], true);
    }

    /** The first lesson of every course is free to try. */
    public function may(string $lesson): bool
    {
        $course = Lessons::courseOf($lesson);

        return array_key_first(Lessons::course($course)['lessons']) === $lesson || $this->owns($course);
    }

    /** Makes the bill, or gives back the one that still waits. */
    public function buy(User $u, ?string $course): Charge
    {
        $price = self::prices()[$course ? 'one' : 'all'];
        $waiting = LessonSale::whereNull('starts_at')->where(['user_id' => $u->id, 'farm_id' => $this->at->id(), 'course' => $course])->whereHas('charge', fn ($q) => $q->whereIn('status', ['pending', 'review'])->where('net', $price))->latest('id')->first();
        if ($waiting) {
            return $waiting->charge;
        }
        $c = $this->billing->charge('lessons', $price, $course ? 'Course: '.Lessons::course($course)['name'] : 'All farming courses, one year', ['farm_id' => $this->at->id(), 'user_id' => $u->id]);
        LessonSale::create(['user_id' => $u->id, 'farm_id' => $this->at->id(), 'charge_id' => $c->id, 'course' => $course]);

        return $c;
    }

    /** A certificate for the whole course, once every lesson is passed. */
    public function finish(User $u, string $course): ?LessonPass
    {
        $keys = array_keys(Lessons::course($course)['lessons']);
        $done = LessonPass::where('user_id', $u->id)->whereIn('lesson', $keys)->whereNotNull('passed_at')->get();
        if ($done->count() < count($keys)) {
            return null;
        }

        return LessonPass::firstOrCreate(['user_id' => $u->id, 'lesson' => "course:$course"], ['best' => (int) round($done->avg('best')), 'tries' => 1, 'name' => $u->name, 'code' => strtoupper(Str::random(10)), 'passed_at' => now()]);
    }
}
