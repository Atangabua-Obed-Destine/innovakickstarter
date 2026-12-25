/* The fellow's page, live beside the code. It runs in a frame of its own (no access to the portal), is redrawn while
   they type without jumping back to the top, and answers clicks: a link jumps, a form says what would happen, and any
   other thing shows the line that made it. */

/** What runs inside the frame. It is turned into text, so it can use nothing from outside. */
function inside() {
    const say = (d) => parent.postMessage({ __wk: 1, ...d }, '*');
    let files = {}, look = null, on = null;
    const style = document.createElement('style');
    style.textContent = '[data-wk-on]{outline:3px solid #3b7ad9!important;outline-offset:3px;border-radius:3px}[data-wk-new]{animation:wk 1.5s ease-out}@keyframes wk{0%{box-shadow:0 0 0 0 rgba(59, 122, 217,.75)}100%{box-shadow:0 0 0 22px rgba(59, 122, 217,0)}}html{scroll-behavior:smooth}img{max-width:100%}@media(prefers-reduced-motion:reduce){html{scroll-behavior:auto}[data-wk-new]{animation:none}}';
    const nth = (m) => m && document.body.getElementsByTagName(m.tag)[m.n];
    const mark = () => {
        document.querySelectorAll('[data-wk-on]').forEach((e) => e.removeAttribute('data-wk-on'));
        nth(on)?.setAttribute('data-wk-on', '');
    };
    addEventListener('message', (e) => {
        const d = e.data;
        if (e.source !== parent || !d?.__wk) return;
        if ('files' in d) files = d.files;
        if ('html' in d) {
            const next = new DOMParser().parseFromString(d.html, 'text/html');
            next.querySelectorAll('script').forEach((s) => s.remove());
            const old = [...document.images];
            next.querySelectorAll('img').forEach((img) => {
                const src = img.getAttribute('src');
                if (src in files) img.setAttribute('src', files[src]);
                const same = old.findIndex((o) => o.getAttribute('src') === img.getAttribute('src')); // a picture that is there already does not blink
                if (same < 0) return;
                const [keep] = old.splice(same, 1);
                [...keep.attributes].forEach((a) => keep.removeAttribute(a.name));
                [...img.attributes].forEach((a) => keep.setAttribute(a.name, a.value));
                img.replaceWith(keep);
            });
            const y = scrollY;
            document.body.replaceWith(document.adoptNode(next.body));
            scrollTo({ top: y, behavior: 'instant' });
            mark();
        }
        if ('look' in d) {
            look?.remove(); look = null;
            if (d.look) { look = document.createElement('style'); look.textContent = d.look; document.head.append(look); }
        }
        if ('on' in d) { on = d.on; mark(); }
        if (d.fresh) {
            const el = nth(d.fresh);
            if (el) { el.setAttribute('data-wk-new', ''); el.scrollIntoView({ block: 'nearest' }); setTimeout(() => el.removeAttribute('data-wk-new'), 1600); }
        }
    });
    document.addEventListener('click', (e) => {
        const link = e.target.closest('a');
        if (link) {
            e.preventDefault();
            const to = link.getAttribute('href') ?? '';
            const goal = to.length > 1 && to[0] === '#' ? document.getElementById(to.slice(1)) : null;
            if (goal) {
                goal.scrollIntoView({ block: 'start' });
                goal.setAttribute('data-wk-new', ''); setTimeout(() => goal.removeAttribute('data-wk-new'), 1600);
                say({ did: 'jump', to });
            } else say({ did: to ? 'lost' : 'nowhere', to });
            return;
        }
        if (e.target.closest('label, input, select, textarea, button')) return;
        const el = e.target.closest('body *');
        if (el) say({ did: 'pick', tag: el.localName, n: [...document.body.getElementsByTagName(el.localName)].indexOf(el) });
    });
    document.addEventListener('focusin', (e) => { if (e.target.matches('input, select, textarea')) say({ did: 'field' }); });
    document.addEventListener('submit', (e) => { e.preventDefault(); say({ did: 'send' }); });
    document.head.append(style);
    say({ did: 'ready' });
}

export const shell = () => `<!DOCTYPE html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"></head><body><script>(${inside})()<\/script></body></html>`;

/** Talk to the frame. Its window stays out of the page's reactive data: it belongs to another origin. */
export function frame(el, files, heard) {
    let ready = false, first = [];
    const send = (d) => { if (ready) el.contentWindow.postMessage({ __wk: 1, ...d }, '*'); else first.push(d); };
    addEventListener('message', (e) => {
        if (e.source !== el.contentWindow || !e.data?.__wk) return;
        if (e.data.did === 'ready') { ready = true; send({ files: { ...files } }); first.forEach(send); first = []; } else heard(e.data);
    });
    el.srcdoc = shell();
    return send;
}
