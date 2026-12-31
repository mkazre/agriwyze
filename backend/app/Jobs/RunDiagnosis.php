<?php

namespace App\Jobs;

use App\Models\Alert;
use App\Models\Diagnosis;
use App\Models\Farm;
use App\Models\Task;
use App\Services\Doctor;
use App\Support\CurrentFarm;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use RuntimeException;
use Throwable;

class RunDiagnosis implements ShouldQueue
{
    use Queueable;

    public int $timeout = 600;

    public int $tries = 1;

    public function __construct(public int $farmId, public int $diagnosisId)
    {
        // Its own line: a scan takes minutes, and must not hold up emails and weather.
        $this->onQueue('doctor');
    }

    public function handle(CurrentFarm $current, Doctor $doctor): void
    {
        [$farm, $role] = [$current->farm, $current->role];
        $current->set(Farm::findOrFail($this->farmId));
        try {
            $d = Diagnosis::findOrFail($this->diagnosisId);
            $d->update(['status' => 'running']);
            try {
                $result = $doctor->diagnose($d);
            } catch (RuntimeException $e) {
                $d->update(['status' => 'failed', 'error' => substr($e->getMessage(), 0, 250)]);

                return;
            }
            $d->update(['status' => 'done', 'result' => $result, 'error' => null]);
            if ($d->user_id && $result['urgency'] !== 'emergency') {
                \App\Services\Notify::send([$d->user_id], 'doctor', 'Your scan is ready: '.$result['diagnosis'], $result['image_quality'] === 'retake' ? 'The photo was not clear enough. Please take another.' : null, "/admin/doctor/{$d->id}", $current->farm, false, "scan|{$d->id}");
            }
            if ($result['urgency'] === 'emergency') {
                Alert::create(['cycle_id' => $d->cycle_id, 'level' => 'critical', 'title' => "Doctor: possible {$result['diagnosis']}",
                    'body' => $result['notifiable'] ? 'This may be a reportable disease. Do not move or sell. Call the state veterinary or plant health office now.' : 'Act now and call a vet or agronomist.']);
            }
            if ($result['rescan_days'] > 0 && $result['cause_type'] !== 'healthy') {
                app(\App\Support\Access::class)->without(fn () => Task::create(['cycle_id' => $d->cycle_id, 'title' => "Re-scan: {$result['diagnosis']}", 'instructions' => 'Take the same photos again so the Doctor can compare progress.', 'due_on' => today()->addDays(min(60, $result['rescan_days']))]));
            }
        } finally {
            $current->set($farm, $role);
        }
    }

    public function failed(?Throwable $e): void
    {
        Diagnosis::withoutGlobalScope('farm')->whereKey($this->diagnosisId)->update(['status' => 'failed', 'error' => 'The scan did not finish. Please try again.']);
    }
}
