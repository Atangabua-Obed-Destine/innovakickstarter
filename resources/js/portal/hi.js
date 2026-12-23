/* The welcome: four short scenes. Closing it in any way counts as read, so it does not come back. */
import { $, $$ } from '../landing/stage.js';

export function hi(win, { post, cheer }) {
    const scenes = $$('[data-scene]', win), dots = $$('.hi__dots i', win), next = $('[data-hi-next]', win), back = $('[data-hi-back]', win);
    const [skip, end] = $$('[data-hi-end]', win), fresh = skip.hidden;
    let at = 0, told = false;
    const read = () => { if (!told) { told = true; post(win.dataset.hi).catch(() => {}); } };
    const go = (n) => {
        at = n; win.dataset.at = n;
        scenes.forEach((s, i) => { s.hidden = i !== n; });
        dots.forEach((d, i) => d.classList.toggle('is-on', i === n));
        const last = n === scenes.length - 1;
        back.hidden = !n; skip.hidden = fresh || n > 0; next.hidden = last; end.hidden = !last; next.textContent = 'Continue';
        $('h2', scenes[n]).focus({ preventScroll: true }); win.scrollTop = 0;
        const kick = $('.kick', win); kick.classList.remove('hop'); kick.getBoundingClientRect(); kick.classList.add('hop');
    };
    next.addEventListener('click', () => go(at + 1));
    back.addEventListener('click', () => go(at - 1));
    skip.addEventListener('click', () => win.close());
    end.addEventListener('click', read);
    win.addEventListener('close', read);
    $$('[data-room]', win).forEach((b) => b.addEventListener('click', () => {
        $$('[data-room]', win).forEach((x) => x.setAttribute('aria-pressed', String(x === b)));
        $$('[data-inside]', win).forEach((x) => { x.hidden = x.dataset.inside !== b.dataset.room; });
    }));
    $('h2', win).focus({ preventScroll: true });
    if (fresh) setTimeout(() => cheer($('.hi__kick', win)), 1200);
}
