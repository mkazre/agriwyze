<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('farms', fn (Blueprint $t) => $t->json('market')->nullable()); // how to pay, delivery, a few words about the farm
        Schema::create('listings', function (Blueprint $t) {
            $t->id();
            $t->foreignId('farm_id')->constrained()->cascadeOnDelete();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('cycle_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('item_id')->nullable()->constrained()->nullOnDelete();
            $t->json('animals')->nullable();
            $t->string('category', 30)->index();
            $t->string('title', 120);
            $t->text('body')->nullable();
            $t->json('photos')->nullable();
            $t->string('unit', 20);
            $t->decimal('price', 12, 2);
            $t->boolean('offers')->default(true);
            $t->decimal('quantity', 12, 2); // still free to order
            $t->decimal('minimum', 12, 2)->default(1);
            $t->date('ready_on')->nullable(); // later than today: people order ahead
            $t->unsignedTinyInteger('deposit')->default(0);
            $t->boolean('pickup')->default(true);
            $t->boolean('delivery')->default(false);
            $t->decimal('delivery_fee', 10, 2)->default(0);
            $t->string('delivery_area', 200)->nullable();
            $t->string('place', 120)->nullable();
            $t->decimal('latitude', 6, 2)->nullable(); // about a kilometre, never the exact pin
            $t->decimal('longitude', 6, 2)->nullable();
            $t->boolean('proof')->default(false);
            $t->string('status', 12)->default('draft')->index();
            $t->string('hidden', 200)->nullable(); // why our team took it down
            $t->unsignedInteger('views')->default(0);
            $t->date('ends_on')->nullable();
            $t->timestamp('live_at')->nullable();
            $t->timestamps();
        });
        Schema::create('market_orders', function (Blueprint $t) {
            $t->id();
            $t->string('number', 20)->unique();
            $t->foreignId('listing_id')->constrained()->cascadeOnDelete();
            $t->foreignId('farm_id')->constrained()->cascadeOnDelete();
            $t->foreignId('buyer_id')->constrained('users')->cascadeOnDelete();
            $t->decimal('quantity', 12, 2);
            $t->decimal('price', 12, 2);
            $t->decimal('asked', 12, 2); // the price on the listing at that moment
            $t->string('turn', 6)->default('farm'); // who must answer now
            $t->string('way', 10)->default('pickup');
            $t->decimal('delivery_fee', 10, 2)->default(0);
            $t->string('address', 300)->nullable();
            $t->string('name', 120);
            $t->string('phone', 40);
            $t->date('wanted_on')->nullable();
            $t->string('note', 1000)->nullable();
            $t->unsignedTinyInteger('deposit')->default(0);
            $t->string('status', 12)->default('asked')->index();
            $t->string('paid_ref', 120)->nullable();
            $t->timestamp('paid_said_at')->nullable();
            $t->decimal('paid', 12, 2)->default(0);
            $t->string('reason', 300)->nullable();
            $t->string('problem', 1000)->nullable();
            $t->foreignId('invoice_id')->nullable()->constrained()->nullOnDelete();
            $t->timestamp('accepted_at')->nullable();
            $t->timestamp('handed_at')->nullable();
            $t->timestamp('done_at')->nullable();
            $t->timestamps();
            $t->index(['farm_id', 'status']);
            $t->index(['buyer_id', 'status']);
        });
        Schema::create('market_chats', function (Blueprint $t) {
            $t->id();
            $t->foreignId('listing_id')->constrained()->cascadeOnDelete();
            $t->foreignId('farm_id')->constrained()->cascadeOnDelete();
            $t->foreignId('buyer_id')->constrained('users')->cascadeOnDelete();
            $t->boolean('new_farm')->default(false);
            $t->boolean('new_buyer')->default(false);
            $t->boolean('blocked')->default(false);
            $t->timestamps();
            $t->unique(['listing_id', 'buyer_id']);
        });
        Schema::create('market_messages', function (Blueprint $t) {
            $t->id();
            $t->foreignId('market_chat_id')->constrained()->cascadeOnDelete();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->boolean('from_farm')->default(false);
            $t->text('body');
            $t->timestamp('created_at')->nullable();
        });
        Schema::create('market_reviews', function (Blueprint $t) {
            $t->id();
            $t->foreignId('market_order_id')->constrained()->cascadeOnDelete();
            $t->foreignId('farm_id')->constrained()->cascadeOnDelete();
            $t->foreignId('buyer_id')->constrained('users')->cascadeOnDelete();
            $t->boolean('of_farm'); // true: the buyer about the farm. false: the farm about the buyer.
            $t->unsignedTinyInteger('stars');
            $t->string('body', 600)->nullable();
            $t->string('answer', 600)->nullable();
            $t->boolean('hidden')->default(false);
            $t->timestamps();
            $t->unique(['market_order_id', 'of_farm']);
        });
        Schema::create('market_saves', function (Blueprint $t) {
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->foreignId('listing_id')->constrained()->cascadeOnDelete();
            $t->timestamp('created_at')->nullable();
            $t->primary(['user_id', 'listing_id']);
        });
        Schema::create('market_searches', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->json('filter');
            $t->timestamps();
        });
        Schema::create('market_wants', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->string('category', 30)->index();
            $t->string('title', 120);
            $t->string('body', 1000)->nullable();
            $t->decimal('quantity', 12, 2);
            $t->string('unit', 20);
            $t->decimal('price', 12, 2)->nullable();
            $t->string('place', 120)->nullable();
            $t->date('by_on')->nullable();
            $t->string('status', 10)->default('open')->index();
            $t->timestamps();
        });
        Schema::create('market_answers', function (Blueprint $t) {
            $t->foreignId('market_want_id')->constrained()->cascadeOnDelete();
            $t->foreignId('listing_id')->constrained()->cascadeOnDelete();
            $t->timestamp('created_at')->nullable();
            $t->primary(['market_want_id', 'listing_id']);
        });
        Schema::create('market_reports', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->foreignId('listing_id')->constrained()->cascadeOnDelete();
            $t->string('reason', 600);
            $t->timestamp('done_at')->nullable();
            $t->timestamps();
            $t->unique(['user_id', 'listing_id']);
        });
        Schema::create('buyers', function (Blueprint $t) {
            $t->foreignId('user_id')->primary()->constrained()->cascadeOnDelete();
            $t->string('kind', 20)->default('home');
            $t->string('business', 120)->nullable();
            $t->string('place', 120)->nullable();
            $t->string('address', 300)->nullable();
            $t->decimal('latitude', 6, 2)->nullable();
            $t->decimal('longitude', 6, 2)->nullable();
            $t->timestamp('barred_at')->nullable();
            $t->timestamps();
        });
        foreach (DB::table('packages')->get() as $p) {
            $limits = json_decode($p->limits ?? '[]', true) ?: [];
            $limits['listings'] = $p->everything ? null : (['home' => 5, 'grower' => 30][$p->slug] ?? null);
            DB::table('packages')->where('id', $p->id)->update(['features' => json_encode(array_values(array_unique([...json_decode($p->features ?? '[]', true) ?: [], 'market', 'market.books', 'market.proof']))), 'limits' => json_encode($limits)]);
        }
    }

    public function down(): void
    {
        foreach (['buyers', 'market_reports', 'market_answers', 'market_wants', 'market_searches', 'market_saves', 'market_reviews', 'market_messages', 'market_chats', 'market_orders', 'listings'] as $t) {
            Schema::dropIfExists($t);
        }
        Schema::table('farms', fn (Blueprint $t) => $t->dropColumn('market'));
    }
};
