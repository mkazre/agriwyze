<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** What a person sees, has opened and has finished is kept for each farm, and so are the communities they follow. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('farm_user', function (Blueprint $t) {
            $t->unsignedTinyInteger('level')->nullable();
            $t->json('journey')->nullable();
        });
        foreach (DB::table('users')->get(['id', 'level', 'journey']) as $u) {
            DB::table('farm_user')->where('user_id', $u->id)->update(['level' => $u->level, 'journey' => $u->journey]);
        }
        Schema::create('community_farm', function (Blueprint $t) {
            $t->id();
            $t->foreignId('community_id')->constrained()->cascadeOnDelete();
            $t->foreignId('farm_id')->constrained()->cascadeOnDelete();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->unique(['community_id', 'farm_id', 'user_id']);
        });
        foreach (DB::table('community_user')->join('farm_user', 'farm_user.user_id', '=', 'community_user.user_id')->get(['community_id', 'farm_id', 'community_user.user_id']) as $r) {
            DB::table('community_farm')->insertOrIgnore((array) $r);
        }
        foreach (DB::table('packages')->get() as $p) {
            DB::table('packages')->where('id', $p->id)->update(['features' => json_encode(array_values(array_unique([...json_decode($p->features ?? '[]', true) ?: [], 'farms.add'])))]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('community_farm');
        Schema::table('farm_user', fn (Blueprint $t) => $t->dropColumn(['level', 'journey']));
    }
};
