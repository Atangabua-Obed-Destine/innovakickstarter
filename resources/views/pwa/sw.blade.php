{{-- The portal's service worker. Deliberately dull: it keeps static files and one offline page, and
     nothing else. Pages carry a security token, the fellow's holds and fees, and live progress, so a
     saved copy of a page would be wrong or unsafe. None is ever kept. --}}
const VERSION = @json($version);
const BASE = @json($base);
const OFFLINE_URL = @json($offlineUrl);
const PRECACHE = @json($precache);
const CACHE = 'iks-app-' + VERSION;

self.addEventListener('install', function () { self.skipWaiting(); });

@if(!$enabled)
@verbatim
// Switched off (PWA_ENABLED=false): delete what was kept and remove this worker.
self.addEventListener('activate', function (event) {
  event.waitUntil(
    caches.keys()
      .then(function (names) { return Promise.all(names.filter(function (n) { return n.indexOf('iks-app-') === 0; }).map(function (n) { return caches.delete(n); })); })
      .then(function () { return self.registration.unregister(); })
  );
});
@endverbatim
@else
@verbatim
self.addEventListener('install', function (event) {
  event.waitUntil(caches.open(CACHE).then(function (cache) { return cache.addAll(PRECACHE); }));
});

self.addEventListener('activate', function (event) {
  event.waitUntil(
    caches.keys().then(function (names) {
      return Promise.all(names.filter(function (n) { return n.indexOf('iks-app-') === 0 && n !== CACHE; }).map(function (n) { return caches.delete(n); }));
    }).then(function () { return self.clients.claim(); })
  );
});

self.addEventListener('fetch', function (event) {
  const request = event.request;
  if (request.method !== 'GET' || request.url.indexOf(BASE) !== 0) { return; }

  const path = new URL(request.url).pathname.slice(new URL(BASE).pathname.length);

  // The staff side is not part of this app.
  if (/^(admin|recruiter|mentor)(\/|$)/.test(path)) { return; }

  // A page: always from the network. Only when there is no connection, the offline page.
  if (request.mode === 'navigate') {
    event.respondWith(fetch(request).catch(function () {
      return caches.match(OFFLINE_URL).then(function (page) { return page || Response.error(); });
    }));
    return;
  }

  // Built files have a new name in every version, so a kept copy is always right.
  // Lesson files, videos and everything else go straight to the network.
  if (!/^(build\/assets|pwa)\//.test(path) || request.headers.has('range')) { return; }

  event.respondWith(caches.open(CACHE).then(function (cache) {
    return cache.match(request).then(function (kept) {
      return kept || fetch(request).then(function (response) {
        if (response.status === 200 && response.type === 'basic') { cache.put(request, response.clone()); }
        return response;
      });
    });
  }));
});
@endverbatim
@endif
