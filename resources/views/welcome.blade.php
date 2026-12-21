@php
    $tones = [
        'violet' => ['chip' => 'bg-violet-100 text-violet-800', 'ring' => 'hover:ring-violet-300', 'icon' => 'bg-violet-100', 'bar' => 'from-violet-500 to-fuchsia-500', 'link' => 'text-violet-700'],
        'sky' => ['chip' => 'bg-sky-100 text-sky-800', 'ring' => 'hover:ring-sky-300', 'icon' => 'bg-sky-100', 'bar' => 'from-sky-500 to-cyan-400', 'link' => 'text-sky-700'],
        'emerald' => ['chip' => 'bg-emerald-100 text-emerald-800', 'ring' => 'hover:ring-emerald-300', 'icon' => 'bg-emerald-100', 'bar' => 'from-emerald-500 to-teal-400', 'link' => 'text-emerald-700'],
        'amber' => ['chip' => 'bg-amber-100 text-amber-900', 'ring' => 'hover:ring-amber-300', 'icon' => 'bg-amber-100', 'bar' => 'from-amber-400 to-orange-500', 'link' => 'text-amber-800'],
    ];
    $applyUrl = route('register');
    $website = $org['website'] ? (str_starts_with($org['website'], 'http') ? $org['website'] : 'https://' . $org['website']) : null;
@endphp
<!DOCTYPE html>
<html lang="en" class="scroll-smooth">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>I-NNOVA Kickstarter (IKS) | Tech internships in Software, Data, Cybersecurity and Cloud</title>
    <meta name="description" content="Do your internship like a real tech job. Pick Software Engineering, Data Science, Cybersecurity or Cloud Engineering, work on real company projects online, practise interviews, and finish with an attestation anyone can verify. By {{ $org['name'] }}, Bamenda, Cameroon.">
    <meta name="theme-color" content="#6d28d9">
    <link rel="canonical" href="{{ url('/') }}">
    <meta property="og:type" content="website">
    <meta property="og:title" content="I-NNOVA Kickstarter: your internship, done like a real tech job">
    <meta property="og:description" content="Software Engineering, Data Science, Cybersecurity and Cloud. Real projects, voice interview practice and a verifiable attestation. Fully online, from Cameroon.">
    <meta property="og:url" content="{{ url('/') }}">
    <meta property="og:image" content="{{ asset('pwa/icon-512.png') }}">
    <link rel="icon" type="image/png" href="{{ asset('pwa/icon-192.png') }}">
    <link rel="apple-touch-icon" href="{{ asset('pwa/apple-touch-icon.png') }}">

    <link rel="preconnect" href="https://fonts.bunny.net">
    <link href="https://fonts.bunny.net/css?family=inter:400,500,600,700|bricolage-grotesque:600,700,800&display=swap" rel="stylesheet">

    <script>document.documentElement.classList.add('js')</script>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    <style>
        [x-cloak] { display: none !important; }
        .font-display { font-family: 'Bricolage Grotesque', 'Inter', ui-sans-serif, system-ui, sans-serif; letter-spacing: -0.02em; }
        .warm-glow {
            background:
                radial-gradient(60rem 30rem at 85% -10%, rgba(139, 92, 246, .16), transparent 60%),
                radial-gradient(40rem 24rem at -10% 20%, rgba(251, 191, 36, .18), transparent 60%);
        }
        .dots { background-image: radial-gradient(rgba(120, 53, 15, .10) 1px, transparent 1px); background-size: 22px 22px; }
        .js .reveal { opacity: 0; transform: translateY(18px); transition: opacity .6s ease, transform .6s ease; }
        .js .reveal.in { opacity: 1; transform: none; }
        @media (prefers-reduced-motion: reduce) {
            .js .reveal { opacity: 1; transform: none; transition: none; }
            .float-soft { animation: none !important; }
        }
        @keyframes float-soft { 0%, 100% { transform: translateY(0) } 50% { transform: translateY(-8px) } }
        .float-soft { animation: float-soft 6s ease-in-out infinite; }
        details > summary { list-style: none; }
        details > summary::-webkit-details-marker { display: none; }
        details[open] .faq-plus { transform: rotate(45deg); }
    </style>
</head>
<body class="antialiased font-sans" style="background:#fffaf3;color:#1c1917">

{{-- ============ NAV ============ --}}
<header x-data="{ open: false, scrolled: false }" @scroll.window="scrolled = window.scrollY > 10"
        :class="scrolled ? 'bg-white/90 backdrop-blur shadow-sm' : 'bg-transparent'"
        class="fixed inset-x-0 top-0 z-50 transition-colors duration-300">
    <nav class="mx-auto flex max-w-7xl items-center justify-between px-4 py-3 sm:px-6 lg:px-8" aria-label="Main">
        <a href="{{ url('/') }}" class="flex items-center gap-2.5" aria-label="I-NNOVA Kickstarter home">
            <span class="flex h-10 w-10 items-center justify-center rounded-xl bg-gradient-to-br from-violet-600 to-blue-700 shadow-md shadow-violet-500/30">
                <svg class="h-6 w-6 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 10V3L4 14h7v7l9-11h-7z"/></svg>
            </span>
            <span class="leading-tight">
                <span class="block font-display text-lg font-extrabold text-stone-900">IKS</span>
                <span class="block text-[11px] font-medium text-stone-500">I-NNOVA Kickstarter</span>
            </span>
        </a>

        <div class="hidden items-center gap-8 text-sm font-medium text-stone-600 lg:flex">
            <a href="#tracks" class="hover:text-violet-700">Tracks</a>
            <a href="#inside" class="hover:text-violet-700">What you'll do</a>
            <a href="#how" class="hover:text-violet-700">How to join</a>
            <a href="#faq" class="hover:text-violet-700">Questions</a>
            <a href="#employers" class="hover:text-violet-700">Employers</a>
        </div>

        <div class="hidden items-center gap-3 lg:flex">
            @auth
                <a href="{{ route('dashboard') }}" class="rounded-full bg-violet-700 px-5 py-2.5 text-sm font-semibold text-white shadow-md shadow-violet-700/25 hover:bg-violet-800">Open my portal</a>
            @else
                <a href="{{ route('login') }}" class="rounded-full px-4 py-2.5 text-sm font-semibold text-stone-700 hover:text-violet-700">Sign in</a>
                <a href="{{ $applyUrl }}" class="rounded-full bg-violet-700 px-5 py-2.5 text-sm font-semibold text-white shadow-md shadow-violet-700/25 hover:bg-violet-800">Apply now</a>
            @endauth
        </div>

        <button type="button" class="rounded-lg p-2 text-stone-700 lg:hidden" @click="open = !open" :aria-expanded="open.toString()" aria-controls="mobile-menu">
            <span class="sr-only">Menu</span>
            <svg x-show="!open" class="h-6 w-6" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-width="2" d="M4 7h16M4 12h16M4 17h16"/></svg>
            <svg x-show="open" x-cloak class="h-6 w-6" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-width="2" d="M6 6l12 12M18 6L6 18"/></svg>
        </button>
    </nav>

    <div id="mobile-menu" x-show="open" x-cloak x-transition.opacity @click.outside="open = false" class="border-t border-stone-200 bg-white px-4 pb-5 pt-2 shadow-lg lg:hidden">
        <div class="flex flex-col text-base font-medium text-stone-700" @click="open = false">
            <a href="#tracks" class="py-3">Tracks</a>
            <a href="#inside" class="py-3">What you'll do</a>
            <a href="#how" class="py-3">How to join</a>
            <a href="#faq" class="py-3">Questions</a>
            <a href="#employers" class="py-3">Employers</a>
        </div>
        <div class="mt-3 grid grid-cols-2 gap-3">
            @auth
                <a href="{{ route('dashboard') }}" class="col-span-2 rounded-full bg-violet-700 py-3 text-center font-semibold text-white">Open my portal</a>
            @else
                <a href="{{ route('login') }}" class="rounded-full border border-stone-300 py-3 text-center font-semibold text-stone-800">Sign in</a>
                <a href="{{ $applyUrl }}" class="rounded-full bg-violet-700 py-3 text-center font-semibold text-white">Apply now</a>
            @endauth
        </div>
    </div>
</header>

<main>
{{-- ============ HERO ============ --}}
<section class="warm-glow relative overflow-hidden pb-20 pt-28 sm:pt-36 lg:pb-28">
    <div class="mx-auto grid max-w-7xl items-center gap-14 px-4 sm:px-6 lg:grid-cols-2 lg:px-8">
        <div>
            <p class="inline-flex items-center gap-2 rounded-full border border-amber-300 bg-amber-50 px-3 py-1 text-xs font-semibold text-amber-900">
                <span class="inline-flex h-3 w-[18px] overflow-hidden rounded-[2px] ring-1 ring-black/10" aria-hidden="true"><span class="w-1/3 bg-green-600"></span><span class="w-1/3 bg-red-600"></span><span class="w-1/3 bg-yellow-400"></span></span> By {{ $org['name'] }} · fully online
            </p>
            <h1 class="font-display mt-5 text-4xl font-extrabold leading-[1.05] text-stone-900 sm:text-5xl lg:text-6xl">
                Your internship,<br>done like a <span class="relative whitespace-nowrap text-violet-700">real tech job<svg class="absolute -bottom-2 left-0 h-3 w-full text-amber-400" viewBox="0 0 200 12" preserveAspectRatio="none" aria-hidden="true"><path d="M2 9c40-6 120-8 196-3" stroke="currentColor" stroke-width="4" fill="none" stroke-linecap="round"/></svg></span>.
            </h1>
            <p class="mt-6 max-w-xl text-lg leading-relaxed text-stone-600">
                Pick a track, join a company team, and work on its real problems in your browser.
                Practise interviews out loud, show your work, and finish with an attestation anyone can check online.
            </p>
            <div class="mt-8 flex flex-col gap-3 sm:flex-row">
                @auth
                    <a href="{{ route('dashboard') }}" class="inline-flex items-center justify-center gap-2 rounded-full bg-violet-700 px-7 py-4 font-semibold text-white shadow-lg shadow-violet-700/25 hover:bg-violet-800">Open my portal <span aria-hidden="true">→</span></a>
                @else
                    <a href="{{ $applyUrl }}" class="inline-flex items-center justify-center gap-2 rounded-full bg-violet-700 px-7 py-4 font-semibold text-white shadow-lg shadow-violet-700/25 hover:bg-violet-800">Apply as a fellow <span aria-hidden="true">→</span></a>
                @endauth
                <a href="#tracks" class="inline-flex items-center justify-center rounded-full border border-stone-300 bg-white px-7 py-4 font-semibold text-stone-800 hover:border-violet-400 hover:text-violet-700">See the four tracks</a>
            </div>
            <ul class="mt-8 flex flex-wrap gap-x-6 gap-y-2 text-sm text-stone-600">
                <li class="flex items-center gap-2"><span class="text-emerald-600" aria-hidden="true">✔</span> Academic, company or independent interns</li>
                <li class="flex items-center gap-2"><span class="text-emerald-600" aria-hidden="true">✔</span> 1 to 12 months</li>
                <li class="flex items-center gap-2"><span class="text-emerald-600" aria-hidden="true">✔</span> Works on a laptop or phone</li>
            </ul>
        </div>

        {{-- Picture of a fellow's day in the portal --}}
        <div class="relative mx-auto w-full max-w-md sm:pb-20 sm:pt-10 lg:max-w-none" aria-hidden="true">
            <div class="absolute -right-6 -top-6 h-40 w-40 rounded-full bg-amber-300/40 blur-3xl"></div>
            <div class="absolute -bottom-10 -left-6 h-48 w-48 rounded-full bg-violet-400/30 blur-3xl"></div>

            <div class="relative rounded-3xl border border-stone-200 bg-white p-5 shadow-2xl shadow-stone-900/10 sm:p-6">
                <div class="flex items-center justify-between">
                    <div>
                        <p class="text-xs font-semibold uppercase tracking-wider text-stone-400">Today</p>
                        <p class="font-display text-xl font-bold text-stone-900">Good morning, Brenda 👋</p>
                    </div>
                    <span class="rounded-full bg-emerald-100 px-3 py-1 text-xs font-semibold text-emerald-800">On track</span>
                </div>
                <ul class="mt-5 space-y-3 text-sm">
                    <li class="flex items-center gap-3 rounded-2xl bg-stone-50 p-3">
                        <span class="flex h-8 w-8 items-center justify-center rounded-full bg-emerald-500 text-white">✓</span>
                        <span class="flex-1"><span class="font-semibold text-stone-800">Lesson:</span> <span class="text-stone-600">Which branch sells the most rice?</span></span>
                        <span class="rounded-md bg-sky-100 px-2 py-0.5 text-[11px] font-semibold text-sky-800">SQL</span>
                    </li>
                    <li class="flex items-center gap-3 rounded-2xl bg-violet-50 p-3 ring-1 ring-violet-200">
                        <span class="flex h-8 w-8 items-center justify-center rounded-full bg-violet-600 text-white">🎙</span>
                        <span class="flex-1"><span class="font-semibold text-stone-800">Talk it through:</span> <span class="text-stone-600">explain your answer out loud</span></span>
                        <span class="text-xs font-semibold text-violet-700">Next</span>
                    </li>
                    <li class="flex items-center gap-3 rounded-2xl bg-stone-50 p-3">
                        <span class="flex h-8 w-8 items-center justify-center rounded-full border-2 border-stone-300 text-stone-400">3</span>
                        <span class="flex-1"><span class="font-semibold text-stone-800">Typing practice</span> <span class="text-stone-600">· 10 minutes</span></span>
                    </li>
                </ul>
                <div class="mt-5">
                    <div class="flex justify-between text-xs font-medium text-stone-500"><span>Weekly bar</span><span>3 of 5 days</span></div>
                    <div class="mt-1.5 h-2.5 overflow-hidden rounded-full bg-stone-100"><div class="h-full w-3/5 rounded-full bg-gradient-to-r from-violet-500 to-amber-400"></div></div>
                </div>
            </div>

            <div class="float-soft absolute bottom-0 -right-3 hidden w-64 rounded-2xl border border-stone-200 bg-stone-900 p-4 font-mono text-xs text-stone-200 shadow-xl sm:block">
                <p class="text-stone-400"># in your browser, no install</p>
                <p><span class="text-emerald-400">fellow@nkt</span>:<span class="text-sky-400">~</span>$ grep 502 access.log | wc -l</p>
                <p class="text-amber-300">137</p>
            </div>
            <div class="float-soft absolute -left-6 top-0 hidden rounded-2xl border border-stone-200 bg-white px-4 py-3 text-sm shadow-xl sm:block" style="animation-delay:-3s">
                <p class="font-semibold text-stone-800">Mock interview ✓</p>
                <p class="text-xs text-stone-500">Answered by voice, reviewed by a mentor</p>
            </div>
        </div>
    </div>
</section>

{{-- ============ TRUE NUMBERS ============ --}}
<section aria-label="IKS in numbers" class="border-y border-stone-200 bg-white">
    <dl class="mx-auto grid max-w-7xl grid-cols-2 gap-px bg-stone-200 lg:grid-cols-4">
        <div class="bg-white px-6 py-7 text-center">
            <dt class="text-sm text-stone-500">Career tracks</dt>
            <dd class="font-display mt-1 text-3xl font-extrabold text-stone-900">{{ count($tracks) }}</dd>
        </div>
        <div class="bg-white px-6 py-7 text-center">
            <dt class="text-sm text-stone-500">Lessons, labs and projects</dt>
            <dd class="font-display mt-1 text-3xl font-extrabold text-stone-900">{{ number_format($activityTotal) }}</dd>
        </div>
        <div class="bg-white px-6 py-7 text-center">
            <dt class="text-sm text-stone-500">Real job adverts studied</dt>
            <dd class="font-display mt-1 text-3xl font-extrabold text-stone-900">{{ number_format($advertTotal) }}</dd>
        </div>
        <div class="bg-white px-6 py-7 text-center">
            <dt class="text-sm text-stone-500">Days in each chapter</dt>
            <dd class="font-display mt-1 text-3xl font-extrabold text-stone-900">14</dd>
        </div>
    </dl>
</section>

{{-- ============ TRACKS ============ --}}
<section id="tracks" class="scroll-mt-20 py-20 sm:py-28">
    <div class="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8">
        <div class="reveal mx-auto max-w-2xl text-center">
            <p class="text-sm font-semibold uppercase tracking-wider text-violet-700">The tracks</p>
            <h2 class="font-display mt-3 text-3xl font-extrabold text-stone-900 sm:text-4xl">Pick the job you want. We'll walk you there.</h2>
            <p class="mt-4 text-lg text-stone-600">Each track drops you into a company with real problems to solve, then lets you choose the direction you want to grow in.</p>
        </div>

        <div class="mt-14 grid gap-6 md:grid-cols-2">
            @foreach($tracks as $track)
                @php $t = $tones[$track['tone']]; @endphp
                <article class="reveal group relative flex flex-col overflow-hidden rounded-3xl border border-stone-200 bg-white p-7 shadow-sm ring-1 ring-transparent transition hover:-translate-y-0.5 hover:shadow-lg {{ $t['ring'] }}">
                    <div class="absolute inset-x-0 top-0 h-1.5 bg-gradient-to-r {{ $t['bar'] }}"></div>
                    <div class="flex items-start gap-4">
                        <span class="flex h-14 w-14 shrink-0 items-center justify-center rounded-2xl text-3xl {{ $t['icon'] }}" aria-hidden="true">{{ $track['icon'] }}</span>
                        <div>
                            <h3 class="font-display text-2xl font-bold text-stone-900">{{ $track['name'] }}</h3>
                            <p class="mt-1 font-medium text-stone-700">{{ $track['pitch'] }}</p>
                        </div>
                    </div>
                    <p class="mt-5 text-stone-600">{{ $track['story'] }}</p>
                    <div class="mt-5">
                        <p class="text-xs font-semibold uppercase tracking-wider text-stone-400">{{ $track['slug'] === 'cloud-engineering' ? 'You will work on' : 'Choose your direction' }}</p>
                        <ul class="mt-2 flex flex-wrap gap-2">
                            @foreach($track['pathways'] as $p)
                                <li class="rounded-full px-3 py-1 text-xs font-semibold {{ $t['chip'] }}">{{ $p }}</li>
                            @endforeach
                        </ul>
                    </div>
                    <div class="mt-auto flex flex-wrap items-center justify-between gap-3 border-t border-stone-100 pt-5 text-sm">
                        <span class="text-stone-500">Aims at: <span class="font-semibold text-stone-800">{{ $track['first_job'] }}</span></span>
                        <span class="text-stone-500">
                            {{ implode(' · ', array_filter([
                                $track['activities'] > 0 ? number_format($track['activities']) . ' activities' : null,
                                $track['adverts'] > 0 ? 'built on ' . $track['adverts'] . ' real job adverts' : null,
                            ])) }}
                        </span>
                    </div>
                </article>
            @endforeach
        </div>
    </div>
</section>

{{-- ============ WHAT YOU'LL DO ============ --}}
<section id="inside" class="scroll-mt-20 bg-white py-20 sm:py-28">
    <div class="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8">
        <div class="reveal mx-auto max-w-2xl text-center">
            <p class="text-sm font-semibold uppercase tracking-wider text-violet-700">What you'll do</p>
            <h2 class="font-display mt-3 text-3xl font-extrabold text-stone-900 sm:text-4xl">Not videos to watch. Work to do.</h2>
            <p class="mt-4 text-lg text-stone-600">Everything is built so that you practise the job itself, every day, and can prove it at the end.</p>
        </div>

        {{-- Lesson demo --}}
        <div class="reveal mt-14 grid items-center gap-10 rounded-[2rem] bg-stone-900 p-6 text-white sm:p-10 lg:grid-cols-2">
            <div>
                <span class="rounded-full bg-white/10 px-3 py-1 text-xs font-semibold text-amber-300">Inside a lesson</span>
                <h3 class="font-display mt-4 text-2xl font-bold sm:text-3xl">Try it right there in the lesson</h3>
                <p class="mt-3 text-stone-300">Lessons come with a "Try it here" panel: write Python, SQL or JavaScript, or use a Linux terminal, straight in your browser. Nothing to install before you start.</p>
                <ul class="mt-6 space-y-3 text-stone-200">
                    <li class="flex gap-3"><span class="text-amber-300" aria-hidden="true">●</span> Quick checks tell you at once if you've understood.</li>
                    <li class="flex gap-3"><span class="text-amber-300" aria-hidden="true">●</span> Each chapter ends with a project for the company in your story.</li>
                    <li class="flex gap-3"><span class="text-amber-300" aria-hidden="true">●</span> Your work is reviewed, with a person making the final call.</li>
                </ul>
            </div>
            <div class="overflow-hidden rounded-2xl bg-stone-950 ring-1 ring-white/10" aria-hidden="true">
                <div class="flex items-center gap-2 border-b border-white/10 px-4 py-3 text-xs text-stone-400">
                    <span class="h-3 w-3 rounded-full bg-rose-400"></span><span class="h-3 w-3 rounded-full bg-amber-300"></span><span class="h-3 w-3 rounded-full bg-emerald-400"></span>
                    <span class="ml-3 rounded-md bg-white/10 px-2 py-0.5 text-white">SQL</span><span>Python</span><span>Terminal</span>
                </div>
                <pre class="overflow-x-auto p-5 font-mono text-[13px] leading-relaxed"><span class="text-violet-300">SELECT</span> branch, <span class="text-sky-300">SUM</span>(qty) <span class="text-violet-300">AS</span> bags
<span class="text-violet-300">FROM</span> sales
<span class="text-violet-300">WHERE</span> product = <span class="text-amber-300">'Rice 25kg'</span>
<span class="text-violet-300">GROUP BY</span> branch
<span class="text-violet-300">ORDER BY</span> bags <span class="text-violet-300">DESC</span>;</pre>
                <div class="border-t border-white/10 px-5 py-4 font-mono text-[13px]">
                    <div class="grid grid-cols-2 gap-y-1 text-stone-300"><span class="text-stone-500">branch</span><span class="text-stone-500">bags</span><span>Nkwen</span><span>412</span><span>Mile 4</span><span>318</span><span>Bafoussam</span><span>207</span></div>
                    <p class="mt-3 text-emerald-400">✓ Correct: Nkwen sells the most.</p>
                </div>
            </div>
        </div>

        {{-- Feature grid --}}
        @php
            $features = [
                ['🎙️', 'Talk it through', 'Each lesson asks you to explain an idea out loud, in your own words. That\'s how you get ready to speak about your work.'],
                ['💬', 'Speak like a pro', 'Learn the key words of your field and when to use them, so you sound like the job you want.'],
                ['🧑‍💼', 'Mock interviews', 'Questions come in writing and you answer by voice. No camera needed. A mentor reviews how you did.'],
                ['📈', 'Job Market', 'See which skills real employers ask for, from adverts in Africa, the UK, the US and remote jobs, and how close you are.'],
                ['🎬', 'Show & Tell', 'Record a short video of your chapter projects. It becomes part of a portfolio you can share with employers.'],
                ['✅', 'A clear plan for every day', 'Your Today list says exactly what to do next. The weekly bar shows if you\'re keeping a steady pace.'],
                ['🤝', 'You\'re never alone', 'Team chapters with a squad, a study partner, small mentor pods, and an "Ask a Human" button when you\'re stuck.'],
                ['🏕️', 'Base Camp & Practice Lab', 'Strengthen the basics, typing included, then keep sharp with daily challenges, flashcards and a weekly detective case.'],
                ['📱', 'An app on your phone', 'Install the portal on your phone like an app and get reminders, so a busy day doesn\'t make you fall behind.'],
            ];
        @endphp
        <div class="mt-14 grid gap-5 sm:grid-cols-2 lg:grid-cols-3">
            @foreach($features as [$icon, $title, $text])
                <div class="reveal rounded-3xl border border-stone-200 p-6 transition hover:border-violet-300 hover:bg-violet-50/40" style="background:#fffdf9">
                    <span class="text-3xl" aria-hidden="true">{{ $icon }}</span>
                    <h3 class="font-display mt-3 text-lg font-bold text-stone-900">{{ $title }}</h3>
                    <p class="mt-2 text-stone-600">{{ $text }}</p>
                </div>
            @endforeach
        </div>
    </div>
</section>

{{-- ============ HOW TO JOIN ============ --}}
<section id="how" class="dots scroll-mt-20 py-20 sm:py-28">
    <div class="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8">
        <div class="reveal mx-auto max-w-2xl text-center">
            <p class="text-sm font-semibold uppercase tracking-wider text-violet-700">How to join</p>
            <h2 class="font-display mt-3 text-3xl font-extrabold text-stone-900 sm:text-4xl">From application to attestation</h2>
        </div>
        @php
            $steps = [
                ['Apply online', 'Create your account, choose your track and tell us about your internship: from your school, from your company, or on your own. It takes a few minutes.'],
                ['Talk with us', 'The I-NNOVA team interviews you and reviews your application. Any fee is agreed with you after the interview. There is no fixed price.'],
                ['Learn by doing', 'Work through your track one 14-day chapter at a time: lessons, labs, a project and a review, with the team in your story.'],
                ['Show what you can do', 'Build your portfolio, record your Show & Tell videos and practise interviews until you\'re comfortable.'],
                ['Get your attestation', 'Finish your internship with an attestation in English and French. Its QR code lets anyone check it online.'],
            ];
        @endphp
        <ol class="mt-14 grid gap-5 md:grid-cols-5">
            @foreach($steps as $i => [$title, $text])
                <li class="reveal relative rounded-3xl border border-stone-200 bg-white p-6 shadow-sm">
                    <span class="font-display flex h-10 w-10 items-center justify-center rounded-full {{ $i === 4 ? 'bg-amber-400 text-stone-900' : 'bg-violet-700 text-white' }} text-lg font-bold">{{ $i + 1 }}</span>
                    <h3 class="font-display mt-4 text-lg font-bold text-stone-900">{{ $title }}</h3>
                    <p class="mt-2 text-sm leading-relaxed text-stone-600">{{ $text }}</p>
                </li>
            @endforeach
        </ol>
        <p class="reveal mx-auto mt-8 max-w-2xl text-center text-sm text-stone-500">
            Fees, when there are any, are paid in the portal with MTN Mobile Money or Orange Money, all at once or in parts, and every payment comes with a receipt.
        </p>
    </div>
</section>

{{-- ============ VERIFY ============ --}}
<section class="bg-white py-20 sm:py-24">
    <div class="mx-auto grid max-w-7xl items-center gap-10 px-4 sm:px-6 lg:grid-cols-2 lg:px-8">
        <div class="reveal">
            <p class="text-sm font-semibold uppercase tracking-wider text-violet-700">Proof you can show</p>
            <h2 class="font-display mt-3 text-3xl font-extrabold text-stone-900 sm:text-4xl">Every attestation can be checked</h2>
            <p class="mt-4 text-lg text-stone-600">
                Schools and employers don't have to take anyone's word for it. Each IKS attestation has a reference and a code.
                Type them here, or scan the QR code on the document, to see whether it is genuine.
            </p>
        </div>
        <form method="POST" action="{{ route('attestation.find') }}" class="reveal rounded-3xl border border-stone-200 p-6 shadow-sm sm:p-8" style="background:#fffaf3">
            @csrf
            <h3 class="font-display text-xl font-bold text-stone-900">Check an attestation</h3>
            <div class="mt-5 grid gap-4 sm:grid-cols-2">
                <label class="block">
                    <span class="text-sm font-medium text-stone-700">Reference</span>
                    <input name="reference" required maxlength="30" autocomplete="off" placeholder="IKS-ATT-2026-0001" class="mt-1 w-full rounded-xl border border-stone-300 bg-white px-4 py-3 text-stone-900 placeholder:text-stone-400 focus:border-violet-500 focus:outline-none focus:ring-2 focus:ring-violet-200">
                </label>
                <label class="block">
                    <span class="text-sm font-medium text-stone-700">Verification code</span>
                    <input name="code" required maxlength="12" autocomplete="off" class="mt-1 w-full rounded-xl border border-stone-300 bg-white px-4 py-3 uppercase text-stone-900 focus:border-violet-500 focus:outline-none focus:ring-2 focus:ring-violet-200">
                </label>
            </div>
            <button type="submit" class="mt-5 w-full rounded-full bg-stone-900 py-3 font-semibold text-white hover:bg-stone-800 sm:w-auto sm:px-8">Check it</button>
        </form>
    </div>
</section>

{{-- ============ FAQ ============ --}}
<section id="faq" class="scroll-mt-20 py-20 sm:py-28">
    <div class="mx-auto max-w-3xl px-4 sm:px-6 lg:px-8">
        <div class="reveal text-center">
            <p class="text-sm font-semibold uppercase tracking-wider text-violet-700">Questions</p>
            <h2 class="font-display mt-3 text-3xl font-extrabold text-stone-900 sm:text-4xl">What people usually ask</h2>
        </div>
        @php
            $faqs = [
                ['Who can apply?', 'Students who need an academic internship, people sent by their company, and anyone who wants to build tech skills on their own as an independent fellow.'],
                ['Do I need experience?', 'No. Every track starts from the beginning, and Base Camp helps you with the basics, typing included. What you need is the will to practise every week.'],
                ['How long does it last?', 'As long as your internship: from 1 to 12 months. The track is split into chapters of 14 days each.'],
                ['Is it online?', 'Yes. You work from wherever you are, in your browser. The I-NNOVA team is based in Bamenda, Cameroon.'],
                ['How much does it cost?', 'There is no fixed price. Any fee is agreed with you after your interview. You pay in the portal with MTN Mobile Money or Orange Money, all at once or in parts.'],
                ['What do I need?', 'An internet connection and a laptop or computer for the projects. Many daily tasks, reminders and practice also work on a phone.'],
                ['What do I get at the end?', 'Real projects in your portfolio, Show & Tell videos, interview practice, and an attestation in English and French that anyone can verify online.'],
            ];
        @endphp
        <div class="mt-12 space-y-3">
            @foreach($faqs as [$q, $a])
                <details class="reveal group rounded-2xl border border-stone-200 bg-white px-6 py-5 open:shadow-md">
                    <summary class="flex cursor-pointer items-center justify-between gap-4 font-semibold text-stone-900">
                        {{ $q }}
                        <span class="faq-plus flex h-8 w-8 shrink-0 items-center justify-center rounded-full bg-violet-100 text-xl text-violet-700 transition-transform" aria-hidden="true">+</span>
                    </summary>
                    <p class="mt-3 leading-relaxed text-stone-600">{{ $a }}</p>
                </details>
            @endforeach
        </div>
    </div>
</section>

{{-- ============ EMPLOYERS ============ --}}
<section id="employers" class="scroll-mt-20 pb-20 sm:pb-28">
    <div class="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8">
        <div class="reveal grid items-center gap-8 rounded-[2rem] border border-amber-200 bg-gradient-to-br from-amber-50 to-orange-50 p-8 sm:p-12 lg:grid-cols-3">
            <div class="lg:col-span-2">
                <p class="text-sm font-semibold uppercase tracking-wider text-amber-800">For schools and employers</p>
                <h2 class="font-display mt-3 text-3xl font-extrabold text-stone-900">Work with I-NNOVA</h2>
                <p class="mt-3 text-lg text-stone-700">
                    Send us your students or staff for their internship, meet fellows who are ready for a junior role,
                    or ask us anything about a fellow's attestation. We'll be glad to talk.
                </p>
            </div>
            <div class="flex flex-col gap-3">
                <a href="mailto:{{ $org['email'] }}?subject={{ rawurlencode('Working with I-NNOVA Kickstarter') }}" class="rounded-full bg-stone-900 px-6 py-4 text-center font-semibold text-white hover:bg-stone-800">Email {{ $org['email'] }}</a>
                <a href="{{ route('attestation.lookup') }}" class="rounded-full border border-stone-300 bg-white px-6 py-4 text-center font-semibold text-stone-800 hover:border-violet-400 hover:text-violet-700">Verify an attestation</a>
            </div>
        </div>
    </div>
</section>

{{-- ============ FINAL CALL ============ --}}
<section class="relative overflow-hidden bg-violet-800 py-20 text-white sm:py-24">
    <div class="absolute -right-20 -top-20 h-80 w-80 rounded-full bg-amber-400/30 blur-3xl" aria-hidden="true"></div>
    <div class="absolute -bottom-24 -left-10 h-80 w-80 rounded-full bg-fuchsia-500/30 blur-3xl" aria-hidden="true"></div>
    <div class="reveal relative mx-auto max-w-3xl px-4 text-center sm:px-6">
        <h2 class="font-display text-3xl font-extrabold sm:text-5xl">Start your internship the right way.</h2>
        <p class="mx-auto mt-5 max-w-xl text-lg text-violet-100">Apply in a few minutes. We'll get back to you about your interview.</p>
        <div class="mt-8 flex flex-col justify-center gap-3 sm:flex-row">
            @auth
                <a href="{{ route('dashboard') }}" class="rounded-full bg-amber-400 px-8 py-4 font-semibold text-stone-900 shadow-lg hover:bg-amber-300">Open my portal</a>
            @else
                <a href="{{ $applyUrl }}" class="rounded-full bg-amber-400 px-8 py-4 font-semibold text-stone-900 shadow-lg hover:bg-amber-300">Apply now</a>
                <a href="{{ route('login') }}" class="rounded-full border border-white/40 px-8 py-4 font-semibold text-white hover:bg-white/10">I already have an account</a>
            @endauth
        </div>
    </div>
</section>
</main>

{{-- ============ FOOTER ============ --}}
<footer class="bg-stone-950 text-stone-400">
    <div class="mx-auto grid max-w-7xl gap-10 px-4 py-14 sm:px-6 md:grid-cols-3 lg:px-8">
        <div>
            <div class="flex items-center gap-2.5">
                <span class="flex h-9 w-9 items-center justify-center rounded-xl bg-gradient-to-br from-violet-600 to-blue-700">
                    <svg class="h-5 w-5 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 10V3L4 14h7v7l9-11h-7z"/></svg>
                </span>
                <span class="font-display text-lg font-bold text-white">I-NNOVA Kickstarter</span>
            </div>
            <p class="mt-4 max-w-xs text-sm leading-relaxed">Tech internships in Software Engineering, Data Science, Cybersecurity and Cloud Engineering, run by {{ $org['name'] }}.</p>
        </div>
        <div>
            <h3 class="text-sm font-semibold text-white">On this site</h3>
            <ul class="mt-4 space-y-2 text-sm">
                <li><a href="{{ $applyUrl }}" class="hover:text-white">Apply as a fellow</a></li>
                <li><a href="{{ route('login') }}" class="hover:text-white">Sign in</a></li>
                <li><a href="#tracks" class="hover:text-white">The tracks</a></li>
                <li><a href="{{ route('attestation.lookup') }}" class="hover:text-white">Verify an attestation</a></li>
            </ul>
        </div>
        <div>
            <h3 class="text-sm font-semibold text-white">Contact</h3>
            <ul class="mt-4 space-y-2 text-sm">
                <li><a href="mailto:{{ $org['email'] }}" class="hover:text-white">{{ $org['email'] }}</a></li>
                @if($website)<li><a href="{{ $website }}" class="hover:text-white" rel="noopener">{{ preg_replace('#^https?://#', '', $website) }}</a></li>@endif
                <li>{{ $org['address'] }}</li>
            </ul>
        </div>
    </div>
    <div class="border-t border-white/10 py-6 text-center text-xs">© {{ date('Y') }} {{ $org['name'] }}. All rights reserved.</div>
</footer>

<script>
    (function () {
        var items = document.querySelectorAll('.reveal');
        if (!('IntersectionObserver' in window)) { items.forEach(function (el) { el.classList.add('in'); }); return; }
        var io = new IntersectionObserver(function (entries) {
            entries.forEach(function (e) { if (e.isIntersecting) { e.target.classList.add('in'); io.unobserve(e.target); } });
        }, { rootMargin: '0px 0px -8% 0px' });
        items.forEach(function (el) { io.observe(el); });
    })();
</script>
<script defer src="https://cdn.jsdelivr.net/npm/alpinejs@3.x.x/dist/cdn.min.js"></script>
</body>
</html>
