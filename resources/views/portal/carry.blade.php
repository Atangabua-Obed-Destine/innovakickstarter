{{-- Work that lives only in the browser (drafts, open labs, small choices) stayed behind at the website's address when the portal got
     its own. The portal opens this page once, unseen, and it hands everything over, to the portal's address and to nobody else.
     The other half is pwa/carry. Can go together with it after config('portals.new_until'). --}}
<!DOCTYPE html>
<html lang="en">
<head><meta charset="utf-8"><meta name="robots" content="noindex"><title>IKS</title></head>
<body>
<script>
(function () {
    var kept = {}, stay = ['iks-push-later', 'iks-install-later', 'iks-carried'];
    try {
        for (var i = 0; i < localStorage.length; i++) {
            var key = localStorage.key(i);
            if (/^(iks|readiness-start-)/.test(key) && stay.indexOf(key) < 0) { kept[key] = localStorage.getItem(key); }
        }
    } catch (e) { return; /* storage is switched off: there is nothing */ }
    if (window.parent !== window) { window.parent.postMessage({ kept: kept }, {{ Js::from($app) }}); }
})();
</script>
</body>
</html>
