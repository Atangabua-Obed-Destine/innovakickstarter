{{-- A page that was opened from a step of a lesson leads back to that step (App\Services\LessonToolService). @param array $way title, step, url --}}
<a class="wayback" href="{{ $way['url'] }}">
    @include('portal.i', ['i' => 'left'])<span><b>Back to {{ $way['step'] ? 'step ' . $way['step'] . ' of ' : '' }}your lesson</b><small>{{ $way['title'] }}</small></span>
</a>
