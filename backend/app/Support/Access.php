<?php

namespace App\Support;

use App\Exceptions\Locked;
use App\Models\AiUsage;
use App\Models\FarmModel;
use App\Models\JournalEntry;
use App\Models\Order;
use App\Models\Post;
use App\Models\Subscription;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/** The one place that decides what the current customer may use, and how much. */
class Access
{
    private array $subs = [];

    private int $free = 0;

    public function __construct(private CurrentFarm $current) {}

    public function subscription(): ?Subscription
    {
        $id = $this->current->id();

        return $id ? $this->subs[$id] ??= Subscription::with('package')->where('farm_id', $id)->first() : null;
    }

    public function forget(): void
    {
        $this->subs = [];
    }

    private function ours(): bool
    {
        return $this->current->farm?->kind === 'platform';
    }

    /** trial, active, grace, ended or suspended */
    public function state(): string
    {
        return $this->ours() ? 'active' : ($this->subscription()?->state() ?? 'ended');
    }

    public function has(string $key): bool
    {
        return $this->ours() || ($this->subscription()?->allows($key) ?? false);
    }

    /** null means no limit */
    public function limit(string $key): ?int
    {
        return $this->ours() ? null : ($this->subscription() ? $this->subscription()->limit($key) : 0);
    }

    public function used(string $key): int
    {
        $def = Catalog::limits()[$key];
        $month = now()->startOfMonth();

        return match (true) {
            $def['model'] !== null => $def['model']::query()->when($def['where'] !== null, fn ($q) => $def['where']($q))->when($def['per'] === 'month', fn ($q) => $q->where((new $def['model'])->qualifyColumn('created_at'), '>=', $month))->count(),
            $key === 'users' => $this->current->farm->users()->count(),
            $key === 'ai_tokens' => (int) AiUsage::where('created_at', '>=', $month)->selectRaw('COALESCE(SUM(input_tokens + output_tokens), 0) AS t')->value('t'),
            $key === 'storage_mb' => (int) ceil($this->current->farm->newQuery()->whereKey($this->current->id())->value('storage_bytes') / 1048576),
            $key === 'posts' => Post::whereIn('user_id', $this->current->farm->users()->pluck('users.id'))->where('created_at', '>=', $month)->count(),
            $key === 'cash_entries' => JournalEntry::where('memo_kind', 'cash')->where('created_at', '>=', $month)->count(),
            $key === 'tickets' => \App\Models\Ticket::where('farm_id', $this->current->id())->where('created_at', '>=', $month)->count(),
            $key === 'wa_messages' => \Illuminate\Support\Facades\DB::table('wa_messages')->where('farm_id', $this->current->id())->where('way', 'out')->where('created_at', '>=', $month)->count(),
            $key === 'pools' => \App\Models\Pool::where('farm_id', $this->current->id())->whereIn('status', ['open', 'set'])->count(),
            $key === 'listings' => \App\Models\Listing::where('status', 'live')->count(),
            $key === 'pins' => \App\Models\Plot::whereNotNull('latitude')->count(),
            $key === 'orders' => Order::where('farm_id', $this->current->id())->where('status', '!=', 'cancelled')->where('created_at', '>=', $month)->count(),
            default => 0,
        };
    }

    /** Stops with a clear message when adding $more would pass the limit. For "each" limits $more is the size itself. */
    public function need(string $key, float $more = 1): void
    {
        $limit = $this->free ? null : $this->limit($key);
        if ($limit === null) {
            return;
        }
        $def = Catalog::limits()[$key];
        if (($def['per'] === 'each' ? 0 : $this->used($key)) + $more > $limit) {
            $what = lcfirst($def['label']);
            throw ValidationException::withMessages(['limit' => $limit === 0
                ? "Your package does not include {$what}."
                : 'Your package allows '.number_format($limit).' '.($def['per'] === 'each' ? "for {$what}" : $what).($def['per'] === 'month' ? ' a month' : '').'. Change your package in Billing to add more.']);
        }
    }

    public function feature(string $key): void
    {
        if (! $this->free && ! $this->has($key)) {
            throw new Locked($key);
        }
    }

    /** Called for every farm record as it is created. */
    public function creating(FarmModel $model): void
    {
        if ($this->free || $this->ours()) {
            return;
        }
        foreach (self::byModel()[$model::class] ?? [] as $key) {
            $when = Catalog::limits()[$key]['when'];
            if (! $when || $when($model)) {
                $this->need($key);
            }
        }
    }

    private static function byModel(): array
    {
        static $map;
        if ($map === null) {
            foreach (Catalog::limits() as $key => $def) {
                if ($def['model']) {
                    $map[$def['model']][] = $key;
                }
            }
        }

        return $map;
    }

    /** Work the system does itself, such as setting up a farm or receiving an order, does not count against limits. */
    public function without(Closure $work): mixed
    {
        $this->free++;
        try {
            return $work();
        } finally {
            $this->free--;
        }
    }

    public function guard(Request $request): void
    {
        [$known, $needs] = Catalog::forRequest($request);
        $state = $this->state();
        // Paying and asking us for help stay open whatever the state.
        $open = $request->is('admin/billing*', 'admin/lessons*', 'admin/guide*', 'admin/support*', 'api/v1/support*', 'logout', 'api/v1/logout', 'admin/journey', 'api/v1/journey', 'admin/farms*', 'api/v1/farms', 'admin/notifications', 'admin/bell/*');
        if ($state === 'suspended' && ! $open) {
            throw new Locked(null, 'suspended', 'This account is paused. '.($this->subscription()->suspended_reason ?: 'Please contact us.'));
        }
        // When a subscription ends, everything can still be read but nothing changed.
        if ($state === 'ended' && ! $open && ! $request->isMethod('GET')) {
            throw new Locked(null, 'ended');
        }
        // A page nobody listed is refused, so a new page can never slip past the packages.
        if (! $known) {
            throw new Locked(null, 'package', 'This page is not part of any package yet.');
        }
        foreach ($needs as $f) {
            $this->feature($f);
        }
    }
}
