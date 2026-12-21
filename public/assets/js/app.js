// Aucun script inline (CSP). Confirmation avant action sensible : <form data-confirm="Message">
document.addEventListener('submit', function (e) {
  var msg = e.target.getAttribute && e.target.getAttribute('data-confirm');
  if (msg && !window.confirm(msg)) { e.preventDefault(); }
});
// Évite les doubles soumissions
document.addEventListener('submit', function (e) {
  if (e.defaultPrevented) { return; }
  var btn = e.target.querySelector && e.target.querySelector('button[type=submit]');
  if (btn) { setTimeout(function () { btn.disabled = true; }, 0); }
});
// Impression
document.addEventListener('click', function (e) {
  if (e.target.matches && e.target.matches('[data-print]')) { window.print(); }
});
// Bouton « Retour en haut » (site public) : visible après un défilement d'environ deux écrans
(function () {
  var b = document.querySelector('[data-to-top]');
  if (!b) { return; }
  var toggle = function () { b.hidden = window.scrollY < window.innerHeight * 1.5; };
  window.addEventListener('scroll', toggle, { passive: true });
  toggle();
  b.addEventListener('click', function () {
    var calm = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    window.scrollTo({ top: 0, behavior: calm ? 'auto' : 'smooth' });
  });
})();
