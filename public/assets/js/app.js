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

// Carrousel de l'accueil : défilement automatique, arrêté au survol, au clavier, sur demande ou si l'appareil limite les animations.
(function () {
  var box = document.querySelector('.home-carousel[data-autoplay]');
  if (!box || !window.bootstrap) { return; }
  var carousel = window.bootstrap.Carousel.getOrCreateInstance(box, { interval: false, ride: false });
  var stop = box.querySelector('[data-carousel-pause]');
  var delay = (parseInt(box.getAttribute('data-interval'), 10) || 7) * 1000;
  var onHover = box.getAttribute('data-hover') === '1';
  var stopped = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
  function show() { stop.textContent = stopped ? '►' : '❚❚'; stop.setAttribute('aria-pressed', stopped ? 'true' : 'false'); stop.setAttribute('aria-label', stopped ? 'Relancer le défilement' : 'Arrêter le défilement'); }
  stop.addEventListener('click', function () { stopped = !stopped; show(); });
  show();
  window.setInterval(function () {
    if (!stopped && !document.hidden &&  !(onHover && box.matches(':hover')) && !box.querySelector('.carousel-inner :focus')) { carousel.next(); }
  }, delay);
})();

// Image choisie sans la case « droit de publier » : on le rappelle sur place, sans envoyer le formulaire (rien n'est perdu).
(function () {
  function rightsFor(form, input) { return form.elements[input.name === 'file' ? 'rights' : input.name.replace(/_file$/, '_rights')]; }
  function clear(box) { var w = box.closest('label') || box.parentNode; if (w.nextElementSibling && w.nextElementSibling.classList.contains('rights-warning')) { w.nextElementSibling.remove(); } box.classList.remove('is-invalid'); }
  document.addEventListener('submit', function (ev) {
    var first = null;
    ev.target.querySelectorAll('input[type=file]').forEach(function (input) {
      var box = input.files.length ? rightsFor(ev.target, input) : null;
      if (!box || box.checked) { return; }
      clear(box);
      var warn = document.createElement('div'); warn.className = 'alert alert-danger py-2 small rights-warning'; warn.setAttribute('role', 'alert');
      warn.textContent = 'Cochez la case « J\u2019ai le droit de publier cette image… » pour continuer, ou retirez le fichier.';
      (box.closest('label') || box.parentNode).insertAdjacentElement('afterend', warn);
      box.classList.add('is-invalid');
      var details = box.closest('details'); if (details) { details.open = true; }
      first = first || box;
    });
    if (first) { ev.preventDefault(); ev.stopImmediatePropagation(); first.scrollIntoView({ block: 'center' }); first.focus(); }
  }, true);
  document.addEventListener('change', function (ev) { if (ev.target.type === 'checkbox' && ev.target.checked) { clear(ev.target); } });
})();
