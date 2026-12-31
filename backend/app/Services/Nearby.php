<?php

namespace App\Services;

use App\Models\Cycle;
use App\Models\Diagnosis;
use App\Models\Farm;
use App\Models\NearbyWarning;
use App\Support\Access;
use App\Support\Hq;
use Illuminate\Support\Facades\DB;

/** Warns farms when several others close by report the same signs. No farm is ever named or counted out loud. */
class Nearby
{
    public const FARMS = 3;

    public const KM = 50;

    public const DAYS = 14;

    public static function name(string $said): string
    {
        return ucfirst(trim(preg_replace(['/\([^)]*\)/', '/^(possible|likely|suspected|early)\s+/i', '/\s+/'], ['', '', ' '], strtolower($said))));
    }

    private static function groupOf(?string $enterprise): ?string
    {
        return config("enterprises.types.{$enterprise}.group");
    }

    public function run(): int
    {
        $signs = [];
        $scans = Diagnosis::withoutGlobalScope('farm')->where('status', 'done')->where('created_at', '>', now()->subDays(self::DAYS))->whereIn('farm_id', Farm::where('kind', 'farm')->where('share_signs', true)->whereNotNull('weather_key')->select('id'))
            ->with(['cycle' => fn ($q) => $q->withoutGlobalScope('farm')])->get();
        $places = Farm::whereIn('id', $scans->pluck('farm_id')->unique())->pluck('weather_key', 'id')->map(fn ($k) => array_map('floatval', explode(',', $k)));
        // Farms of one owner count as one, so nobody can start a warning alone.
        $owners = DB::table('farm_user')->where('role', 'owner')->whereIn('farm_id', $places->keys())->pluck('user_id', 'farm_id');
        foreach ($scans as $s) {
            $r = $s->result ?? [];
            if (empty($r['contagious']) || ($r['confidence'] ?? 0) < 60 || ($r['cause_type'] ?? '') === 'healthy' || ($r['image_quality'] ?? '') === 'retake') {
                continue;
            }
            $signs[self::name($s->review_status === 'corrected' && $s->confirmed_diagnosis ? $s->confirmed_diagnosis : $r['diagnosis'])][] = ['farm' => $s->farm_id, 'who' => $owners[$s->farm_id] ?? "f{$s->farm_id}", 'at' => $places[$s->farm_id], 'on' => $s->created_at->toDateString(), 'subject' => $s->subject, 'group' => self::groupOf($s->cycle?->enterprise)];
        }
        $signs = array_filter($signs, fn ($l) => count(array_unique(array_column($l, 'who'))) >= self::FARMS);
        $told = 0;
        foreach ($signs ? Farm::where('kind', 'farm')->whereNotNull('weather_key')->cursor() : [] as $farm) {
            $told += Hq::as($farm, function () use ($farm, $signs) {
                if (! app(Access::class)->has('nearby')) {
                    return 0;
                }
                $at = array_map('floatval', explode(',', $farm->weather_key));
                $mine = Cycle::where('status', 'active')->pluck('enterprise')->map(self::groupOf(...))->filter()->unique();
                $me = DB::table('farm_user')->where(['farm_id' => $farm->id, 'role' => 'owner'])->value('user_id');
                $n = 0;
                foreach ($signs as $what => $list) {
                    $near = array_filter($list, fn ($x) => $x['who'] !== $me && Market::km($at, ...$x['at']) <= self::KM);
                    if (count(array_unique(array_column($near, 'who'))) < self::FARMS) {
                        continue;
                    }
                    $groups = array_unique(array_filter(array_column($near, 'group')));
                    $hit = $mine->intersect($groups)->isNotEmpty();
                    $old = NearbyWarning::where('what', $what)->first();
                    $fresh = ! $old || $old->last_on->lt(today()->subDays(self::DAYS));
                    // The distance is of the closest one, in steps of ten, so it points at no one.
                    NearbyWarning::updateOrCreate(['what' => $what], ['subject' => $near[array_key_first($near)]['subject'], 'kinds' => implode(', ', $groups) ?: null, 'km' => (int) (ceil(min(array_map(fn ($x) => Market::km($at, ...$x['at']), $near)) / 10) * 10), 'mine' => $hit, 'last_on' => max(array_column($near, 'on'))]);
                    if ($fresh && $hit && app(Access::class)->has('notify')) {
                        $n += Notify::farm($farm, 'production', 'warnings', "Near you: {$what}", 'Several farms in your area report these signs. See how to protect yours today.', '/admin/nearby', true, "near|{$farm->id}|".md5($what).'|'.now()->format('o-W'));
                    }
                }

                return $n;
            });
        }
        NearbyWarning::withoutGlobalScope('farm')->whereDate('last_on', '<', today()->subDays(30))->delete();

        return $told;
    }
}
