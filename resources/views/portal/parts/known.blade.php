{{-- A result the portal has: one line, or one line for each part. @param array $result from LessonToolService::result() @param string $small what it is, and when --}}
@if($parts = $result['parts'] ?? null)
    <ul class="known-l">@foreach($parts as $x)<li><span>{{ $x['name'] }}</span><span class="meter" style="--v: {{ $x['percent'] }}%"><i></i></span><b>{{ $x['percent'] }}%</b></li>@endforeach</ul>
@else<b>{{ $result['text'] }}</b>@endif
<small>{{ $small }}</small>
