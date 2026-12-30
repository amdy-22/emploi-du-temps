/* Thème clair / sombre appliqué avant l'affichage (chargé dans <head>, sans attendre la page). */
(function () {
  var t = null;
  try { t = localStorage.getItem('theme'); } catch (e) {}
  if (!t) t = window.matchMedia && matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light';
  document.documentElement.setAttribute('data-theme', t);
  document.documentElement.classList.add('js');
})();
