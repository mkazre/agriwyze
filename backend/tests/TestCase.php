<?php

namespace Tests;

use App\Models\Farm;
use App\Models\User;
use App\Services\FarmSetup;
use App\Support\CurrentFarm;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    use RefreshDatabase;

    protected function farm(string $email = 'owner@example.test'): array
    {
        $user = User::create(['name' => 'Owner', 'email' => $email, 'password' => 'password123']);
        $farm = app(FarmSetup::class)->create($user, ['name' => "Farm of {$email}"]);

        return [$user, $farm];
    }

    protected function use(Farm $farm, string $role = 'owner'): void
    {
        app(CurrentFarm::class)->set($farm, $role);
    }
}
