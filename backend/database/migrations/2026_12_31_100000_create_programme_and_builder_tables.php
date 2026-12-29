<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Features that did not exist before, and the older one that decides which packages get each. */
    private const NEW = ['health' => 'm.treatments', 'insights' => 'batches', 'insights.ai' => 'help.chat', 'builder' => 'batches', 'builder.request' => 'store'];

    public function up(): void
    {
        // The recommended programme of one batch. The farmer may change every line.
        Schema::create('programme_items', function (Blueprint $t) {
            $t->id();
            $t->foreignId('farm_id')->constrained()->cascadeOnDelete();
            $t->foreignId('cycle_id')->constrained()->cascadeOnDelete();
            $t->string('key', 40)->nullable();       // from config/health.php; empty when the farmer added it
            $t->string('title');
            $t->json('uses');                        // keys from config/medicines.php
            $t->string('mode', 8)->default('do');    // do, check, vet
            $t->string('state', 8)->default('on');   // on, off, past (due before the batch joined)
            $t->string('product')->nullable();       // what the farmer uses instead
            $t->string('dose')->nullable();          // the farmer's own amount
            $t->text('how')->nullable();
            $t->text('why')->nullable();
            $t->unsignedSmallInteger('wait_days')->nullable();
            $t->unsignedSmallInteger('milk_egg_wait_days')->nullable();
            $t->date('starts_on');
            $t->string('every', 20)->nullable();     // days, or a rhythm such as 5,4,4
            $t->date('until')->nullable();
            $t->json('months')->nullable();
            $t->unsignedInteger('done_count')->default(0);
            $t->date('last_on')->nullable();
            $t->timestamps();
            $t->index(['farm_id', 'state']);
        });
        Schema::table('tasks', function (Blueprint $t) {
            $t->foreignId('programme_item_id')->nullable()->constrained()->cascadeOnDelete();
            $t->foreignId('diagnosis_id')->nullable()->constrained()->nullOnDelete();
            $t->string('outcome', 10)->nullable();   // done, clear, skipped, before
        });
        Schema::table('treatments', function (Blueprint $t) {
            $t->foreignId('task_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('diagnosis_id')->nullable()->constrained()->nullOnDelete();
        });
        Schema::table('cycles', function (Blueprint $t) {
            $t->unsignedSmallInteger('start_age')->default(0); // days old when the batch started
            $t->timestamp('programme_at')->nullable();
        });
        Schema::table('farms', fn (Blueprint $t) => $t->string('zone', 4)->nullable()); // natural region I to V

        Schema::create('insight_reports', function (Blueprint $t) {
            $t->id();
            $t->foreignId('farm_id')->constrained()->cascadeOnDelete();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->string('theme', 20);
            $t->json('body');
            $t->timestamps();
        });
        Schema::create('designs', function (Blueprint $t) {
            $t->id();
            $t->foreignId('farm_id')->constrained()->cascadeOnDelete();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->string('enterprise');
            $t->string('name');
            $t->json('input');
            $t->string('status', 12)->default('saved'); // saved, requested, quoted, accepted, building, built, declined
            $t->string('phone', 40)->nullable();
            $t->string('place')->nullable();
            $t->text('message')->nullable();
            $t->decimal('estimate', 14, 2)->nullable();
            $t->decimal('quote', 14, 2)->nullable();
            $t->text('quote_note')->nullable();
            $t->timestamp('requested_at')->nullable();
            $t->boolean('unread')->default(false);
            $t->timestamps();
            $t->index(['status', 'requested_at']);
        });

        foreach (DB::table('packages')->get(['id', 'features', 'limits']) as $p) {
            $has = json_decode($p->features, true) ?: [];
            foreach (self::NEW as $new => $like) {
                if (in_array($like, $has, true)) {
                    $has[] = $new;
                }
            }
            $limits = json_decode($p->limits, true) ?: [];
            $limits += ['insight_reports' => isset($limits['questions']) ? max(2, (int) ($limits['questions'] / 10)) : null, 'designs' => null];
            DB::table('packages')->where('id', $p->id)->update(['features' => json_encode(array_values(array_unique($has))), 'limits' => json_encode($limits)]);
        }
        // "Do not sell" dates already on file stay as they were.
        foreach (DB::table('farms')->whereNotNull('region')->get(['id', 'region']) as $f) {
            DB::table('farms')->where('id', $f->id)->update(['zone' => App\Support\Place::zone($f->region)]);
        }
    }

    public function down(): void
    {
        throw new RuntimeException('Restore a backup instead: rolling this back would delete treatment programmes and build requests.');
    }
};
