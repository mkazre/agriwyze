<?php

namespace App\Http\Controllers;

use App\Support\CurrentFarm;
use App\Support\Modules;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class ModuleController extends Controller
{
    private function module(string $key): array
    {
        $module = Modules::all()[$key] ?? abort(404);
        abort_unless(app(CurrentFarm::class)->allows($module['area']), 403, 'Your role does not include this section.');

        return $module + ['key' => $key];
    }

    private function query(array $module, Request $request)
    {
        $with = collect($module['columns'])->filter(fn ($c) => str_contains($c, '.'))->map(fn ($c) => Str::before($c, '.'))->all();
        $text = collect($module['fields'])->where(2, 'text')->pluck(0);
        $order = $module['order'];

        return $module['model']::query()->with($with)
            ->when($request->string('q')->trim()->value(), fn ($q, $term) => $q->where(fn ($w) => $text->each(fn ($c) => $w->orWhere($c, 'like', '%'.addcslashes($term, '%_\\').'%'))))
            ->when($request->integer('cycle'), fn ($q, $id) => collect($module['fields'])->contains(0, 'cycle_id') ? $q->where('cycle_id', $id) : $q)
            ->orderBy(ltrim($order, '-'), str_starts_with($order, '-') ? 'desc' : 'asc');
    }

    public function index(Request $request, string $key)
    {
        $module = $this->module($key);

        return view('admin.module', ['module' => $module, 'rows' => $this->query($module, $request)->paginate(30)->withQueryString(), 'suggest' => app(\App\Services\Suggest::class)->for($key)]);
    }

    /** Adds one of our ready-made records. */
    public function suggested(Request $request, string $key)
    {
        $module = $this->module($key);
        app(\App\Services\Suggest::class)->add($key, $request->validate(['key' => 'required|string|max:80'])['key']);

        return redirect("/admin/m/{$module['key']}")->with('ok', 'Added. You can edit it at any time.');
    }

    public function export(Request $request, string $key)
    {
        $module = $this->module($key);

        return response()->streamDownload(function () use ($module, $request) {
            $out = fopen('php://output', 'w');
            fputcsv($out, $module['columns'], escape: '');
            foreach ($this->query($module, $request)->lazy(200) as $row) {
                // A leading quote stops spreadsheets running text as a formula.
                fputcsv($out, array_map(function ($c) use ($row) {
                    $v = self::cell($row, $c);

                    return ! is_numeric($v) && preg_match('/^[=+\-@\t\r]/', $v) ? "'".$v : $v;
                }, $module['columns']), escape: '');
            }
            fclose($out);
        }, "{$key}-".today()->toDateString().'.csv', ['Content-Type' => 'text/csv']);
    }

    public function form(string $key, ?int $id = null)
    {
        $module = $this->module($key);
        $row = $id ? $module['model']::findOrFail($id) : null;
        $options = [];
        foreach ($module['fields'] as $f) {
            if ($f[2] === 'relation') {
                $options[$f[0]] = $f[4]::query()->limit(1000)->get()->mapWithKeys(fn ($m) => [$m->id => Modules::label($m)])->sort()->all();
            } elseif ($f[2] === 'select') {
                $options[$f[0]] = $f[4];
            }
        }

        return view('admin.module-form', compact('module', 'row', 'options'));
    }

    public function save(Request $request, string $key, ?int $id = null)
    {
        $module = $this->module($key);
        $row = $id ? $module['model']::findOrFail($id) : new $module['model'];
        if ($id && isset($module['editable']) && ! $module['editable']($row)) {
            return back()->withErrors(['row' => 'This record has been posted to the accounts and cannot be changed.']);
        }
        $rules = [];
        foreach ($module['fields'] as $f) {
            $rule = explode('|', $f[3]);
            if ($f[2] === 'select') {
                $rule[] = Rule::in(array_keys($f[4]));
            }
            if ($f[2] === 'relation') {
                $rule[] = CurrentFarm::owns($f[4]);
            }
            if (in_array($f[0], $module['unique'] ?? [], true)) {
                $rule[] = Rule::unique($row->getTable(), $f[0])->where('farm_id', app(CurrentFarm::class)->id())->ignore($row->id);
            }
            if ($f[2] === 'check') {
                $request->merge([$f[0] => $request->boolean($f[0])]);
            }
            $rules[$f[0]] = $rule;
        }
        $data = $request->validate($rules, [], collect($module['fields'])->mapWithKeys(fn ($f) => [$f[0] => strtolower($f[1])])->all());
        if (isset($module['saving'])) {
            $data = $module['saving']($data);
        }
        if ($id && isset($module['updating'])) {
            $module['updating']($row, $data);
        }
        try {
            $row->fill($data)->save();
        } catch (QueryException $e) {
            if ($e->getCode() === '23000') {
                return back()->withInput()->withErrors(['row' => 'A record with these details already exists.']);
            }
            throw $e;
        }
        if (isset($module['saved'])) {
            $module['saved']($row);
        }

        return redirect(isset($module['open']) ? $module['open'].$row->id : "/admin/m/{$key}")->with('ok', 'Saved.');
    }

    public function destroy(string $key, int $id)
    {
        $module = $this->module($key);
        $row = $module['model']::findOrFail($id);
        if (isset($module['deletable']) && ! $module['deletable']($row)) {
            return back()->withErrors(['row' => 'This record is part of your accounts and cannot be deleted.']);
        }
        try {
            $row->delete();
        } catch (QueryException) {
            return back()->withErrors(['row' => 'Other records use this one, so it cannot be deleted.']);
        }

        return redirect("/admin/m/{$key}")->with('ok', 'Deleted.');
    }

    public static function cell($row, string $column): string
    {
        $value = match ($column) {
            'batch_cost' => $row->load('ingredients.item')->batchCost(),
            'net_price' => round($row->price * (1 - $row->expected_loss_percent / 100) - $row->transport_cost, 4),
            'animal.tag' => Modules::label($row->animal),
            default => data_get($row, $column),
        };

        return match (true) {
            $value instanceof \DateTimeInterface => $value->format('Y-m-d'),
            is_bool($value) => $value ? 'Yes' : 'No',
            is_float($value) => rtrim(rtrim(number_format($value, 4, '.', ''), '0'), '.'),
            default => str_replace('_', ' ', (string) $value),
        };
    }
}
