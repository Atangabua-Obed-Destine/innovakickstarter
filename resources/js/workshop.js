/* Only for the page of a guided workshop: the rest of the portal does not have to carry it. */
import { keep, cheer } from './portal.js';
import { workshop } from './portal/workshop.js';

const token = document.querySelector('meta[name=csrf-token]').content;
document.addEventListener('alpine:init', () => window.Alpine.data('workshop', workshop({ keep, token, cheer: (el) => cheer(el, 120) })));
