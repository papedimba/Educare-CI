// Service worker sans aucun cache de données : il n'existe que pour l'installation PWA. Rien d'authentifié n'est mis en cache.
if ('serviceWorker' in navigator) {
  navigator.serviceWorker.register('/sw.js').catch(function () {});
}
