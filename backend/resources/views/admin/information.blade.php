@extends('layouts.admin')
@section('title', 'About our information')
@section('body')
<div class="stack"><p class="muted" style="margin:0">Everything we use to advise you, in one place.</p>
@include('parts.information', ['signed' => true])</div>
@endsection
