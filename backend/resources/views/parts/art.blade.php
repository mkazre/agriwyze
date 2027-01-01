@php($src = \App\Support\Lessons::art($name))@if($src)<img class="{{ $class ?? 'art' }}" src="{{ $src }}" alt="{{ $alt ?? '' }}" loading="{{ $load ?? 'lazy' }}">@endif
