{{-- "Something is happening": the moment a link, a button or a form is pressed, a bar runs at the top, what was pressed gets a turning ring,
     and the loading screen comes over the page until the next one is there. It says more when it takes long. First thing in <body> and written
     here in full, so it works before every other file has arrived.
     @param bool $kick the mascot waits with you (pages of fellows and visitors) --}}
@php $kick = $kick ?? false; @endphp
<div id="going" popover="manual" class="is-here"><i></i>
    <div class="going__over"><div class="going__box" role="status">@if($kick)<span class="going__k">@include('landing.kick', ['id' => 'going'])</span>@else<span class="going__o"></span>@endif<p><b>One moment</b><span></span></p><button type="button" hidden>Try again</button></div></div></div>
<style>
    #going { position: fixed; inset: 0 0 auto 0; width: 100%; height: 0; max-width: none; margin: 0; padding: 0; border: 0; overflow: visible; background: none; color: inherit; z-index: 200; pointer-events: none; display: block; }
    #going > i { position: absolute; z-index: 1; left: 0; top: env(safe-area-inset-top, 0px); width: 100%; height: 4px; transform: scaleX(0); transform-origin: 0 50%; opacity: 0; background: linear-gradient(90deg, #1b5fb4, #7aa7ee 60%, #fbbf24); }
    #going.is-here > i { animation: going-on 12s .2s cubic-bezier(.1, .7, .3, 1) both; }
    #going.is-go > i { animation: going-go 20s cubic-bezier(.08, .7, .25, 1) both; }
    #going.is-end > i { animation: none; opacity: 0; transform: scaleX(1); transition: transform .18s ease-out, opacity .25s .16s; }
    @keyframes going-go { 0% { transform: scaleX(.02); opacity: 1; } 100% { transform: scaleX(.93); opacity: 1; } }
    @keyframes going-on { 0% { transform: scaleX(.6); opacity: 1; } 100% { transform: scaleX(.96); opacity: 1; } }
    /* The loading screen. Its start is written in CSS, so it comes even while the browser is busy. A page that is there within a blink never shows it. */
    .going__over { --gv: rgba(6, 8, 13, .8); --gc: #121927; --gi: #eef3fc; --gs: #aab6ce; --gl: #263852; position: fixed; inset: 0; display: none; place-items: center; padding: 24px; background: var(--gv); pointer-events: auto; cursor: progress; }
    [data-look=light] .going__over { --gv: rgba(245, 247, 251, .84); --gc: #fff; --gi: #0f1520; --gs: #515a6b; --gl: #dae2f1; }
    #going.is-over .going__over { display: grid; animation: going-in .12s .04s ease-out both; }
    .going__box { display: grid; justify-items: center; gap: 12px; width: 236px; max-width: 100%; padding: 22px 20px 20px; border-radius: 20px; background: var(--gc); color: var(--gi); border: 1px solid var(--gl); box-shadow: 0 24px 70px rgba(6, 8, 13, .35); font-size: 14.5px; line-height: 1.45; text-align: center; }
    .going__box p { margin: 0; } .going__box b { display: block; font-size: 16px; font-weight: 640; } .going__box b::after { content: ''; display: inline-block; width: 1.2em; text-align: left; animation: going-dots 1.2s steps(1) infinite; } .is-still .going__box b::after { display: none; } .going__box p > span:not(:empty) { display: block; margin-top: 4px; color: var(--gs); }
    .going__k { width: 76px; } .going__k svg { display: block; width: 100%; height: auto; animation: going-hop 1s ease-in-out infinite; } .is-still .going__k svg { animation: none; }
    .going__o { width: 40px; height: 40px; border: 4px solid var(--gl); border-top-color: #1b5fb4; border-radius: 50%; animation: going-turn .8s linear infinite; } .is-still .going__o { animation: none; }
    .going__box button { min-height: 40px; padding: 0 18px; border-radius: 10px; background: #1b5fb4; color: #fff; font-weight: 600; cursor: pointer; border: 0; } .going__box button[hidden] { display: none; }
    @keyframes going-in { from { opacity: 0; } } @keyframes going-hop { 0%, 100% { transform: none; } 50% { transform: translateY(-7px); } } @keyframes going-turn { to { transform: rotate(1turn); } } @keyframes going-dots { 0% { content: ''; } 25% { content: '.'; } 50% { content: '..'; } 75% { content: '...'; } }
    [data-going] { cursor: progress; } a[data-going]:not(.b), button[data-going]:not(.b) { opacity: .65; transition: opacity .2s; } button[data-going] { pointer-events: none; }
    .b[data-going] .i-go { display: none; } .b[data-going]::after { content: ''; width: 14px; height: 14px; margin-left: 2px; flex: none; border: 2px solid currentColor; border-right-color: transparent; border-radius: 50%; animation: going-turn .7s linear infinite; }
    @media (prefers-reduced-motion: reduce) { #going > i, .going__k svg { animation-duration: .01s !important; animation-iteration-count: 1 !important; } .b[data-going]::after { animation-duration: 2.4s !important; } }
</style>
<script>
    (function (w, d) {
        var box = d.getElementById('going'), over = box.querySelector('.going__over'), again = over.querySelector('button'), timers = [], what = null, leaving = false, pressed = 0, asking = 0, since = 0;
        var files = /(\/(download|export|calendar|receipt|letter|input|answer|results\.pdf)|\/(files?|sample)\/.+|\.(pdf|zip|ics|csv|ipynb|xlsx?|docx?|pptx?|png|jpe?g|svg|mp4))$/i; // these arrive as a file: the page stays
        var family = {{ Js::from(\App\Support\Portals::on() ? array_map(fn ($w) => \App\Support\Portals::base($w), ['site', 'app', 'admin']) : []) }};
        function top() { try { if (box.matches(':popover-open')) { box.hidePopover(); } box.showPopover(); } catch (e) { /* an older browser shows it all the same */ } }
        function later(f, ms) { timers.push(setTimeout(f, ms)); }
        function quiet() { timers.forEach(clearTimeout); timers = []; leaving = false; again.hidden = true; say('One moment', ''); if (what) { what.removeAttribute('data-going'); what = null; } }
        /** @param link offers "Try again"; @param still nothing is on its way */
        function say(a, b, link, still) { over.querySelector('b').textContent = a; over.querySelector('p > span').textContent = b; again.hidden = !link; again.onclick = function () { location.href = link; }; box.classList.toggle('is-still', !!still); }
        function end() { if (box.className === '') { return; } quiet(); box.className = 'is-end'; later(function () { box.className = ''; }, 500); }
        /** @param el what was pressed; @param link where it leads; @param sends 'words', 'files' or nothing */
        function go(el, link, sends) {
            // Another site may open beside this one: only the bar then. Inside the installed app that is also true for our other addresses.
            var to = link ? new URL(link, location.href).origin : location.origin;
            var ours = to === location.origin || (family.indexOf(to) >= 0 && !matchMedia('(display-mode: standalone)').matches);
            quiet(); leaving = true; since = Date.now(); what = el || null; if (what) { what.setAttribute('data-going', ''); }
            box.className = ''; box.getBoundingClientRect(); top(); box.className = 'is-go' + (ours ? ' is-over' : '');
            if (sends === 'files') { say('Sending your files', 'Big files take a while. Keep this page open.'); }
            later(function () {
                if (navigator.onLine === false) { say('You are offline', 'Check your internet, then try again.', link, true); }
            }, 300);
            later(function () {
                if (navigator.onLine === false) { say('You are offline', 'Check your internet, then try again.', link, true); }
                else if (sends) { if (sends !== 'files') { say('Still working on it', 'Keep this page open.'); } }
                else { say('Nearly there', 'Your internet is slow right now. The page is on its way.'); }
            }, 3500);
            if (!sends) { later(function () { say('This takes long', 'Wait a little more, or try again.', link); }, 12000); }
            later(end, sends ? 120000 : 45000);
        }
        // Never a prison: after a few seconds a press beside the box, or Escape at any time, gives the page back.
        over.addEventListener('click', function (e) { e.stopPropagation(); if (e.target === over && Date.now() - since > 3500) { end(); } });
        d.addEventListener('keydown', function (e) { if (e.key === 'Escape' && leaving) { end(); } });
        function leaves(url) { return /^https?:$/.test(url.protocol) && !files.test(url.pathname) && !(url.hash && url.origin + url.pathname + url.search === location.origin + location.pathname + location.search); }

        ['click', 'submit', 'change'].forEach(function (n) { d.addEventListener(n, function () { pressed = Date.now(); }, true); }); // before the page's own scripts hear it
        d.addEventListener('click', function (e) {
            var a = e.target.closest ? e.target.closest('a[href]') : null;
            if (!a || e.button || e.metaKey || e.ctrlKey || e.shiftKey || e.altKey || a.hasAttribute('download') || (a.target && a.target !== '_self') || !leaves(new URL(a.href, location.href))) { return; }
            setTimeout(function () { if (!e.defaultPrevented) { go(a, a.href); } }, 0); // a script may have taken the press
        });
        d.addEventListener('submit', function (e) {
            var f = e.target, post = (f.getAttribute('method') || '').toLowerCase() === 'post';
            if (f.target && f.target !== '_self') { return; }
            if (files.test(new URL(f.getAttribute('action') || location.href, location.href).pathname)) { return; }
            setTimeout(function () {
                if (e.defaultPrevented) { return; }
                var big = [].some.call(f.querySelectorAll('input[type=file]'), function (x) { return x.files && x.files.length; });
                go(e.submitter || null, null, post ? (big ? 'files' : 'words') : null);
            }, 0);
        });
        // Pages opened by a script. Browsers without this simply don't show the bar there.
        if (w.navigation && navigation.addEventListener) {
            navigation.addEventListener('navigate', function (e) {
                if (e.hashChange || e.downloadRequest !== null && e.downloadRequest !== undefined || e.destination.sameDocument || leaving) { return; }
                var u = new URL(e.destination.url); if (leaves(u) || e.navigationType === 'reload') { go(null, u.href, e.formData ? 'words' : null); }
            });
        }
        // Answers fetched without leaving the page: only after a press, never for what the page does by itself or calls quiet.
        var real = w.fetch;
        if (real) {
            w.fetch = function () {
                var asked = Date.now() - pressed < 400 && !(arguments[1] && arguments[1].quiet), t, p = real.apply(w, arguments);
                if (!asked) { return p; }
                asking++; t = setTimeout(function () { if (box.className === '') { top(); box.className = 'is-go'; } }, 120);
                var done = function () { clearTimeout(t); if (--asking === 0 && !leaving && box.className === 'is-go') { end(); } };
                p.then(done, done);
                return p;
            };
        }
        w.addEventListener('pageshow', function (e) { if (e.persisted) { box.className = 'is-go'; end(); } }); // back again with the back button
        top();
        d.readyState === 'loading' ? d.addEventListener('DOMContentLoaded', function () { setTimeout(function () { if (box.className === 'is-here') { end(); } }, 0); }) : end();
    })(window, document);
</script>
