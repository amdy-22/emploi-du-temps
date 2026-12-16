(function () {
  'use strict';

  // Confirmation avant les actions destructrices
  document.querySelectorAll('form[data-confirm]').forEach(function (form) {
    form.addEventListener('submit', function (e) {
      if (!window.confirm(form.dataset.confirm)) e.preventDefault();
    });
  });

  // Affiche / masque les options de répétition
  var weekly = document.getElementById('weekly');
  var opts = document.getElementById('repeat-options');
  var dateInput = document.getElementById('start_date');
  if (weekly && opts) {
    weekly.addEventListener('change', function () {
      opts.hidden = !weekly.checked;
      // Pré-coche le jour de la date choisie si aucun jour n'est coché
      if (weekly.checked && dateInput && dateInput.value) {
        var boxes = opts.querySelectorAll('input[name="weekdays[]"]');
        var any = Array.prototype.some.call(boxes, function (b) { return b.checked; });
        if (!any) {
          var d = new Date(dateInput.value + 'T12:00:00');
          var iso = d.getDay() === 0 ? 7 : d.getDay();
          boxes.forEach(function (b) { if (+b.value === iso) b.checked = true; });
        }
      }
    });
  }

  // Ligne "heure actuelle" dans la vue semaine
  var week = document.querySelector('.week');
  if (week) {
    var startHour = +week.dataset.startHour;
    var hourPx = parseFloat(getComputedStyle(week).getPropertyValue('--hour')) || 56;
    var pad = function (n) { return String(n).padStart(2, '0'); };

    var drawNow = function () {
      var old = week.querySelector('.now-line');
      if (old) old.remove();
      var now = new Date();
      var key = now.getFullYear() + '-' + pad(now.getMonth() + 1) + '-' + pad(now.getDate());
      var col = week.querySelector('.day-col[data-date="' + key + '"]');
      if (!col) return;
      var top = ((now.getHours() * 60 + now.getMinutes()) - startHour * 60) / 60 * hourPx;
      if (top < 0 || top > col.offsetHeight) return;
      var line = document.createElement('div');
      line.className = 'now-line';
      line.style.top = top + 'px';
      col.appendChild(line);
      return line;
    };
    var line = drawNow();
    if (line && line.getBoundingClientRect().top > window.innerHeight) {
      line.scrollIntoView({ block: 'center' });
    }
    setInterval(drawNow, 60000);
  }
})();
