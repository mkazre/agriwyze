<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('farms', function (Blueprint $t) {
            $t->string('purpose')->default('both');       // home, market, both
            $t->string('experience')->default('new');     // new, experienced
        });
        Schema::table('cycles', fn (Blueprint $t) => $t->json('feed_plan')->nullable());
        Schema::table('users', function (Blueprint $t) {
            $t->string('community_name', 60)->nullable(); // shown to other farmers instead of the account name
            $t->boolean('is_staff')->default(false);      // platform moderators
        });

        Schema::create('reminders', function (Blueprint $t) {
            $t->id();
            $t->foreignId('farm_id')->constrained()->cascadeOnDelete();
            $t->foreignId('cycle_id')->nullable()->constrained()->cascadeOnDelete();
            $t->string('title');
            $t->text('details')->nullable();
            $t->string('time', 5)->default('07:00');
            $t->string('repeat')->default('daily'); // once, daily, weekly, monthly, yearly
            $t->date('starts_on');
            $t->date('ends_on')->nullable();
            $t->boolean('active')->default(true);
            $t->string('source')->default('own');   // own, feeding
            $t->timestamps();
            $t->index(['farm_id', 'active']);
        });
        Schema::create('reminder_ticks', function (Blueprint $t) {
            $t->id();
            $t->foreignId('reminder_id')->constrained()->cascadeOnDelete();
            $t->date('date');
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->timestamp('created_at')->nullable();
            $t->unique(['reminder_id', 'date']);
        });

        // ---- Communities are shared by every farm, so they carry no farm_id ----
        Schema::create('communities', function (Blueprint $t) {
            $t->id();
            $t->string('slug', 80)->unique();
            $t->string('name', 80);
            $t->string('icon', 16)->default('sprout');
            $t->string('topic')->nullable(); // key in config/enterprises.php
            $t->string('about', 500)->nullable();
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
        });
        Schema::create('community_user', function (Blueprint $t) {
            $t->id();
            $t->foreignId('community_id')->constrained()->cascadeOnDelete();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->boolean('moderator')->default(false);
            $t->boolean('banned')->default(false);
            $t->timestamps();
            $t->unique(['community_id', 'user_id']);
        });
        Schema::create('posts', function (Blueprint $t) {
            $t->id();
            $t->foreignId('community_id')->constrained()->cascadeOnDelete();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->uuid('client_uuid')->nullable();
            $t->string('kind')->default('experience'); // question, experience, photo, tip
            $t->text('body');
            $t->json('photos')->nullable();
            $t->timestamp('hidden_at')->nullable();
            $t->timestamps();
            $t->unique(['user_id', 'client_uuid']);
            $t->index(['community_id', 'hidden_at', 'id']);
        });
        Schema::create('comments', function (Blueprint $t) {
            $t->id();
            $t->foreignId('post_id')->constrained()->cascadeOnDelete();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->text('body');
            $t->timestamp('hidden_at')->nullable();
            $t->timestamps();
        });
        Schema::create('post_helpful', function (Blueprint $t) {
            $t->id();
            $t->foreignId('post_id')->constrained()->cascadeOnDelete();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->unique(['post_id', 'user_id']);
        });
        Schema::create('reports', function (Blueprint $t) {
            $t->id();
            $t->string('target');  // post, comment
            $t->unsignedBigInteger('target_id');
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->string('reason');
            $t->timestamp('resolved_at')->nullable();
            $t->timestamps();
            $t->unique(['target', 'target_id', 'user_id']);
        });
        Schema::create('user_blocks', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->foreignId('blocked_id')->constrained('users')->cascadeOnDelete();
            $t->unique(['user_id', 'blocked_id']);
        });
    }

    public function down(): void
    {
        foreach (['user_blocks', 'reports', 'post_helpful', 'comments', 'posts', 'community_user', 'communities', 'reminder_ticks', 'reminders'] as $table) {
            Schema::dropIfExists($table);
        }
        Schema::table('users', fn (Blueprint $t) => $t->dropColumn(['community_name', 'is_staff']));
        Schema::table('cycles', fn (Blueprint $t) => $t->dropColumn('feed_plan'));
        Schema::table('farms', fn (Blueprint $t) => $t->dropColumn(['purpose', 'experience']));
    }
};
