<?php

namespace App\Services;

use App\Models\Cycle;
use App\Support\Access;

/** Work we do for the farmer when a batch starts, so that no page begins empty. */
class Start
{
    /** Saves the recommended feeding plan with its daily reminders. The farmer can change it at any time. */
    public function feeding(Cycle $c): void
    {
        if (! FeedPlan::has($c->enterprise) || $c->quantity < 1 || ! app(Access::class)->has('feeding.plan')) {
            return;
        }
        $plans = app(FeedPlan::class);
        $input = FeedPlan::forCycle($c);
        $plans->apply($c, $plans->make($c->enterprise, $input), $input);
    }
}
