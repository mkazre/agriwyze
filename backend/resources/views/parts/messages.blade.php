@if(session('ok'))<div class="note" role="status">{{ session('ok') }}</div>@endif
@if($errors->any())<div class="note bad" role="alert">@foreach($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>@endif
