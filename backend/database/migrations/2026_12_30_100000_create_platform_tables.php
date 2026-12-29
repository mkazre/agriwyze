<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Subscriptions, instances on their own address, onboarding, payments, the store and extra accounting. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('farms', function (Blueprint $t) {
            $t->string('subdomain', 40)->nullable()->unique();
            $t->string('kind', 12)->default('farm'); // farm, or platform for our own company
            $t->timestamp('onboarded_at')->nullable();
            $t->unsignedBigInteger('storage_bytes')->default(0);
        });
        Schema::table('users', function (Blueprint $t) {
            $t->boolean('is_super')->default(false);
            $t->unsignedTinyInteger('level')->default(1); // 1 basics, 2 growing, 3 everything
            $t->json('journey')->nullable(); // tour position, tools opened, tools introduced
        });

        Schema::create('packages', function (Blueprint $t) {
            $t->id();
            $t->string('name', 60);
            $t->string('slug', 60)->unique();
            $t->string('tagline', 160)->nullable();
            $t->text('description')->nullable();
            $t->decimal('price_month', 12, 2)->default(0);
            $t->decimal('price_year', 12, 2)->default(0);
            $t->unsignedSmallInteger('trial_days')->default(14);
            $t->unsignedSmallInteger('grace_days')->default(7);
            $t->boolean('public')->default(true);
            $t->boolean('highlight')->default(false);
            $t->boolean('everything')->default(false); // includes features added later
            $t->unsignedInteger('sort')->default(0);
            $t->json('features');
            $t->json('limits'); // key => number, null = no limit
            $t->timestamps();
        });

        Schema::create('subscriptions', function (Blueprint $t) {
            $t->id();
            $t->foreignId('farm_id')->unique()->constrained()->cascadeOnDelete();
            $t->foreignId('package_id')->constrained();
            $t->string('interval', 5)->default('month'); // month, year
            $t->decimal('price', 12, 2)->default(0);     // what this customer agreed to
            $t->timestamp('trial_ends_at')->nullable();
            $t->timestamp('period_start')->nullable();
            $t->timestamp('period_end')->nullable();     // null with free = never ends
            $t->boolean('free')->default(false);
            $t->boolean('cancelled')->default(false);
            $t->timestamp('suspended_at')->nullable();
            $t->string('suspended_reason')->nullable();
            $t->foreignId('next_package_id')->nullable()->constrained('packages')->nullOnDelete();
            $t->string('next_interval', 5)->nullable();
            $t->json('features')->nullable(); // exceptions for this customer: key => bool
            $t->json('limits')->nullable();   // exceptions for this customer: key => number or null
            $t->string('last_notice', 40)->nullable();
            $t->timestamps();
        });

        Schema::create('login_tokens', function (Blueprint $t) {
            $t->id();
            $t->string('kind', 8); // enter, code
            $t->string('hash', 64)->index();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->foreignId('farm_id')->nullable()->constrained()->cascadeOnDelete();
            $t->boolean('remember')->default(false);
            $t->unsignedTinyInteger('attempts')->default(0);
            $t->timestamp('expires_at');
            $t->timestamps();
        });

        Schema::create('platform_settings', function (Blueprint $t) {
            $t->string('key', 60)->primary();
            $t->text('value')->nullable();
        });

        Schema::create('suppliers', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->string('contact_person')->nullable();
            $t->string('email')->nullable();
            $t->string('phone', 40)->nullable();
            $t->string('licence')->nullable();
            $t->decimal('commission_percent', 5, 2)->default(10);
            $t->decimal('member_discount', 5, 2)->default(0);
            $t->decimal('partner_fee', 12, 2)->default(0);
            $t->string('partner_interval', 5)->default('year');
            $t->date('partner_until')->nullable();
            $t->boolean('active')->default(true);
            $t->text('notes')->nullable();
            $t->timestamps();
        });

        Schema::create('products', function (Blueprint $t) {
            $t->id();
            $t->foreignId('supplier_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('item_id')->nullable()->constrained('items')->nullOnDelete(); // stock item in our own books
            $t->string('sku', 40)->unique();
            $t->string('name');
            $t->string('brand')->nullable();
            $t->string('category', 20)->index();
            $t->string('species')->nullable();
            $t->text('description')->nullable();
            $t->string('image')->nullable();
            $t->decimal('pack_size', 12, 3)->default(1);
            $t->string('pack_unit', 20)->default('unit');
            $t->decimal('price', 12, 2);           // before tax
            $t->decimal('member_price', 12, 2)->nullable();
            $t->decimal('tax_rate', 6, 3)->default(0);
            $t->string('fulfilment', 10)->default('own'); // own, supplier
            $t->unsignedInteger('supplier_stock')->nullable();
            $t->boolean('white_label')->default(false);
            $t->boolean('prescription')->default(false);
            $t->string('active_ingredient')->nullable();
            $t->unsignedSmallInteger('withdrawal_days')->default(0);
            $t->unsignedSmallInteger('milk_egg_withdrawal_days')->default(0);
            $t->string('feed_key', 40)->nullable(); // matches a feed in config/feeding.php
            $t->boolean('active')->default(true);
            $t->timestamps();
        });

        Schema::create('cart_items', function (Blueprint $t) {
            $t->id();
            $t->foreignId('farm_id')->constrained()->cascadeOnDelete();
            $t->foreignId('product_id')->constrained()->cascadeOnDelete();
            $t->unsignedInteger('quantity');
            $t->timestamps();
            $t->unique(['farm_id', 'product_id']);
        });

        Schema::create('orders', function (Blueprint $t) {
            $t->id();
            $t->string('number', 20)->unique();
            $t->foreignId('farm_id')->constrained();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->string('status', 12)->default('placed'); // placed, paid, packed, shipped, delivered, cancelled
            $t->string('contact_name');
            $t->string('phone', 40);
            $t->text('address');
            $t->string('paid_from', 10)->default('1010');
            $t->string('prescription_file')->nullable();
            $t->string('prescription_status', 10)->nullable(); // waiting, approved, refused
            $t->decimal('subtotal', 14, 2);
            $t->decimal('discount', 14, 2)->default(0);
            $t->decimal('tax', 14, 2)->default(0);
            $t->decimal('total', 14, 2);
            $t->string('tracking')->nullable();
            $t->unsignedBigInteger('hq_invoice_id')->nullable();
            $t->unsignedBigInteger('farm_invoice_id')->nullable();
            $t->timestamps();
        });

        Schema::create('order_lines', function (Blueprint $t) {
            $t->id();
            $t->foreignId('order_id')->constrained()->cascadeOnDelete();
            $t->foreignId('product_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('supplier_id')->nullable()->constrained()->nullOnDelete();
            $t->string('name');
            $t->string('fulfilment', 10);
            $t->unsignedInteger('quantity');
            $t->decimal('unit_price', 12, 2);
            $t->decimal('tax_rate', 6, 3)->default(0);
            $t->decimal('net', 14, 2);
            $t->decimal('tax', 14, 2);
            $t->decimal('commission', 14, 2)->default(0); // ours, on supplier-delivered lines
        });

        Schema::create('supplier_payouts', function (Blueprint $t) {
            $t->id();
            $t->foreignId('supplier_id')->constrained();
            $t->decimal('amount', 14, 2);
            $t->date('date');
            $t->string('reference')->nullable();
            $t->timestamps();
        });

        Schema::create('charges', function (Blueprint $t) {
            $t->id();
            $t->string('reference', 20)->unique();
            $t->string('purpose', 12); // subscription, order, partner
            $t->foreignId('farm_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('order_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('supplier_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('package_id')->nullable()->constrained()->nullOnDelete();
            $t->string('interval', 5)->nullable();
            $t->string('description');
            $t->decimal('net', 14, 2);
            $t->decimal('tax', 14, 2)->default(0);
            $t->decimal('amount', 14, 2);
            $t->string('gateway', 10)->nullable(); // paynow, manual, test
            $t->string('status', 10)->default('pending'); // pending, review, paid, cancelled, refunded
            $t->string('payer_reference')->nullable();
            $t->string('gateway_reference')->nullable();
            $t->text('poll_url')->nullable();
            $t->timestamp('paid_at')->nullable();
            $t->timestamps();
            $t->index(['farm_id', 'purpose', 'status']);
        });

        // Money received for a period is earned day by day, not on the day it is paid.
        Schema::create('revenue_schedules', function (Blueprint $t) {
            $t->id();
            $t->foreignId('charge_id')->constrained()->cascadeOnDelete();
            $t->foreignId('farm_id')->nullable()->constrained()->nullOnDelete();
            $t->string('account', 10);
            $t->decimal('amount', 14, 2);
            $t->decimal('recognised', 14, 2)->default(0);
            $t->date('starts_on');
            $t->date('ends_on');
            $t->timestamps();
        });

        Schema::create('tickets', function (Blueprint $t) {
            $t->id();
            $t->foreignId('farm_id')->constrained()->cascadeOnDelete();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->string('subject', 160);
            $t->text('context')->nullable();      // the instruction and the AI chat it came from
            $t->string('status', 20)->default('open')->index(); // open, answered, closed
            $t->boolean('unread')->default(false); // there is an answer the person has not seen
            $t->timestamps();
        });

        Schema::create('ticket_messages', function (Blueprint $t) {
            $t->id();
            $t->foreignId('ticket_id')->constrained()->cascadeOnDelete();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->boolean('staff')->default(false);
            $t->text('body');
            $t->string('photo')->nullable();
            $t->timestamps();
        });

        Schema::create('help_messages', function (Blueprint $t) {
            $t->id();
            $t->foreignId('farm_id')->constrained()->cascadeOnDelete();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->uuid('thread')->index();
            $t->text('instruction');
            $t->text('question');
            $t->text('answer');
            $t->timestamps();
        });

        // ---- Accounting for farms and for us --------------------------------
        Schema::create('recurring_invoices', function (Blueprint $t) {
            $t->id();
            $t->foreignId('farm_id')->constrained()->cascadeOnDelete();
            $t->foreignId('invoice_id')->constrained()->cascadeOnDelete(); // copied each time
            $t->string('every', 8)->default('month'); // week, month, quarter, year
            $t->date('next_on');
            $t->date('ends_on')->nullable();
            $t->boolean('post')->default(false);
            $t->boolean('active')->default(true);
            $t->string('problem')->nullable();
            $t->timestamps();
        });
        Schema::create('bank_lines', function (Blueprint $t) {
            $t->id();
            $t->foreignId('farm_id')->constrained()->cascadeOnDelete();
            $t->foreignId('account_id')->constrained();
            $t->date('date');
            $t->string('description');
            $t->decimal('amount', 16, 2);
            $t->string('hash', 64);
            $t->foreignId('journal_line_id')->nullable()->constrained()->nullOnDelete();
            $t->boolean('ignored')->default(false);
            $t->timestamps();
            $t->unique(['account_id', 'hash']);
        });
        Schema::table('payments', fn (Blueprint $t) => $t->string('kind', 8)->default('payment')); // payment, credit
        Schema::table('journal_entries', fn (Blueprint $t) => $t->string('memo_kind', 10)->nullable()); // cash = typed in by a person
        Schema::table('invoice_lines', fn (Blueprint $t) => $t->decimal('unit_price', 18, 8)->change());

        // ---- Links between modules ------------------------------------------
        Schema::table('cycles', fn (Blueprint $t) => $t->foreignId('feed_item_id')->nullable()->constrained('items')->nullOnDelete());
        Schema::table('daily_records', fn (Blueprint $t) => $t->decimal('feed_issued_kg', 12, 3)->default(0));
        Schema::table('harvests', fn (Blueprint $t) => $t->foreignId('item_id')->nullable()->constrained()->nullOnDelete());
        Schema::table('treatments', function (Blueprint $t) {
            $t->foreignId('item_id')->nullable()->constrained()->nullOnDelete();
            $t->decimal('item_quantity', 12, 3)->nullable();
        });
        Schema::table('items', function (Blueprint $t) {
            $t->string('active_ingredient')->nullable();
            $t->unsignedSmallInteger('withdrawal_days')->default(0);
            $t->unsignedSmallInteger('milk_egg_withdrawal_days')->default(0);
            $t->foreignId('product_id')->nullable()->constrained()->nullOnDelete();
        });

        App\Support\Starter::packages();
        $top = DB::table('packages')->where('everything', true)->value('id');
        foreach (DB::table('farms')->get(['id', 'name']) as $f) {
            DB::table('farms')->where('id', $f->id)->update(['subdomain' => App\Support\Instance::freeName($f->name), 'onboarded_at' => now()]);
            DB::table('subscriptions')->insert(['farm_id' => $f->id, 'package_id' => $top, 'free' => true, 'created_at' => now(), 'updated_at' => now()]);
        }
        // People who already know the product keep every tool in view.
        DB::table('users')->update(['level' => 3]);
        foreach (DB::table('communities')->whereNotNull('topic')->get(['id', 'topic']) as $c) {
            DB::table('communities')->where('id', $c->id)->update(['icon' => config("enterprises.types.{$c->topic}.icon", 'sprout')]);
        }
    }

    public function down(): void
    {
        throw new RuntimeException('Restore a backup instead: rolling this back would delete payments and orders.');
    }
};
