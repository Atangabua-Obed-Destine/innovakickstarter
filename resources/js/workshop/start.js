/* Only for the page of a guided workshop: the rest of the portal does not have to carry it, and a workshop carries only
   its own language (html.js, sql.js, python.js beside this file). */
import { keep, cheer } from '../portal.js';
import { workshop } from '../portal/workshop.js';

const token = document.querySelector('meta[name=csrf-token]').content;
export const start = (on) => document.addEventListener('alpine:init', () => window.Alpine.data('workshop', workshop({ keep, token, cheer: (el) => cheer(el, 120), on })));
