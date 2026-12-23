{{-- "Something is happening": a thin bar at the top as soon as a link, a button or a form was pressed, a turning ring on what was pressed,
     and words when it takes long. First thing in <body> and written here in full, so it works before every other file has arrived.
     @param bool $kick the mascot brings the words (pages of fellows and visitors) --}}
@php $kick = $kick ?? false; @endphp
<div id="going" popover="manual" class="is-here"><i></i>
    <div class="going__says" role="status" hidden>@if($kick)<span class="going__k">@include('landing.kick', ['id' => 'going'])</span>@endif<p><b></b><span></span></p><button type="button" hidden>Try again</button></div></div>
<style>
    #going { position: fixed; inset: 0 0 auto 0; width: 100%; height: 0; max-width: none; margin: 0; padding: 0; border: 0; overflow: visible; background: none; color: inherit; z-index: 200; pointer-events: none; display: block; }
    #going > i { position: absolute; left: 0; top: 0; width: 100%; height: 3px; transform: scaleX(0); transform-origin: 0 50%; opacity: 0; background: linear-gradient(90deg, #7c3aed, #a78bfa 60%, #fbbf24); }
    #going.is-here > i { animation: going-on 12s .2s cubic-bezier(.1, .7, .3, 1) both; }
    #going.is-go > i { animation: going-go 20s cubic-bezier(.08, .7, .25, 1) both; }
    #going.is-end > i { animation: none; opacity: 0; transform: scaleX(1); transition: transform .18s ease-out, opacity .25s .16s; }
    @keyframes going-go { 0% { transform: scaleX(.02); opacity: 1; } 100% { transform: scaleX(.93); opacity: 1; } }
    @keyframes going-on { 0% { transform: scaleX(.6); opacity: 1; } 100% { transform: scaleX(.96); opacity: 1; } }
    .going__says { position: fixed; left: 50%; bottom: calc(24px + env(safe-area-inset-bottom, 0px)); transform: translateX(-50%); display: flex; align-items: center; gap: 12px; width: max-content; max-width: calc(100vw - 32px); padding: 10px 18px 10px 12px; border-radius: 16px; background: #1b1626; color: #f4f1fb; border: 1px solid #3a3150; box-shadow: 0 16px 50px rgba(8, 7, 13, .45); font-size: 14.5px; line-height: 1.4; pointer-events: auto; animation: going-up .3s cubic-bezier(.2, .8, .2, 1); }
    .going__says[hidden], .going__says button[hidden] { display: none; }
    .going__says p { margin: 0; } .going__says b { display: block; font-weight: 640; } .going__says p > span { color: #b9b1cc; } .going__k { width: 46px; flex: none; } .going__k svg { display: block; width: 100%; height: auto; animation: going-hop 1.3s ease-in-out infinite; }
    .going__says button { flex: none; min-height: 36px; padding: 0 14px; border-radius: 8px; background: #7c3aed; color: #fff; font-weight: 600; cursor: pointer; border: 0; }
    @media (max-width: 1023px) { .portal .going__says { bottom: calc(92px + env(safe-area-inset-bottom, 0px)); } }
    @keyframes going-up { from { opacity: 0; transform: translate(-50%, 14px); } } @keyframes going-hop { 0%, 100% { transform: none; } 50% { transform: translateY(-5px); } } @keyframes going-turn { to { transform: rotate(1turn); } }
    [data-going] { cursor: progress; } a[data-going]:not(.b), button[data-going]:not(.b) { opacity: .65; transition: opacity .2s; } button[data-going] { pointer-events: none; }
    .b[data-going] .i-go { display: none; } .b[data-going]::after { content: ''; width: 14px; height: 14px; margin-left: 2px; flex: none; border: 2px solid currentColor; border-right-color: transparent; border-radius: 50%; animation: going-turn .7s linear infinite; }
    @media (prefers-reduced-motion: reduce) { #going > i, .going__k svg, .going__says { animation-duration: .01s !important; animation-iteration-count: 1 !important; } .b[data-going]::after { animation-duration: 2.4s !important; } }
</style>
<script>
    (function (w, d) {
        var box = d.getElementById('going'), says = box.querySelector('.going__says'), again = says.querySelector('button'), timers = [], what = null, leaving = false, pressed = 0, asking = 0;
        var files = /(\/(download|export|calendar|receipt|letter|input|results\.pdf)|\.(pdf|zip|ics|csv|ipynb|xlsx?|docx?|pptx?|png|jpe?g|svg|mp4))$/i; // these arrive as a file: the page stays
        function top() { try { if (box.matches(':popover-open')) { box.hidePopover(); } box.showPopover(); } catch (e) { /* an older browser shows it all the same */ } }
        function later(f, ms) { timers.push(setTimeout(f, ms)); }
        function quiet() { timers.forEach(clearTimeout); timers = []; leaving = false; says.hidden = again.hidden = true; if (what) { what.removeAttribute('data-going'); what = null; } }
        function say(a, b, link) { says.querySelector('b').textContent = a; says.querySelector('p > span').textContent = b; again.hidden = !link; again.onclick = function () { location.href = link; }; says.hidden = false; top(); }
        function end() { if (box.className === '') { return; } quiet(); box.className = 'is-end'; later(function () { box.className = ''; }, 500); }
        /** @param el what was pressed; @param link where it leads; @param sends 'words', 'files' or nothing */
        function go(el, link, sends) {
            quiet(); leaving = true; what = el || null; box.className = ''; box.getBoundingClientRect(); top();
            later(function () { box.className = 'is-go'; if (what) { what.setAttribute('data-going', ''); } }, 60);
            later(function () {
                if (navigator.onLine === false) { say('You are offline', 'Check your internet, then try again.', link); }
                else if (sends === 'files') { say('Sending your files', 'Big files take a while. Keep this page open.'); }
                else if (sends) { say('Still working on it', 'Keep this page open.'); }
                else { say('One moment', 'The page is on its way. Your internet is slow right now.'); }
            }, 3500);
            if (!sends) { later(function () { say('This takes long', 'Wait a little more, or try again.', link); }, 12000); }
            later(end, sends ? 120000 : 45000);
        }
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
        // Answers fetched without leaving the page: only after a press, never for what the page does by itself.
        var real = w.fetch;
        if (real) {
            w.fetch = function () {
                var asked = Date.now() - pressed < 400, t, p = real.apply(w, arguments);
                if (!asked) { return p; }
                asking++; t = setTimeout(function () { if (box.className === '') { top(); box.className = 'is-go'; } }, 350);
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
