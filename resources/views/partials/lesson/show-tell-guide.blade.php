{{-- Show & Tell: how to record and publish the explainer video. Expects $activity. What to show and the examples follow the track. --}}
@php
    [$show, $did, $foundSay, $jargon] = match (\App\Support\Portal::tone($activity->track?->name)) {
        'tone-se' => ['Show your app running, then the part of the code you are proud of.', 'First I built the page for phones, then I added the wider layout because …', 'All 8 tests pass, and the page opens in under two seconds on a phone.', 'API, component, database, deploy'],
        'tone-cy' => ['Show the lab or the logs and talk through what you saw. Hide real names and addresses.', 'First I looked at failed logins, then I compared the times because …', '412 failed logins came from one address in ten minutes, and one of them worked.', 'brute force, log, firewall, phishing'],
        'tone-cl' => ['Show the diagram, then the thing running, then how you turn it off again.', 'First I closed the public access, then I tested it from outside because …', 'The site answers from two zones and costs about 9 dollars a month.', 'bucket, instance, load balancer, role'],
        default => ['Show your notebook, sheet or dashboard and talk through it.', 'First I loaded the data, then I removed duplicates because …', 'March sales were 18% higher than February, mostly from one branch.', 'mean, outlier, merge, SQL JOIN'],
    };
@endphp
<div class="st-guide">
    <div class="st-cols">
        <div class="st-fact"><b>Screen + your voice</b><span>{{ $show }} Your face is optional.</span></div>
        <div class="st-fact"><b>2 to 4 minutes</b><span>Short is better. A manager gives you about two minutes.</span></div>
        <div class="st-fact"><b>Public on your channel</b><span>Upload to <em>your own</em> YouTube channel and set Visibility to <b>Public</b>. Nothing is uploaded to IKS.</span></div>
    </div>

    <div>
        <h4>What to say (use these four parts)</h4>
        <ol class="st-script">
            <li><b>The problem (20 s).</b> "I was asked to … for …, so that they could …"</li>
            <li><b>What I did (60–90 s).</b> Show your work on screen. Name each step in plain words: "{{ $did }}"</li>
            <li><b>What I found (40 s).</b> Two or three findings with real numbers and units: "{{ $foundSay }}"</li>
            <li><b>What it means and what I'd do next (30 s).</b> One recommendation, and one thing you would improve with more time.</li>
        </ol>
        <p class="faint">When you use a technical word ({{ $jargon }} …), say what it means in one short sentence, as if to a shop owner. That is the skill employers test in interviews.</p>
    </div>

    <div class="st-cols">
        <div>
            <h4>Free ways to record</h4>
            <ul class="st-list">
                <li><b>Windows:</b> Clipchamp (built in) or Xbox Game Bar: press <kbd>Win</kbd> + <kbd>Alt</kbd> + <kbd>R</kbd>.</li>
                <li><b>Mac:</b> press <kbd>Shift</kbd> + <kbd>Cmd</kbd> + <kbd>5</kbd>, choose "Record", turn on the microphone in Options.</li>
                <li><b>Any computer:</b> OBS Studio (free) or Loom (free plan, then download the video).</li>
                <li><b>Android phone:</b> swipe down, tap "Screen recorder", choose "Media and microphone". <b>iPhone:</b> Control Centre → Screen Recording (hold to turn the mic on).</li>
            </ul>
        </div>
        <div>
            <h4>Publish on YouTube</h4>
            <ol class="st-list">
                <li>Open <a href="https://studio.youtube.com" target="_blank" rel="noopener" class="text-link">studio.youtube.com</a> (or the YouTube app) and sign in. The first time, create your channel.</li>
                <li>Create → Upload video. Title: "{{ \Illuminate\Support\Str::limit($activity->title, 60) }} | IKS Show &amp; Tell".</li>
                <li>Audience: "No, it's not made for kids". Visibility: <b>Public</b>.</li>
                <li>When it has finished processing, press Share → Copy link and paste it here.</li>
            </ol>
        </div>
    </div>

    <div class="st-tips faint">
        <p><b>Saving data:</b> record at 720p, upload on Wi-Fi, and keep the YouTube app open; uploads resume if the connection drops.</p>
        <p><b>Stay safe:</b> close email and chats before recording, and never show passwords or your phone number. The companies and data of the course are made up, so they are safe to show.</p>
        <p><b>Why public?</b> Your channel becomes a portfolio. Recruiters can watch you explain real work, and your best videos appear on your IKS portfolio.</p>
    </div>
</div>
