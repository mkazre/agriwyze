@extends('layouts.site')
@section('title', 'Farming in '.$m['title'].' in Zimbabwe')
@section('description', 'What to plant, feed, protect and sell each month in Zimbabwe.')
@section('explains', '1')
@section('body')
<main class="wrap stack" style="padding-top:26px;padding-bottom:50px"><h1>The farming year in Zimbabwe</h1>@include('parts.season', ['base' => '/seasons'])</main>
@endsection
