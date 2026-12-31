<?php

namespace App\Jobs;

use App\Models\Bell;
use App\Services\Push;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class SendPush implements ShouldQueue
{
    use Queueable;

    public int $timeout = 60;

    public int $maxExceptions = 2;

    public array $backoff = [30, 120];

    public function __construct(public int $bell, public bool $urgent = false) {}

    public function retryUntil(): \DateTimeInterface
    {
        return now()->addHours(12);
    }

    public function handle(Push $push): void
    {
        $b = Bell::with('farm')->find($this->bell);
        if ($b && ! $b->read_at) {
            $push->send($b, $this->urgent);
        }
    }
}
