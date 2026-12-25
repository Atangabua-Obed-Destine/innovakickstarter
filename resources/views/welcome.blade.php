@php
    $look = [
        'software-engineering' => ['se', 'code'], 'data-science' => ['ds', 'chart'], 'cybersecurity' => ['cy', 'shield'], 'cloud-engineering' => ['cl', 'cloud'],
    ];
    $tone = fn (string $slug) => $look[$slug][0] ?? 'se';
    $kindIcon = ['Lesson' => 'book', 'Project' => 'folder', 'Debug challenge' => 'bug', 'Case study' => 'help', 'Mock interview' => 'mic', 'Write-up' => 'pencil'];
    $applyUrl = route('register');
    // Somebody still signed in here, from before the portal had its own address, is taken along signed in (App\Support\PortalMove).
    $portal = \App\Support\Portals::viaSite(route('dashboard'));
    $website = $org['website'] ? (str_starts_with($org['website'], 'http') ? $org['website'] : 'https://' . $org['website']) : null;
    $mail = 'mailto:' . $org['email'] . '?subject=' . rawurlencode('Working with I-NNOVA Kickstarter');
    $faqs = [
        ['Do I need experience?', 'No. Every track starts from the beginning, and Base Camp helps you with the basics, typing included. What you need is the will to practise every week.'],
        ['How much does it cost?', "There is no fixed price. Any fee is agreed with you after your interview. You pay in the portal with MTN Mobile Money or Orange Money, all at once or in parts, and every payment comes with a receipt."],
        ['Who can apply?', 'Anyone who wants to build a career in tech: people who learn on their own, students who need an academic internship, and staff sent by their company.'],
        ['How long does it last?', 'From 1 to 12 months, depending on what you apply for. Each track is split into chapters of 14 days.'],
        ['Is it online?', 'Yes. You work from wherever you are, in your browser. The I-NNOVA team is based in Bamenda, Cameroon.'],
        ['What do I need?', 'An internet connection, and a laptop or computer for the projects. Many daily tasks, reminders and practice also work on a phone.'],
        ['What do I get at the end?', 'Real projects in your portfolio, Show & Tell videos, interview practice, and an attestation in English and French that anyone can check online.'],
    ];
    $tools = ['python' => 'Python', 'mysql' => 'MySQL', 'laravel' => 'Laravel', 'react' => 'React', 'docker' => 'Docker', 'flutter' => 'Flutter', 'git' => 'Git', 'terraform' => 'Terraform', 'unity' => 'Unity', 'pandas' => 'pandas', 'gnubash' => 'Bash', 'burpsuite' => 'Burp Suite', 'kubernetes' => 'Kubernetes', 'javascript' => 'JavaScript', 'n8n' => 'n8n', 'ansible' => 'Ansible'];
    // c = a project, 1 / 2 = plain tiles, + = also shown on a phone
    $pattern = ['c+', '1+', '2+', 'c+', 'c+', '2+', '1+', '2', 'c+', 'c', '2', '1', '2', 'c+', 'c', '1+', '2', 'c', 'c', 'c', '1', '2+', 'c+', 'c'];
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>I-NNOVA Kickstarter (IKS) | Build your tech career in Software, Data, Cybersecurity or Cloud</title>
    <meta name="description" content="Build your tech career by doing the work. Pick Software Engineering, Data Science, Cybersecurity or Cloud Engineering, build company projects in your browser, practise interviews, and finish with an attestation anyone can verify. By {{ $org['name'] }}, Bamenda, Cameroon.">
    <meta name="theme-color" content="#ffffff">
    <link rel="canonical" href="{{ url('/') }}">
    <meta property="og:type" content="website">
    <meta property="og:title" content="I-NNOVA Kickstarter: build your tech career by doing the work">
    <meta property="og:description" content="Software Engineering, Data Science, Cybersecurity and Cloud. Company projects, voice interview practice and an attestation anyone can verify.">
    <meta property="og:url" content="{{ url('/') }}">
    <meta property="og:image" content="{{ asset('pwa/icon-512.png') }}">
    <link rel="icon" type="image/png" href="{{ asset('pwa/icon-192.png') }}">
    <link rel="apple-touch-icon" href="{{ asset('pwa/apple-touch-icon.png') }}">
    {{-- Pieces that enter later are hidden only while the script is on its way: if it never arrives, show everything. --}}
    <script>document.documentElement.classList.add('js');setTimeout(function(){if(!window.iksReady)document.documentElement.classList.remove('js')},6000)</script>
    @vite(['resources/css/landing.css', 'resources/js/landing.js'])
</head>
<body>
@include('partials.going', ['kick' => true])
<a class="skip" href="#main">Skip to the content</a>
@include('landing.icons')

{{-- ================= NAVIGATION ================= --}}
<header class="nav">
    <div class="nav__bar">
        <a class="brand" href="{{ url('/') }}" aria-label="I-NNOVA Kickstarter, home"><svg><use href="#i-logo"/></svg><span>I-NNOVA Kickstarter</span></a>
        <nav class="nav__menu" aria-label="Main">
            <button type="button" class="nav__top" aria-expanded="false" aria-controls="m-tracks">Tracks <svg><use href="#i-caret"/></svg></button>
            <button type="button" class="nav__top" aria-expanded="false" aria-controls="m-inside">How it works <svg><use href="#i-caret"/></svg></button>
            <a class="nav__top" href="#employers">Schools and companies</a>
            <a class="nav__top" href="{{ route('attestation.lookup') }}">Check an attestation</a>
        </nav>
        <div class="nav__side">
            @auth
                <a class="btn btn--s btn--ink" href="{{ $portal }}">Open my portal</a>
            @else
                <a href="{{ route('login') }}">Sign in</a>
                <a class="btn btn--s btn--ink" href="{{ $applyUrl }}">Apply now</a>
            @endauth
        </div>
        <div class="nav__mob">
            <a href="{{ auth()->check() ? $portal : route('login') }}" aria-label="{{ auth()->check() ? 'Open my portal' : 'Sign in' }}"><svg><use href="#i-user"/></svg></a>
            <button type="button" id="menu-btn" aria-expanded="false" aria-controls="drawer" aria-label="Menu"><svg class="i-bars"><use href="#i-bars"/></svg><svg class="i-x"><use href="#i-x"/></svg></button>
        </div>
    </div>

    <div class="mega" id="m-tracks">
        <div class="mega__in mega__in--tracks">
            <div class="mega__tint">
                @foreach(array_slice($tracks, 0, 2) as $t)
                    <button type="button" class="mega__big tone-{{ $tone($t['slug']) }}" data-track="{{ $t['slug'] }}"><span class="mega__pic"><i></i></span><span><b>{{ $t['name'] }}</b><span>{{ $t['pitch'] }}</span></span></button>
                @endforeach
            </div>
            <div class="mega__cols">
                <div>
                    <p class="label">Protect and run</p>
                    @foreach(array_slice($tracks, 2) as $t)
                        <button type="button" class="mega__item tone-{{ $tone($t['slug']) }}" data-track="{{ $t['slug'] }}"><svg><use href="#i-{{ $look[$t['slug']][1] }}"/></svg><span><b>{{ $t['name'] }}</b><span>{{ $t['pitch'] }}</span></span></button>
                    @endforeach
                </div>
                <div>
                    <p class="label">Directions you can take</p>
                    @foreach($tracks as $t)
                        @foreach(array_slice(array_values($t['pathways']), 0, 2) as $p)<button type="button" class="mega__link" data-track="{{ $t['slug'] }}">{{ $p }}</button>@endforeach
                    @endforeach
                </div>
            </div>
        </div>
    </div>
    <div class="mega" id="m-inside">
        <div class="mega__in">
            <div class="mega__cols mega__cols--wide">
                <div>
                    <p class="label">What you do</p>
                    <a class="mega__item" href="#demo"><svg><use href="#i-book"/></svg><span><b>A lesson, start to finish</b><span>Read, try, explain, get reviewed</span></span></a>
                    <a class="mega__item" href="#interviews"><svg><use href="#i-mic"/></svg><span><b>Mock interviews</b><span>Written questions, spoken answers</span></span></a>
                    <a class="mega__item" href="#more"><svg><use href="#i-growth"/></svg><span><b>More ways to get ready</b><span>Job Market, key words, portfolio</span></span></a>
                </div>
                <div>
                    <p class="label">Joining</p>
                    <a class="mega__link" href="#join">How to join</a>
                    <a class="mega__link" href="#projects">Projects you'll build</a>
                    <a class="mega__link" href="{{ $applyUrl }}">Apply</a>
                </div>
                <div>
                    <p class="label">Questions</p>
                    @foreach($faqs as $i => [$q])<a class="mega__link" href="#questions" data-faq="{{ $i }}">{{ $q }}</a>@endforeach
                </div>
            </div>
        </div>
    </div>

    <div class="drawer" id="drawer">
        <details><summary>Tracks <svg><use href="#i-down"/></svg></summary>@foreach($tracks as $t)<button type="button" data-track="{{ $t['slug'] }}">{{ $t['name'] }}</button>@endforeach</details>
        <details><summary>How it works <svg><use href="#i-down"/></svg></summary><a href="#demo">A lesson, start to finish</a><a href="#interviews">Mock interviews</a><a href="#more">More ways to get ready</a><a href="#join">How to join</a><a href="#projects">Projects you'll build</a></details>
        <details><summary>Questions <svg><use href="#i-down"/></svg></summary>@foreach($faqs as $i => [$q])<a href="#questions" data-faq="{{ $i }}">{{ $q }}</a>@endforeach</details>
        <details><summary>Schools and companies <svg><use href="#i-down"/></svg></summary><a href="#employers">Work with us</a><a href="{{ route('attestation.lookup') }}">Check an attestation</a></details>
        <div class="btns">
            @auth
                <a class="btn btn--ink" href="{{ $portal }}">Open my portal</a>
            @else
                <a class="btn btn--soft" href="{{ route('login') }}">Sign in</a><a class="btn btn--ink" href="{{ $applyUrl }}">Apply now</a>
            @endauth
        </div>
    </div>
</header>

<main id="main">
{{-- ================= HERO ================= --}}
<section class="hero">
    <div class="frame">
        <h1 class="h1 words" data-in aria-label="Build your tech career by doing the work"><span style="--w:0">Build</span> <span style="--w:1">your</span> <span style="--w:2">tech</span> <span style="--w:3">career</span><br><span style="--w:4">by</span> <span style="--w:5">doing</span> <span style="--w:6">the</span> <span style="--w:7">work</span></h1>
        <div class="hero__form" data-in>
            @auth
                <a class="btn btn--main" style="min-height:54px;border-radius:8px;padding-inline:26px" href="{{ $portal }}">Open my portal</a>
            @else
                @include('landing.join-form', ['id' => 'email-top'])
            @endauth
            <a class="btn btn--soft" href="#tracks">See the {{ count($tracks) === 4 ? 'four ' : '' }}tracks</a>
        </div>
        <div class="kick__rise" data-in>
            <svg class="burst" viewBox="0 0 230 144" aria-hidden="true">
                <rect x="14" y="24" width="10" height="10" fill="#8fb5f0" style="--x:14px;--y:7px;--d:.36s"/><rect x="38" y="42" width="10" height="10" fill="#f59e0b" style="--x:13px;--y:3px;--d:.12s"/><rect x="24" y="62" width="10" height="10" fill="#10b981" style="--x:15px;--y:0px;--d:.48s"/>
                <rect x="180" y="36" width="10" height="10" fill="#1b5fb4" style="--x:-14px;--y:3px;--d:.18s"/><rect x="194" y="58" width="10" height="10" fill="#0ea5e9" style="--x:-12px;--y:-5px;--d:.3s"/><rect x="212" y="26" width="10" height="10" fill="#ff9a4d" style="--x:-13px;--y:6px;--d:.6s"/>
            </svg>
            <div class="kick__clip"><div>@include('landing.kick', ['id' => 'k1'])</div></div>
        </div>
    </div>
    @include('landing.stripe', ['colours' => ['#1b5fb4', '#f59e0b', '#0ea5e9', '#8fb5f0', '#ff9a4d', '#10b981']])
</section>

{{-- ================= DEMO ================= --}}
<section id="demo" aria-label="A lesson, from start to finish">
    <h2 class="sr">What a lesson looks like: read it, try it in your browser, explain it out loud, get your project reviewed, then show your work</h2>
    @include('landing.demo')
</section>
<div class="gap"></div>

{{-- ================= TICKER ================= --}}
<section aria-label="Inside the tracks">
    <h2 class="sr">Inside the tracks</h2>
    @php
        $stats = array_filter([
            [$activityTotal, 'lessons, labs and projects'], [$advertTotal, 'real job adverts studied'], [14, 'days in each chapter'],
        ], fn ($s) => $s[0] > 0);
        $cells = [];
        foreach ($feed as $i => $f) {
            if ($i % 4 === 0 && ($s = array_shift($stats))) {
                $cells[] = ['n' => $s];
            }
            $cells[] = $f;
        }
        foreach ($stats as $s) {
            $cells[] = ['n' => $s];
        }
    @endphp
    <div class="ticker" style="--t:{{ max(40, count($cells) * 7) }}s">
        <div class="ticker__move">
            @foreach([false, true] as $copy)
                <ul @if($copy) aria-hidden="true" @endif>
                    @foreach($cells as $c)
                        @isset($c['n'])
                            <li class="ticker__c ticker__c--n"><span class="num" data-count="{{ $c['n'][0] }}">{{ number_format($c['n'][0]) }}</span><span>{{ $c['n'][1] }}</span></li>
                        @else
                            <li class="ticker__c tone-{{ $tone($c['slug']) }}"><span><span class="ico"><svg><use href="#i-{{ $kindIcon[$c['kind']] ?? 'book' }}"/></svg></span>{{ $c['kind'] }} <span class="dim">in</span> {{ $c['track'] }}</span><span>{{ $c['title'] }}</span></li>
                        @endisset
                    @endforeach
                </ul>
            @endforeach
        </div>
        @include('landing.play', ['what' => 'the moving list'])
    </div>
</section>
<div class="gap"></div>

{{-- ================= MOCK INTERVIEWS ================= --}}
<section id="interviews" class="row" style="border-top:1px solid var(--line)">
    <div class="frame frame--wide paper show">
        @include('landing.pix')
        <div class="show__head">
            <h2 class="h2">Practise the interview<br>before it counts</h2>
            <p class="lead">Questions come in writing and you answer by voice. No camera needed. A mentor reviews how you did and tells you what to work on.</p>
            <div class="btns">
                @auth<a class="btn btn--main" href="{{ $portal }}">Open my portal</a>@else<a class="btn btn--main" href="{{ $applyUrl }}">Apply as a fellow</a>@endauth
                <a class="btn btn--soft" href="#join">How to join</a>
            </div>
        </div>
        @include('landing.interview')
    </div>
</section>

{{-- ================= TRACKS ================= --}}
<section id="tracks">
    <div class="row head"><h2 class="h2 words" data-in aria-label="Pick your track"><span style="--w:0">Pick</span> <span style="--w:1">your</span> <span style="--w:2">track</span></h2></div>
    <div class="frame frame--wide cells cells--big">
        @foreach($tracks as $i => $t)
            <article class="cell tone-{{ $tone($t['slug']) }} {{ $i > 1 ? 'cell--under' : '' }} {{ $i % 2 === 0 ? 'cell--start' : '' }}">
                <div class="pic paper paper--flat" data-in data-shine style="--fx:{{ $i % 2 ? '16px' : '-16px' }};--fy:0">
                    <div class="pic__card" aria-hidden="true"><div class="pic__in">@include('landing.track-pic', ['slug' => $t['slug']])</div></div>
                    <span class="pic__shine"></span>
                </div>
                <div class="cell__body">
                    <h3 class="h3 cell__name"><svg><use href="#i-{{ $look[$t['slug']][1] }}"/></svg>{{ $t['name'] }}</h3>
                    <p class="lead">{{ $t['pitch'] }}</p>
                    <div class="btns"><button type="button" class="btn btn--s btn--main" data-track="{{ $t['slug'] }}">See what's inside</button>@guest<a class="btn btn--s btn--soft" href="{{ $applyUrl }}">Apply</a>@endguest</div>
                </div>
            </article>
        @endforeach
    </div>
    @include('landing.stripe', ['colours' => ['#8fb5f0', '#ff9a4d', '#7dd3fc', '#10b981', '#7dd3fc', '#00145c']])
</section>

{{-- ================= MORE WAYS ================= --}}
<section id="more">
    <div class="row head"><h2 class="h2 words" data-in aria-label="More ways to get ready"><span style="--w:0">More</span> <span style="--w:1">ways</span> <span style="--w:2">to</span> <span style="--w:3">get</span> <span style="--w:4">ready</span></h2></div>
    <div class="frame frame--wide cells">
        <article class="cell cell--start tone-ds">
            <div class="pic paper paper--flat" data-in data-shine style="--fx:-16px;--fy:0"><div class="pic__card" aria-hidden="true"><div class="pic__in ui">
                <p class="ui__h"><span>What employers ask for</span><span class="tag tone-ds">Data jobs</span></p>
                @foreach($skills as $s)<div class="meter"><div><span>{{ $s['label'] }}</span><span class="dim">{{ $s['percent'] }}%</span></div><u><i style="--v:{{ $s['percent'] }}%"></i></u></div>@endforeach
            </div></div><span class="pic__shine"></span></div>
            <div class="cell__body"><h3 class="h4">Job Market</h3><p class="lead">See which skills real job adverts ask for, and how close you are</p></div>
        </article>
        <article class="cell tone-se">
            <div class="pic paper paper--flat" data-in data-shine style="--fx:16px;--fy:0"><div class="pic__card" aria-hidden="true"><div class="pic__in ui">
                <p class="ui__h"><span>Tell your manager the server is down</span></p>
                <div class="say"><b class="tone-pk" style="color:var(--t)">Before</b>"Sir, the thing is not working. I don't know why."</div>
                <div class="say"><b class="tone-cy" style="color:var(--t)">After</b>"The orders page has been down since 8:40. No data is lost. I've found the cause and I'll have it back within 20 minutes."</div>
                <p class="mt" style="display:flex;gap:6px;flex-wrap:wrap"><span class="tag tone-se">incident</span><span class="tag tone-se">root cause</span><span class="tag tone-se">impact</span></p>
            </div></div><span class="pic__shine"></span></div>
            <div class="cell__body"><h3 class="h4">Speak like a pro</h3><p class="lead">Learn the words of your field and say them out loud, until they're yours</p></div>
        </article>
        <article class="cell cell--under cell--third cell--start tone-pk">
            <div class="pic paper paper--flat" data-in data-shine><div class="pic__card" aria-hidden="true"><div class="pic__in ui">
                <p class="ui__h"><span>Today</span><span class="tag tone-cy">On track</span></p>
                <p class="tick go">Lesson: GROUP BY</p><p class="tick go">Talk it through</p><p class="tick">Typing, 10 minutes</p>
                <div class="meter tone-pk"><div><span>Weekly bar</span><span class="dim">3 of 5 days</span></div><u><i style="--v:60%"></i></u></div>
            </div></div><span class="pic__shine"></span></div>
            <div class="cell__body"><h3 class="h4">Today</h3><p class="lead">One clear list for the day, with reminders on your phone</p></div>
        </article>
        <article class="cell cell--under cell--third tone-cl">
            <div class="pic paper paper--flat" data-in data-shine><div class="pic__card" aria-hidden="true"><div class="pic__in">
                <div class="thumb" style="height:120px"><svg style="width:44px;height:44px"><use href="#i-play"/></svg></div>
                <div class="ui"><p class="ui__h"><span>My first data project</span></p><p class="dim">Show &amp; Tell · 2:40</p></div>
            </div></div><span class="pic__shine"></span></div>
            <div class="cell__body"><h3 class="h4">Show &amp; Tell</h3><p class="lead">Record a short video of your projects for your portfolio</p></div>
        </article>
        <article class="cell cell--under cell--third tone-in">
            <div class="pic paper paper--flat" data-in data-shine><div class="pic__card" aria-hidden="true"><div class="pic__in ui">
                <p class="ui__h"><span>Ask a Human</span></p>
                <div class="say"><b>You</b>I'm stuck. My query gives the same shop twice.</div>
                <div class="say" style="background:var(--muted)"><b>Mentor</b>Look at how the names are written. Is it "Nkwen" everywhere?</div>
            </div></div><span class="pic__shine"></span></div>
            <div class="cell__body"><h3 class="h4">Ask a Human</h3><p class="lead">A mentor, a squad and a study partner when you're stuck</p></div>
        </article>
    </div>
</section>

{{-- ================= PIXEL BAND + SCHOOLS AND COMPANIES ================= --}}
<section id="employers">
    <div class="band" style="border-top:1px solid var(--line)"><div class="frame band__in" data-band aria-hidden="true"><div class="band__grid"></div><div class="band__kick">@include('landing.kick', ['id' => 'k2', 'full' => true])</div></div></div>
    <div class="row"><div class="frame banner">
        <h2 class="h2--s">Have students or staff to train? Send them to us</h2>
        <div class="btns"><a class="btn btn--soft" href="{{ $mail }}">Work with {{ $org['name'] }}</a></div>
    </div></div>
</section>
<div class="gap"></div>

{{-- ================= QUESTIONS + NUMBERS ================= --}}
<section id="questions" class="row" style="border-top:1px solid var(--line)" aria-label="Questions people ask">
    <div class="frame talk">
        <div class="talk__q" data-slides>
            <span class="talk__mark" aria-hidden="true">?</span>
            <div class="talk__slides" aria-live="polite">
                @foreach($faqs as $i => [$q, $a])<div @class(['on' => $i === 0])><h3>{{ $q }}</h3><p>{{ $a }}</p></div>@endforeach
            </div>
            <div class="talk__ctl">
                <button type="button" data-prev aria-label="Previous question"><svg><use href="#i-left"/></svg></button>
                <div class="talk__dots">@foreach($faqs as $i => [$q])<button type="button" aria-label="{{ $q }}" @if($i === 0) aria-current="true" @endif><i></i></button>@endforeach</div>
                <button type="button" data-next aria-label="Next question"><svg><use href="#i-right"/></svg></button>
            </div>
        </div>
        <div class="talk__n">
            <p class="fact"><span class="num num--l" data-count="{{ $projectTotal }}">{{ number_format($projectTotal) }}</span><span>projects to build, across the {{ count($tracks) === 4 ? 'four ' : '' }}tracks</span></p>
            <p class="fact"><span class="num num--l" data-count="{{ $roadTotal }}">{{ $roadTotal }}</span><span>directions to choose from inside the tracks</span></p>
        </div>
    </div>
</section>
<section class="row" aria-label="Tools you'll use">
    <div class="frame">
        <div class="ticker tools">
            @include('landing.tool-icons')
            <p class="label" style="text-align:center;margin-bottom:22px">Tools you'll use</p>
            <div class="ticker__move">
                @foreach([false, true] as $copy)<ul @if($copy) aria-hidden="true" @endif>@foreach($tools as $key => $name)<li><svg><use href="#t-{{ $key }}"/></svg>{{ $name }}</li>@endforeach</ul>@endforeach
            </div>
            @include('landing.play', ['what' => 'the moving list of tools'])
        </div>
    </div>
</section>
<div class="gap"></div>

{{-- ================= HOW TO JOIN ================= --}}
<section id="join" class="row">
    <h2 class="sr">How to join</h2>
    <div class="frame">
        @include('landing.stripe', ['colours' => ['#cfd6e6', '#b0b9cb', '#7dd3fc', '#ff9a4d', '#8fb5f0', '#1b5fb4', '#10b981', '#f59e0b'], 'ball' => true])
        <ol class="join3">
            <li><p class="label">Step 1</p><h3 class="h4">Apply online</h3><p>Create your account, choose your track and tell us how you join: from your school, from your company, or on your own.</p>
                @guest<a class="go-btn" href="{{ $applyUrl }}"><i><svg><use href="#i-arrow"/></svg></i>Apply now</a>@endguest</li>
            <li><p class="label">Step 2</p><h3 class="h4">Talk with us</h3><p>The I-NNOVA team interviews you and looks at your application. If there is a fee, you agree on it together after the interview.</p>
                <a class="go-btn" href="#questions" data-faq="1"><i><svg><use href="#i-arrow"/></svg></i>What does it cost?</a></li>
            <li><p class="label">Step 3</p><h3 class="h4">Work, then prove it</h3><p>Go through your track one 14-day chapter at a time. Finish with an attestation in English and French that anyone can check online.</p>
                <a class="go-btn" href="{{ route('attestation.lookup') }}"><i><svg><use href="#i-arrow"/></svg></i>Check an attestation</a></li>
        </ol>
    </div>
</section>

{{-- ================= PROJECT BOARD + FINAL CALL ================= --}}
<section id="projects" class="row">
    <h2 class="sr">Projects you'll build</h2>
    <div class="row"><div class="board-top frame" style="border-color:transparent" data-in style="--wait:.2s"><div class="kick__clip"><div>@include('landing.kick', ['id' => 'k3'])</div></div></div></div>
    <div class="frame">
        <div class="board" data-board>
            @php $next = 0; @endphp
            @foreach($pattern as $p)
                @php $vis = str_ends_with($p, '+') ? '' : 'only-l'; $card = $p[0] === 'c' ? ($board[$next++] ?? null) : null; @endphp
                @if($card)
                    <button type="button" class="tile {{ $vis }} tone-{{ $tone($card['slug']) }}" data-track="{{ $card['slug'] }}"><span class="tile__in"><b data-decode>{{ $card['title'] }}</b><span>{{ $card['chapter'] }}</span><span>{{ $card['track'] }}</span></span></button>
                @else
                    <span class="t{{ $p[0] === '2' ? 2 : 1 }} {{ $vis }}"></span>
                @endif
            @endforeach
        </div>
        <div class="last">
            <div><p class="label typed" data-in><span data-typed>Your turn</span><i class="block"></i></p><h2 class="h2--s">Start your tech career<br>the right way</h2></div>
            <div>
                <p class="lead">Apply in a few minutes. We'll get back to you about your interview.</p>
                @auth
                    <div class="btns"><a class="btn btn--main" href="{{ $portal }}">Open my portal</a></div>
                @else
                    @include('landing.join-form', ['id' => 'email-end'])
                @endauth
            </div>
        </div>
    </div>
</section>
<div class="gap"></div>
</main>

{{-- ================= FOOTER ================= --}}
<footer class="foot">
    <div class="foot__in">
        <div class="foot__lead">
            <a class="brand" href="{{ url('/') }}"><svg><use href="#i-logo"/></svg><span>I-NNOVA Kickstarter</span></a>
            <p class="label"><i class="block"></i>Check an attestation</p>
            <p>Schools and employers can check any IKS attestation online, in a few seconds.</p>
            <a class="btn btn--s btn--main" href="{{ route('attestation.lookup') }}">Check one</a>
        </div>
        <nav class="foot__cols" aria-label="Footer">
            <div><h2 class="label">Tracks</h2><ul>@foreach($tracks as $t)<li><button type="button" data-track="{{ $t['slug'] }}">{{ $t['name'] }}</button></li>@endforeach</ul></div>
            <div><h2 class="label">How it works</h2><ul><li><a href="#demo">A lesson, start to finish</a></li><li><a href="#interviews">Mock interviews</a></li><li><a href="#more">More ways to get ready</a></li><li><a href="#join">How to join</a></li>@guest<li><a href="{{ $applyUrl }}">Apply</a></li><li><a href="{{ route('login') }}">Sign in</a></li>@endguest</ul></div>
            <div><h2 class="label">Questions</h2><ul>@foreach($faqs as $i => [$q])<li><a href="#questions" data-faq="{{ $i }}">{{ $q }}</a></li>@endforeach</ul></div>
            <div><h2 class="label">Contact</h2><ul><li><a href="mailto:{{ $org['email'] }}">{!! str_replace('@', '<wbr>@', e($org['email'])) !!}</a></li>@if($website)<li><a href="{{ $website }}" rel="noopener">{{ preg_replace('#^https?://#', '', $website) }}</a></li>@endif<li><a href="#employers">Schools and companies</a></li><li><span>{{ $org['address'] }}</span></li></ul></div>
        </nav>
    </div>
    <p class="foot__legal label"><span>© {{ date('Y') }} {{ $org['name'] }}</span><a href="{{ route('privacy') }}">Privacy</a></p>
</footer>

{{-- ================= WHAT'S INSIDE EACH TRACK ================= --}}
@foreach($tracks as $t)
    <dialog class="sheet tone-{{ $tone($t['slug']) }}" id="track-{{ $t['slug'] }}" aria-labelledby="th-{{ $t['slug'] }}">
        <div class="sheet__bar"></div>
        <form method="dialog"><button class="sheet__x" aria-label="Close"><svg><use href="#i-x"/></svg></button></form>
        <div class="sheet__in">
            <h2 class="h2--s" id="th-{{ $t['slug'] }}">{{ $t['name'] }}</h2>
            <p class="lead">{{ $t['story'] }}</p>
            <p class="sheet__nums">@if($t['activities'])<span class="tag">{{ number_format($t['activities']) }} activities</span>@endif @if($t['projects'])<span class="tag">{{ $t['projects'] }} {{ Str::plural('project', $t['projects']) }}</span>@endif @if($t['adverts'])<span class="tag">Built on {{ $t['adverts'] }} job adverts</span>@endif<span class="tag">Aims at: {{ $t['first_job'] }}</span></p>
            @if($t['start'])<h3 class="label sheet__s">Everyone starts with</h3><ol>@foreach($t['start'] as $c)<li>{{ $c }}</li>@endforeach</ol>@endif
            @if(array_filter(array_column($t['roads'], 'chapters')))
                <h3 class="label sheet__s">Then you choose a direction</h3>
                <div class="roads">@foreach($t['roads'] as $r)<div><h4><i class="dot"></i>{{ $r['name'] }}</h4><ul>@foreach($r['chapters'] as $c)<li>{{ $c }}</li>@endforeach</ul></div>@endforeach</div>
            @endif
            @if($t['finish'])<h3 class="label sheet__s">And everyone finishes with</h3><ul>@foreach($t['finish'] as $c)<li>{{ $c }}</li>@endforeach</ul>@endif
            <div class="btns">@guest<a class="btn btn--main" href="{{ $applyUrl }}">Apply as a fellow</a>@endguest<form method="dialog"><button class="btn btn--soft">Close</button></form></div>
        </div>
    </dialog>
@endforeach
</body>
</html>
