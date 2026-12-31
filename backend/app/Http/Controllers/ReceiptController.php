<?php

namespace App\Http\Controllers;

use App\Jobs\ReadReceipt;
use App\Models\Account;
use App\Models\Contact;
use App\Models\Cycle;
use App\Models\Item;
use App\Models\Receipt;
use App\Services\Live\Rates;
use App\Services\Receipts;
use App\Support\Access;
use App\Support\CurrentFarm;
use App\Support\Shelf;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Everyone on the farm can photograph a receipt. People who look after money check it and put it in the books. */
class ReceiptController extends Controller
{
    public function __construct(private CurrentFarm $at, private Receipts $receipts) {}

    private function mine()
    {
        return Receipt::query()->when(! $this->at->allows('finance'), fn ($q) => $q->where('user_id', auth()->id()));
    }

    public function index(Request $request)
    {
        $can = app(Access::class);
        $limit = $can->limit('receipts');

        return view('finance.receipts', ['list' => $this->mine()->with('user')->where('status', '!=', 'dropped')->orderByRaw("CASE WHEN status = 'saved' THEN 1 ELSE 0 END")->latest('id')->paginate(30), 'left' => $limit === null ? null : max(0, $limit - $can->used('receipts')), 'finance' => $this->at->allows('finance')]);
    }

    public function store(Request $request)
    {
        $request->validate(['papers' => 'required|array|min:1|max:4', 'papers.*' => 'required|file|mimes:jpg,jpeg,png,webp,pdf|max:10240', 'note' => 'nullable|string|max:300']);
        $files = array_values($request->file('papers'));
        $mark = hash_file('sha256', $files[0]->getRealPath());
        // Two taps on the button, or the same file sent twice after a bad connection.
        $same = Receipt::where('mark', $mark)->where('status', '!=', 'dropped')->first();
        if ($same) {
            return redirect("/admin/receipts/{$same->id}")->with('ok', 'You sent this photo before. Here it is.');
        }
        app(Access::class)->need('storage_mb', count($files) * .4);
        app(Access::class)->need('receipts');
        $r = Receipt::create(['user_id' => $request->user()->id, 'mark' => $mark, 'note' => $request->input('note'), 'status' => 'queued', 'papers' => array_map(fn ($f) => Shelf::paper($f, 'receipts/'.$this->at->id(), 'papers'), $files)]);
        ReadReceipt::dispatch($r->farm_id, $r->id);

        return redirect("/admin/receipts/{$r->id}");
    }

    public function show(int $id)
    {
        $r = $this->mine()->with(['user', 'invoice'])->findOrFail($id);
        $d = $r->data;
        $rates = Rates::all();

        return view('finance.receipt', [
            'r' => $r, 'd' => $d, 'finance' => $this->at->allows('finance'), 'farm' => $this->at->farm, 'accounts' => Receipts::accounts(), 'cash' => Account::where('group', 'cash')->where('active', true)->orderBy('code')->get(), 'items' => app(Access::class)->has('stock') && app(Access::class)->has('purchases') ? Item::orderBy('name')->get() : collect(), 'cycles' => Cycle::where('status', 'active')->orderBy('name')->get(),
            'suppliers' => Contact::whereIn('kind', ['supplier', 'both'])->orderBy('name')->pluck('name'), 'twins' => in_array($r->status, ['read', 'failed'], true) ? $this->receipts->twins($r) : collect(), 'rates' => $rates, 'rate' => $d && $d['currency'] !== $this->at->farm->currency ? ($rates[$d['currency']][0] ?? null) : 1, 'bills' => app(Access::class)->has('purchases'),
        ]);
    }

    public function paper(int $id, int $n)
    {
        return Shelf::show($this->mine()->findOrFail($id)->papers[$n] ?? abort(404));
    }

    public function save(Request $request, int $id)
    {
        abort_unless($this->at->allows('finance'), 403, 'Someone who looks after money must check it.');
        $r = Receipt::whereIn('status', ['read', 'failed'])->findOrFail($id);
        $request->merge(['lines' => array_values(array_filter((array) $request->input('lines'), fn ($l) => is_array($l) && filled($l['what'] ?? null))), 'currency' => strtoupper((string) $request->input('currency'))]);
        $d = $request->validate([
            'supplier' => 'required|string|max:160', 'phone' => 'nullable|string|max:40', 'tax_number' => 'nullable|string|max:60', 'number' => 'nullable|string|max:60', 'date' => 'required|date|before_or_equal:today', 'currency' => 'required|string|size:3', 'rate' => 'nullable|numeric|gt:0', 'tax' => 'nullable|numeric|min:0',
            'cash_id' => [Rule::requiredIf($request->boolean('paid') || ! app(Access::class)->has('purchases')), 'nullable', Rule::exists('accounts', 'id')->where('farm_id', $this->at->id())->where('group', 'cash')],
            'lines' => 'required|array|min:1|max:80', 'lines.*.what' => 'required|string|max:200', 'lines.*.quantity' => 'required|numeric|gt:0', 'lines.*.price' => 'required|numeric', 'lines.*.account_id' => ['required', Rule::in(Receipts::accounts()->pluck('id'))], 'lines.*.item_id' => ['nullable', CurrentFarm::owns(Item::class)], 'lines.*.cycle_id' => ['nullable', CurrentFarm::owns(Cycle::class)],
        ], ['lines.*.account_id.required' => 'Choose what each line was for.', 'cash_id.required' => 'Choose where the money came from.']);
        if ($d['currency'] !== $this->at->farm->currency && empty($d['rate'])) {
            return back()->withInput()->withErrors(['rate' => "Type what 1 {$d['currency']} is worth in {$this->at->farm->currency}."]);
        }
        $sum = round(array_sum(array_map(fn ($l) => $l['quantity'] * $l['price'], $d['lines'])), 2);
        if (! $request->boolean('same_ok') && $this->receipts->twins($r, ['supplier' => $d['supplier'], 'number' => $d['number'] ?? null, 'date' => $d['date'], 'total' => $sum])->isNotEmpty()) {
            return back()->withInput()->with('twin', true)->withErrors(['receipt' => 'This looks like a receipt that is in your books already. If it is another one, tick the box and save again.']);
        }
        $this->receipts->save($r, ['paid' => $request->boolean('paid') || ! app(Access::class)->has('purchases')] + $d);

        return redirect('/admin/receipts')->with('ok', 'Saved in your books. The photo is kept with it.');
    }

    public function act(int $id, string $do)
    {
        $r = $this->mine()->whereIn('status', ['read', 'failed', 'queued', 'running'])->findOrFail($id);
        if ($do === 'again') {
            abort_if($r->busy(), 422, 'It is being read now.');
            // Counted already when it was sent.
            app(Access::class)->need('receipts', 0);
            $r->update(['status' => 'queued', 'error' => null]);
            ReadReceipt::dispatch($r->farm_id, $r->id);

            return back();
        }
        // It still counts for this month: it was read.
        Shelf::delete($r->papers);
        $r->update(['status' => 'dropped', 'papers' => [], 'data' => null, 'mark' => null]);

        return redirect('/admin/receipts')->with('ok', 'Removed.');
    }
}
