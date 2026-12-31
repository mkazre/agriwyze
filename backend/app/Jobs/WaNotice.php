<?php

namespace App\Jobs;

use App\Models\Bell;
use App\Models\User;
use App\Services\Whatsapp;
use App\Support\Access;
use App\Support\Hq;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** One notification, on WhatsApp. */
class WaNotice implements ShouldQueue
{
    use Queueable;

    public int $timeout = 60;

    public int $maxExceptions = 2;

    public array $backoff = [60, 300];

    public function __construct(public int $bell) {}

    public function retryUntil(): \DateTimeInterface
    {
        return now()->addHours(12);
    }

    public function handle(Whatsapp $w): void
    {
        $b = Bell::with('farm')->find($this->bell);
        $u = $b ? User::find($b->user_id) : null;
        if (! $u?->wa_number || $b->read_at || ! $b->farm) {
            return;
        }
        $limit = Hq::as($b->farm, fn () => app(Access::class)->limit('wa_messages'));
        if ($limit !== null && Hq::as($b->farm, fn () => app(Access::class)->used('wa_messages')) >= $limit) {
            return;
        }
        $w->send($u->wa_number, $b->title.($b->body ? "\n{$b->body}" : '')."\n{$b->farm->name}".(str_starts_with((string) $b->ref, 'morning|') ? '. Send JOBS for the list.' : ''), $u, $b->farm_id, Whatsapp::open($u));
    }
}
