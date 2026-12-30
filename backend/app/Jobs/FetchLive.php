<?php

namespace App\Jobs;

use App\Services\Live\Live;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** Gets one kind of open data. If the source is down we keep what we have and try again later. */
class FetchLive implements ShouldQueue
{
    use Queueable;

    public int $timeout = 85;

    public int $tries = 1;

    public function __construct(public string $key) {}

    public function handle(Live $live): void
    {
        if ($live->run($this->key)) {
            self::dispatch($this->key); // more pictures to read: a new job each time, so none runs too long
        }
    }
}
