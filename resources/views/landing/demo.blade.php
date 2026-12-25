{{-- The moving demo: five short scenes of a fellow's work, played by resources/js/landing.js.
     data-at="ms" shows a piece at that moment, data-type="start,length" types it, data-cur / data-tap move the pointer. --}}
@php
    $steps = [
        ['Read the lesson', 6200, 'curriculum'],
        ['Try it yourself', 7600, 'curriculum'],
        ['Talk it through', 7600, 'pro'],
        ['Get it reviewed', 6600, 'curriculum'],
        ['Show your work', 6600, 'award'],
    ];
    $menu = [
        ['dash', 'home', 'Dashboard'], ['curriculum', 'book', 'Curriculum'], ['lab', 'flask', 'Practice Lab'], ['growth', 'growth', 'My growth'],
        ['pro', 'talk', 'Speak like a pro'], ['market', 'market', 'Job Market'], ['mic', 'mic', 'Mock Interviews'], ['award', 'award', 'My Attestation'],
    ];
@endphp
<div data-demo>
    <div class="stage paper row">
        @include('landing.pix')
        <div class="win tone-se" data-in>
            <div class="win__in" aria-hidden="true">
                <div class="side">
                    <b><svg><use href="#i-logo"/></svg> IKS</b>
                    @foreach($menu as [$key, $icon, $name])<span data-menu="{{ $key }}"><svg><use href="#i-{{ $icon }}"/></svg>{{ $name }}</span>@endforeach
                    <em><i class="ava tone-ds" style="font-style:normal">BN</i> Brenda N.</em>
                </div>
                <div class="panes">
                    {{-- 1. Read --}}
                    <div class="pane on" data-menu-on="curriculum">
                        <div class="pane__top">Data Science <span>›</span> SQL, Spreadsheets &amp; Dashboards <span>›</span> <b>GROUP BY</b></div>
                        <div class="pane__two">
                            <div class="pane__main">
                                <p class="ttl">Which branch sells the most rice?</p>
                                <p>Nkwen Traders writes down every sale. The manager doesn't want to read 9,000 rows: they want one line per branch.</p>
                                <p class="mt"><span class="hl" data-at="900" data-cur="500">GROUP BY</span> puts the rows that share a value into one group, so you can count them or add them up.</p>
                                <div class="card mt">
                                    <table class="tbl"><tr><th>branch</th><th>product</th><th>qty</th></tr><tr><td>Nkwen</td><td>Rice 25kg</td><td>6</td></tr><tr><td>Mile 4</td><td>Rice 25kg</td><td>4</td></tr><tr><td>Nkwen</td><td>Rice 25kg</td><td>9</td></tr></table>
                                </div>
                                <p class="mt"><b style="font-weight:560">Quick check.</b> How many lines will GROUP BY branch give here?</p>
                                <p class="choice">3, one for each sale</p>
                                <p class="choice" data-at="3700" data-cur="2700" data-tap="3600">2, one for each branch</p>
                            </div>
                            <div class="pane__side">
                                <p class="dim" style="margin-bottom:6px">In this lesson</p>
                                <p class="tick" data-at="2400">Read</p><p class="tick" data-at="3900">Quick check</p><p class="tick" data-at="99999">Try it here</p><p class="tick" data-at="99999">Talk it through</p>
                                <div class="card mt tone-se" data-at="1500"><div class="card__h">Key word</div><p style="padding:10px 14px"><b style="font-weight:560">Aggregate</b><br><span class="dim">To turn many rows into one number: a sum, a count or an average.</span></p></div>
                                <div class="card mt tone-cy" data-at="4100"><p style="padding:10px 14px"><b style="font-weight:560">Right.</b> <span class="dim">Two branches, so two groups.</span></p></div>
                            </div>
                        </div>
                    </div>
                    {{-- 2. Try --}}
                    <div class="pane" data-menu-on="curriculum">
                        <div class="pane__top">GROUP BY <span>›</span> <b>Try it here</b></div>
                        <div class="pane__two">
                            <div class="pane__main">
                                <div class="card">
                                    <div class="card__h"><span>SQL</span> <span class="dim" style="font-weight:400">runs in your browser</span> <span class="btn btn--main" data-cur="3700" data-tap="4400">Run</span></div>
                                    <pre class="code" data-type="400,3000"><span class="k">SELECT</span> branch, <span class="f">SUM</span>(qty) <span class="k">AS</span> bags
<span class="k">FROM</span> sales
<span class="k">WHERE</span> product = <span class="s">'Rice 25kg'</span>
<span class="k">GROUP BY</span> branch
<span class="k">ORDER BY</span> bags <span class="k">DESC</span>;</pre>
                                </div>
                                <div class="card mt" data-at="4600">
                                    <table class="tbl"><tr><th>branch</th><th>bags</th></tr><tr class="best" data-at="4800"><td>Nkwen</td><td>412</td></tr><tr data-at="5000"><td>Mile 4</td><td>318</td></tr><tr data-at="5200"><td>Bafoussam</td><td>207</td></tr></table>
                                </div>
                                <p class="mt tag tone-cy" data-at="5700">Correct: Nkwen sells the most</p>
                            </div>
                            <div class="pane__side">
                                <p class="dim" style="margin-bottom:6px">Your goal</p>
                                <p>One line per branch, with the number of bags sold, biggest first.</p>
                                <div class="mt"></div>
                                <p class="tick" data-at="2300">Keep only the rice</p><p class="tick" data-at="2900">One group per branch</p><p class="tick" data-at="3500">Biggest first</p>
                            </div>
                        </div>
                    </div>
                    {{-- 3. Talk --}}
                    <div class="pane" data-menu-on="pro">
                        <div class="pane__top">GROUP BY <span>›</span> <b>Talk it through</b></div>
                        <div class="pane__two">
                            <div class="pane__main">
                                <p class="ttl">The shop manager calls: "So, who sells the most?" Explain what you did and what you found.</p>
                                <div class="card speak"><span class="mic" data-at="1000" data-cur="250" data-tap="950"><svg><use href="#i-mic"/></svg></span><span class="wave" data-wave="1000,5400"></span><time data-clock="1000,5400,38">0:00</time></div>
                                <p class="dim mt">What we heard</p>
                                <p style="font-size:1.07em;min-height:9em" data-type="1500,4700">"I kept only the 25 kilo rice, then I grouped the sales by branch and added up the bags. Nkwen comes first with 412 bags, almost a hundred more than Mile 4. So if we can only refill one shop today, it should be Nkwen."</p>
                            </div>
                            <div class="pane__side">
                                <p class="dim" style="margin-bottom:6px">Did you cover it?</p>
                                <p class="tick" data-at="3000">What you grouped, and why</p><p class="tick" data-at="4600">The answer, with a number</p><p class="tick" data-at="6100">What the manager should do</p>
                                <div class="card mt" data-at="6500"><p style="padding:10px 14px"><b style="font-weight:560">Clear and complete.</b> <span class="dim">Anyone in the shop would understand this.</span></p></div>
                            </div>
                        </div>
                    </div>
                    {{-- 4. Review --}}
                    <div class="pane" data-menu-on="curriculum">
                        <div class="pane__top">Chapter project <span>›</span> <b>Nkwen Traders Branch Performance Dashboard</b></div>
                        <div class="pane__two">
                            <div class="pane__main">
                                <div class="card tone-ds">
                                    <div class="card__h">Bags of rice sold, by branch
                                        <span class="tagswap"><span class="tag tone-cl" data-at="200" data-to="4700">In review</span><span class="tag tone-cy" data-at="4700">Approved</span></span></div>
                                    <div class="bars"><i style="--h:96%" data-at="300"></i><i style="--h:74%" data-at="450"></i><i style="--h:48%" data-at="600"></i></div>
                                    <div class="bars__l"><span>Nkwen</span><span>Mile 4</span><span>Bafoussam</span></div>
                                </div>
                                <div class="note" data-at="1300"><span class="ava tone-cl">M</span><div class="card"><b style="font-weight:560">Your mentor</b><p data-type="1600,2700">Good choice of chart, and the title tells me what I'm looking at. Next time, say which week the numbers come from. Approved, well done.</p></div></div>
                            </div>
                            <div class="pane__side">
                                <p class="dim" style="margin-bottom:6px">What we look at</p>
                                <p class="tick" data-at="2200">The numbers are right</p><p class="tick" data-at="2900">The chart is easy to read</p><p class="tick" data-at="3600">It answers the manager's question</p>
                                <p class="dim mt">A person makes the final decision on every project.</p>
                            </div>
                        </div>
                    </div>
                    {{-- 5. Show --}}
                    <div class="pane" data-menu-on="award">
                        <div class="pane__top"><b>Your portfolio</b></div>
                        <div class="pane__two">
                            <div class="pane__main">
                                <p class="ttl">Brenda's work</p>
                                <div class="grid2">
                                    <div class="card tone-ds" data-at="200"><div class="thumb"><svg><use href="#i-chart"/></svg></div><p>Branch dashboard</p></div>
                                    <div class="card tone-se" data-at="450"><div class="thumb"><svg><use href="#i-play"/></svg></div><p>Show &amp; Tell video</p></div>
                                    <div class="card tone-cy" data-at="700"><div class="thumb"><svg><use href="#i-code"/></svg></div><p>Sales calculator</p></div>
                                    <div class="card tone-pk" data-at="950"><div class="thumb"><svg><use href="#i-book"/></svg></div><p>From messy to clean data</p></div>
                                </div>
                            </div>
                            <div class="pane__side">
                                <div class="card tone-se" data-at="1900">
                                    <div class="card__h">Attestation</div>
                                    <div style="padding:14px;display:grid;gap:10px;justify-items:start">
                                        <svg class="qr" viewBox="0 0 21 21" shape-rendering="crispEdges" fill="#080c15"><path d="M0 0h7v7H0zM1 1v5h5V1zM2 2h3v3H2zM14 0h7v7h-7zM15 1v5h5V1zM16 2h3v3h-3zM0 14h7v7H0zM1 15v5h5v-5zM2 16h3v3H2z" fill-rule="evenodd"/><path d="M9 0h1v2H9zM11 1h2v1h-2zM8 3h2v1H8zM11 4h1v3h-1zM9 6h1v1H9zM8 8h3v1H8zM0 9h2v1H0zM3 8h2v2H3zM6 10h2v1H6zM12 9h2v2h-2zM16 8h1v2h-1zM18 9h3v1h-3zM9 11h2v2H9zM13 12h3v1h-3zM17 12h2v2h-2zM8 14h1v3H8zM10 15h3v1h-3zM14 15h2v2h-2zM18 16h3v1h-3zM9 18h2v1H9zM12 18h1v3h-1zM15 19h3v2h-3zM19 18h2v1h-2z"/></svg>
                                        <span>In English and French. Anyone can check it online.</span>
                                        <span class="tag tone-cy" data-at="3600">Checked: genuine</span>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                    <span class="pointer"><svg><use href="#i-pointer"/></svg></span>
                </div>
            </div>
        </div>
    </div>
    <div class="steps">
        <div class="steps__scroll">
            <ol>
                @foreach($steps as $i => [$name, $ms, $m])
                    <li><button type="button" class="pill" data-step="{{ $i }}" data-ms="{{ $ms }}" @if($i === 0) aria-current="step" @endif><i></i>{{ $name }}</button></li>
                @endforeach
            </ol>
        </div>
        <button type="button" class="play" data-play aria-pressed="false" aria-label="Pause the demo"><svg class="i-pause"><use href="#i-pause"/></svg><svg class="i-play"><use href="#i-start"/></svg></button>
    </div>
</div>
