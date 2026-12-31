<?php

namespace Tests;

use App\Models\Farm;
use App\Models\Package;
use App\Models\User;
use App\Services\FarmSetup;
use App\Support\CurrentFarm;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    use RefreshDatabase;

    /** A farm that has finished its first questions, on the package with everything unless told otherwise. */
    protected function farm(string $email = 'owner@example.test', string $package = 'enterprise'): array
    {
        $user = User::create(['name' => 'Owner', 'email' => $email, 'password' => 'password123']);
        $user->forceFill(['level' => 3, 'email_verified_at' => now()])->save();
        $farm = app(FarmSetup::class)->create($user, ['name' => "Farm of {$email}"], Package::where('slug', $package)->firstOrFail());
        $farm->update(['onboarded_at' => now()]);

        return [$user, $farm];
    }

    protected function use(Farm $farm, string $role = 'owner'): void
    {
        app(CurrentFarm::class)->set($farm, $role);
    }
}
