<?php

namespace App\Support;

use App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

/**
 * Record modules for the admin panel. Each entry gets a searchable list, forms,
 * validation, CSV export and tenant checks from ModuleController.
 *
 * Field: [name, label, type, rules, options]. Types: text, textarea, number,
 * date, check, select (options = [value => label]) and relation (options = model class).
 */
class Modules
{
    public static function all(): array
    {
        $req = 'required|string|max:255';
        $opt = 'nullable|string|max:255';
        $num = 'nullable|numeric|min:0|max:999999999';
        $note = ['notes', 'Notes', 'textarea', 'nullable|string|max:5000'];
        $sel = fn (string ...$v) => array_combine($v, array_map(fn ($x) => ucfirst(str_replace('_', ' ', $x)), $v));
        $m = fn ($label, $area, $model, $columns, $fields, $order = 'id', $more = []) => compact('label', 'area', 'model', 'columns', 'fields', 'order') + $more;
        $species = $sel('cattle', 'goat', 'sheep', 'pig', 'rabbit', 'poultry', 'donkey', 'other');
        $cycle = ['cycle_id', 'Cycle', 'relation', 'nullable', Models\Cycle::class];
        $needCycle = ['cycle_id', 'Cycle', 'relation', 'required', Models\Cycle::class];

        return [
            'plots' => $m('Fields and houses', 'production', Models\Plot::class, ['name', 'kind', 'hectares', 'capacity', 'soil_type'], [
                ['name', 'Name', 'text', $req], ['kind', 'Type', 'select', 'required', $sel('field', 'house', 'kraal', 'orchard', 'pond', 'greenhouse', 'store')],
                ['hectares', 'Hectares', 'number', $num], ['capacity', 'Animal capacity', 'number', 'nullable|integer|min:0'],
                ['soil_type', 'Soil', 'select', 'nullable', $sel('sand', 'sandy_loam', 'loam', 'clay_loam', 'clay', 'other')],
                ['water_source', 'Water source', 'text', $opt], $note], 'name'),
            'animals' => $m('Animal register', 'production', Models\Animal::class, ['tag', 'name', 'species', 'breed', 'sex', 'born_on', 'status', 'cycle.name'], [
                ['tag', 'Ear tag', 'text', 'required|string|max:60'], ['rfid', 'Electronic ID', 'text', 'nullable|string|max:32'], ['name', 'Name', 'text', $opt],
                ['species', 'Species', 'select', 'required', $species], ['breed', 'Breed', 'text', $opt], ['sex', 'Sex', 'select', 'required', ['F' => 'Female', 'M' => 'Male']],
                ['born_on', 'Born on', 'date', 'nullable|date|before_or_equal:today'], ['dam_id', 'Mother', 'relation', 'nullable', Models\Animal::class], ['sire_id', 'Father', 'relation', 'nullable', Models\Animal::class],
                ['cycle_id', 'Herd', 'relation', 'nullable', Models\Cycle::class], ['brand_mark', 'Brand mark', 'text', $opt],
                ['status', 'Status', 'select', 'required', $sel('active', 'sold', 'dead', 'culled', 'stolen')], $note], 'tag', ['unique' => ['tag', 'rfid']]),
            'animal-events' => $m('Animal events', 'production', Models\AnimalEvent::class, ['date', 'animal.tag', 'type', 'value', 'detail'], [
                ['animal_id', 'Animal', 'relation', 'required', Models\Animal::class], ['date', 'Date', 'date', 'required|date|before_or_equal:today'],
                ['type', 'Event', 'select', 'required', $sel('weight', 'milk', 'mating', 'pregnancy_check', 'birth', 'dip', 'vaccination', 'body_condition', 'movement', 'death', 'sale')],
                ['value', 'Value (kg, L or score)', 'number', $num], ['detail', 'Details', 'text', $opt]], '-date', ['saved' => self::animalEvent(...)]),
            'treatments' => $m('Treatment history', 'production', Models\Treatment::class, ['date', 'kind', 'product', 'cycle.name', 'animal.tag', 'withdrawal_days'], [
                ['date', 'Date', 'date', 'required|date|before_or_equal:today'], ['kind', 'Type', 'select', 'required', $sel('medicine', 'vaccine', 'dip', 'spray', 'fertiliser')], $cycle, ['animal_id', 'Animal', 'relation', 'nullable', Models\Animal::class],
                ['product', 'Product', 'text', $req], ['active_ingredient', 'Active ingredient', 'text', $opt], ['mode_of_action_group', 'Resistance group (IRAC, FRAC, HRAC)', 'text', $opt], ['dose', 'Dose given', 'text', $opt], ['reason', 'Reason', 'text', $opt],
                ['withdrawal_days', 'Withdrawal or pre-harvest days', 'number', 'required|integer|min:0|max:365'], ['milk_egg_withdrawal_days', 'Milk or egg withdrawal days', 'number', 'required|integer|min:0|max:365'],
                ['administered_by', 'Given by', 'text', $opt], ['batch_number', 'Product batch number', 'text', $opt], ['item_id', 'Take it from stock', 'relation', 'nullable', Models\Item::class], ['item_quantity', 'Amount taken from stock', 'number', 'nullable|numeric|min:0']], '-date', ['saving' => function (array $d) {
                    if (empty($d['cycle_id']) && empty($d['animal_id'])) {
                        throw ValidationException::withMessages(['cycle_id' => 'Choose a cycle or an animal, so the withdrawal period protects the right sale.']);
                    }

                    return app(\App\Services\Links::class)->treating($d);
                }, 'saved' => fn ($t) => app(\App\Services\Links::class)->treated($t)]),
            'tasks' => $m('Tasks', 'production', Models\Task::class, ['due_on', 'title', 'cycle.name', 'worker.name', 'priority', 'completed_at'], [
                ['title', 'Task', 'text', $req], ['instructions', 'Instructions', 'textarea', 'nullable|string|max:5000'], ['due_on', 'Due', 'date', 'required|date'], ['priority', 'Priority', 'select', 'required', $sel('normal', 'high', 'low')], $cycle, ['worker_id', 'Worker', 'relation', 'nullable', Models\Worker::class]], 'due_on'),
            'reminders' => $m('Reminders', 'production', Models\Reminder::class, ['time', 'title', 'repeat', 'cycle.name', 'starts_on', 'ends_on', 'active'], [
                ['title', 'Remind me to', 'text', $req], ['details', 'Details', 'textarea', 'nullable|string|max:3000'], ['time', 'Time', 'time', 'required|date_format:H:i'], ['repeat', 'Repeat', 'select', 'required', ['once' => 'Once', 'daily' => 'Every day', 'weekly' => 'Every week', 'monthly' => 'Every month', 'yearly' => 'Every year']],
                ['starts_on', 'From', 'date', 'required|date'], ['ends_on', 'Until', 'date', 'nullable|date|after_or_equal:starts_on'], $cycle, ['active', 'On', 'check', 'boolean']], 'time'),
            'harvests' => $m('Harvests', 'production', Models\Harvest::class, ['date', 'cycle.name', 'quantity_kg', 'grade', 'loss_kg', 'loss_reason'], [
                $needCycle, ['date', 'Date', 'date', 'required|date|before_or_equal:today'], ['quantity_kg', 'Saleable quantity (kg)', 'number', 'required|numeric|min:0'], ['grade', 'Grade', 'text', $opt],
                ['loss_kg', 'Loss (kg)', 'number', 'required|numeric|min:0'], ['loss_reason', 'Reason for loss', 'select', 'nullable', $sel('pests', 'disease', 'overripe', 'damage', 'theft', 'weather', 'other')], ['item_id', 'Put it into this stock item', 'relation', 'nullable', Models\Item::class], $note], '-date', ['saved' => fn ($h) => app(\App\Services\Links::class)->harvested($h)]),
            'market-prices' => $m('Market prices', 'production', Models\MarketPrice::class, ['date', 'product', 'market', 'price', 'unit', 'transport_cost', 'net_price'], [
                ['product', 'Product', 'text', $req], ['market', 'Market or buyer', 'text', $req], ['date', 'Date', 'date', 'required|date'], ['price', 'Price', 'number', 'required|numeric|min:0'], ['unit', 'Unit', 'text', 'required|string|max:20'],
                ['transport_cost', 'Transport per unit', 'number', 'required|numeric|min:0'], ['expected_loss_percent', 'Expected loss %', 'number', 'required|numeric|min:0|max:100']], '-date'),
            'items' => $m('Stock items', 'stock', Models\Item::class, ['name', 'category', 'on_hand', 'unit', 'average_cost', 'reorder_level', 'expires_on'], [
                ['name', 'Name', 'text', $req], ['category', 'Category', 'select', 'required', $sel('feed', 'seed', 'fertiliser', 'chemical', 'medicine', 'packaging', 'fuel', 'produce', 'other')], ['unit', 'Unit', 'text', 'required|string|max:20'],
                ['reorder_level', 'Reorder level', 'number', 'required|numeric|min:0'], ['expires_on', 'Expires on', 'date', 'nullable|date'], ['active_ingredient', 'Active ingredient (medicine or chemical)', 'text', $opt], ['withdrawal_days', 'Days before meat or crop may be sold', 'number', 'nullable|integer|min:0|max:365'], ['milk_egg_withdrawal_days', 'Days before milk or eggs may be sold', 'number', 'nullable|integer|min:0|max:365'], ['expense_account_id', 'Cost account when used', 'relation', 'nullable', Models\Account::class]], 'name'),
            'recipes' => $m('Recipes', 'stock', Models\Recipe::class, ['name', 'kind', 'yield_quantity', 'yield_unit', 'batch_cost', 'selling_price'], [
                ['name', 'Name', 'text', $req], ['kind', 'Type', 'select', 'required', $sel('feed', 'spray', 'fertiliser', 'food', 'remedy')], ['output_item_id', 'Makes this stock item', 'relation', 'nullable', Models\Item::class],
                ['yield_quantity', 'One batch makes', 'number', 'required|numeric|min:0.001'], ['yield_unit', 'Unit', 'text', 'required|string|max:20'], ['selling_price', 'Selling price per unit', 'number', $num],
                ['method', 'Method', 'textarea', 'nullable|string|max:10000'], ['safety', 'Safety', 'textarea', 'nullable|string|max:5000']], 'name', ['open' => '/admin/recipes/']),
            'workers' => $m('Workers', 'people', Models\Worker::class, ['name', 'job', 'phone', 'pay_basis', 'rate', 'active'], [
                ['name', 'Name', 'text', $req], ['job', 'Job', 'text', $opt], ['phone', 'Phone', 'text', 'nullable|string|max:40'], ['pay_basis', 'Paid by', 'select', 'required', ['day' => 'Day', 'month' => 'Month', 'piece' => 'Piece']], ['rate', 'Rate', 'number', 'required|numeric|min:0'], ['active', 'Active', 'check', 'boolean']], 'name',
                ['deletable' => fn ($w) => ! $w->logs()->where('posted', true)->exists()]),
            'work-logs' => $m('Work log', 'people', Models\WorkLog::class, ['date', 'worker.name', 'cycle.name', 'work_done', 'units', 'amount', 'posted'], [
                ['worker_id', 'Worker', 'relation', 'required', Models\Worker::class], $cycle, ['date', 'Date', 'date', 'required|date|before_or_equal:today'], ['units', 'Days or pieces', 'number', 'required|numeric|min:0.01'], ['work_done', 'Work done', 'text', $opt]], '-date', [
                    'saving' => fn (array $d) => $d + ['amount' => round($d['units'] * Models\Worker::findOrFail($d['worker_id'])->rate, 2)],
                    'editable' => fn ($l) => ! $l->posted, 'deletable' => fn ($l) => ! $l->posted]),
            'contacts' => $m('Customers and suppliers', 'finance', Models\Contact::class, ['name', 'kind', 'phone', 'email', 'terms_days'], [
                ['name', 'Name', 'text', $req], ['kind', 'Type', 'select', 'required', $sel('customer', 'supplier', 'both')], ['phone', 'Phone', 'text', 'nullable|string|max:40'], ['email', 'Email', 'text', 'nullable|email'], ['tax_number', 'Tax number', 'text', $opt], ['address', 'Address', 'text', $opt], ['terms_days', 'Days to pay', 'number', 'required|integer|min:0|max:365']], 'name'),
            'accounts' => $m('Chart of accounts', 'finance', Models\Account::class, ['code', 'name', 'type', 'group', 'active'], [
                ['code', 'Code', 'text', 'required|string|max:10'], ['name', 'Name', 'text', $req], ['type', 'Type', 'select', 'required', $sel('asset', 'liability', 'equity', 'income', 'expense')],
                ['group', 'Group', 'select', 'nullable', $sel('cash', 'receivable', 'payable', 'inventory', 'fixed', 'biological', 'tax', 'payroll', 'loan', 'capital', 'sales', 'other', 'fair_value', 'fx', 'direct', 'overhead')], ['active', 'Active', 'check', 'boolean']], 'code',
                ['unique' => ['code'], 'deletable' => fn ($a) => ! isset(config('farm.chart_of_accounts')[$a->code]), 'updating' => function ($a, array $d) {
                    if (isset(config('farm.chart_of_accounts')[$a->code]) && [$a->code, $a->type, $a->group] !== [$d['code'], $d['type'], $d['group']]) {
                        throw ValidationException::withMessages(['code' => 'This is a system account. You can rename it, but not change its code, type or group.']);
                    }
                }]),
            'budgets' => $m('Budgets', 'finance', Models\Budget::class, ['cycle.name', 'account.name', 'amount', 'notes'], [
                $needCycle, ['account_id', 'Account', 'relation', 'required', Models\Account::class], ['amount', 'Amount', 'number', 'required|numeric|min:0'], ['notes', 'Notes', 'text', $opt]]),
            'exchange-rates' => $m('Exchange rates', 'finance', Models\ExchangeRate::class, ['date', 'currency', 'rate', 'source'], [
                ['currency', 'Currency code', 'text', 'required|string|size:3|uppercase'], ['date', 'Date', 'date', 'required|date'], ['rate', 'Value of 1 unit in your base currency', 'number', 'required|numeric|gt:0'], ['source', 'Source', 'text', $opt]], '-date'),
            'tax-rates' => $m('Tax rates', 'finance', Models\TaxRate::class, ['name', 'rate', 'effective_from', 'notes'], [
                ['name', 'Name', 'text', $req], ['rate', 'Rate %', 'number', 'required|numeric|min:0|max:100'], ['effective_from', 'From', 'date', 'required|date'], ['notes', 'Notes', 'text', $opt]], '-effective_from'),
            'alert-rules' => $m('Alert rules', 'devices', Models\AlertRule::class, ['device.name', 'metric', 'operator', 'threshold', 'action', 'active'], [
                ['device_id', 'Device', 'relation', 'required', Models\Device::class], ['metric', 'Reading', 'select', 'required', array_map(fn ($x) => $x[0], config('devices.metrics'))], ['operator', 'When', 'select', 'required', ['gt' => 'Above', 'lt' => 'Below']], ['threshold', 'Limit', 'number', 'required|numeric'],
                ['cooldown_minutes', 'Minutes between alerts', 'number', 'required|integer|min:1'], ['action', 'What to do', 'text', $opt], ['active', 'Active', 'check', 'boolean']]),
        ];
    }

    /** Keeps the animal's status in step with a death or sale. */
    private static function animalEvent(Model $event): void
    {
        $status = ['death' => 'dead', 'sale' => 'sold'][$event->type] ?? null;
        if ($status && $event->animal->status === 'active') {
            $event->animal->update(['status' => $status]);
            app(\App\Services\Links::class)->left($event->animal, $event->type, $event->date->toDateString());
        }
    }

    public static function label(?Model $m): string
    {
        return match (true) {
            $m === null => '',
            $m instanceof Models\Account => "{$m->code} {$m->name}",
            $m instanceof Models\Animal => trim("{$m->tag} {$m->name}"),
            default => (string) $m->name,
        };
    }
}
