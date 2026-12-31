<?php

namespace App\Jobs;

use App\Mail\FarmMail;
use App\Models\Farm;
use App\Models\User;
use App\Services\Updates;
use App\Support\Postman;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;

/** One email about one farm to one person. It is written at the moment it goes out, so that it is never out of date. */
class SendFarmMail implements ShouldQueue
{
    use Queueable;

    public int $timeout = 85;

    public int $maxExceptions = 3;

    public array $backoff = [60, 300];

    private \DateTimeInterface $until;

    public function __construct(public int $farmId, public int $userId, public string $kind, public array $ids = [])
    {
        $this->onQueue('mail');
        // An old reminder is worse than none.
        $this->until = now()->addMinutes(['timed' => 45, 'evening' => 120, 'alerts' => 360][$kind] ?? 300);
    }

    public function retryUntil(): \DateTimeInterface
    {
        return $this->until;
    }

    public function handle(Updates $updates): void
    {
        [$farm, $user] = [Farm::find($this->farmId), User::find($this->userId)];
        if (! $farm || ! $user) {
            return;
        }
        if (RateLimiter::tooManyAttempts('farm-mail', Postman::hourly()) && $this->kind !== 'alerts') {
            $this->release(min(600, max(60, RateLimiter::availableIn('farm-mail'))));

            return;
        }
        if ($data = $updates->make($farm, $user, $this->kind, $this->ids)) {
            RateLimiter::hit('farm-mail', 3600);
            Mail::to($user->email, $user->name)->send(new FarmMail($farm, $user, $this->kind, $data));
        }
    }
}
