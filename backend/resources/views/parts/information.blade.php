<div class="grid g2">@foreach($sources as $title => $s)<div class="card"><h2>{{ $title }}</h2><p class="muted">{{ $s['use'] }}</p><ul>@foreach($s['list'] as $x)<li>{{ $x }}</li>@endforeach</ul></div>@endforeach</div>
<div class="card"><h2>How your data and photos are used</h2><ul>
<li>Your records belong to you. Other farms cannot see them.</li>
<li>When you ask Agriwyze AI, scan a photo or write an AI report, we send your question or photo and a short summary of the batch or farm to an outside AI service, only to answer you.</li>
<li>For your weather we send outside weather services one thing: a point on the map, rounded to about 5 km. They never get your name or your farm's name.</li>
<li>A forecast can be wrong, above all after the third day. Look at the sky too.</li>
<li>Agriwyze AI can make mistakes. Doses and waiting times never come from the AI. They come from our own table, and the label on the bottle always wins.</li>
<li>Our plans do not replace a vet, an agronomist or a laboratory.</li></ul></div>
<div class="card"><h2>Do you want the full details?</h2><p>We can send you the document behind any figure.@if($email) Write to <strong>{{ $email }}</strong>.@endif @if($signed ?? false) You can also <a href="/admin/support">send us a help ticket</a>.@endif</p></div>
