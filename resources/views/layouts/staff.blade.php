<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="csrf-token" content="{{ csrf_token() }}">

    <title>@yield('title', config('app.name', 'IKS Career Capital')) - Career Capital Platform</title>

    <!-- Fonts -->
    <link rel="preconnect" href="https://fonts.bunny.net">
    <link href="https://fonts.bunny.net/css?family=inter:300,400,500,600,700,800&display=swap" rel="stylesheet" />
    <link href="https://fonts.bunny.net/css?family=jetbrains-mono:400,500&display=swap" rel="stylesheet" />

    <!-- Favicon -->
    <link rel="icon" type="image/png" href="{{ \App\Http\Controllers\PwaController::icon(\App\Http\Controllers\PwaController::app()['icons'] . '-192.png') }}">

    {{-- The installable app of this address: IKS Admin at the admins', IKS at the portal's (config/portals.php) --}}
    @if(\App\Support\Portals::on())@include('pwa.head')@endif

    <!-- Scripts -->
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @if(isset($activeTrack) && $activeTrack?->track)
        {{ \App\Support\TrackExperience::for($activeTrack->track)->themeStyle() }}
    @endif
    <script src="{{ asset('js/audio-manager.js') }}"></script>

    <!-- Additional Head Content -->
    @stack('head')
    <style>[x-cloak] { display: none !important; }</style>
</head>
<body class="antialiased" x-data="{ sidebarOpen: false }">
@include('partials.going')
    <!-- Impersonation Banner -->
    @if(session()->has('impersonate_original_id'))
        <div class="bg-primary-600 text-white px-4 py-2 flex items-center justify-between z-50 relative">
            <div class="flex items-center gap-2 text-sm font-medium">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/>
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/>
                </svg>
                You are currently impersonating {{ auth()->user()->name }}
            </div>
            <form action="{{ route('leave-impersonation') }}" method="POST" class="m-0">
                @csrf
                <button type="submit" class="text-sm font-bold bg-white text-primary-600 px-3 py-1 rounded-md hover:bg-primary-50 transition-colors">
                    Leave Impersonation
                </button>
            </form>
        </div>
    @endif
    <!-- Sidebar Overlay (Mobile) -->
    <div 
        x-show="sidebarOpen" 
        x-transition:enter="transition-opacity ease-out duration-300"
        x-transition:enter-start="opacity-0"
        x-transition:enter-end="opacity-100"
        x-transition:leave="transition-opacity ease-in duration-200"
        x-transition:leave-start="opacity-100"
        x-transition:leave-end="opacity-0"
        @click="sidebarOpen = false"
        class="fixed inset-0 bg-dark-950/80 backdrop-blur-sm z-30 lg:hidden"
    ></div>

    <!-- Sidebar -->
    <aside 
        class="sidebar transition-transform duration-300 lg:translate-x-0"
        :class="sidebarOpen ? 'translate-x-0' : '-translate-x-full'"
    >
        <!-- Sidebar Header -->
        <div class="sidebar-header">
            <a href="{{ \App\Support\PortalHome::url(auth()->user()) }}" class="flex items-center gap-3">
                <img src="{{ \App\Http\Controllers\PwaController::icon(\App\Http\Controllers\PwaController::app()['icons'] . '-192.png') }}" alt="" width="40" height="40" class="w-10 h-10 rounded-xl">
                <div>
                    <h1 class="text-lg font-bold text-dark-100">{{ \App\Http\Controllers\PwaController::app()['short_name'] }}</h1>
                    <p class="text-xs text-dark-400">I-NNOVA Kickstarter</p>
                </div>
            </a>
        </div>

        <!-- Sidebar Content -->
        <nav class="sidebar-content">
            @include('partials.navigation')
        </nav>

        <!-- Sidebar Footer -->
        <div class="sidebar-footer">
            @includeWhen(\App\Support\Portals::on() && config('pwa.enabled'), 'partials.install-row')
            <div class="flex items-center gap-3">
                <div class="avatar avatar-md">
                    @if(auth()->user()->avatar)
                        <img src="{{ auth()->user()->avatar }}" alt="{{ auth()->user()->name }}" class="w-full h-full object-cover">
                    @else
                        {{ strtoupper(substr(auth()->user()->name, 0, 2)) }}
                    @endif
                </div>
                <div class="flex-1 min-w-0">
                    <p class="text-sm font-medium text-dark-100 truncate">{{ auth()->user()->name }}</p>
                    <p class="text-xs text-dark-400 truncate">{{ auth()->user()->email }}</p>
                </div>
                <form method="POST" action="{{ route('logout') }}">
                    @csrf
                    <button type="submit" class="p-2 text-dark-400 hover:text-dark-100 hover:bg-dark-800 rounded-lg transition-colors" title="Logout">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 16l4-4m0 0l-4-4m4 4H7m6 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h4a3 3 0 013 3v1"/>
                        </svg>
                    </button>
                </form>
            </div>
        </div>
    </aside>

    <!-- Top Navbar -->
    <header class="navbar">
        <!-- Mobile Menu Button -->
        <button 
            @click="sidebarOpen = !sidebarOpen" 
            class="lg:hidden p-2 text-dark-400 hover:text-dark-100 hover:bg-dark-800 rounded-lg transition-colors"
        >
            <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16"/>
            </svg>
        </button>

        <!-- Page Title -->
        <div class="flex items-center gap-4">
            <h2 class="text-lg font-semibold text-dark-100 truncate max-w-[52vw]">@yield('title', 'Dashboard')</h2>
        </div>

        <!-- Right Side -->
        <div class="flex items-center gap-3">
            <!-- Search (admins: find a fellow) -->
            @if(auth()->user()->hasRole('admin'))
                <form method="GET" action="{{ route('admin.fellows.index') }}" class="hidden md:block relative">
                    <input
                        type="text"
                        name="search"
                        value="{{ request()->routeIs('admin.fellows.index') ? request('search') : '' }}"
                        placeholder="Find a fellow..."
                        class="w-64 pl-10 pr-4 py-2 bg-dark-800 border border-dark-700 rounded-lg text-sm text-dark-100 placeholder-dark-500 focus:outline-none focus:ring-2 focus:ring-primary-500 focus:border-transparent"
                    >
                    <svg class="absolute left-3 top-1/2 -translate-y-1/2 w-4 h-4 text-dark-500" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/>
                    </svg>
                </form>
            @endif

            <!-- Notifications -->
            <div class="relative" x-data="{ showNotifications: false }" @click.away="showNotifications = false">
                <button @click="showNotifications = !showNotifications" class="relative p-2 text-dark-400 hover:text-dark-100 hover:bg-dark-800 rounded-lg transition-colors">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 17h5l-1.405-1.405A2.032 2.032 0 0118 14.158V11a6.002 6.002 0 00-4-5.659V5a2 2 0 10-4 0v.341C7.67 6.165 6 8.388 6 11v3.159c0 .538-.214 1.055-.595 1.436L4 17h5m6 0v1a3 3 0 11-6 0v-1m6 0H9"/>
                    </svg>
                    @if(auth()->user()->unreadNotifications()->count() > 0)
                        <span class="absolute top-1 right-1 w-2 h-2 bg-primary-500 rounded-full animate-pulse"></span>
                    @endif
                </button>

                <div x-show="showNotifications" style="display: none;" class="fixed left-4 right-4 top-16 sm:absolute sm:left-auto sm:right-0 sm:top-12 sm:w-80 max-w-sm mx-auto bg-dark-800 rounded-xl shadow-lg py-2 border border-dark-700 z-50 origin-top-right transition-all transform" x-transition:enter="ease-out duration-200" x-transition:enter-start="opacity-0 scale-95" x-transition:enter-end="opacity-100 scale-100" x-transition:leave="ease-in duration-75" x-transition:leave-start="opacity-100 scale-100" x-transition:leave-end="opacity-0 scale-95">
                    <div class="px-4 py-2 border-b border-dark-700 flex justify-between items-center">
                        <h3 class="text-sm font-semibold text-white">Notifications</h3>
                        @if(auth()->user()->unreadNotifications()->count() > 0 && Route::has('notifications.mark-all-read'))
                            <form action="{{ route('notifications.mark-all-read') }}" method="POST">
                                @csrf
                                <button type="submit" class="text-xs text-primary-400 hover:text-primary-300">Mark all read</button>
                            </form>
                        @endif
                    </div>
                    <div class="max-h-96 overflow-y-auto">
                        @forelse(auth()->user()->notifications()->latest()->limit(5)->get() as $notification)
                            <div class="px-4 py-3 border-b border-dark-700/50 hover:bg-dark-700/30 transition-colors {{ $notification->read_at ? 'opacity-70' : 'bg-dark-700/10' }}">
                                <div class="flex items-start gap-3">
                                    <div class="w-8 h-8 rounded-full bg-{{ $notification->color ?? 'primary' }}-500/20 flex items-center justify-center flex-shrink-0 mt-0.5">
                                        <svg class="w-4 h-4 text-{{ $notification->color ?? 'primary' }}-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                                    </div>
                                    <div class="flex-1 min-w-0">
                                        <p class="text-sm font-semibold text-white truncate">{{ $notification->title }}</p>
                                        <p class="text-sm text-dark-100 leading-tight mt-0.5 line-clamp-2">
                                            @if($notification->action_url)
                                                <a href="{{ route('notifications.open', $notification) }}" class="hover:text-primary-400">{{ $notification->message ?? 'New notification' }}</a>
                                            @else
                                                {{ $notification->message ?? 'New notification' }}
                                            @endif
                                        </p>
                                        <p class="text-xs text-dark-400 mt-1">{{ $notification->created_at->diffForHumans() }}</p>
                                    </div>
                                </div>
                            </div>
                        @empty
                            <div class="px-4 py-8 flex flex-col items-center justify-center">
                                <div class="w-12 h-12 rounded-full bg-dark-700/50 flex items-center justify-center mb-3">
                                    <svg class="w-6 h-6 text-dark-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 17h5l-1.405-1.405A2.032 2.032 0 0118 14.158V11a6.002 6.002 0 00-4-5.659V5a2 2 0 10-4 0v.341C7.67 6.165 6 8.388 6 11v3.159c0 .538-.214 1.055-.595 1.436L4 17h5m6 0v1a3 3 0 11-6 0v-1m6 0H9"/></svg>
                                </div>
                                <p class="text-sm text-dark-400">You're all caught up!</p>
                            </div>
                        @endforelse
                    </div>
                    <div class="px-4 py-2 border-t border-dark-700 text-center">
                        <a href="{{ route('notifications.index') }}" class="text-xs text-primary-400 hover:text-primary-300 font-medium">View all notifications</a>
                    </div>
                </div>
            </div>

        </div>
    </header>

    <!-- Main Content -->
    <main class="main-content">
        <!-- Alerts -->
        @include('partials.alerts')
        @includeWhen(\App\Support\Portals::on() && request()->url() === \App\Support\PortalHome::url(auth()->user()), 'pwa.install-card', ['class' => 'mb-6'])

        <!-- Page Content -->
        <div class="p-4 sm:p-6 pb-36 lg:pb-6">
            @yield('content')
        </div>
    </main>


    <!-- Alpine.js CDN (for interactivity) -->
    <script defer src="https://cdn.jsdelivr.net/npm/alpinejs@3.x.x/dist/cdn.min.js"></script>
    
    <!-- Canvas Confetti CDN -->
    <script src="https://cdn.jsdelivr.net/npm/canvas-confetti@1.6.0/dist/confetti.browser.min.js"></script>

    <!-- Pop-up messages from the team -->
    @include('partials.announcement-modal')

    <!-- What waits for the team, on every page -->
    @if(\App\Services\Bubble\Bubble::side(auth()->user(), request()) === 'admin')@include('partials.bubble', ['side' => 'admin'])@endif

    <!-- Additional Scripts -->
    @stack('scripts')
</body>
</html>
