/* Small pieces of page for the bubble. Text always goes in as text; `html` is only for what the server has cleaned. */
export function h(tag, props = {}, ...kids) {
    const [name, ...cls] = tag.split('.'), el = document.createElement(name || 'div');
    if (cls.length) el.className = cls.join(' ');
    for (const [k, v] of Object.entries(props)) {
        if (v === null || v === undefined || v === false) continue;
        if (k === 'html') el.innerHTML = v;
        else if (k.startsWith('on')) el.addEventListener(k.slice(2), v);
        else if (k in el && k !== 'list' && typeof v !== 'string') el[k] = v;
        else el.setAttribute(k, v === true ? '' : v);
    }
    el.append(...kids.flat().filter((x) => x !== null && x !== undefined && x !== false));
    return el;
}

export function icon(name) {
    const s = document.createElementNS('http://www.w3.org/2000/svg', 'svg'), u = document.createElementNS('http://www.w3.org/2000/svg', 'use');
    s.setAttribute('class', 'i'); s.setAttribute('aria-hidden', 'true'); u.setAttribute('href', `#i-${name}`); s.append(u);
    return s;
}

/** Text with its line breaks. */
export const said = (text) => h('p.kb-said', {}, text ?? '');

export const dots = () => h('p.kb-dots', { role: 'status', 'aria-label': 'Loading' }, h('i'), h('i'), h('i'));
