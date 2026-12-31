<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const NEW = ['group-buy', 'trips', 'nearby', 'experts', 'farm-report', 'circles', 'lessons'];

    public function up(): void
    {
        // Buying together and sharing a trip work the same way: one farm starts it, others take a part.
        Schema::create('pools', function (Blueprint $t) {
            $t->id();
            $t->foreignId('farm_id')->constrained()->cascadeOnDelete();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->string('kind', 5); // buy, trip
            $t->string('title', 120);
            $t->text('about')->nullable();
            $t->string('unit', 20);
            $t->decimal('goal', 12, 2); // buy: the smallest order that gets the price. trip: how much fits
            $t->decimal('own', 12, 2)->default(0); // the part of the farm that started it
            $t->decimal('price', 12, 2)->nullable(); // buy: for each unit
            $t->decimal('alone', 12, 2)->nullable(); // buy: price when bought alone
            $t->decimal('cost', 12, 2)->nullable(); // trip: the whole trip
            $t->string('place', 160);
            $t->string('to_place', 160)->nullable();
            $t->decimal('latitude', 9, 5)->nullable();
            $t->decimal('longitude', 9, 5)->nullable();
            $t->date('closes_on');
            $t->date('on_day');
            $t->string('phone', 40);
            $t->string('pay', 500)->nullable();
            $t->string('status', 6)->default('open')->index(); // open, set, done, off
            $t->timestamps();
        });
        Schema::create('pool_joins', function (Blueprint $t) {
            $t->id();
            $t->foreignId('pool_id')->constrained()->cascadeOnDelete();
            $t->foreignId('farm_id')->constrained()->cascadeOnDelete();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->decimal('quantity', 12, 2);
            $t->string('note', 300)->nullable();
            $t->string('phone', 40);
            $t->boolean('paid')->default(false);
            $t->timestamps();
            $t->unique(['pool_id', 'farm_id']);
        });
        Schema::create('pool_notes', function (Blueprint $t) {
            $t->id();
            $t->foreignId('pool_id')->constrained()->cascadeOnDelete();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->string('body', 1000);
            $t->timestamps();
        });

        Schema::table('farms', fn (Blueprint $t) => $t->boolean('share_signs')->default(true));
        Schema::create('nearby_warnings', function (Blueprint $t) {
            $t->id();
            $t->foreignId('farm_id')->constrained()->cascadeOnDelete();
            $t->string('what', 120);
            $t->string('subject', 8);
            $t->string('kinds', 120)->nullable();
            $t->unsignedSmallInteger('km');
            $t->boolean('mine')->default(false);
            $t->date('last_on');
            $t->timestamps();
            $t->unique(['farm_id', 'what']);
        });

        Schema::create('experts', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $t->string('kind', 12); // vet, agronomist, other
            $t->string('name', 120);
            $t->string('licence', 80)->nullable();
            $t->text('about');
            $t->string('skills', 300)->nullable();
            $t->string('languages', 120)->nullable();
            $t->string('phone', 40);
            $t->string('place', 160);
            $t->decimal('latitude', 9, 5)->nullable();
            $t->decimal('longitude', 9, 5)->nullable();
            $t->unsignedSmallInteger('km')->default(60);
            $t->decimal('visit_price', 10, 2)->nullable();
            $t->decimal('call_price', 10, 2)->nullable();
            $t->string('pay', 500)->nullable();
            $t->string('status', 8)->default('asked')->index(); // asked, on, away, off
            $t->string('answer', 300)->nullable();
            $t->timestamps();
        });
        Schema::create('bookings', function (Blueprint $t) {
            $t->id();
            $t->foreignId('farm_id')->constrained()->cascadeOnDelete();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->foreignId('expert_id')->constrained()->cascadeOnDelete();
            $t->string('way', 5); // visit, call
            $t->string('about', 2000);
            $t->foreignId('diagnosis_id')->nullable()->constrained('diagnoses')->nullOnDelete();
            $t->dateTime('at');
            $t->decimal('price', 10, 2)->nullable();
            $t->string('phone', 40);
            $t->boolean('share')->default(false);
            $t->string('status', 8)->default('asked')->index(); // asked, agreed, declined, off, done
            $t->text('report')->nullable();
            $t->date('again_on')->nullable();
            $t->unsignedTinyInteger('stars')->nullable();
            $t->string('review', 500)->nullable();
            $t->timestamps();
        });
        Schema::create('booking_notes', function (Blueprint $t) {
            $t->id();
            $t->foreignId('booking_id')->constrained()->cascadeOnDelete();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->string('body', 1000);
            $t->timestamps();
        });

        Schema::create('farm_reports', function (Blueprint $t) {
            $t->id();
            $t->foreignId('farm_id')->constrained()->cascadeOnDelete();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->string('kind', 10); // loan, insurance
            $t->string('code', 24)->unique();
            $t->json('data');
            $t->string('mark', 64);
            $t->date('until');
            $t->unsignedInteger('views')->default(0);
            $t->timestamp('stopped_at')->nullable();
            $t->timestamps();
        });

        Schema::create('circles', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->string('kind', 7); // savings, coop
            $t->string('name', 120);
            $t->string('place', 160)->nullable();
            $t->text('rules')->nullable();
            $t->decimal('share', 12, 2)->nullable(); // what each member puts in each time
            $t->string('every', 8)->default('month'); // week, month
            $t->decimal('rate', 6, 2)->default(0); // interest on loans, percent a month
            $t->string('code', 10)->unique();
            $t->timestamp('closed_at')->nullable();
            $t->timestamps();
        });
        Schema::create('circle_people', function (Blueprint $t) {
            $t->id();
            $t->foreignId('circle_id')->constrained()->cascadeOnDelete();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->string('name', 120);
            $t->string('phone', 40)->nullable();
            $t->string('role', 10)->default('member'); // chair, treasurer, secretary, member
            $t->string('state', 6)->default('in'); // asked, in, left
            $t->timestamps();
            $t->unique(['circle_id', 'user_id']);
        });
        Schema::create('circle_entries', function (Blueprint $t) {
            $t->id();
            $t->foreignId('circle_id')->constrained()->cascadeOnDelete();
            $t->foreignId('person_id')->nullable()->constrained('circle_people')->cascadeOnDelete();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->string('kind', 8);
            $t->decimal('amount', 14, 2);
            $t->decimal('interest', 14, 2)->default(0);
            $t->decimal('quantity', 14, 2)->nullable();
            $t->string('unit', 20)->nullable();
            $t->date('on_day');
            $t->date('due_on')->nullable();
            $t->string('note', 300)->nullable();
            $t->timestamp('void_at')->nullable();
            $t->string('void_why', 200)->nullable();
            $t->timestamps();
            $t->index(['circle_id', 'on_day']);
        });
        Schema::create('circle_meetings', function (Blueprint $t) {
            $t->id();
            $t->foreignId('circle_id')->constrained()->cascadeOnDelete();
            $t->dateTime('at');
            $t->string('place', 160)->nullable();
            $t->text('notes')->nullable();
            $t->json('came')->nullable();
            $t->timestamps();
        });

        Schema::create('lesson_passes', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->string('lesson', 40);
            $t->unsignedTinyInteger('best')->default(0);
            $t->unsignedSmallInteger('tries')->default(0);
            $t->string('name', 120)->nullable();
            $t->string('code', 16)->nullable()->unique();
            $t->timestamp('passed_at')->nullable();
            $t->timestamps();
            $t->unique(['user_id', 'lesson']);
        });

        foreach (DB::table('packages')->get() as $p) {
            $limits = json_decode($p->limits ?? '[]', true) ?: [];
            $limits['pools'] = $p->everything ? null : (['home' => 3, 'grower' => 15][$p->slug] ?? null);
            $limits['farm_reports'] = $p->everything ? null : (['home' => 1, 'grower' => 5][$p->slug] ?? null);
            DB::table('packages')->where('id', $p->id)->update(['features' => json_encode(array_values(array_unique([...json_decode($p->features ?? '[]', true) ?: [], ...self::NEW]))), 'limits' => json_encode($limits)]);
        }
    }

    public function down(): void
    {
        foreach (['lesson_passes', 'circle_meetings', 'circle_entries', 'circle_people', 'circles', 'farm_reports', 'booking_notes', 'bookings', 'experts', 'nearby_warnings', 'pool_notes', 'pool_joins', 'pools'] as $t) {
            Schema::dropIfExists($t);
        }
        Schema::table('farms', fn (Blueprint $t) => $t->dropColumn('share_signs'));
    }
};
