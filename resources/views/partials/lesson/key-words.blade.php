{{-- Key words in this lesson: plain-English meanings with a Nkwen Traders example, and tap-to-define in the lesson text.
     Expects $glossary (GlossaryService::forActivity). --}}
@php
    $kwShown = 14;
    $kwCompany = \App\Support\TrackExperience::for($activity->track)?->company() ?? 'a small shop';
    $kwData = collect($glossary)->map(fn ($t) => ['k' => $t['key'], 't' => $t['term'], 'd' => $t['definition'], 'e' => $t['example'], 'n' => $t['new'], 'u' => $t['use_when'] ?? '', 'p' => $t['pro_says'] ?? ''])->values();
    $kwPractice = \Illuminate\Support\Facades\Route::has('language.practice') && isset($activity) && app(\App\Services\Language\LanguageService::class)->enabled($activity->track);
    $kwMarks = collect($glossary)->where('highlight', true)->map(fn ($t) => ['k' => $t['key'], 'w' => array_values(array_unique([$t['term'], ...$t['aliases']])), 'cs' => $t['case_sensitive'], 'nb' => $t['not_before'] ?? []])->values();
@endphp
<div x-data="{ open: null, all: false, words: {{ Js::from($kwData) }} }">
    <div class="chips">
        <template x-for="(w, i) in words" :key="w.k">
            <button type="button" class="chip" x-show="all || i < {{ $kwShown }}" :class="{ 'is-on': open === w.k, 'is-fresh': w.n }" @click="open = open === w.k ? null : w.k" x-text="w.t"></button>
        </template>
        @if(count($glossary) > $kwShown)<button type="button" class="chip chip--more" x-show="!all" @click="all = true">{{ count($glossary) - $kwShown }} more</button>@endif
    </div>
    <template x-for="w in words" :key="'d' + w.k">
        <div x-show="open === w.k" x-cloak class="word">
            <p><b x-text="w.t"></b>: <span x-text="w.d"></span></p>
            <p class="muted" x-show="w.e">Example: <span x-text="w.e"></span></p>
            <p class="muted" x-show="w.u">When to use it: <span x-text="w.u.replace(/^Use it when\s*/i, '')"></span></p>
            <p class="muted" x-show="w.p">A professional says: <span x-text="'“' + w.p + '”'"></span></p>
            <button type="button" class="text-link" @click="$dispatch('mentor-ask', { message: 'Explain the word &quot;' + w.t + '&quot; in very simple English, with a small example from ' + {{ Js::from($kwCompany) }} + '. Then ask me one quick question to check I understood.' })">Still unclear? Ask {{ $mentor['short'] ?? 'the mentor' }}</button>
        </div>
    </template>
    <p class="mt-3">@if($kwPractice)<a class="text-link" href="{{ route('language.practice') }}">Practise these words</a> · @endif<a class="text-link" href="{{ route('curriculum.key-words') }}">All key words</a></p>
</div>

<div id="gl-pop" class="gl-pop" role="dialog" aria-live="polite" hidden></div>

@once
<script>
(() => {
    const marks = @json($kwMarks);
    const info = Object.fromEntries(@json($kwData).map(w => [w.k, w]));
    if (!marks.length) return;
    const esc = s => s.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
    const build = (cs) => {
        const words = marks.filter(m => m.cs === cs).flatMap(m => m.w.map(w => [w, m.k])).sort((a, b) => b[0].length - a[0].length);
        if (!words.length) return null;
        const lookup = new Map(words.map(([w, k]) => [cs ? w : w.toLowerCase(), k]));
        return { re: new RegExp('(?<![\\p{L}\\p{N}_])(' + words.map(w => esc(w[0])).join('|') + ')(?![\\p{L}\\p{N}_])', 'gu' + (cs ? '' : 'i')), lookup, cs };
    };
    const byKey = Object.fromEntries(marks.map(m => [m.k, m]));
    const finders = [build(true), build(false)].filter(Boolean);
    const used = new Set();
    const skip = el => el.closest('pre, a, button, textarea, input, select, .gl-term, h1, h2, h3, h4, [x-text], [x-html]');

    function wrapNode(node) {
        const text = node.nodeValue;
        const hits = [];
        for (const f of finders) {
            f.re.lastIndex = 0;
            let m;
            while ((m = f.re.exec(text))) {
                const k = f.lookup.get(f.cs ? m[1] : m[1].toLowerCase());
                const nb = (byKey[k] || {}).nb || [];
                if (nb.length && new RegExp('^\\s+(?:' + nb.map(esc).join('|') + ')(?![\\p{L}\\p{N}_])', 'iu').test(text.slice(m.index + m[1].length))) continue;
                if (k) hits.push({ i: m.index, len: m[1].length, k });
            }
        }
        hits.sort((a, b) => a.i - b.i || b.len - a.len);
        const frag = document.createDocumentFragment();
        let at = 0, changed = false;
        for (const h of hits) {
            if (h.i < at || used.has(h.k)) continue;
            used.add(h.k); changed = true;
            frag.append(text.slice(at, h.i));
            const b = document.createElement('button');
            b.type = 'button'; b.className = 'gl-term'; b.dataset.k = h.k; b.textContent = text.slice(h.i, h.i + h.len);
            b.setAttribute('aria-label', 'What does ' + b.textContent + ' mean?');
            frag.append(b);
            at = h.i + h.len;
        }
        if (!changed) return;
        frag.append(text.slice(at));
        node.replaceWith(frag);
    }

    function run() {
        document.querySelectorAll('.lesson-md').forEach(box => {
            const walker = document.createTreeWalker(box, NodeFilter.SHOW_TEXT, { acceptNode: n => n.nodeValue.trim() && !skip(n.parentElement) ? NodeFilter.FILTER_ACCEPT : NodeFilter.FILTER_REJECT });
            const nodes = []; while (walker.nextNode()) nodes.push(walker.currentNode);
            nodes.forEach(wrapNode);
        });
    }

    // The box above is folded most of the time, and nothing inside a folded box can be seen: the window belongs to the page.
    const pop = document.getElementById('gl-pop');
    document.body.append(pop);
    let current = null;
    function show(btn) {
        const w = info[btn.dataset.k]; if (!w) return;
        current = btn;
        pop.innerHTML = '';
        const p1 = document.createElement('p'); const b = document.createElement('b'); b.textContent = w.t; p1.append(b, ': ' + w.d); pop.append(p1);
        if (w.e) { const p2 = document.createElement('p'); p2.className = 'gl-ex'; const s = document.createElement('span'); s.textContent = 'Example: '; p2.append(s, w.e); pop.append(p2); }
        if (w.p) { const p3 = document.createElement('p'); p3.className = 'gl-ex'; const s = document.createElement('span'); s.textContent = 'A professional says: '; p3.append(s, '“' + w.p + '”'); pop.append(p3); }
        const ask = document.createElement('button'); ask.type = 'button'; ask.textContent = 'Still unclear? Ask your mentor';
        ask.onclick = () => { window.dispatchEvent(new CustomEvent('mentor-ask', { detail: { message: 'Explain the word "' + w.t + '" in very simple English, with a small example. Then ask me one quick question to check I understood.' } })); hide(); };
        pop.append(ask);
        pop.hidden = false;
        const r = btn.getBoundingClientRect();
        const width = pop.offsetWidth;
        pop.style.left = Math.max(12, Math.min(window.scrollX + r.left, window.scrollX + document.documentElement.clientWidth - width - 12)) + 'px';
        // Under the word, or above it when the bottom bar or the edge of the screen is in the way.
        const bar = document.querySelector('.bar')?.offsetHeight || 0, below = r.bottom + 8 + pop.offsetHeight <= innerHeight - bar - 8;
        pop.style.top = (window.scrollY + (below || r.top < pop.offsetHeight + 90 ? r.bottom + 8 : r.top - pop.offsetHeight - 8)) + 'px';
    }
    function hide() { pop.hidden = true; current = null; }
    document.addEventListener('click', e => {
        const btn = e.target.closest('.gl-term[data-k]');
        if (btn) { e.preventDefault(); current === btn ? hide() : show(btn); return; }
        if (!e.target.closest('#gl-pop')) hide();
    });
    document.addEventListener('keydown', e => { if (e.key === 'Escape') hide(); });
    document.readyState === 'loading' ? document.addEventListener('DOMContentLoaded', run) : run();
})();
</script>
@endonce
