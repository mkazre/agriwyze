@extends('layouts.admin')
@section('title', $module['label'])
@section('actions')<a class="btn alt" href="/admin/m/{{ $module['key'] }}/export?{{ http_build_query(request()->only('q', 'cycle')) }}">Export CSV</a><a class="btn" href="/admin/m/{{ $module['key'] }}/new">Add</a>@endsection
@section('body')
@php($heads = collect($module['fields'])->pluck(1, 0)->merge(['cycle.name' => 'Cycle', 'animal.tag' => 'Animal', 'worker.name' => 'Worker', 'account.name' => 'Account', 'device.name' => 'Device', 'on_hand' => 'In stock', 'average_cost' => 'Average cost', 'batch_cost' => 'Batch cost', 'net_price' => 'Net price to you', 'amount' => 'Amount', 'posted' => 'Posted', 'completed_at' => 'Done']))
<div class="card"><form class="row" style="margin-bottom:12px"><input name="q" value="{{ request('q') }}" placeholder="Search" aria-label="Search" style="max-width:280px;margin:0"><button class="btn alt">Search</button></form>
@if($rows->isEmpty())<p class="empty">Nothing here yet. <a href="/admin/m/{{ $module['key'] }}/new">Add the first one</a>.</p>
@else<div class="scroll"><table><tr>@foreach($module['columns'] as $c)<th>{{ $heads[$c] ?? ucfirst(str_replace('_', ' ', $c)) }}</th>@endforeach<th></th></tr>
@foreach($rows as $row)<tr>@foreach($module['columns'] as $c)<td>{{ \App\Http\Controllers\ModuleController::cell($row, $c) }}</td>@endforeach<td class="num">@isset($module['open'])<a href="{{ $module['open'].$row->id }}">Open</a> &nbsp; @endisset<a href="/admin/m/{{ $module['key'] }}/{{ $row->id }}">Edit</a></td></tr>@endforeach</table></div>
<div class="row" style="margin-top:12px">@if($rows->previousPageUrl())<a href="{{ $rows->previousPageUrl() }}">Previous</a>@endif<span class="muted small">{{ $rows->total() }} records, page {{ $rows->currentPage() }} of {{ $rows->lastPage() }}</span>@if($rows->nextPageUrl())<a href="{{ $rows->nextPageUrl() }}">Next</a>@endif</div>@endif</div>
@endsection
