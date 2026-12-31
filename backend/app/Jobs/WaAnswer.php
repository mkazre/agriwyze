<?php

namespace App\Jobs;

use App\Services\Whatsapp;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class WaAnswer implements ShouldQueue
{
    use Queueable;

    public int $timeout = 120;

    public int $tries = 1;

    public function __construct(public int $message)
    {
        $this->onQueue('doctor');
    }

    public function handle(Whatsapp $w): void
    {
        $w->answer($this->message);
    }
}
