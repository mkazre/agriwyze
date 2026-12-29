@extends('layouts.admin')
@section('title', ($row ? 'Edit' : 'Add').': '.$module['label'])
@section('body')
<div class="card"><form method="post" action="/admin/m/{{ $module['key'] }}{{ $row ? '/'.$row->id : '' }}" class="fields">@csrf
@foreach($module['fields'] as $f)
@php([$name, $label, $type, $rules] = $f)
@php($default = str_contains($rules, 'required') ? match ($type) { 'date' => today()->toDateString(), 'number' => preg_match('/min:0(\||$)/', $rules) ? 0 : '', default => '' } : '')
@php($raw = $row?->$name) @php($v = old($name, $raw instanceof DateTimeInterface ? $raw->format('Y-m-d') : ($raw ?? (request($name) ?? ($type === 'check' && ! $row ? 1 : $default)))))
@php($req = str_contains($rules, 'required') ? 'required' : '')
@if($type === 'check')<label><input type="checkbox" name="{{ $name }}" value="1" @checked($v)>{{ $label }}</label>
@else<label class="{{ $type === 'textarea' ? 'wide' : '' }}">{{ $label }}
@if($type === 'textarea')<textarea name="{{ $name }}">{{ $v }}</textarea>
@elseif(isset($options[$name]))<select name="{{ $name }}" {{ $req }}><option value="">{{ $req ? 'Choose' : 'None' }}</option>@foreach($options[$name] as $k => $text)<option value="{{ $k }}" @selected((string) $v === (string) $k)>{{ $text }}</option>@endforeach</select>
@else<input type="{{ $type }}" name="{{ $name }}" value="{{ $v }}" {{ $req }} @if($type === 'number') step="any" @endif>@endif</label>@endif
@endforeach
<div class="wide row"><button class="btn">Save</button><a href="/admin/m/{{ $module['key'] }}">Cancel</a></div></form>
@if($row)<form method="post" action="/admin/m/{{ $module['key'] }}/{{ $row->id }}" data-confirm="Delete this record? This cannot be undone." style="margin-top:18px">@csrf @method('delete')<button class="btn red sm">Delete</button></form>@endif</div>
@endsection
