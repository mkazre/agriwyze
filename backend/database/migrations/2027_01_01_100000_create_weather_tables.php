<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const NEW = ['weather' => 'season', 'weather.jobs' => 'm.tasks', 'weather.water' => 'season', 'weather.plant' => 'season', 'weather.ai' => 'insights.ai', 'insights.plan' => 'insights.ai', 'doctor.treat' => 'doctor', 'growth' => 'records', 'suggest' => 'batches', 'place' => 'batches'];

    public function up(): void
    {
        // One row for each rounded point on the map, shared by every farm near it. It says nothing about who asked.
        Schema::create('weather_points', function (Blueprint $t) {
            $t->string('key', 20)->primary();
            $t->longText('forecast')->nullable();
            $t->timestamp('forecast_at')->nullable();
            $t->timestamp('expires_at')->nullable();
            $t->string('modified', 60)->nullable();
            $t->longText('history')->nullable();
            $t->timestamp('history_at')->nullable();
            $t->timestamp('tried_at')->nullable();
            $t->timestamps();
        });
        Schema::table('farms', function (Blueprint $t) {
            $t->string('weather_key', 20)->nullable()->index();
            $t->string('weather_place', 120)->nullable();
        });
        // Jobs that come from the forecast. They change or go when the forecast does.
        Schema::table('tasks', function (Blueprint $t) {
            $t->string('weather_key', 80)->nullable();
            $t->index(['farm_id', 'weather_key']);
        });
        foreach (DB::table('farms')->get(['id', 'region', 'country', 'latitude', 'longitude']) as $f) {
            if ($p = App\Support\Place::point($f->region, $f->country, $f->latitude, $f->longitude)) {
                DB::table('farms')->where('id', $f->id)->update(['weather_key' => $p['key'], 'weather_place' => $p['name']]);
            }
        }
        foreach (DB::table('packages')->get(['id', 'features']) as $p) {
            $has = json_decode($p->features, true) ?: [];
            // Each new switch goes to the packages that already had what it belongs to.
            foreach (self::NEW as $new => $like) {
                if (in_array($like, $has, true)) {
                    $has[] = $new;
                }
            }
            DB::table('packages')->where('id', $p->id)->update(['features' => json_encode(array_values(array_unique($has)))]);
        }
    }

    public function down(): void
    {
        Schema::table('tasks', function (Blueprint $t) {
            $t->dropIndex(['farm_id', 'weather_key']);
            $t->dropColumn('weather_key');
        });
        Schema::table('farms', function (Blueprint $t) {
            $t->dropIndex(['weather_key']);
            $t->dropColumn(['weather_key', 'weather_place']);
        });
        Schema::dropIfExists('weather_points');
    }
};
