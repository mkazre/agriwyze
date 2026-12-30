<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // Each new switch goes to the packages that already had what it belongs to.
    private const NEW = ['soil' => 'feeding', 'satellite' => 'm.plots', 'fires' => 'weather', 'prices' => 'm.market-prices', 'rates' => 'm.exchange-rates'];

    public function up(): void
    {
        Schema::create('live_data', function (Blueprint $t) {
            $t->string('key', 80)->primary();
            $t->longText('data')->nullable();
            $t->timestamp('fetched_at')->nullable();
            $t->timestamp('tried_at')->nullable();
            $t->timestamps();
        });
        Schema::table('plots', function (Blueprint $t) {
            $t->decimal('latitude', 10, 7)->nullable();
            $t->decimal('longitude', 10, 7)->nullable();
        });
        foreach (DB::table('packages')->get(['id', 'features', 'limits', 'everything']) as $p) {
            $has = json_decode($p->features, true) ?: [];
            foreach (self::NEW as $new => $like) {
                if (in_array($like, $has, true)) {
                    $has[] = $new;
                }
            }
            $limits = json_decode($p->limits ?? '[]', true) ?: [];
            // As many pinned fields as the package allows fields.
            $limits += ['pins' => $limits['m.plots'] ?? null];
            DB::table('packages')->where('id', $p->id)->update(['features' => json_encode(array_values(array_unique($has))), 'limits' => json_encode($limits ?: new stdClass)]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('live_data');
        Schema::table('plots', fn (Blueprint $t) => $t->dropColumn(['latitude', 'longitude']));
    }
};
