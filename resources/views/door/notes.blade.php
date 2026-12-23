{{-- Messages carried over from the page before. --}}
@foreach(['status' => 'good', 'success' => 'good', 'info' => 'info', 'warning' => 'warn', 'error' => 'warn'] as $key => $look)
    @if(is_string(session($key)))<p class="note note--{{ $look }}" role="status">{{ session($key) }}</p>@endif
@endforeach
