<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('receipts', function (Blueprint $t) {
            $t->id();
            $t->foreignId('farm_id')->constrained()->cascadeOnDelete();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->json('papers');
            $t->string('mark', 64)->nullable()->index(); // of the first photo, to notice the same one again
            $t->string('status', 10)->default('queued')->index();
            $t->string('note', 300)->nullable();
            $t->json('data')->nullable();
            $t->string('error', 250)->nullable();
            $t->string('supplier', 160)->nullable();
            $t->string('number', 60)->nullable();
            $t->date('date')->nullable();
            $t->decimal('total', 14, 2)->nullable();
            $t->foreignId('invoice_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('journal_entry_id')->nullable()->constrained()->nullOnDelete();
            $t->timestamps();
        });
        foreach (DB::table('packages')->get() as $p) {
            $limits = json_decode($p->limits ?? '[]', true) ?: [];
            $limits['receipts'] = $p->everything ? null : (['home' => 15, 'grower' => 100, 'commercial' => 600][$p->slug] ?? 50);
            DB::table('packages')->where('id', $p->id)->update(['features' => json_encode(array_values(array_unique([...json_decode($p->features ?? '[]', true) ?: [], 'receipts']))), 'limits' => json_encode($limits)]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('receipts');
    }
};
