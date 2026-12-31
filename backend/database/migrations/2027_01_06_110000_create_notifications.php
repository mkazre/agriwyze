<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('bells', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->foreignId('farm_id')->nullable()->constrained()->cascadeOnDelete();
            $t->string('topic', 20);
            $t->string('title', 190);
            $t->string('body', 600)->nullable();
            $t->string('path', 250)->nullable();
            $t->string('ref', 80)->nullable(); // the same thing is told once
            $t->timestamp('read_at')->nullable();
            $t->timestamp('created_at')->nullable()->index();
            $t->unique(['user_id', 'ref']);
            $t->index(['user_id', 'read_at']);
        });
        // Phones and browsers that may be notified.
        Schema::create('push_devices', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->string('kind', 8); // expo or web
            $t->string('hash', 64)->unique();
            $t->text('address');
            $t->string('p256dh', 120)->nullable();
            $t->string('auth', 60)->nullable();
            $t->string('name', 120)->nullable();
            $t->timestamps();
        });
        Schema::create('push_tickets', function (Blueprint $t) {
            $t->string('id', 64)->primary();
            $t->foreignId('push_device_id')->constrained()->cascadeOnDelete();
            $t->timestamp('created_at')->nullable();
        });
        Schema::table('users', fn (Blueprint $t) => $t->json('notice_prefs')->nullable());
        foreach (DB::table('packages')->get(['id', 'features']) as $p) {
            DB::table('packages')->where('id', $p->id)->update(['features' => json_encode(array_values(array_unique([...json_decode($p->features ?? '[]', true) ?: [], 'notify'])))]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('push_tickets');
        Schema::dropIfExists('push_devices');
        Schema::dropIfExists('bells');
        Schema::table('users', fn (Blueprint $t) => $t->dropColumn('notice_prefs'));
    }
};
