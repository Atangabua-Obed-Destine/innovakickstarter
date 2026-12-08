{{-- Shared look for the "Speak like a pro" pages (own classes: some Tailwind utilities are not in the built CSS). --}}
@once
@include('partials.track.styles')
<style>
    .sp-card { border-radius: 16px; padding: 20px; background: #0f141d; border: 1px solid rgba(148, 163, 184, .16); }
    .sp-card-accent { border-color: color-mix(in srgb, var(--color-primary-500) 40%, transparent); }
    .sp-grid { display: grid; gap: 14px; grid-template-columns: repeat(auto-fit, minmax(210px, 1fr)); }
    .sp-kpi { font-size: 2rem; font-weight: 800; color: #fff; line-height: 1.1; }
    .sp-kpi small { font-size: .95rem; font-weight: 500; color: #94a3b8; }
    .sp-label { font-size: .72rem; font-weight: 700; letter-spacing: .06em; text-transform: uppercase; color: #94a3b8; }
    .sp-muted { color: #94a3b8; font-size: .86rem; }
    .sp-bar { height: 8px; border-radius: 999px; background: rgba(148, 163, 184, .18); overflow: hidden; }
    .sp-bar > span { display: block; height: 100%; border-radius: 999px; background: var(--color-primary-500); }
    .sp-bar-amber > span { background: #f59e0b; }
    .sp-pill { white-space: nowrap; display: inline-flex; align-items: center; gap: .3rem; padding: .2rem .6rem; border-radius: 999px; font-size: .75rem; font-weight: 600; border: 1px solid rgba(148, 163, 184, .25); color: #cbd5e1; }
    .sp-pill-ok { color: #6ee7b7; border-color: rgba(16, 185, 129, .45); background: rgba(16, 185, 129, .1); }
    .sp-pill-todo { color: #fcd34d; border-color: rgba(245, 158, 11, .45); background: rgba(245, 158, 11, .08); }
    .sp-pill-lock { color: #64748b; }
    .sp-pill-new { color: #a5b4fc; border-color: rgba(129, 140, 248, .4); }
    .sp-row { display: grid; gap: 12px; grid-template-columns: 1fr; padding: 16px 0; border-top: 1px solid rgba(148, 163, 184, .12); }
    @media (min-width: 900px) { .sp-row { grid-template-columns: 2.2fr 1.4fr 1.3fr 1.3fr; align-items: center; } }
    .sp-chart { display: flex; align-items: flex-end; gap: 8px; height: 120px; }
    .sp-chart div { flex: 1; display: flex; flex-direction: column; align-items: center; justify-content: flex-end; height: 100%; gap: 4px; }
    .sp-chart b { width: 100%; border-radius: 6px 6px 2px 2px; background: color-mix(in srgb, var(--color-primary-500) 75%, transparent); min-height: 3px; }
    .sp-chart span { font-size: .68rem; color: #64748b; white-space: nowrap; }
    .sp-chart i { font-style: normal; font-size: .72rem; color: #cbd5e1; }
    .sp-dims { display: grid; gap: 10px; }
    .sp-dim { display: grid; grid-template-columns: 9.5rem 1fr 2.4rem; gap: 10px; align-items: center; font-size: .85rem; color: #cbd5e1; }
    .sp-dots { display: flex; gap: 4px; } .sp-dots span { flex: 1; height: 8px; border-radius: 3px; background: rgba(148, 163, 184, .18); }
    .sp-dots span.on { background: var(--color-primary-500); } .sp-dots span.first { background: rgba(148, 163, 184, .55); }
    .sp-quote { border-left: 3px solid rgba(148, 163, 184, .35); padding: 8px 12px; color: #cbd5e1; font-size: .88rem; background: rgba(255, 255, 255, .02); border-radius: 0 8px 8px 0; }
    .sp-quote-weak { border-left-color: #f87171; } .sp-quote-strong { border-left-color: #34d399; }
    .sp-btn-sm { display: inline-flex; align-items: center; gap: .35rem; padding: .4rem .8rem; border-radius: 10px; font-size: .82rem; font-weight: 600; color: #fff; background: color-mix(in srgb, var(--color-primary-500) 85%, transparent); }
    .sp-btn-sm:hover { background: var(--color-primary-500); }
    .sp-btn-ghost { display: inline-flex; align-items: center; gap: .35rem; padding: .4rem .8rem; border-radius: 10px; font-size: .82rem; font-weight: 600; color: #e2e8f0; border: 1px solid rgba(148, 163, 184, .3); }
    .sp-btn-ghost:hover { border-color: color-mix(in srgb, var(--color-primary-500) 60%, transparent); color: #fff; }
    .sp-opt { display: flex; gap: 10px; align-items: flex-start; width: 100%; text-align: left; padding: 12px 14px; border-radius: 12px; border: 1px solid rgba(148, 163, 184, .22); background: rgba(15, 20, 29, .6); color: #e2e8f0; }
    .sp-opt:hover:not(:disabled) { border-color: color-mix(in srgb, var(--color-primary-500) 55%, transparent); }
    .sp-opt.is-picked { border-color: var(--color-primary-500); background: color-mix(in srgb, var(--color-primary-500) 14%, transparent); }
    .sp-opt.is-right { border-color: rgba(16, 185, 129, .7); background: rgba(16, 185, 129, .12); }
    .sp-opt.is-wrong { border-color: rgba(239, 68, 68, .7); background: rgba(239, 68, 68, .1); }
    .sp-type { font-size: .7rem; font-weight: 700; letter-spacing: .05em; text-transform: uppercase; color: var(--color-primary-300); }
    .sp-word { border-radius: 14px; padding: 16px; background: #0f141d; border: 1px solid rgba(148, 163, 184, .16); }
    .sp-word dt { font-size: .72rem; font-weight: 700; text-transform: uppercase; letter-spacing: .05em; color: #94a3b8; margin-top: 10px; }
    .sp-word dd { color: #e2e8f0; font-size: .88rem; margin-top: 2px; }
    .sp-mic { width: 84px; height: 84px; border-radius: 999px; display: inline-flex; align-items: center; justify-content: center; font-size: 2rem; background: color-mix(in srgb, var(--color-primary-500) 85%, transparent); color: #fff; box-shadow: 0 0 0 6px color-mix(in srgb, var(--color-primary-500) 18%, transparent); }
    .sp-mic.is-on { background: #dc2626; box-shadow: 0 0 0 8px rgba(220, 38, 38, .25); }
    .sp-level { height: 6px; border-radius: 999px; background: rgba(148, 163, 184, .18); overflow: hidden; max-width: 240px; margin: 10px auto 0; }
    .sp-level span { display: block; height: 100%; background: #34d399; transition: width .1s; }
    .sp-text { width: 100%; background: #111827; border: 1px solid rgba(148, 163, 184, .25); border-radius: 12px; padding: 12px 14px; color: #fff; font-size: .92rem; }
    .sp-text:focus { outline: none; border-color: var(--color-primary-500); }
    .sp-list { padding-left: 1.1rem; list-style: disc; color: #cbd5e1; font-size: .88rem; } .sp-list li { margin-top: 4px; }
    .sp-steps { counter-reset: s; display: grid; gap: 6px; } .sp-steps li { counter-increment: s; display: flex; gap: 8px; color: #e2e8f0; font-size: .88rem; }
    .sp-steps li::before { content: counter(s); flex: none; width: 1.4rem; height: 1.4rem; border-radius: 999px; display: inline-flex; align-items: center; justify-content: center; font-size: .72rem; font-weight: 700; background: color-mix(in srgb, var(--color-primary-500) 25%, transparent); color: #fff; }
    .sp-chip { display: inline-flex; align-items: center; gap: .35rem; padding: .28rem .65rem; border-radius: 999px; font-size: .8rem; color: #e4e4ea; background: rgba(255, 255, 255, .05); border: 1px solid rgba(255, 255, 255, .1); }
    .sp-chip.owned { border-color: rgba(16, 185, 129, .45); color: #a7f3d0; }
    .sp-tabs { display: flex; flex-wrap: wrap; gap: 6px; }
    .sp-tab { padding: .35rem .75rem; border-radius: 999px; font-size: .8rem; color: #cbd5e1; border: 1px solid rgba(148, 163, 184, .22); }
    .sp-tab.is-on { color: #fff; border-color: var(--color-primary-500); background: color-mix(in srgb, var(--color-primary-500) 18%, transparent); }
</style>
@endonce
