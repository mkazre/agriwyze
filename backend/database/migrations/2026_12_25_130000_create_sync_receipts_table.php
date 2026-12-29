<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sync_receipts', function (Blueprint $t) {
            $t->id();
            $t->foreignId('farm_id')->constrained()->cascadeOnDelete();
            $t->uuid('uuid');
            $t->timestamp('created_at')->nullable();
            $t->unique(['farm_id', 'uuid']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sync_receipts');
    }
};
