<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Every farm-owned table starts with the tenant key. */
    private function farmTable(string $name, Closure $cols): void
    {
        Schema::create($name, function (Blueprint $t) use ($cols) {
            $t->id();
            $t->foreignId('farm_id')->constrained()->cascadeOnDelete();
            $cols($t);
            $t->timestamps();
        });
    }

    public function up(): void
    {
        Schema::create('farms', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->string('country', 2)->default('ZW');
            $t->string('region')->nullable();
            $t->decimal('latitude', 9, 6)->nullable();
            $t->decimal('longitude', 9, 6)->nullable();
            $t->decimal('hectares', 12, 2)->nullable();
            $t->string('currency', 3)->default('USD');
            $t->date('books_locked_until')->nullable();
            $t->json('enterprises')->nullable();
            $t->timestamps();
        });

        Schema::create('farm_user', function (Blueprint $t) {
            $t->id();
            $t->foreignId('farm_id')->constrained()->cascadeOnDelete();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->string('role')->default('worker');
            $t->timestamps();
            $t->unique(['farm_id', 'user_id']);
        });

        // ---- Production -------------------------------------------------
        $this->farmTable('plots', function (Blueprint $t) {
            $t->string('name');
            $t->string('kind')->default('field'); // field, house, kraal, orchard, pond, store
            $t->decimal('hectares', 12, 4)->nullable();
            $t->unsignedInteger('capacity')->nullable();
            $t->string('soil_type')->nullable();
            $t->string('water_source')->nullable();
            $t->text('notes')->nullable();
        });

        $this->farmTable('cycles', function (Blueprint $t) {
            $t->string('enterprise'); // key in config/enterprises.php
            $t->string('name');
            $t->string('passport_code', 16)->unique();
            $t->boolean('passport_public')->default(false);
            $t->foreignId('plot_id')->nullable()->constrained()->nullOnDelete();
            $t->string('breed_variety')->nullable();
            $t->date('started_on');
            $t->date('expected_end_on')->nullable();
            $t->date('ended_on')->nullable();
            $t->string('status')->default('active'); // planned, active, closed
            $t->unsignedInteger('quantity')->default(0); // birds, head, fish, trees
            $t->decimal('hectares', 12, 4)->nullable();
            $t->decimal('target_yield', 14, 2)->nullable();
            $t->decimal('target_price', 14, 4)->nullable();
            $t->text('notes')->nullable();
            $t->index(['farm_id', 'enterprise', 'status']);
        });

        $this->farmTable('daily_records', function (Blueprint $t) {
            $t->foreignId('cycle_id')->constrained()->cascadeOnDelete();
            $t->uuid('client_uuid')->nullable();
            $t->date('date');
            $t->unsignedInteger('deaths')->default(0);
            $t->unsignedInteger('culls')->default(0);
            $t->decimal('feed_kg', 12, 3)->default(0);
            $t->decimal('water_l', 12, 2)->default(0);
            $t->unsignedInteger('eggs')->default(0);
            $t->unsignedInteger('eggs_broken')->default(0);
            $t->decimal('milk_l', 12, 2)->default(0);
            $t->decimal('avg_weight_kg', 10, 3)->nullable();
            $t->decimal('temp_min', 5, 1)->nullable();
            $t->decimal('temp_max', 5, 1)->nullable();
            $t->decimal('rain_mm', 7, 1)->nullable();
            $t->text('notes')->nullable();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->unique(['cycle_id', 'date']);
            $t->unique(['farm_id', 'client_uuid']);
        });

        $this->farmTable('harvests', function (Blueprint $t) {
            $t->foreignId('cycle_id')->constrained()->cascadeOnDelete();
            $t->date('date');
            $t->decimal('quantity_kg', 14, 3);
            $t->string('grade')->nullable();
            $t->decimal('loss_kg', 14, 3)->default(0);
            $t->string('loss_reason')->nullable();
            $t->text('notes')->nullable();
        });

        $this->farmTable('animals', function (Blueprint $t) {
            $t->string('tag');
            $t->string('rfid', 32)->nullable();
            $t->string('name')->nullable();
            $t->string('species');
            $t->string('breed')->nullable();
            $t->string('sex', 1)->default('F');
            $t->date('born_on')->nullable();
            $t->foreignId('dam_id')->nullable()->constrained('animals')->nullOnDelete();
            $t->foreignId('sire_id')->nullable()->constrained('animals')->nullOnDelete();
            $t->foreignId('cycle_id')->nullable()->constrained()->nullOnDelete();
            $t->string('status')->default('active'); // active, sold, dead, culled, stolen
            $t->string('brand_mark')->nullable();
            $t->text('notes')->nullable();
            $t->unique(['farm_id', 'tag']);
            $t->unique(['farm_id', 'rfid']);
        });

        $this->farmTable('animal_events', function (Blueprint $t) {
            $t->foreignId('animal_id')->constrained()->cascadeOnDelete();
            $t->uuid('client_uuid')->nullable();
            $t->date('date');
            $t->string('type'); // weight, milk, mating, pregnancy_check, birth, dip, vaccination, movement, body_condition, death, sale
            $t->decimal('value', 12, 3)->nullable();
            $t->string('detail')->nullable();
            $t->unique(['farm_id', 'client_uuid']);
            $t->index(['animal_id', 'type', 'date']);
        });

        $this->farmTable('treatments', function (Blueprint $t) {
            $t->foreignId('cycle_id')->nullable()->constrained()->cascadeOnDelete();
            $t->foreignId('animal_id')->nullable()->constrained()->cascadeOnDelete();
            $t->date('date');
            $t->string('kind')->default('medicine'); // medicine, vaccine, dip, spray
            $t->string('product');
            $t->string('active_ingredient')->nullable();
            $t->string('mode_of_action_group')->nullable();
            $t->string('dose')->nullable();
            $t->string('reason')->nullable();
            $t->unsignedInteger('withdrawal_days')->default(0);      // meat / pre-harvest interval
            $t->unsignedInteger('milk_egg_withdrawal_days')->default(0);
            $t->string('administered_by')->nullable();
            $t->string('batch_number')->nullable();
        });

        $this->farmTable('tasks', function (Blueprint $t) {
            $t->foreignId('cycle_id')->nullable()->constrained()->cascadeOnDelete();
            $t->foreignId('worker_id')->nullable();
            $t->string('title');
            $t->text('instructions')->nullable();
            $t->date('due_on');
            $t->string('priority')->default('normal');
            $t->timestamp('completed_at')->nullable();
            $t->foreignId('completed_by')->nullable()->constrained('users')->nullOnDelete();
            $t->index(['farm_id', 'completed_at', 'due_on']);
        });

        // ---- Accounting -------------------------------------------------
        $this->farmTable('accounts', function (Blueprint $t) {
            $t->string('code', 10);
            $t->string('name');
            $t->string('type'); // asset, liability, equity, income, expense
            $t->string('group')->nullable(); // cash, direct, overhead ...
            $t->boolean('active')->default(true);
            $t->unique(['farm_id', 'code']);
        });

        $this->farmTable('contacts', function (Blueprint $t) {
            $t->string('name');
            $t->string('kind')->default('customer'); // customer, supplier, both
            $t->string('phone')->nullable();
            $t->string('email')->nullable();
            $t->string('tax_number')->nullable();
            $t->string('address')->nullable();
            $t->unsignedInteger('terms_days')->default(0);
        });

        $this->farmTable('journal_entries', function (Blueprint $t) {
            $t->unsignedInteger('number');
            $t->date('date');
            $t->string('memo');
            $t->string('source_type')->nullable();
            $t->unsignedBigInteger('source_id')->nullable();
            $t->foreignId('reverses_id')->nullable()->constrained('journal_entries');
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->unique(['farm_id', 'number']);
            $t->index(['source_type', 'source_id']);
            $t->index(['farm_id', 'date']);
        });

        Schema::create('journal_lines', function (Blueprint $t) {
            $t->id();
            $t->foreignId('journal_entry_id')->constrained()->cascadeOnDelete();
            $t->foreignId('account_id')->constrained();
            $t->foreignId('cycle_id')->nullable()->constrained()->nullOnDelete();
            $t->decimal('debit', 16, 2)->default(0);
            $t->decimal('credit', 16, 2)->default(0);
            $t->string('memo')->nullable();
            $t->date('reconciled_on')->nullable();
            $t->index(['account_id', 'cycle_id']);
        });

        $this->farmTable('invoices', function (Blueprint $t) {
            $t->string('direction'); // sale, purchase
            $t->string('number');
            $t->foreignId('contact_id')->constrained();
            $t->date('date');
            $t->date('due_on');
            $t->string('currency', 3)->default('USD');
            $t->decimal('exchange_rate', 18, 8)->default(1); // base units per 1 unit of currency
            $t->string('status')->default('draft'); // draft, posted, paid, void
            $t->decimal('subtotal', 16, 2)->default(0);
            $t->decimal('tax', 16, 2)->default(0);
            $t->decimal('total', 16, 2)->default(0);
            $t->decimal('paid', 16, 2)->default(0);
            $t->text('notes')->nullable();
            $t->unique(['farm_id', 'direction', 'number']);
        });

        Schema::create('invoice_lines', function (Blueprint $t) {
            $t->id();
            $t->foreignId('invoice_id')->constrained()->cascadeOnDelete();
            $t->string('description');
            $t->decimal('quantity', 14, 3);
            $t->decimal('unit_price', 16, 4);
            $t->decimal('tax_rate', 6, 3)->default(0);
            $t->foreignId('account_id')->constrained();
            $t->foreignId('item_id')->nullable();
            $t->foreignId('cycle_id')->nullable()->constrained()->nullOnDelete();
        });

        $this->farmTable('payments', function (Blueprint $t) {
            $t->foreignId('invoice_id')->constrained();
            $t->foreignId('account_id')->constrained();
            $t->date('date');
            $t->decimal('amount', 16, 2);
            $t->decimal('exchange_rate', 18, 8)->default(1);
            $t->string('reference')->nullable();
        });

        $this->farmTable('budgets', function (Blueprint $t) {
            $t->foreignId('cycle_id')->constrained()->cascadeOnDelete();
            $t->foreignId('account_id')->constrained();
            $t->decimal('amount', 16, 2);
            $t->string('notes')->nullable();
            $t->unique(['cycle_id', 'account_id']);
        });

        $this->farmTable('fixed_assets', function (Blueprint $t) {
            $t->string('name');
            $t->date('acquired_on');
            $t->decimal('cost', 16, 2);
            $t->decimal('salvage_value', 16, 2)->default(0);
            $t->unsignedInteger('life_months');
            $t->decimal('accumulated_depreciation', 16, 2)->default(0);
            $t->date('depreciated_to')->nullable();
            $t->string('serial_number')->nullable();
        });

        $this->farmTable('valuations', function (Blueprint $t) {
            $t->foreignId('cycle_id')->constrained()->cascadeOnDelete();
            $t->date('date');
            $t->decimal('fair_value', 16, 2);
            $t->string('basis')->nullable();
        });

        $this->farmTable('exchange_rates', function (Blueprint $t) {
            $t->string('currency', 3);
            $t->date('date');
            $t->decimal('rate', 18, 8);
            $t->string('source')->nullable();
            $t->unique(['farm_id', 'currency', 'date']);
        });

        $this->farmTable('tax_rates', function (Blueprint $t) {
            $t->string('name');
            $t->decimal('rate', 6, 3);
            $t->date('effective_from');
            $t->string('notes')->nullable();
        });

        // ---- Stock and recipes ------------------------------------------
        $this->farmTable('items', function (Blueprint $t) {
            $t->string('name');
            $t->string('category')->default('feed'); // feed, seed, fertiliser, chemical, medicine, packaging, produce, fuel, other
            $t->string('unit')->default('kg');
            $t->decimal('on_hand', 16, 3)->default(0);
            $t->decimal('average_cost', 16, 6)->default(0);
            $t->decimal('reorder_level', 16, 3)->default(0);
            $t->date('expires_on')->nullable();
            $t->foreignId('expense_account_id')->nullable()->constrained('accounts')->nullOnDelete();
        });

        $this->farmTable('stock_movements', function (Blueprint $t) {
            $t->foreignId('item_id')->constrained();
            $t->foreignId('cycle_id')->nullable()->constrained()->nullOnDelete();
            $t->date('date');
            $t->string('kind'); // purchase, use, sale, adjustment, produce, consume
            $t->decimal('quantity', 16, 3); // signed
            $t->decimal('unit_cost', 16, 6);
            $t->string('note')->nullable();
        });

        $this->farmTable('recipes', function (Blueprint $t) {
            $t->string('name');
            $t->string('kind')->default('feed'); // feed, spray, fertiliser, food, remedy
            $t->foreignId('output_item_id')->nullable()->constrained('items')->nullOnDelete();
            $t->decimal('yield_quantity', 14, 3)->default(100);
            $t->string('yield_unit')->default('kg');
            $t->decimal('selling_price', 14, 4)->nullable();
            $t->text('method')->nullable();
            $t->text('safety')->nullable();
        });

        Schema::create('recipe_ingredients', function (Blueprint $t) {
            $t->id();
            $t->foreignId('recipe_id')->constrained()->cascadeOnDelete();
            $t->foreignId('item_id')->constrained();
            $t->decimal('quantity', 14, 4);
        });

        // ---- People -----------------------------------------------------
        $this->farmTable('workers', function (Blueprint $t) {
            $t->string('name');
            $t->string('phone')->nullable();
            $t->string('job')->nullable();
            $t->string('pay_basis')->default('day'); // day, month, piece
            $t->decimal('rate', 12, 2)->default(0);
            $t->boolean('active')->default(true);
        });

        $this->farmTable('work_logs', function (Blueprint $t) {
            $t->foreignId('worker_id')->constrained()->cascadeOnDelete();
            $t->foreignId('cycle_id')->nullable()->constrained()->nullOnDelete();
            $t->date('date');
            $t->decimal('units', 10, 2)->default(1);
            $t->decimal('amount', 12, 2);
            $t->string('work_done')->nullable();
            $t->boolean('posted')->default(false);
        });

        // ---- Devices ----------------------------------------------------
        $this->farmTable('devices', function (Blueprint $t) {
            $t->string('name');
            $t->string('profile'); // key in config/devices.php
            $t->string('external_id')->nullable(); // DevEUI or BLE address
            $t->string('key_hash', 64)->nullable();
            $t->foreignId('plot_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('cycle_id')->nullable()->constrained()->nullOnDelete();
            $t->decimal('battery', 6, 2)->nullable();
            $t->timestamp('last_seen_at')->nullable();
            $t->boolean('active')->default(true);
            $t->unique(['farm_id', 'external_id']);
        });

        $this->farmTable('readings', function (Blueprint $t) {
            $t->foreignId('device_id')->constrained()->cascadeOnDelete();
            $t->foreignId('cycle_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('animal_id')->nullable()->constrained()->nullOnDelete();
            $t->string('client_key', 80)->nullable();
            $t->string('metric', 40);
            $t->decimal('value', 14, 4);
            $t->string('quality')->default('measured'); // measured, indicative, suspect
            $t->timestamp('recorded_at');
            $t->unique(['device_id', 'client_key', 'metric']);
            $t->index(['device_id', 'metric', 'recorded_at']);
        });

        $this->farmTable('alert_rules', function (Blueprint $t) {
            $t->foreignId('device_id')->constrained()->cascadeOnDelete();
            $t->string('metric', 40);
            $t->string('operator', 2); // gt, lt
            $t->decimal('threshold', 14, 4);
            $t->unsignedInteger('cooldown_minutes')->default(60);
            $t->string('action')->nullable();
            $t->boolean('active')->default(true);
        });

        $this->farmTable('alerts', function (Blueprint $t) {
            $t->foreignId('alert_rule_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('cycle_id')->nullable()->constrained()->nullOnDelete();
            $t->string('level')->default('warning');
            $t->string('title');
            $t->text('body')->nullable();
            $t->timestamp('resolved_at')->nullable();
        });

        // ---- AI ---------------------------------------------------------
        $this->farmTable('diagnoses', function (Blueprint $t) {
            $t->uuid('client_uuid')->nullable();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('cycle_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('animal_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('previous_id')->nullable()->constrained('diagnoses')->nullOnDelete();
            $t->string('subject'); // plant, animal
            $t->string('species');
            $t->text('symptoms')->nullable();
            $t->json('images');
            $t->string('status')->default('queued'); // queued, running, done, failed
            $t->json('result')->nullable();
            $t->string('error')->nullable();
            $t->string('review_status')->default('unreviewed'); // unreviewed, confirmed, corrected
            $t->string('confirmed_diagnosis')->nullable();
            $t->text('review_notes')->nullable();
            $t->unique(['farm_id', 'client_uuid']);
        });

        $this->farmTable('advisor_messages', function (Blueprint $t) {
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->text('question');
            $t->longText('answer')->nullable();
        });

        $this->farmTable('ai_usages', function (Blueprint $t) {
            $t->string('feature');
            $t->string('model');
            $t->unsignedInteger('input_tokens')->default(0);
            $t->unsignedInteger('output_tokens')->default(0);
        });

        $this->farmTable('market_prices', function (Blueprint $t) {
            $t->string('product');
            $t->string('market');
            $t->date('date');
            $t->decimal('price', 14, 4);
            $t->string('unit')->default('kg');
            $t->decimal('transport_cost', 14, 4)->default(0);
            $t->decimal('expected_loss_percent', 5, 2)->default(0);
        });

        Schema::create('leads', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->string('contact');
            $t->string('farming')->nullable();
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::disableForeignKeyConstraints();
        foreach (['leads', 'market_prices', 'ai_usages', 'advisor_messages', 'diagnoses', 'alerts', 'alert_rules', 'readings', 'devices', 'work_logs', 'workers', 'recipe_ingredients', 'recipes', 'stock_movements', 'items', 'tax_rates', 'exchange_rates', 'valuations', 'fixed_assets', 'budgets', 'payments', 'invoice_lines', 'invoices', 'journal_lines', 'journal_entries', 'contacts', 'accounts', 'tasks', 'treatments', 'animal_events', 'animals', 'harvests', 'daily_records', 'cycles', 'plots', 'farm_user', 'farms'] as $t) {
            Schema::dropIfExists($t);
        }
        Schema::enableForeignKeyConstraints();
    }
};
