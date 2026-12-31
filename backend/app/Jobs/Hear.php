<?php

namespace App\Jobs;

use App\Models\Spoken;
use App\Services\Dictation;
use App\Services\Whatsapp;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use RuntimeException;
use Throwable;

class Hear implements ShouldQueue
{
    use Queueable;

    public int $timeout = 240;

    public int $tries = 1;

    public function __construct(public int $spoken)
    {
        $this->onQueue('doctor');
    }

    public function handle(Dictation $dictation, Whatsapp $whatsapp): void
    {
        $s = Spoken::withoutGlobalScope('farm')->find($this->spoken);
        if (! $s || ! $s->busy()) {
            return;
        }
        Dictation::as($s, function () use ($s, $dictation, $whatsapp) {
            $s->update(['status' => 'running']);
            try {
                $dictation->hear($s);
            } catch (RuntimeException $e) {
                $s->update(['status' => 'failed', 'error' => substr($e->getMessage(), 0, 250)]);
            }
            if ($s->source === 'whatsapp') {
                $whatsapp->understood($s->fresh());
            }
        });
    }

    public function failed(?Throwable $e): void
    {
        Spoken::withoutGlobalScope('farm')->whereKey($this->spoken)->whereIn('status', ['queued', 'running'])->update(['status' => 'failed', 'error' => 'That did not finish. Please try again.']);
    }
}
