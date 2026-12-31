<?php

namespace App\Services;

use App\Jobs\SendPush;
use App\Jobs\WaNotice;
use App\Models\Bell;
use App\Models\Cycle;
use App\Models\Farm;
use App\Models\Invoice;
use App\Models\Item;
use App\Models\Reminder;
use App\Models\Task;
use App\Models\User;
use App\Support\Access;
use App\Support\CurrentFarm;
use App\Support\Hq;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Tells people about things that happen: in the bell on every page, and on the phones and browsers they allowed. */
class Notify
{
    /** topic => [name, what it is, on from the start] */
    public const TOPICS = [
        'jobs' => ['Jobs and reminders', 'The jobs of today, each reminder at its time, and what is still open in the evening.', true],
        'warnings' => ['Warnings', 'A device past its limit, a disease or fire near you, low stock. Urgent ones also come in your quiet hours.', true],
        'doctor' => ['Doctor and records by voice', 'When a photo scan, a receipt or a voice note is ready.', true],
        'market' => ['Buying and selling', 'Offers, orders, messages, payments and reviews in the market.', true],
        'store' => ['Store orders', 'When your order is packed, sent or delivered.', true],
        'money' => ['Money', 'Payments we received, invoices past their date, and the end of your package.', true],
        'people' => ['Vets, transport and groups', 'Bookings, shared trips, group orders and your savings group.', true],
        'community' => ['Answers in the community', 'When someone comments on what you wrote.', true],
        'posts' => ['New posts in the community', 'Each new post in the communities you follow. This can be many.', false],
        'help' => ['Help and account', 'Answers to your tickets, and changes to your account.', true],
    ];

    public static function wants(User $u, string $topic): bool
    {
        return $u->notice_prefs['topics'][$topic] ?? self::TOPICS[$topic][2];
    }

    /** Each message there costs us money, so only what matters most is on from the start. */
    public static function onWhatsapp(User $u, string $topic): bool
    {
        return $u->wa_number && in_array($topic, $u->notice_prefs['wa'] ?? ['jobs', 'warnings', 'market'], true) && Whatsapp::ready();
    }

    /**
     * @param  User|iterable<int|User>  $to
     * @param  string|null  $ref  the same ref reaches a person only once
     */
    public static function send($to, string $topic, string $title, ?string $body = null, ?string $path = null, ?Farm $farm = null, bool $urgent = false, ?string $ref = null): int
    {
        $ids = collect($to instanceof User ? [$to] : $to)->map(fn ($u) => $u instanceof User ? $u->id : (int) $u)->unique();
        $n = 0;
        foreach (User::whereIn('id', $ids)->get() as $u) {
            if (! self::wants($u, $topic)) {
                continue;
            }
            $row = ['user_id' => $u->id, 'farm_id' => $farm?->id, 'topic' => $topic, 'title' => Str::limit($title, 180), 'body' => $body ? Str::limit($body, 560) : null, 'path' => $path, 'ref' => $ref ? Str::limit($ref, 80, '') : null, 'created_at' => now()];
            if ($ref && DB::table('bells')->insertOrIgnore($row) !== 1) {
                continue;
            }
            $id = $ref ? DB::table('bells')->where('user_id', $u->id)->where('ref', $row['ref'])->value('id') : DB::table('bells')->insertGetId($row);
            $n++;
            $wait = $urgent ? null : self::quietUntil($u, $farm);
            if ($farm && self::onWhatsapp($u, $topic) && Hq::as($farm, fn () => app(Access::class)->has('whatsapp'))) {
                WaNotice::dispatch($id)->delay($wait)->afterCommit();
            }
            if (DB::table('push_devices')->where('user_id', $u->id)->exists()) {
                SendPush::dispatch($id, $urgent)->delay($wait)->afterCommit();
            }
        }

        return $n;
    }

    /** The end of this person's quiet hours, or null when they are not in them. */
    public static function quietUntil(User $u, ?Farm $farm = null): ?Carbon
    {
        [$from, $to] = [$u->notice_prefs['quiet_from'] ?? '21:00', $u->notice_prefs['quiet_to'] ?? '05:00'];
        $now = now($farm?->timezone ?? $u->farms()->value('timezone') ?? config('app.timezone'));
        $at = $now->format('H:i');
        $in = $from === $to ? false : ($from < $to ? $at >= $from && $at < $to : $at >= $from || $at < $to);
        if (! $in) {
            return null;
        }
        $end = $now->copy()->setTimeFromTimeString($to);

        return $end->lte($now) ? $end->addDay() : $end;
    }

    /** Everyone on a farm whose role covers an area. Null means everyone. */
    public static function farm(Farm $farm, ?string $area, string $topic, string $title, ?string $body = null, ?string $path = null, bool $urgent = false, ?string $ref = null, ?int $except = null): int
    {
        return self::send(self::people($farm, $area)->reject(fn ($id) => $id === $except), $topic, $title, $body, $path, $farm, $urgent, $ref);
    }

    public static function people(Farm $farm, ?string $area)
    {
        return DB::table('farm_user')->where('farm_id', $farm->id)->get(['user_id', 'role'])
            ->filter(fn ($p) => ! $area || array_intersect(['*', $area], config("farm.roles.{$p->role}", [])))->pluck('user_id');
    }

    /** Our own team. */
    public static function team(string $title, ?string $body, string $path): int
    {
        return self::send(User::where('is_super', true)->pluck('id'), 'help', $title, $body, $path);
    }

    // ---- By the clock ---------------------------------------------------------------

    /** Every minute: what is due now, in each farm's own time. */
    public function due(): int
    {
        $n = 0;
        foreach (Farm::where('kind', 'farm')->whereNotNull('onboarded_at')->distinct()->pluck('timezone') as $zone) {
            $now = now($zone);
            $n += $this->reminders($zone, $now);
            $from = $now->copy()->subMinutes(20);
            $from = $from->isSameDay($now) ? $from->format('H:i') : '00:00';
            foreach ($this->rows($zone)->whereBetween('farm_user.mail_at', [$from, $now->format('H:i')])->get() as $p) {
                $n += $this->day($p, $now, false);
            }
            if ($now->format('H:i') >= Updates::EVENING && $from <= Updates::EVENING) {
                foreach ($this->rows($zone)->get() as $p) {
                    $n += $this->day($p, $now, true);
                }
            }
        }

        return $n;
    }

    private function rows(string $zone)
    {
        // Only for those who can receive one: the page of today already shows the same.
        return DB::table('farm_user')->join('farms', 'farms.id', '=', 'farm_user.farm_id')->where('farms.kind', 'farm')->where('farms.timezone', $zone)->whereNotNull('farms.onboarded_at')
            ->where(fn ($q) => $q->whereIn('farm_user.user_id', DB::table('push_devices')->select('user_id'))->orWhereIn('farm_user.user_id', DB::table('users')->whereNotNull('wa_number')->select('id')))->select('farm_user.farm_id', 'farm_user.user_id', 'farm_user.role');
    }

    private function day(object $p, Carbon $now, bool $evening): int
    {
        if (! array_intersect(['*', 'production'], config("farm.roles.{$p->role}", []))) {
            return 0;
        }
        $ref = ($evening ? 'evening' : 'morning')."|{$p->farm_id}|".$now->toDateString();
        if (DB::table('bells')->where('user_id', $p->user_id)->where('ref', $ref)->exists() || ! ($farm = Farm::find($p->farm_id))) {
            return 0;
        }

        return Hq::as($farm, function () use ($p, $now, $evening, $farm, $ref) {
            if (! app(Access::class)->has('notify') || app(Access::class)->state() === 'suspended') {
                return 0;
            }
            $day = $now->toDateString();
            $open = Task::whereNull('completed_at')->whereDate('due_on', '<=', $day)->orderBy('due_on')->get();
            $times = $evening ? 0 : Reminder::where('active', true)->get()->filter(fn ($r) => $r->dueOn(Carbon::parse($day)))->count();
            if ($open->isEmpty() && ! $times) {
                return 0;
            }
            $title = $evening ? $open->count().' '.Str::plural('job', $open->count()).' still open today' : 'Today on '.$farm->name.': '.($open->count() + $times).' '.Str::plural('job', $open->count() + $times);

            return self::send([$p->user_id], 'jobs', $title, $open->take(3)->pluck('title')->implode(', ') ?: 'Open the app to see the times.', '/admin', $farm, false, $ref);
        });
    }

    private function reminders(string $zone, Carbon $now): int
    {
        $from = $now->copy()->subMinutes(10);
        $day = $now->copy()->startOfDay()->shiftTimezone(config('app.timezone'));
        $due = Reminder::withoutGlobalScope('farm')->where('active', true)->whereBetween('time', [$from->isSameDay($now) ? $from->format('H:i') : '00:00', $now->format('H:i')])
            ->whereIn('farm_id', Farm::where('timezone', $zone)->where('kind', 'farm')->select('id'))
            ->where(fn ($q) => $q->whereNull('cycle_id')->orWhereIn('cycle_id', DB::table('cycles')->where('status', 'active')->select('id')))->get()->filter(fn ($r) => $r->dueOn($day));
        $n = 0;
        $done = DB::table('reminder_ticks')->whereIn('reminder_id', $due->pluck('id'))->whereDate('date', $day)->pluck('reminder_id')->flip();
        foreach ($due as $r) {
            if (isset($done[$r->id]) || ! ($farm = Farm::find($r->farm_id)) || ! Hq::as($farm, fn () => app(Access::class)->has('notify'))) {
                continue;
            }
            $n += self::farm($farm, 'production', 'jobs', $r->time.' '.$r->title, $r->details, '/admin', false, "rem|{$r->id}|".$now->toDateString());
        }

        return $n;
    }

    /** Once a day: things that slip by quietly. */
    public function daily(): int
    {
        $n = 0;
        foreach (Farm::where('kind', 'farm')->whereNotNull('onboarded_at')->cursor() as $farm) {
            $n += Hq::as($farm, function () use ($farm) {
                $can = app(Access::class);
                if (! $can->has('notify') || ! in_array($can->state(), ['active', 'trial', 'grace'], true)) {
                    return 0;
                }
                $n = 0;
                $week = now()->format('o-W');
                $low = Item::where('reorder_level', '>', 0)->whereColumn('on_hand', '<=', 'reorder_level')->pluck('name');
                if ($low->isNotEmpty()) {
                    $n += self::farm($farm, 'stock', 'warnings', 'Stock is low', $low->take(5)->implode(', ').($low->count() > 5 ? ' and more' : '').'.', '/admin/stock', false, "stock|{$farm->id}|$week");
                }
                $late = Invoice::where('direction', 'sale')->where('status', 'posted')->where('due_on', '<', today())->get();
                if ($late->isNotEmpty()) {
                    $n += self::farm($farm, 'finance', 'money', $late->count().' '.Str::plural('invoice', $late->count()).' past the date', 'Buyers owe you '.money($late->sum(fn ($i) => ($i->total - $i->paid) * $i->exchange_rate)).'.', '/admin/finance/invoices/sale', false, "late|{$farm->id}|$week");
                }
                foreach (Cycle::where('status', 'active')->whereDate('expected_end_on', today()->addDays(3))->get() as $c) {
                    $n += self::farm($farm, 'production', 'jobs', "{$c->name} is nearly ready", 'Its planned end is '.$c->expected_end_on->format('j F').'. Find a buyer now.', "/admin/cycles/{$c->id}", false, "end|{$c->id}");
                }

                return $n;
            });
        }
        DB::table('bells')->where('created_at', '<', now()->subDays(90))->delete();

        return $n;
    }
}
