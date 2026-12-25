{{-- Once per browser, in the first weeks at the portal's own address: fetch the drafts and open labs that this browser kept at the
     website's address (portal/carry). Part of pwa/head, so it runs before the page itself looks into the storage. --}}
<script>
(function () {
    var from = {{ Js::from(\App\Support\Portals::base(\App\Support\Portals::SITE)) }}, page = {{ Js::from(route('portal.carry')) }}, had = {}, typed = false;
    try {
        if (window.top !== window || localStorage.getItem('iks-carried')) { return; }
        for (var i = 0; i < localStorage.length; i++) { had[localStorage.key(i)] = true; }
    } catch (e) { return; }
    document.addEventListener('input', function () { typed = true; }, { once: true, capture: true });
    window.addEventListener('load', function () {
        var frame = document.createElement('iframe');
        frame.hidden = true; frame.title = 'Your drafts'; frame.src = page;
        window.addEventListener('message', function take(e) {
            if (e.origin !== from || e.source !== frame.contentWindow || !e.data || typeof e.data.kept !== 'object') { return; }
            window.removeEventListener('message', take);
            var work = false, came = {};
            try {
                Object.keys(e.data.kept || {}).forEach(function (key) {
                    // What this browser already keeps here is newer. An empty lab that this very page has just started is not.
                    if (!/^(iks|readiness-start-)/.test(key) || had[key] || (typed && localStorage.getItem(key) !== null)) { return; }
                    localStorage.setItem(key, came[key] = String(e.data.kept[key]));
                    work = work || /^iks-(send|term|iam|practice|case|brief|answers|wk|round|advert)/.test(key);
                });
                localStorage.setItem('iks-carried', '1');
            } catch (err) { /* full: what fits is here */ }
            frame.remove();
            // The page has already looked: show it once more with the draft in it. Never during an interview or a race, and not where no draft is shown.
            if (work && !typed && !/\/(login|dashboard)$/.test(location.pathname) && !document.querySelector('[data-exam]')) {
                // A lesson tidies up its answers when it closes, and does not know these yet: write them once more after it.
                window.addEventListener('pagehide', function () { try { Object.keys(came).forEach(function (key) { localStorage.setItem(key, came[key]); }); } catch (err) { /* full */ } });
                location.reload();
            }
        });
        document.body.appendChild(frame);
        setTimeout(function () { frame.remove(); }, 20000);
    });
})();
</script>
