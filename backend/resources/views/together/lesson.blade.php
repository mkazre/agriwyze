@extends('layouts.admin')
@section('title', $l['name'])
@section('body')
<div class="stack">@if(session('quiz') !== null && session('quiz') < 80)<div class="note warn"><strong>{{ session('quiz') }}%. You need 80%.</strong> Read these again, then try once more:<ul>@foreach(session('wrong') as [$q, $why])<li><strong>{{ $q }}</strong> {{ $why }}</li>@endforeach</ul></div>@endif
@if($pass?->passed_at)<div class="card"><h2>You passed</h2><p>Your certificate has the code <strong>{{ $pass->code }}</strong>. Anyone can check it at this address:</p><p><code>{{ \App\Support\Instance::central('/c/'.$pass->code) }}</code></p></div>@endif
@foreach($l['parts'] as [$title, $text])<div class="card"><h2>{{ $title }}</h2>@foreach((array) $text as $t)<p>{{ $t }}</p>@endforeach</div>@endforeach
<form method="post" class="card stack">@csrf<h2>Five questions</h2>@foreach($l['quiz'] as $n => [$q, $a])<fieldset class="plainset"><legend>{{ $n + 1 }}. {{ $q }}</legend>@foreach($a as $i => $t)<label class="opt"><input type="radio" name="a[{{ $n }}]" value="{{ $i }}" required @checked(old("a.$n") !== null && (int) old("a.$n") === $i)> {{ $t }}</label>@endforeach</fieldset>@endforeach<button class="btn">See how I did</button></form></div>
@endsection
