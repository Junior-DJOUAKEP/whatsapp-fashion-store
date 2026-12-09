/* Application web : chargement plus rapide sur réseau faible + page « Pas de connexion ».
   Ne met jamais en cache l'espace pro, le panier ni les commandes. */
var VERSION = 'shop-v3.1-1';
var STATIQUE = VERSION + '-statique';
var OFFLINE = new URL('offline.html', self.registration.scope).href;

self.addEventListener('install', function (e) {
  e.waitUntil(caches.open(STATIQUE).then(function (c) { return c.add(OFFLINE); }).then(function () { return self.skipWaiting(); }));
});
self.addEventListener('activate', function (e) {
  e.waitUntil(caches.keys().then(function (keys) {
    return Promise.all(keys.filter(function (k) { return k.indexOf(VERSION) !== 0; }).map(function (k) { return caches.delete(k); }));
  }).then(function () { return self.clients.claim(); }));
});
self.addEventListener('fetch', function (e) {
  var r = e.request;
  if (r.method !== 'GET') return;
  var u = new URL(r.url);
  if (u.pathname.indexOf('/espace-pro/') !== -1) return;
  if (r.mode === 'navigate') {
    e.respondWith(fetch(r).catch(function () { return caches.match(OFFLINE); }));
    return;
  }
  var statique = /\/(assets|uploads)\//.test(u.pathname) || /cdn\.jsdelivr\.net|fonts\.(googleapis|gstatic)\.com/.test(u.hostname);
  if (!statique) return;
  e.respondWith(caches.open(STATIQUE).then(function (c) {
    return c.match(r).then(function (hit) {
      var net = fetch(r).then(function (res) { if (res && (res.ok || res.type === 'opaque')) c.put(r, res.clone()); return res; }).catch(function () { return hit; });
      return hit || net;
    });
  }));
});
