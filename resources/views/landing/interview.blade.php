{{-- The mock interview, played on a loop by resources/js/landing.js. --}}
<div data-demo data-loop="15500">
    <div class="stage">
        <div class="win tone-in" data-in>
            <div class="win__in" aria-hidden="true">
                <div class="side">
                    <b><svg><use href="#i-mic"/></svg> Mock interview</b>
                    <span>1. Tell us about you</span><span>2. A project you did</span><span class="on">3. A mistake you found</span><span>4. Explain it simply</span><span>5. Your questions</span>
                    <em class="dim">Written questions. You answer by voice. No camera.</em>
                </div>
                <div class="panes">
                    <div class="pane on">
                        <div class="pane__top">Junior Data Analyst <span>›</span> <b>Question 3 of 5</b></div>
                        <div class="pane__two">
                            <div class="pane__main">
                                <p class="ttl" style="min-height:2.6em" data-type="400,1700">Tell us about a time you found a mistake in your data. What did you do?</p>
                                <div class="card speak"><span class="mic" data-at="3300" data-cur="2300" data-tap="3200"><svg><use href="#i-mic"/></svg></span><span class="wave" data-wave="3300,7600"></span><time data-clock="3300,7600,74">0:00</time></div>
                                <p class="dim mt">Your answer</p>
                                <p style="min-height:7.5em" data-type="3900,6600">"In my chapter project, the totals for one shop were far too high. I sorted the rows and saw that a whole day had been entered twice. I removed the copy, wrote down what I changed, and told the manager before sending the report."</p>
                            </div>
                            <div class="pane__side">
                                <p class="dim">How it went</p>
                                @foreach([['Clear', '86%', 11300], ['Well ordered', '78%', 11500], ['A real example', '92%', 11700], ['The right words', '70%', 11900]] as [$name, $v, $at])
                                    <div class="meter"><div><span>{{ $name }}</span></div><u><i style="--v:{{ $v }}" data-at="{{ $at }}"></i></u></div>
                                @endforeach
                                <div class="card mt" data-at="12900" style="padding:10px 14px">Your mentor listens too, and gives you the final word.</div>
                            </div>
                        </div>
                    </div>
                    <span class="pointer"><svg><use href="#i-pointer"/></svg></span>
                </div>
            </div>
            <button type="button" class="play" data-play aria-pressed="false" aria-label="Pause the interview"><svg class="i-pause"><use href="#i-pause"/></svg><svg class="i-play"><use href="#i-start"/></svg></button>
        </div>
    </div>
</div>
