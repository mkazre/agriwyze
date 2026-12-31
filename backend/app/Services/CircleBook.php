<?php

namespace App\Services;

use App\Models\Circle;
use App\Models\CircleEntry;
use App\Models\CirclePerson;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** The book of a savings group or co-op. Every member sees the totals; nothing is ever rubbed out. */
class CircleBook
{
    private function no(string $what): never
    {
        throw ValidationException::withMessages(['amount' => $what]);
    }

    /** @return array{box: float, saved: float, out: float, people: Collection, earned: float} */
    public function sums(Circle $c): array
    {
        $all = $c->entries()->whereNull('void_at')->get();
        $sum = fn ($rows, $kind) => round((float) $rows->where('kind', $kind)->sum('amount'), 2);
        $mine = $all->groupBy('person_id');
        $saved = $sum($all, 'saving');
        $people = $c->people->keyBy('id')->map(function (CirclePerson $p) use ($mine, $sum) {
            $r = $mine[$p->id] ?? collect();
            $loan = round((float) $r->where('kind', 'loan')->sum(fn ($e) => $e->amount + $e->interest), 2);

            return (object) ['p' => $p, 'saved' => $sum($r, 'saving'), 'owes' => round($loan - $sum($r, 'repay'), 2), 'gave' => $sum($r, 'deliver'), 'got' => $sum($r, 'payout'), 'fines' => $sum($r, 'fine'),
                'late' => $loan - $sum($r, 'repay') > 0 && $r->where('kind', 'loan')->contains(fn ($e) => $e->due_on?->isPast() && ! $e->due_on->isToday())];
        });
        $box = round($all->sum(fn ($e) => $e->amount * CircleEntry::KINDS[$e->kind][1]), 2);
        $out = round((float) $people->sum('owes'), 2);
        // What would be shared today, if every loan came back: everything beyond the savings is earned.
        $worth = round($box + $out - ($c->kind === 'coop' ? $people->sum(fn ($x) => max(0, $x->gave - $x->got)) : 0), 2);
        $paid = $c->kind === 'savings' ? $sum($all, 'payout') : 0;
        $people->each(function ($x) use ($saved, $worth, $paid, $c) {
            // Money already paid out counts as part of a saver's share.
            $x->share = $saved > 0 ? round(($worth + $paid) * $x->saved / $saved - ($c->kind === 'savings' ? $x->got : 0), 2) : 0.0;
            $x->due = $c->kind === 'coop' ? round($x->gave - $x->got, 2) : 0.0;
        });

        return ['box' => $box, 'saved' => $saved, 'out' => $out, 'people' => $people, 'earned' => round($worth + $paid - $saved, 2)];
    }

    public function add(Circle $circle, User $by, array $d): CircleEntry
    {
        return DB::transaction(function () use ($circle, $by, $d) {
            $c = Circle::lockForUpdate()->findOrFail($circle->id);
            if ($c->closed_at) {
                $this->no('This group is closed.');
            }
            [$name, $way, $personal] = CircleEntry::KINDS[$d['kind']];
            $p = $personal ? $c->people()->where('state', 'in')->find($d['person_id'] ?? 0) : null;
            if ($personal && ! $p) {
                $this->no('Choose the member.');
            }
            $s = $this->sums($c);
            if ($way < 0 && $d['amount'] > $s['box']) {
                $this->no('There is only '.money($s['box']).' in the box.');
            }
            if ($d['kind'] === 'repay' && $d['amount'] > $s['people'][$p->id]->owes) {
                $this->no("{$p->name} owes ".money($s['people'][$p->id]->owes).'.');
            }
            $interest = 0;
            if ($d['kind'] === 'loan') {
                if (empty($d['months'])) {
                    $this->no('For how many months is the loan?');
                }
                $interest = round($d['amount'] * $c->rate / 100 * $d['months'], 2);
                $d['due_on'] = now()->parse($d['on_day'])->addMonthsNoOverflow((int) $d['months'])->toDateString();
            }
            $e = CircleEntry::create(['circle_id' => $c->id, 'person_id' => $p?->id, 'user_id' => $by->id, 'kind' => $d['kind'], 'amount' => $d['amount'], 'interest' => $interest, 'quantity' => $d['quantity'] ?? null, 'unit' => $d['unit'] ?? null, 'on_day' => $d['on_day'], 'due_on' => $d['due_on'] ?? null, 'note' => $d['note'] ?? null]);
            // The member hears of each line in their name, so a mistake is seen at once.
            if ($p?->user_id && $p->user_id !== $by->id) {
                Notify::send([$p->user_id], 'people', "{$c->name}: {$name} ".money($e->amount), "{$by->shownName()} wrote this in your name. Tell the group if it is not right.", "/admin/groups/{$c->id}");
            }

            return $e;
        });
    }

    public function void(Circle $c, CircleEntry $e, User $by, string $why): void
    {
        DB::transaction(function () use ($c, $e, $by, $why) {
            Circle::lockForUpdate()->findOrFail($c->id);
            $e->refresh();
            if ($e->void_at) {
                return;
            }
            $e->update(['void_at' => now(), 'void_why' => "{$why} ({$by->shownName()})"]);
            $s = $this->sums($c->fresh('people'));
            if ($s['box'] < 0 || $s['people']->contains(fn ($x) => $x->owes < 0)) {
                $this->no('This cannot be taken back: later entries depend on it.');
            }
            if ($e->person?->user_id && $e->person->user_id !== $by->id) {
                Notify::send([$e->person->user_id], 'people', "{$c->name}: an entry in your name was taken back", CircleEntry::KINDS[$e->kind][0].' '.money($e->amount).'. '.$why, "/admin/groups/{$c->id}");
            }
        });
    }
}
