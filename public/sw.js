// Aucun cache : chaque requête va au réseau (données d'enfants = jamais stockées dans le navigateur par l'application).
self.addEventListener('install', function () { self.skipWaiting(); });
self.addEventListener('activate', function (e) { e.waitUntil(caches.keys().then(function (ks) { return Promise.all(ks.map(function (k) { return caches.delete(k); })); })); });
self.addEventListener('fetch', function (e) { e.respondWith(fetch(e.request)); });
