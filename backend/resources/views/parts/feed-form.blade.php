@php($guide = config("feeding.guides.{$plan['type']}"))
<form method="get" class="fields">@if(! empty($cycle))<input type="hidden" name="cycle" value="{{ $cycle->id }}">@endif
<label>How many {{ config("enterprises.types.{$plan['type']}.unit") }}?<input type="number" name="heads" min="1" required value="{{ $plan['heads'] }}"></label>
@if($plan['ask'] === 'milk')<label>Milk from each cow a day (litres)<input type="number" step="any" min="0" max="60" name="milk" value="{{ $plan['milk'] }}"></label>@endif
@if($plan['ask'] === 'fish')<label>Average weight of one fish (g)<input type="number" step="any" min="1" name="fish_g" value="{{ $plan['fish_g'] }}"></label>@endif
<label>Season<select name="season"><option value="green" @selected($plan['season'] === 'green')>Green season, November to April</option><option value="dry" @selected($plan['season'] === 'dry')>Dry season, May to October</option></select></label>
<div><button class="btn">Work it out</button></div></form>
@unless($plan['phases'] || count($guide['stages']) < 2)
<details><summary>I know how many I have in each group</summary><form method="get" class="fields" style="margin-top:10px">@if(! empty($cycle))<input type="hidden" name="cycle" value="{{ $cycle->id }}">@endif<input type="hidden" name="season" value="{{ $plan['season'] }}"><input type="hidden" name="milk" value="{{ $plan['milk'] }}">
@foreach($plan['groups'] as $k => $g)<label>{{ $g['name'] }}<input type="number" min="0" name="stage[{{ $k }}]" value="{{ $g['count'] }}"></label>@endforeach<div><button class="btn">Work it out</button></div></form></details>
@endunless
