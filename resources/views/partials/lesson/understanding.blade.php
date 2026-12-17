{{--
    How well do you know this lesson? Know it (quick checks), say it (the talk), do it (the work).
    @param array $u from UnderstandingService::forLesson()
    The talk card sends an "understanding" event after each answer, so the strip moves at once.
--}}
@include('fellow.language._styles')
@once
<style>
    .un-head { display: flex; flex-wrap: wrap; align-items: baseline; justify-content: space-between; gap: 6px 14px; }
    .un-parts { display: grid; gap: 10px; margin-top: 12px; grid-template-columns: repeat(auto-fit, minmax(180px, 1fr)); }
    .un-part { display: flex; gap: 10px; align-items: flex-start; }
    .un-dot { flex: none; width: 1.5rem; height: 1.5rem; border-radius: 999px; display: inline-flex; align-items: center; justify-content: center; font-size: .78rem; font-weight: 700; border: 2px solid rgba(148, 163, 184, .4); color: #94a3b8; }
    .un-dot.ok { background: #059669; border-color: #059669; color: #fff; } .un-dot.half { border-color: #f59e0b; color: #fcd34d; } .un-dot.low { border-color: #f87171; color: #fca5a5; }
    .un-part b { display: block; color: #fff; font-size: .9rem; } .un-part span.t { color: #cbd5e1; font-size: .84rem; }
    .un-level { font-weight: 700; } .un-level.strong { color: #6ee7b7; } .un-level.building { color: #fcd34d; } .un-level.shaky { color: #fca5a5; } .un-level.new { color: #cbd5e1; }
</style>
@endonce
<div class="card p-6" id="understanding" x-data="{ u: @js($u), mark(s) { return { ok: '✓', half: '…', low: '!', none: '' }[s] } }" @understanding.window="u = $event.detail">
    <div class="un-head">
        <h3 class="text-white font-semibold text-lg">How well do you know this lesson?</h3>
        <span class="un-level" :class="u.level" x-text="u.label"></span>
    </div>
    <div class="un-parts">
        <template x-for="p in u.parts" :key="p.key">
            <div class="un-part"><span class="un-dot" :class="p.state" x-text="mark(p.state)"></span><div><b x-text="p.label"></b><span class="t" x-text="p.text"></span></div></div>
        </template>
    </div>
    <p class="text-dark-300 text-sm mt-3" x-show="u.next">Next: <a class="text-primary-400 hover:text-primary-300" :href="u.next ? u.next.href : '#'" x-text="u.next ? u.next.text : ''"></a></p>
</div>
