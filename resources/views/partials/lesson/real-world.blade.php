{{--
    "Why employers care": the job-market skill this lesson builds, with a real advert line and a documented real-world example.
    @param array $why  from JobMarketService::whyItMatters()
--}}
@php $s = $why['skill']; @endphp
<p>This lesson builds <b>{{ $s['label'] }}</b>, asked for in <b>{{ (int) round($s['frequency'] * 100) }}%</b> of the {{ $why['postings'] }} {{ $why['role'] ?? 'entry-level' }} adverts we studied{{ $why['also'] ? ' (plus ' . implode(', ', $why['also']) . ')' : '' }}.</p>
@if($why['quote'])
    <figure class="quote"><blockquote>"{{ $why['quote']['text'] }}"</blockquote><figcaption>A real job advert: <a class="text-link" href="{{ $why['quote']['url'] }}" target="_blank" rel="noopener nofollow">{{ $why['quote']['company'] }}</a>, {{ $why['quote']['market'] }}</figcaption></figure>
@endif
@if($why['example'])
    <p><b>{{ $why['example']['company'] }}:</b> {{ $why['example']['example'] }} <a class="text-link" href="{{ $why['example']['source_url'] }}" target="_blank" rel="noopener nofollow">{{ Str::limit($why['example']['source_title'], 70) }}</a></p>
@endif
<p><a class="text-link" href="{{ route('career.index') }}">See the whole job market</a></p>
