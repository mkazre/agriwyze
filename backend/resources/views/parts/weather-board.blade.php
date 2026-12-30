{{-- What the weather means for each thing this farm keeps, day by day. $board, $few: days to show --}}
@php($few ??= 20)
<div class="scroll"><table class="board"><caption class="sr">Each animal and crop against the days ahead</caption><thead><tr><th scope="col">For your farm</th>@foreach(array_slice($board[0]['days'], 0, $few) as $i => $d)<th scope="col">{{ $d['date']->isToday() ? 'Today' : $d['date']->format('D j') }}</th>@endforeach</tr></thead><tbody>
@foreach($board as $r)<tr><th scope="row"><span class="who"><span class="ic sm">{{ icon($r['icon'], 18) }}</span>{{ $r['young'] ? 'Young '.lcfirst($r['name']) : $r['name'] }}</span></th>@foreach(array_slice($r['days'], 0, $few) as $d)
<td><span class="cell {{ $d['level'] }}" title="{{ $d['all'] ? collect($d['all'])->map(fn ($x, $k) => \App\Services\Weather\Advice::WORDS[$k].': '.$x[1])->join('. ') : 'No danger from the weather' }}">{{ icon(\App\Services\Weather\Advice::ICONS[$d['type']], 16) }}<span>{{ \App\Services\Weather\Advice::WORDS[$d['type']] }}</span></span></td>@endforeach</tr>@endforeach
</tbody></table></div>
