<?php

namespace App\Services;

use App\Models\Task;
use Illuminate\Support\Carbon;

class Season
{
    /** One month of the farming year. With enterprises given, only the jobs that apply to them. */
    public static function month(int $month, array $enterprises = []): array
    {
        $m = config("seasons.{$month}") ?? abort(404);
        $types = config('enterprises.types');
        $mine = [...$enterprises, ...array_map(fn ($e) => $types[$e]['group'] ?? '', $enterprises)];
        $jobs = array_filter($m['jobs'], fn ($j) => ! $enterprises || $j[0] === 'all' || array_intersect(explode(',', $j[0]), $mine));

        return ['month' => $month, 'title' => Carbon::create(2026, $month, 1)->format('F'), 'name' => $m['name'], 'weather' => $m['weather'],
            'jobs' => array_values(array_map(fn ($j) => ['for' => $j[0] === 'all' ? 'Every farm' : implode(', ', array_map(fn ($k) => $types[$k]['name'] ?? $k, explode(',', $j[0]))), 'title' => $j[1], 'why' => $j[2]], $jobs))];
    }

    /** Puts a month's jobs on the task list once, however often it is pressed. */
    public static function addTasks(int $month, array $enterprises): int
    {
        $first = today()->setDate(today()->year + ($month < today()->month ? 1 : 0), $month, 1);
        $due = $first->max(today());
        $added = 0;
        foreach (self::month($month, $enterprises)['jobs'] as $j) {
            $there = Task::where('title', $j['title'])->whereBetween('due_on', [$first->toDateString().' 00:00:00', $first->copy()->endOfMonth()->toDateTimeString()])->exists();
            if (! $there) {
                Task::create(['title' => $j['title'], 'instructions' => $j['why'].' For: '.$j['for'].'.', 'due_on' => $due]);
                $added++;
            }
        }

        return $added;
    }
}
