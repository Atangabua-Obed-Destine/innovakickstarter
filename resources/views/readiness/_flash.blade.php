@if(session('success'))<div class="p-4 rounded-xl border bg-green-500/10 border-green-500/30 text-green-400">{{ session('success') }}</div>@endif
@if(session('error'))<div class="p-4 rounded-xl border bg-red-500/10 border-red-500/30 text-red-400">{{ session('error') }}</div>@endif
@if($errors->any())<div class="p-4 rounded-xl border bg-red-500/10 border-red-500/30 text-red-400 text-sm">@foreach($errors->all() as $e)<p>{{ $e }}</p>@endforeach</div>@endif
