<?php

namespace App\Support;

use App\Models;
use App\Models\User;
use Illuminate\Support\Carbon;

/**
 * Grows the product with the person. Beginners start with a few tools. When what they
 * record shows that another tool would help, it is introduced, one at a time, with the reason.
 * Experienced people see everything, and hear about useful tools they have not opened yet.
 */
class Journey
{
    private const REST_DAYS = 2;     // at most one new tool in this time

    private const SNOOZE_DAYS = 30;  // after "Not now"

    /** Counted once, however many rules ask. */
    private array $counts = [];

    public function __construct(private CurrentFarm $at) {}

    private function count(string $key, \Closure $q): int
    {
        return $this->counts[$key] ??= $q();
    }

    private function state(User $u): array
    {
        return $u->journey ?? [];
    }

    private function put(User $u, array $change): void
    {
        $this->at->remember($u, ['journey' => array_replace($this->state($u), $change)]);
    }

    /** What must have happened before a tool is worth showing, and how we explain it. Asked in this order. */
    private function rules(): array
    {
        $records = fn () => $this->count('records', fn () => Models\DailyRecord::count());
        $animals = fn () => $this->count('herd', fn () => Models\Cycle::whereIn('enterprise', ['dairy', 'beef', 'goats', 'sheep', 'pigs', 'rabbits'])->count());
        $crops = fn () => $this->count('crops', fn () => Models\Cycle::get()->filter(fn ($c) => ($c->definition()['engine'] ?? '') === 'crop')->count());
        $cycles = fn () => $this->count('cycles', fn () => Models\Cycle::count());
        $entries = fn () => $this->count('entries', fn () => Models\JournalEntry::count());
        $items = fn () => $this->count('items', fn () => Models\Item::count());
        $invoices = fn () => $this->count('invoices', fn () => Models\Invoice::count());
        $contacts = fn () => $this->count('contacts', fn () => Models\Contact::count());
        $workers = fn () => $this->count('workers', fn () => Models\Worker::count());
        $scans = fn () => $this->count('scans', fn () => Models\Diagnosis::count());
        $sells = ($this->at->farm->purpose ?? 'both') !== 'home';
        $days = (int) ($this->at->farm->onboarded_at?->diffInDays(now()) ?? 0);

        return [
            '/admin/m/treatments' => [$scans() > 0 || ($cycles() > 0 && $records() >= 5), $scans() > 0 ? 'You have used the Doctor. Record what you gave, so you know when it is safe to eat or sell.' : 'Medicines and sprays have a waiting time before you eat or sell. Record them here.'],
            '/admin/m/harvests' => [$crops() > 0 && $records() >= 3 || Models\Cycle::whereDate('expected_end_on', '<=', today()->addDays(21))->where('status', 'active')->exists() && $crops() > 0, 'Your crop is on its way. Weigh what you pick and note what is lost.'],
            '/admin/stock' => [$items() > 0 || $records() >= 7, $items() > 0 ? 'You now have goods in stock. See what is left and what was used.' : 'You record feed often. Stock shows how many days are left.'],
            '/admin/m/items' => [$items() > 0, 'Set a reorder level for each item, and Today will warn you in time.'],
            '/admin/m/animals' => [$animals() > 0 && $records() >= 3, 'You keep a herd. Give each animal its own record, starting with the best females.'],
            '/admin/m/plots' => [$cycles() >= 2, 'You run more than one batch. Name your fields and houses to see which does best.'],
            '/admin/finance/reports/profit-and-loss' => [$entries() >= 10, 'You have ten or more money entries. See if the farm is making a profit.'],
            '/admin/m/market-prices' => [$sells && $records() >= 10, 'Compare markets before you sell. Transport and spoilage are taken off for you.'],
            '/admin/m/contacts' => [$sells && $entries() >= 5, 'Keep the names of the people you buy from and sell to.'],
            '/admin/finance/invoices/sale' => [$sells && ($contacts() > 0 || $entries() >= 15), 'You sell to others. An invoice shows who has paid and who has not.'],
            '/admin/finance/invoices/purchase' => [$sells && $contacts() > 0, 'Enter supplier bills. The goods go into stock at their real cost.'],
            '/admin/advisor' => [$entries() >= 12, 'There is enough in your books now for the adviser to give useful answers.'],
            '/admin/m/recipes' => [$items() >= 3, 'You hold several feeds. Mix your own and see what a kilogram really costs.'],
            '/admin/m/budgets' => [$cycles() >= 2 && $entries() >= 15, 'You have finished figures from earlier batches. Use them to set a budget.'],
            '/admin/m/workers' => [$sells && ($days >= 14 && $cycles() >= 2 || $this->at->farm->users()->count() > 1), 'If people work for you, keep their pay here.'],
            '/admin/m/work-logs' => [$workers() > 0, 'Record days worked, so wages are charged to the right batch.'],
            '/admin/finance/forecast' => [$invoices() >= 5, 'With invoices and bills in place, you can see your cash 90 days ahead.'],
            '/admin/finance/recurring' => [$invoices() >= 12, 'Some of your invoices repeat. Let them be written for you.'],
            '/admin/finance/bank' => [$entries() >= 40, 'You make many entries. Load a bank statement and let them match themselves.'],
            '/admin/finance/reconcile' => [$entries() >= 30, 'Check your books against the bank once a month. Mistakes show at once.'],
            '/admin/ration' => [Models\Recipe::exists(), 'You mix feed. The optimiser finds the cheapest mix that still meets every need.'],
            '/admin/m/animal-events' => [$this->count('animals', fn () => Models\Animal::count()) >= 3, 'Record weights, matings and births for each animal.'],
            '/admin/devices' => [$cycles() >= 3 && $records() >= 30, 'Your records are steady. A cheap thermometer can now add to them by itself.'],
            '/admin/m/alert-rules' => [Models\Device::exists(), 'You have a device. Set a limit and be warned before you lose stock.'],
            '/admin/finance/assets' => [$sells && $entries() >= 50, 'Add equipment, so its loss in value counts in your profit.'],
            '/admin/m/tax-rates' => [$sells && $invoices() >= 10, 'If you are registered for VAT, set your rate once.'],
            '/admin/finance/journal' => [$entries() >= 60, 'See every entry behind your reports.'],
            '/admin/m/accounts' => [$entries() >= 60, 'Rename or add headings to suit your farm.'],
            '/admin/m/exchange-rates' => [Models\Invoice::where('currency', '!=', $this->at->farm->currency)->exists(), 'You trade in another currency. Keep the rates here.'],
        ];
    }

    public function shows(User $u, array $link): bool
    {
        return $link[5] <= 1 || $u->level >= $link[5] || in_array($link[0], $this->state($u)['open'] ?? [], true);
    }

    /** The menu as this person should see it, and how many tools are waiting. */
    public function menu(User $u): array
    {
        $all = Menu::allowed();
        $waiting = 0;
        $out = [];
        foreach ($all as $name => [$icon, $links]) {
            $shown = array_values(array_filter($links, fn ($l) => $this->shows($u, $l)));
            $waiting += count($links) - count($shown);
            if ($shown) {
                $out[$name] = [$icon, $shown];
            }
        }

        return [$out, $waiting];
    }

    /** Remembers the first visit to each tool, so it is not introduced again. */
    public function visit(User $u, string $path): void
    {
        $seen = $this->state($u)['seen'] ?? [];
        if (! in_array($path, $seen, true) && collect(Menu::farm())->flatMap(fn ($s) => $s[1])->contains(0, $path)) {
            $this->put($u, ['seen' => [...$seen, $path]]);
        }
    }

    /** One tool worth introducing now, or null. */
    public function next(User $u): ?array
    {
        $s = $this->state($u);
        if (isset($s['last']) && Carbon::parse($s['last'])->addDays(self::REST_DAYS)->isFuture()) {
            return null;
        }
        $links = collect(Menu::allowed())->flatMap(fn ($x) => $x[1])->keyBy(0);
        foreach ($this->rules() as $url => [$ready, $why]) {
            $snoozed = isset($s['later'][$url]) && Carbon::parse($s['later'][$url])->addDays(self::SNOOZE_DAYS)->isFuture();
            if ($ready && ! $snoozed && $links->has($url) && ! in_array($url, $s['seen'] ?? [], true) && ! in_array($url, $s['open'] ?? [], true)) {
                return ['url' => $url, 'name' => $links[$url][1], 'icon' => $links[$url][3], 'why' => $why, 'new' => ! $this->shows($u, $links[$url])];
            }
        }

        return null;
    }

    public function open(User $u, string $url): void
    {
        $s = $this->state($u);
        $this->put($u, ['open' => array_values(array_unique([...($s['open'] ?? []), $url])), 'last' => now()->toDateTimeString()]);
    }

    public function later(User $u, string $url): void
    {
        $this->put($u, ['later' => array_replace($this->state($u)['later'] ?? [], [$url => now()->toDateString()]), 'last' => now()->toDateTimeString()]);
    }

    public function level(User $u, int $level): void
    {
        $this->at->remember($u, ['level' => max(1, min(3, $level))]);
    }

    // ---- Setup ------------------------------------------------------------
    /** @return list<array{key: string, title: string, why: string, url: string, done: bool, must: bool}> */
    public function setup(User $u): array
    {
        $f = $this->at->farm;
        $sells = ($f->purpose ?? 'both') !== 'home';
        $step = fn ($key, $title, $why, $url, $done, $must = false) => compact('key', 'title', 'why', 'url', 'done', 'must');
        $first = $this->at->role === 'owner' || $this->at->role === 'manager';
        $can = app(Access::class);
        $out = [];
        if ($this->at->allows('settings')) {
            $out[] = $step('place', 'Say where your farm is', 'Season advice and later weather need your district.', '/admin/settings', filled($f->region), true);
            if ($can->has('weather') || $can->has('map')) {
                $out[] = $step('pin', 'Pin your farm on the map', 'Then the weather, warnings and planting dates are for your own land.', '/admin/settings', $f->latitude !== null);
            }
            $out[] = $step('size', 'Enter the size of your farm', 'Costs and yields for each hectare need it.', '/admin/settings', $f->hectares > 0);
        }
        if ($first && $can->has('batches')) {
            $out[] = $step('batch', 'Start your first batch, herd or field', 'Your calendar, records and costs all hang on it.', '/admin/enterprises', $this->count('cycles', fn () => Models\Cycle::count()) > 0, true);
        }
        if ($this->at->allows('production')) {
            if ($can->has('feeding.plan') && Models\Cycle::whereIn('enterprise', array_keys(config('feeding.guides')))->where('status', 'active')->exists()) {
                $out[] = $step('feeding', 'Save a feeding plan', 'You get the right amounts, and a reminder at each feeding time.', '/admin/feeding', Models\Reminder::whereNotNull('cycle_id')->exists(), true);
            }
            $out[] = $step('record', 'Write your first daily record', 'Two minutes a day shows trouble early.', '/admin/enterprises', $this->count('records', fn () => Models\DailyRecord::count()) > 0);
        }
        if ($this->at->allows('finance') && $can->has('finance.cash')) {
            $out[] = $step('money', $sells ? 'Enter the money you have now' : 'Write down one thing you bought', $sells ? 'Your cash figure is only right with a starting amount. Use "Owner capital".' : 'Small costs add up. See what your food really costs.', '/admin/finance', $this->count('entries', fn () => Models\JournalEntry::count()) > 0, $sells);
        }
        if ($sells && $this->at->allows('settings') && $can->has('team')) {
            $out[] = $step('team', 'Add someone who helps you', 'Workers can record without seeing your money.', '/admin/settings', $f->users()->count() > 1);
        }
        if ($can->has('mobile')) {
            $out[] = $step('phone', 'Sign in on your phone', 'Use this same email. The app finds your farm by itself and works without signal.', '/admin/start', $u->tokens()->exists());
        }
        if ($can->has('community')) {
            $out[] = $step('name', 'Choose your community name', 'Other farmers see only this name.', '/admin/community', filled($u->community_name));
        }

        return $out;
    }

    /** @return list<array{key: string, title: string, why: string, url: string, done: bool, must: bool}> */
    public static function platformSetup(): array
    {
        $step = fn ($key, $title, $why, $url, $done, $must = false) => compact('key', 'title', 'why', 'url', 'done', 'must');
        $set = fn ($k) => filled(Models\PlatformSetting::get($k));

        return [
            $step('company', 'Enter your company details', 'They appear on receipts and in emails.', '/platform/settings', $set('company') && $set('email'), true),
            $step('mail', 'Set the address emails come from', 'Without it, customers get no sign-in codes, reminders or reports.', '/platform/settings', \App\Support\Postman::ready(), true),
            $step('packages', 'Check your packages and prices', 'The four there now are examples with made-up prices.', '/platform/packages', Models\Package::whereColumn('updated_at', '>', 'created_at')->exists(), true),
            $step('pay', 'Decide how customers pay', 'Add Paynow keys on the server, or bank and EcoCash details here.', '/platform/settings', \App\Services\Paynow::ready() || $set('pay_details'), true),
            $step('tax', 'Set your tax rate', 'Ask your accountant if you must charge VAT on subscriptions.', '/platform/settings', $set('tax_rate')),
            $step('supplier', 'Add your first supplier', 'You need one before you sell their goods.', '/platform/suppliers', Models\Supplier::exists()),
            $step('product', 'Add your first product', 'The store stays empty until you do.', '/platform/products', Models\Product::exists()),
            $step('backup', 'Keep a copy outside the server', 'If the server is lost, this copy brings everything back.', '/platform/backups', \App\Services\Backup::away(), true),
            $step('admin', 'Add a second administrator', 'So the business does not depend on one sign-in.', '/platform/settings', User::where('is_super', true)->count() > 1),
            $step('ai', 'Switch on the AI', 'The Doctor and the adviser need the AI key on the server (ANTHROPIC_API_KEY).', '/platform/start', filled(config('services.anthropic.key')), true),
        ];
    }

    // ---- Guided tour --------------------------------------------------------
    /** Setup steps first, then one stop for every tool this person can open. */
    public function tour(User $u, bool $platform = false): array
    {
        $links = collect($platform ? Menu::platform() : $this->menu($u)[0])->flatMap(fn ($s) => $s[1]);
        $setup = collect($platform ? self::platformSetup() : $this->setup($u))->where('done', false)->where('must', true);
        $stops = [['key' => 'hello', 'url' => $platform ? '/platform' : '/admin', 'title' => 'Welcome, '.strtok($u->name, ' '), 'body' => $setup->isEmpty() ? 'This tour shows every tool you have. Stop at any time and carry on later.' : 'We start with '.$setup->count().' short '.($setup->count() === 1 ? 'step' : 'steps').' that make everything else work, then look at each tool. Stop at any time and carry on later.', 'do' => false]];
        foreach ($setup as $s) {
            $stops[] = ['key' => 'set-'.$s['key'], 'url' => $s['url'], 'title' => $s['title'], 'body' => $s['why'], 'do' => true];
        }
        foreach ($links as $l) {
            $stops[] = ['key' => 'see-'.trim(str_replace('/', '-', $l[0]), '-'), 'url' => $l[0], 'title' => $l[1], 'body' => $l[6], 'do' => false];
        }

        return $stops;
    }

    /** The stop to draw on this page, with its neighbours. */
    public function stop(User $u, string $key, bool $platform = false): ?array
    {
        $stops = $this->tour($u, $platform);
        $i = array_search($key, array_column($stops, 'key'), true);
        if ($i === false) {
            // A setup step that has just been finished is no longer in the list.
            return null;
        }
        $to = fn (int $n) => isset($stops[$n]) ? $stops[$n]['url'].'?tour='.$stops[$n]['key'] : null;
        $this->put($u, ['tour' => $key]);

        return $stops[$i] + ['at' => $i + 1, 'of' => count($stops), 'back' => $to($i - 1), 'next' => $to($i + 1)];
    }

    public function tourState(User $u): array
    {
        $s = $this->state($u);

        return ['done' => (bool) ($s['tour_done'] ?? false), 'at' => $s['tour'] ?? null];
    }

    public function finishTour(User $u): void
    {
        $this->put($u, ['tour_done' => true, 'tour' => null]);
    }

    /** Where to carry on from. After a finished setup step, that is the next one. */
    public function resume(User $u, bool $platform = false): string
    {
        $stops = $this->tour($u, $platform);
        $at = $this->state($u)['tour'] ?? null;
        $here = collect($stops)->firstWhere('key', $at) ?? ($at && str_starts_with($at, 'set-') ? ($stops[1] ?? $stops[0]) : $stops[0]);

        return $here['url'].'?tour='.$here['key'];
    }
}
