<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // What people said or typed, and the records it was turned into.
        Schema::create('spokens', function (Blueprint $t) {
            $t->id();
            $t->foreignId('farm_id')->constrained()->cascadeOnDelete();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->string('source', 10)->default('app'); // app, whatsapp
            $t->string('voice', 200)->nullable(); // deleted as soon as it is written down
            $t->text('words')->nullable();
            $t->json('items')->nullable();
            $t->string('answer', 500)->nullable();
            $t->string('status', 10)->default('queued');
            $t->string('error', 250)->nullable();
            $t->timestamps();
            $t->index(['farm_id', 'user_id', 'status']);
        });
        Schema::create('wa_messages', function (Blueprint $t) {
            $t->id();
            $t->string('wa_id', 190)->nullable()->unique();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('farm_id')->nullable()->constrained()->cascadeOnDelete();
            $t->string('number', 20)->index();
            $t->string('way', 3); // in, out
            $t->string('kind', 12)->default('text');
            $t->text('body')->nullable();
            $t->string('media', 190)->nullable();
            $t->string('status', 12)->nullable();
            $t->string('error', 200)->nullable();
            $t->timestamps();
            $t->index(['farm_id', 'way', 'created_at']);
        });
        Schema::table('users', function (Blueprint $t) {
            $t->string('wa_number', 20)->nullable()->unique();
            $t->unsignedBigInteger('wa_farm_id')->nullable();
            $t->timestamp('wa_seen_at')->nullable();
        });
        foreach (DB::table('packages')->get() as $p) {
            $limits = json_decode($p->limits ?? '[]', true) ?: [];
            $limits['says'] = $p->everything ? null : (['home' => 60, 'grower' => 400][$p->slug] ?? null);
            $limits['wa_messages'] = $p->everything ? null : (['home' => 60, 'grower' => 500][$p->slug] ?? 2000);
            DB::table('packages')->where('id', $p->id)->update(['features' => json_encode(array_values(array_unique([...json_decode($p->features ?? '[]', true) ?: [], 'say', 'whatsapp']))), 'limits' => json_encode($limits)]);
        }
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $t) {
            $t->dropUnique(['wa_number']);
            $t->dropColumn(['wa_number', 'wa_farm_id', 'wa_seen_at']);
        });
        Schema::dropIfExists('wa_messages');
        Schema::dropIfExists('spokens');
    }
};
