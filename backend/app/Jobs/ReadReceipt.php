<?php

namespace App\Jobs;

use App\Models\Farm;
use App\Models\Receipt;
use App\Services\Notify;
use App\Services\Receipts;
use App\Support\CurrentFarm;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use RuntimeException;
use Throwable;

class ReadReceipt implements ShouldQueue
{
    use Queueable;

    public int $timeout = 300;

    public int $tries = 1;

    public function __construct(public int $farmId, public int $receipt)
    {
        $this->onQueue('doctor');
    }

    public function handle(CurrentFarm $current, Receipts $receipts): void
    {
        [$farm, $role] = [$current->farm, $current->role];
        $current->set(Farm::findOrFail($this->farmId));
        try {
            $r = Receipt::find($this->receipt);
            if (! $r || ! $r->busy()) {
                return;
            }
            $r->update(['status' => 'running']);
            try {
                $d = $receipts->read($r);
                $ok = $d['readable'] !== 'no';
                $r->update(['status' => $ok ? 'read' : 'failed', 'data' => $d, 'supplier' => $d['supplier'] ?: null, 'number' => \Illuminate\Support\Str::limit($d['number'], 60, '') ?: null, 'date' => $d['date'], 'total' => $d['total'] ?: null, 'error' => $ok ? null : \Illuminate\Support\Str::limit($d['take_again'], 240)]);
            } catch (RuntimeException $e) {
                $r->update(['status' => 'failed', 'error' => substr($e->getMessage(), 0, 250)]);
                $ok = false;
            }
            // Only people who look after money can finish it.
            Notify::farm($current->farm, 'finance', 'doctor', $ok ? 'Receipt read: '.($r->supplier ?: 'check it') : 'A receipt could not be read', $ok ? ($r->total ? "{$r->data['currency']} ".number_format($r->total, 2).'. ' : '').'Check it, then save it in your books.' : $r->error, "/admin/receipts/{$r->id}", false, "receipt|{$r->id}|{$r->updated_at->timestamp}");
        } finally {
            $current->set($farm, $role);
        }
    }

    public function failed(?Throwable $e): void
    {
        Receipt::withoutGlobalScope('farm')->whereKey($this->receipt)->whereIn('status', ['queued', 'running'])->update(['status' => 'failed', 'error' => 'The reading did not finish. Try again, or fill it in yourself.']);
    }
}
