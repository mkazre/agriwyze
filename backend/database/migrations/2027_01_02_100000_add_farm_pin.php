<?php

use App\Models\Farm;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('farms', fn (Blueprint $t) => $t->string('street', 200)->nullable());
        // Knowing where the farm is helps everyone, so every package starts with it.
        foreach (DB::table('packages')->get() as $p) {
            DB::table('packages')->where('id', $p->id)->update(['features' => json_encode(array_values(array_unique([...json_decode($p->features ?? '[]', true) ?: [], 'map'])))]);
        }
        // Farms that already have coordinates get the name of the nearest place.
        foreach (Farm::whereNotNull('latitude')->whereNotNull('longitude')->get() as $f) {
            $p = App\Support\Place::point($f->region, $f->country, $f->latitude, $f->longitude);
            DB::table('farms')->where('id', $f->id)->update(['weather_key' => $p['key'], 'weather_place' => $p['name']]);
        }
    }

    public function down(): void
    {
        Schema::table('farms', fn (Blueprint $t) => $t->dropColumn('street'));
    }
};
