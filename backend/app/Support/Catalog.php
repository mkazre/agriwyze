<?php

namespace App\Support;

use App\Models;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * Everything a package can switch on or off, or limit. Farm types, record lists,
 * calculators, reports, devices and roles are read from their own definitions, so
 * a new one appears here, and in the package form, by itself.
 */
class Catalog
{
    public const REPORTS = ['profit-and-loss' => 'Profit and loss', 'balance-sheet' => 'Balance sheet', 'cash-flow' => 'Cash flow', 'trial-balance' => 'Trial balance', 'enterprise-margins' => 'Margin by batch', 'receivables' => 'Who owes me', 'payables' => 'Whom I owe', 'vat' => 'VAT', 'general-ledger' => 'General ledger'];

    /** @return array<string, array<string, string>> group => [key => label] */
    public static function features(): array
    {
        $modules = Modules::all();
        $list = fn (array $areas) => collect($modules)->filter(fn ($m) => in_array($m['area'], $areas, true))->mapWithKeys(fn ($m, $k) => ["m.$k" => $m['label']])->all();

        return [
            'Everyday farming' => ['health' => 'Treatment programme with doses and reminders', 'builder' => 'Farm builder', 'builder.request' => 'Ask us to build it', 'batches' => 'Start and run batches', 'say' => 'Record by speaking or typing a sentence', 'whatsapp' => 'Messages and records on WhatsApp', 'records' => 'Daily records', 'passport' => 'Public batch passport', 'dip-plan' => '5-4-4 dipping plan', 'feeding' => 'Feeding guides', 'feeding.plan' => 'Save a feeding plan with reminders', 'season' => 'Farming year', 'season.tasks' => 'Add season jobs to tasks', 'growth' => 'Expected weight, feed, water and eggs for the age', 'suggest' => 'Suggested recipes, stock, budgets and other entries', 'place' => 'What suits your area', 'map' => 'Address search and map pin for the farm'] + $list(['production']),
            'Emails' => ['mail.daily' => 'Morning plan by email', 'mail.timed' => 'Reminder emails at their time', 'mail.evening' => 'Evening check of open jobs by email', 'mail.alerts' => 'Warnings by email', 'mail.weekly' => 'Weekly farm report by email', 'notify' => 'Notifications on phones and browsers'],
            'Weather' => ['weather' => 'Forecast, warnings and rain season (master switch)', 'weather.jobs' => 'Jobs from the forecast on the daily list', 'weather.water' => 'Spray clock, watering and good days', 'weather.plant' => 'When to plant, and harvest on rain alone', 'weather.ai' => 'AI weather plan'],
            'Your own land and prices' => ['soil' => 'Soil and lime at the pin', 'satellite' => 'Fields from above (satellite pictures)', 'fires' => 'Fires near the farm', 'prices' => 'Food prices by town, and the best months to sell', 'rates' => 'Daily exchange rates, filled in on invoices'],
            'Doctor and adviser' => ['insights' => 'Insights from your records', 'insights.ai' => 'AI insight reports', 'insights.plan' => 'Put an AI plan on the job list', 'doctor' => 'Doctor photo scans', 'doctor.treat' => 'Start a treatment from a scan, with reminders', 'doctor.review' => 'Vet or lab check on scans', 'advisor' => 'Profit adviser questions', 'advisor.plan' => 'AI profit plan', 'help.chat' => 'Ask Agriwyze AI on every help icon'],
            'Community' => ['community' => 'Read communities', 'community.post' => 'Post and comment', 'community.create' => 'Start communities'],
            'Stock and recipes' => ['stock' => 'Stock overview', 'stock.move' => 'Use and adjust stock', 'recipes.mix' => 'Mix a recipe', 'ration' => 'Ration optimiser'] + $list(['stock']),
            'Money' => ['finance' => 'Money section (master switch)', 'finance.cash' => 'Money in and out', 'receipts' => 'Read receipts from a photo', 'sales' => 'Sales invoices', 'purchases' => 'Purchase bills', 'credit-notes' => 'Credit notes', 'recurring' => 'Repeating invoices', 'journal' => 'Journal', 'reconcile' => 'Reconcile', 'bank-import' => 'Bank statement import and matching', 'assets' => 'Assets, wages and valuations', 'forecast' => 'Cash forecast', 'multi-currency' => 'Foreign currency invoices'] + $list(['finance']),
            'Reports' => collect(self::REPORTS)->mapWithKeys(fn ($l, $k) => ["report.$k" => $l])->all(),
            'Team and devices' => ['team' => 'Invite people'] + $list(['people', 'devices']) + ['devices' => 'Devices and readings'],
            'Roles you can give' => collect(config('farm.roles'))->keys()->mapWithKeys(fn ($r) => ["role.$r" => ucfirst($r)])->all(),
            'Device types' => collect(config('devices.profiles'))->mapWithKeys(fn ($d, $k) => ["device.$k" => $d['name']])->all(),
            'Together' => ['group-buy' => 'Buy together with other farms', 'trips' => 'Share transport', 'nearby' => 'Warnings of disease near the farm', 'experts' => 'Book a vet or agronomist', 'farm-report' => 'Report for a loan or insurance', 'circles' => 'Savings groups and co-ops', 'courses' => 'All farming courses included, with nothing extra to pay'],
            'Market' => ['market' => 'Sell animals and produce to buyers', 'market.proof' => 'Show buyers proof from the records', 'market.books' => 'Write market sales in the accounts'],
            'Store' => ['store' => 'Shop in the online store', 'store.books' => 'Put deliveries into stock and accounts'],
            'Everywhere' => ['farms.add' => 'Add another farm', 'mobile' => 'Phone app', 'export' => 'Export to CSV'],
            'Calculators' => ['tools' => 'Calculators (master switch)'] + collect(Tools::all())->mapWithKeys(fn ($t, $k) => ["tool.$k" => $t['name']])->all(),
            'What they can farm' => collect(config('enterprises.types'))->mapWithKeys(fn ($t, $k) => ["farm.$k" => $t['name']])->all(),
        ];
    }

    public static function keys(): array
    {
        return array_merge(...array_map('array_keys', array_values(self::features())));
    }

    public static function label(string $key): string
    {
        return array_merge(...array_values(self::features()))[$key] ?? self::limits()[$key]['label'] ?? $key;
    }

    /**
     * Limits. "model" ones are enforced whenever such a record is created, however it
     * is created. The others are checked where they apply, through Access::need().
     *
     * @return array<string, array{group: string, label: string, per: string, model?: string, where?: \Closure, when?: \Closure}>
     */
    public static function limits(): array
    {
        $l = fn ($group, $label, $per = 'now', $model = null, $where = null, $when = null) => compact('group', 'label', 'per', 'model', 'where', 'when');
        $out = [
            'users' => $l('Team', 'People with access'),
            'batches' => $l('Farming', 'Batches running at once', 'now', Models\Cycle::class, fn ($q) => $q->where('status', 'active'), fn ($m) => ($m->status ?? 'active') === 'active'),
            'batch_size' => $l('Farming', 'Animals in one batch', 'each'),
            'hectares' => $l('Farming', 'Hectares on the farm', 'each'),
            'records' => $l('Farming', 'Daily records', 'month', Models\DailyRecord::class),
            'scans' => $l('AI', 'Doctor scans', 'month', Models\Diagnosis::class),
            'questions' => $l('AI', 'Adviser questions', 'month', Models\AdvisorMessage::class),
            'insight_reports' => $l('AI', 'AI insight reports and weather plans', 'month', Models\InsightReport::class),
            'pins' => $l('Farming', 'Fields pinned on the map'),
            'designs' => $l('Farming', 'Saved building plans', 'now', Models\Design::class),
            'help_questions' => $l('AI', 'Questions to Agriwyze AI in help', 'month', Models\HelpMessage::class),
            'ai_tokens' => $l('AI', 'AI tokens', 'month'),
            'storage_mb' => $l('AI', 'Photo storage (MB)'),
            'posts' => $l('Community', 'Community posts', 'month'),
            'sales' => $l('Money', 'Sales invoices', 'month', Models\Invoice::class, fn ($q) => $q->where('direction', 'sale'), fn ($m) => $m->direction === 'sale'),
            'purchases' => $l('Money', 'Purchase bills', 'month', Models\Invoice::class, fn ($q) => $q->where('direction', 'purchase'), fn ($m) => $m->direction === 'purchase'),
            'cash_entries' => $l('Money', 'Money in and out entries', 'month'),
            'recurring' => $l('Money', 'Repeating invoices', 'now', Models\RecurringInvoice::class, fn ($q) => $q->where('active', true)),
            'bank_lines' => $l('Money', 'Imported bank lines', 'month', Models\BankLine::class),
            'assets' => $l('Money', 'Assets', 'now', Models\FixedAsset::class),
            'devices' => $l('Devices', 'Devices', 'now', Models\Device::class, fn ($q) => $q->where('active', true)),
            'readings' => $l('Devices', 'Device readings', 'month', Models\Reading::class),
            'says' => $l('AI', 'Records by voice or sentence', 'month', Models\Spoken::class),
            'wa_messages' => $l('Farming', 'WhatsApp messages from us', 'month'),
            'receipts' => $l('AI', 'Receipts read', 'month', Models\Receipt::class),
            'pools' => $l('Market', 'Group orders and trips you start, open at once'),
            'farm_reports' => $l('Money', 'Loan and insurance reports', 'month', Models\FarmReport::class),
            'listings' => $l('Market', 'Things for sale at once'),
            'tickets' => $l('Help', 'Help tickets', 'month'),
            'orders' => $l('Store', 'Store orders', 'month'),
            'store_discount' => $l('Store', 'Store discount (%)', 'value'),
        ];
        $monthly = ['animal-events', 'treatments', 'harvests', 'market-prices', 'work-logs', 'exchange-rates'];
        $now = [
            'animals' => fn ($q) => $q->where('status', 'active'), 'tasks' => fn ($q) => $q->whereNull('completed_at'), 'reminders' => fn ($q) => $q->where('active', true), 'workers' => fn ($q) => $q->where('active', true),
            'accounts' => fn ($q) => $q->whereNotIn('code', array_map('strval', array_keys(config('farm.chart_of_accounts')))),
        ];
        foreach (Modules::all() as $k => $m) {
            $out["m.$k"] = $l(['production' => 'Farming', 'stock' => 'Stock', 'finance' => 'Money', 'people' => 'Team', 'devices' => 'Devices'][$m['area']], $m['label'].($k === 'accounts' ? ' you add' : ''), in_array($k, $monthly, true) ? 'month' : 'now', $m['model'], $now[$k] ?? null);
        }

        return $out;
    }

    /** Route (without the api/v1 prefix) => feature. null = open to every subscriber. {x} is filled from the address. */
    private const ROUTES = [
        'admin' => null, 'admin/welcome' => null, 'admin/start' => null, 'admin/journey' => null, 'admin/billing' => null, 'admin/billing/cancel' => null,
        'admin/settings' => null, 'admin/emails' => null, 'admin/notifications' => null, 'admin/bell/{id}' => null, 'admin/say' => 'say', 'admin/say/{id}' => 'say', 'admin/say/{id}/drop' => 'say', 'admin/whatsapp' => 'whatsapp', 'admin/whatsapp/connect' => 'whatsapp', 'admin/whatsapp/leave' => null, 'admin/receipts' => 'receipts', 'admin/receipts/{id}' => 'receipts', 'admin/receipts/{id}/photo/{n}' => 'receipts', 'admin/receipts/{id}/{do}' => 'receipts', 'admin/market' => 'market', 'admin/market/new' => 'market', 'admin/market/how' => 'market', 'admin/market/orders' => 'market', 'admin/market/orders/{id}' => 'market', 'admin/market/orders/{id}/{do}' => 'market', 'admin/market/chats' => 'market', 'admin/market/chats/{id}' => 'market', 'admin/market/wanted' => 'market', 'admin/market/wanted/{id}' => 'market', 'admin/market/{id}' => 'market', 'admin/market/{id}/{do}' => 'market', 'admin/emails/sample' => null, 'admin/settings/users' => 'team', 'admin/farms' => null, 'POST admin/farms' => 'farms.add', 'admin/farms/{id}/open' => null, 'farms' => null, 'POST farms' => 'farms.add', 'admin/place' => null, 'admin/place/find' => 'map', 'place' => null, 'place/find' => 'map', 'admin/alerts/{id}/resolve' => null, 'admin/support' => null, 'admin/support/{id}' => null, 'admin/support/{id}/photo/{message}' => null, 'support' => null, 'support/{id}' => null, 'support/{id}/photo/{message}' => null, 'admin/help' => null, 'admin/help/ask' => 'help.chat', 'help' => null, 'help/ask' => 'help.chat',
        'admin/group-buying' => 'group-buy', 'admin/group-buying/new' => 'group-buy', 'admin/group-buying/{id}' => 'group-buy', 'admin/group-buying/{id}/{do}' => 'group-buy', 'admin/trips' => 'trips', 'admin/trips/new' => 'trips', 'admin/trips/{id}' => 'trips', 'admin/trips/{id}/{do}' => 'trips', 'admin/nearby' => 'nearby', 'POST admin/nearby' => null, 'admin/experts' => 'experts', 'admin/experts/{id}' => 'experts', 'admin/bookings/{id}' => 'experts', 'admin/bookings/{id}/{do}' => 'experts', 'admin/farm-report' => 'farm-report', 'admin/farm-report/{id}' => 'farm-report', 'admin/farm-report/{id}/stop' => 'farm-report', 'admin/groups' => 'circles', 'admin/groups/join' => 'circles', 'admin/groups/{id}' => 'circles', 'admin/groups/{id}/entries' => 'circles', 'admin/groups/{id}/entries/{entry}' => 'circles', 'admin/groups/{id}/people/{person?}' => 'circles', 'admin/groups/{id}/meetings/{meeting?}' => 'circles', 'admin/guide' => null, 'admin/guide/{key}' => null, 'admin/lessons' => null, 'admin/lessons/course/{course}' => null, 'admin/lessons/buy/{what}' => null, 'admin/lessons/{key}' => null,
        'admin/enterprises' => 'batches', 'admin/enterprises/{type}' => 'batches', 'admin/cycles' => 'batches', 'admin/cycles/{id}' => 'batches', 'admin/cycles/{id}/record' => 'records', 'admin/cycles/{id}/dip-plan' => 'dip-plan',
        'admin/tasks/{id}/done' => 'm.tasks', 'admin/reminders/{id}/done' => 'm.reminders',
        'admin/health' => 'health', 'admin/health/{id}' => 'health', 'admin/doctor/{id}/treat' => ['doctor', 'health', 'doctor.treat'], 'admin/information' => null, 'information' => null,
        'admin/weather' => 'weather', 'weather' => 'weather', 'admin/land/pin' => null, 'land/pin' => null,
        'admin/soil' => 'soil', 'admin/satellite' => 'satellite', 'admin/fires' => 'fires', 'admin/prices' => 'prices', 'admin/rates' => 'rates', 'live/{part}' => '{part}',
        'admin/insights' => 'insights', 'POST admin/insights' => 'insights.ai', 'admin/insights/{id}' => 'insights.ai', 'admin/insights/{id}/plan' => ['insights.ai', 'insights.plan'],
        'admin/builder' => 'builder', 'admin/builder/{type}' => 'builder', 'admin/designs/{id}' => 'builder',
        'health' => 'health', 'health/{id}' => 'health', 'scans/{id}/treat' => ['doctor', 'health', 'doctor.treat'], 'insights' => 'insights', 'POST insights' => 'insights.ai', 'builder' => 'builder', 'builder/{type}' => 'builder',
        'admin/feeding/{type?}' => 'feeding', 'POST admin/feeding/{type}' => 'feeding.plan', 'admin/season/{month?}' => 'season', 'POST admin/season/{month}' => 'season.tasks',
        'admin/community' => 'community', 'POST admin/community' => 'community.create', 'admin/community/name' => 'community', 'admin/community/c/{slug}' => 'community', 'POST admin/community/c/{slug}' => 'community.post', 'admin/community/c/{slug}/join' => 'community',
        'admin/community/post/{id}' => 'community', 'admin/community/post/{id}/comment' => 'community.post', 'admin/community/post/{id}/helpful' => 'community', 'admin/community/{target}/{id}/report' => 'community', 'admin/community/{target}/{id}/{action}' => 'community', 'admin/community/block/{id}' => 'community',
        'admin/doctor' => 'doctor', 'admin/doctor/{id}' => 'doctor', 'admin/doctor/{id}/photo/{n}' => 'doctor', 'admin/doctor/{id}/review' => 'doctor.review', 'admin/doctor/{id}/retry' => 'doctor',
        'admin/advisor' => 'advisor', 'admin/advisor/plan' => 'advisor.plan',
        'admin/stock' => 'stock', 'POST admin/stock' => 'stock.move', 'admin/recipes/{id}' => 'm.recipes', 'admin/recipes/{id}/ingredients' => 'm.recipes', 'admin/recipes/{id}/produce' => 'recipes.mix', 'admin/ration' => 'ration',
        'admin/tools/{key?}' => ['tools', 'tool.{key}'], 'admin/devices' => 'devices', 'admin/devices/{id}' => 'devices',
        'admin/finance' => 'finance', 'admin/finance/cash' => 'finance.cash', 'admin/finance/invoices/{direction}' => '{direction}s', 'admin/finance/invoices/{direction}/new' => '{direction}s', 'admin/finance/invoice/{id}' => 'finance', 'admin/finance/invoice/{id}/{action}' => 'finance',
        'admin/finance/invoice/{id}/credit' => 'credit-notes', 'admin/finance/invoice/{id}/repeat' => 'recurring', 'admin/finance/recurring' => 'recurring', 'admin/finance/recurring/{id}' => 'recurring',
        'admin/finance/journal' => 'journal', 'admin/finance/journal/{id}/reverse' => 'journal', 'admin/finance/reports/{name}' => 'report.{name}', 'admin/finance/reconcile' => 'reconcile', 'admin/finance/bank' => 'bank-import', 'admin/finance/bank/{id}' => 'bank-import',
        'admin/finance/forecast' => 'forecast', 'admin/finance/assets' => 'assets', 'admin/finance/assets/{action}' => 'assets',
        'admin/m/{key}' => 'm.{key}', 'admin/m/{key}/export' => ['m.{key}', 'export'], 'admin/m/{key}/new' => 'm.{key}', 'admin/m/{key}/suggested' => ['m.{key}', 'suggest'], 'admin/m/{key}/{id}' => 'm.{key}', 'admin/m/{key}/{id?}' => 'm.{key}',
        'admin/store' => 'store', 'admin/store/p/{id}' => 'store', 'admin/store/cart' => 'store', 'admin/store/feeding' => ['store', 'feeding'], 'admin/store/checkout' => 'store', 'admin/store/orders' => 'store', 'admin/store/orders/{number}' => 'store', 'admin/store/orders/{number}/{action}' => 'store',
        // Phone app
        'logout' => null, 'bootstrap' => null, 'journey' => null, 'welcome' => null, 'sync' => null, 'animals/{code}' => 'm.animals', 'tools' => 'tools', 'tools/{key}' => ['tools', 'tool.{key}'], 'feeding/{type}' => 'feeding', 'POST feeding/{type}' => 'feeding.plan',
        'communities' => 'community', 'communities/{slug}' => 'community', 'POST communities/{slug}' => 'community.post', 'communities/{slug}/join' => 'community', 'posts/{id}' => 'community', 'posts/{id}/comment' => 'community.post', 'posts/{id}/helpful' => 'community', '{target}/{id}/report' => 'community', '{target}/{id}/delete' => 'community', 'block/{id}' => 'community',
        'devices' => 'devices', 'scans' => 'doctor', 'scans/{id}' => 'doctor', 'ask' => 'advisor', 'enterprises' => 'batches', 'cycles' => 'batches',
        'store' => 'store', 'store/cart' => 'store', 'store/orders' => 'store',
    ];

    /** What the phone may send in its offline queue, and the feature each belongs to. */
    public const SYNC = ['record' => 'records', 'task' => 'm.tasks', 'reminder' => 'm.reminders', 'animal_event' => 'm.animal-events', 'money' => 'finance.cash', 'reading' => 'devices'];

    /** @return array{0: bool, 1: list<string>} whether the route is known, and the features it needs */
    public static function forRoute(string $method, string $uri, array $values = []): array
    {
        $uri = Str::after($uri, 'api/v1/');
        $method = $method === 'HEAD' ? 'GET' : $method;
        $rule = array_key_exists("$method $uri", self::ROUTES) ? "$method $uri" : $uri;
        if (! array_key_exists($rule, self::ROUTES)) {
            return [false, []];
        }
        $needs = [];
        foreach ((array) self::ROUTES[$rule] as $f) {
            if (preg_match('/\{(\w+)\}/', $f, $m)) {
                if (! isset($values[$m[1]])) {
                    continue; // an optional part that was left out
                }
                $f = str_replace($m[0], (string) $values[$m[1]], $f);
            }
            $needs[] = $f;
        }

        return [true, $needs];
    }

    public static function forRequest(Request $r): array
    {
        [$known, $needs] = self::forRoute($r->method(), $r->route()->uri(), $r->route()->parameters());
        if (($r->is('api/*') && ! $r->is('api/v1/logout')) || $r->attributes->get('phone')) {
            $needs[] = 'mobile';
        }

        return [$known, $needs];
    }
}
