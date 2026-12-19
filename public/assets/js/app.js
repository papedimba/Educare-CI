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
