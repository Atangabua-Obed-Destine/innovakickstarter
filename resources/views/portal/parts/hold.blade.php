{{-- Said before the fellow starts something that has to wait, never only after. Shows nothing without a hold. --}}
@php $hold = \App\Support\Portal::hold(auth()->user()); @endphp
@if($hold)<div class="note note--bad hold">@include('portal.i', ['i' => 'lock'])<div><p><b>{{ $hold['title'] }}</b> {{ $hold['text'] }}</p><p>You can read, practise, review and ask for help. Starting and sending work waits until then.</p></div><a class="b" href="{{ $hold['url'] }}">{{ $hold['cta'] }}</a></div>@endif
