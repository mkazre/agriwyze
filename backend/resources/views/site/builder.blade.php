@extends('layouts.site')
@section('title', $plan ? 'Farm builder: '.lcfirst($plan['name']) : 'Farm builder')
@section('description', 'Design a poultry house, fish pond, kraal, field or orchard. Get a drawing, a list of materials and the cost.')
@section('body')
<main class="wrap stack" style="padding:26px 0 50px">
@if($plan)<div><a href="/builder">All designs</a><h1>{{ $plan['name'] }}: your design</h1><p class="muted">Change the numbers, and the drawing and the costs follow.</p></div>
@section('after-design')<div class="card"><h2>Save it, or let us build it</h2><p>With a free account you can save this plan, print it, and ask our team for a price to build it for you.</p><a class="btn gold" href="/register">Create my farm</a></div>@endsection
@include('parts.build', ['signed' => false])
@else<div><h1>Design it before you spend</h1><p class="muted">Choose what you want to farm. You get a drawing to scale, every material with its cost, and the steps to build it.</p></div>@include('parts.build-types', ['base' => '/builder'])@endif
</main>
@endsection
