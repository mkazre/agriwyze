<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('stored_files', function (Blueprint $t) {
            $t->id();
            $t->string('path', 190)->unique();
            $t->foreignId('farm_id')->nullable()->index();
            $t->unsignedInteger('bytes')->default(0);
            $t->boolean('away')->default(false)->index(); // at the photo storage
            $t->boolean('here')->default(true);           // still on this server too
            $t->timestamp('away_at')->nullable();
            $t->timestamp('created_at')->nullable();
        });
        // Photos from before this list existed.
        foreach (['community', 'scans', 'products', 'prescriptions'] as $folder) {
            foreach (Storage::allFiles($folder) as $f) {
                DB::table('stored_files')->insertOrIgnore(['path' => $f, 'bytes' => Storage::size($f), 'created_at' => now()]);
            }
        }
        Schema::table('users', function (Blueprint $t) {
            $t->timestamp('terms_at')->nullable();
            $t->string('phone', 40)->nullable();
        });
        // People who were here before we asked keep their emails.
        DB::table('users')->whereNull('email_verified_at')->update(['email_verified_at' => now()]);
    }

    public function down(): void
    {
        Schema::dropIfExists('stored_files');
        Schema::table('users', fn (Blueprint $t) => $t->dropColumn(['terms_at', 'phone']));
    }
};
