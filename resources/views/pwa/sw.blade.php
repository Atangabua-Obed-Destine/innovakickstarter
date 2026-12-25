{{-- The portal's service worker. Deliberately dull: it keeps static files and one offline page, and
     nothing else. Pages carry a security token, the fellow's holds and fees, and live progress, so a
     saved copy of a page would be wrong or unsafe. None is ever kept. --}}
const VERSION = @json($version);
const BASE = @json($base);
const OFFLINE_URL = @json($offlineUrl);
const PRECACHE = @json($precache);
const ICON = @json($icon);
const OURS = @json($ours);
const OTHERS = @json($others);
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
@if($retired)
@verbatim
// The portal has moved to its own address. This worker keeps no files and touches no page any more; it stays only
// so that a phone which agreed to reminders here still gets them until its owner agrees at the new address.
self.addEventListener('activate', function (event) {
  event.waitUntil(caches.keys().then(function (names) {
    return Promise.all(names.filter(function (n) { return n.indexOf('iks-app-') === 0; }).map(function (n) { return caches.delete(n); }));
  }));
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

  // A sign-in on its way from another of our addresses: the browser itself has to say where it comes from.
  if (path.indexOf('enter/') === 0) { return; }

  // Sides of the platform that are not part of this app.
  if (OTHERS && new RegExp('^(' + OTHERS + ')(/|$)').test(path)) { return; }

  // A page: always from the network. Only when there is no connection, the offline page.
  if (request.mode === 'navigate') {
    event.respondWith(fetch(request).catch(function () {
      return caches.match(OFFLINE_URL).then(function (page) { return page || Response.error(); });
    }));
    return;
  }

  // Built files and the libraries in vendor/ have a new name in every version, so a kept copy is always right.
  // Lesson files, videos and everything else go straight to the network.
  if (!/^(build\/assets|pwa|vendor)\//.test(path) || request.headers.has('range')) { return; }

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
@verbatim
function ours(url) { return !!url && OURS.some(function (base) { return url.indexOf(base) === 0; }); }
// Any other address: the same page here.
function here(url) { try { var u = new URL(url); return new URL(BASE).origin + u.pathname + u.search + u.hash; } catch (e) { return BASE; } }

// Phone notifications (App\Services\PushService): reminders and messages from the team.
self.addEventListener('push', function (event) {
  var data = {};
  try { data = event.data ? event.data.json() : {}; } catch (e) { data = { body: event.data ? event.data.text() : '' }; }
  event.waitUntil(self.registration.showNotification(data.title || 'IKS', {
    body: data.body || '',
    tag: data.tag || 'iks',
    renotify: true,
    icon: ICON,
    badge: ICON,
    data: { url: ours(data.url) ? data.url : here(data.url) }
  }));
});

// Tapping it opens the page in the app that is already open, or opens the app.
self.addEventListener('notificationclick', function (event) {
  event.notification.close();
  var url = (event.notification.data && event.notification.data.url) || BASE;
  event.waitUntil(self.clients.matchAll({ type: 'window', includeUncontrolled: true }).then(function (wins) {
    for (var i = 0; i < wins.length; i++) {
      if (url.indexOf(BASE) === 0 && wins[i].url.indexOf(BASE) === 0 && 'focus' in wins[i]) { return wins[i].navigate(url).then(function (w) { return (w || wins[i]).focus(); }).catch(function () { return self.clients.openWindow(url); }); }
    }
    return self.clients.openWindow(url);
  }));
});
@endverbatim
@endif
