(function () {
  'use strict';

  var $ = function (s, root) { return (root || document).querySelector(s); };
  var $$ = function (s, root) { return Array.prototype.slice.call((root || document).querySelectorAll(s)); };
  var csrf = document.body.dataset.csrf;

  function toast(msg, ms) {
    var t = $('#toast');
    if (!t) return;
    t.textContent = msg;
    t.hidden = false;
    clearTimeout(toast.timer);
    toast.timer = setTimeout(function () { t.hidden = true; }, ms || 3500);
  }

  /* ---------- Thème clair / sombre ---------- */
  $$('.theme-toggle').forEach(function (btn) {
    btn.addEventListener('click', function () {
      var next = document.documentElement.getAttribute('data-theme') === 'dark' ? 'light' : 'dark';
      document.documentElement.setAttribute('data-theme', next);
      try { localStorage.setItem('theme', next); } catch (e) {}
    });
  });

  /* ---------- Menu ☰ (téléphone) ---------- */
  var topbar = $('.topbar');
  var menuBtn = $('.menu-toggle');
  if (topbar && menuBtn) {
    var setMenu = function (open) {
      topbar.classList.toggle('is-open', open);
      menuBtn.setAttribute('aria-expanded', open ? 'true' : 'false');
      menuBtn.setAttribute('aria-label', open ? 'Fermer le menu' : 'Ouvrir le menu');
    };
    menuBtn.addEventListener('click', function () { setMenu(!topbar.classList.contains('is-open')); });
    document.addEventListener('keydown', function (e) { if (e.key === 'Escape') setMenu(false); });
    document.addEventListener('click', function (e) { if (!topbar.contains(e.target)) setMenu(false); });
  }

  /* ---------- Panneau « Plus » de la barre d'onglets (téléphone) ---------- */
  var sheet = $('#plus');
  if (sheet) {
    var openSheet = function (open) { sheet.classList.toggle('open', open); };
    $$('[data-sheet="plus"]').forEach(function (a) {
      a.addEventListener('click', function (e) { e.preventDefault(); openSheet(true); });
    });
    $('.sheet-backdrop', sheet).addEventListener('click', function (e) { e.preventDefault(); openSheet(false); });
    document.addEventListener('keydown', function (e) { if (e.key === 'Escape') openSheet(false); });
  }
  // Menus « ⋯ » : se ferment au clic ailleurs ou avec Échap
  document.addEventListener('click', function (e) {
    $$('details.tools-menu[open]').forEach(function (d) { if (!d.contains(e.target)) d.open = false; });
  });
  document.addEventListener('keydown', function (e) {
    if (e.key === 'Escape') $$('details.tools-menu[open]').forEach(function (d) { d.open = false; });
  });

  // Champs qui envoient leur formulaire dès qu'ils changent (sélecteur de date)
  $$('[data-autosubmit]').forEach(function (el) {
    el.addEventListener('change', function () { if (el.form) el.form.submit(); });
  });

  // Le bouton texte « Mode clair / sombre » du panneau fait comme le bouton ☾ / ☀
  $$('.theme-toggle-text').forEach(function (btn) {
    btn.addEventListener('click', function () {
      var next = document.documentElement.getAttribute('data-theme') === 'dark' ? 'light' : 'dark';
      document.documentElement.setAttribute('data-theme', next);
      try { localStorage.setItem('theme', next); } catch (err) {}
    });
  });

  /* ---------- Mini-calendrier : glisser à gauche / à droite pour changer de mois ---------- */
  var mcal = $('.mcal');
  if (mcal) {
    var sx = null, sy = null;
    mcal.addEventListener('touchstart', function (e) { sx = e.touches[0].clientX; sy = e.touches[0].clientY; }, { passive: true });
    mcal.addEventListener('touchend', function (e) {
      if (sx === null) return;
      var dx = e.changedTouches[0].clientX - sx, dy = e.changedTouches[0].clientY - sy;
      sx = null;
      if (Math.abs(dx) > 60 && Math.abs(dx) > Math.abs(dy) * 1.5) {
        window.location.href = dx < 0 ? mcal.dataset.next : mcal.dataset.prev;
      }
    });
  }

  /* ---------- Confirmation avant les actions destructrices (fenêtre de l'application) ---------- */
  var confirmModal = $('#confirm-modal');
  function askConfirm(message, label, danger) {
    return new Promise(function (resolve) {
      var yes = $('[data-confirm-yes]', confirmModal);
      var no = $('[data-confirm-no]', confirmModal);
      $('#confirm-text', confirmModal).textContent = message;
      yes.textContent = label || 'Confirmer';
      yes.className = 'btn ' + (danger ? 'btn-danger-solid' : 'btn-primary');
      confirmModal.hidden = false;
      no.focus();
      var done = function (ok) {
        confirmModal.hidden = true;
        yes.onclick = no.onclick = confirmModal.onclick = null;
        document.removeEventListener('keydown', onKey);
        resolve(ok);
      };
      var onKey = function (e) { if (e.key === 'Escape') done(false); };
      document.addEventListener('keydown', onKey);
      yes.onclick = function () { done(true); };
      no.onclick = function () { done(false); };
      confirmModal.onclick = function (e) { if (e.target === confirmModal) done(false); };
    });
  }
  $$('form[data-confirm]').forEach(function (form) {
    form.addEventListener('submit', function (e) {
      if (form.dataset.confirmed === '1') { form.dataset.confirmed = ''; return; }
      if (!confirmModal) return;                       // sans la fenêtre : envoi direct
      e.preventDefault();
      var submitter = e.submitter || $('button[type="submit"], button:not([type])', form);
      var label = submitter ? submitter.textContent.trim() : '';
      var danger = !!(submitter && submitter.classList.contains('btn-danger'));
      askConfirm(form.dataset.confirm, label, danger).then(function (ok) {
        if (!ok) return;
        form.dataset.confirmed = '1';
        if (form.requestSubmit) form.requestSubmit(submitter || undefined); else form.submit();
      });
    });
  });

  /* ---------- Impression / PDF ---------- */
  $$('[data-print]').forEach(function (b) { b.addEventListener('click', function () { window.print(); }); });

  /* ---------- Copier une clé API ---------- */
  $$('[data-copy]').forEach(function (el) {
    el.addEventListener('click', function () {
      if (navigator.clipboard) navigator.clipboard.writeText(el.textContent.trim()).then(function () { toast('Clé copiée.'); });
    });
  });

  /* ---------- Formulaire de créneau ---------- */
  var weekly = $('#weekly');
  var opts = $('#repeat-options');
  var startDate = $('#start_date');
  var endDate = $('#end_date');
  if (weekly && opts) {
    weekly.addEventListener('change', function () {
      opts.hidden = !weekly.checked;
      if (weekly.checked && startDate && startDate.value) {
        var boxes = $$('input[name="weekdays[]"]', opts);
        if (!boxes.some(function (b) { return b.checked; })) {
          var d = new Date(startDate.value + 'T12:00:00');
          var iso = d.getDay() === 0 ? 7 : d.getDay();
          boxes.forEach(function (b) { if (+b.value === iso) b.checked = true; });
        }
      }
    });
  }
  // La date de fin suit la date de début (en gardant l'écart)
  if (startDate && endDate) {
    var prevStart = startDate.value;
    startDate.addEventListener('change', function () {
      if (!startDate.value || !prevStart || !endDate.value) { prevStart = startDate.value; return; }
      var diff = (new Date(endDate.value) - new Date(prevStart)) / 86400000;
      var nd = new Date(startDate.value + 'T12:00:00');
      nd.setDate(nd.getDate() + Math.max(0, Math.round(diff)));
      endDate.value = nd.toISOString().slice(0, 10);
      prevStart = startDate.value;
    });
  }
  // Portée : cette occurrence / toute la série
  var scope = $('.scope');
  if (scope) {
    var repeatBox = $('#repeat-box');
    var datesScope = $('#dates_scope');
    $$('input[name="scope"]', scope).forEach(function (r) {
      r.addEventListener('change', function () {
        var occ = r.value === 'occurrence';
        repeatBox.hidden = occ;
        startDate.value = occ ? scope.dataset.occStart : scope.dataset.seriesStart;
        endDate.value = occ ? scope.dataset.occEnd : scope.dataset.seriesEnd;
        prevStart = startDate.value;
        if (datesScope) datesScope.value = r.value;
      });
    });
  }

  // Ctrl+Entrée (ou Cmd+Entrée) enregistre le créneau depuis n'importe quel champ
  var eventForm = $('#event-form');
  if (eventForm) {
    eventForm.addEventListener('keydown', function (e) {
      if ((e.ctrlKey || e.metaKey) && e.key === 'Enter') {
        e.preventDefault();
        var save = $('button[value="save"]', eventForm);
        if (eventForm.requestSubmit) eventForm.requestSubmit(save); else save.click();
      }
    });
  }

  /* ---------- Ligne "heure actuelle" ---------- */
  var grid = $('.grid');
  var HOUR = 56;
  var startHour = grid ? +grid.dataset.startHour : 0;
  var endHour = grid ? +grid.dataset.endHour : 24;
  var pad = function (n) { return String(n).padStart(2, '0'); };
  var fmt = function (m) { return pad(Math.floor(m / 60) % 24) + ':' + pad(m % 60); };

  if (grid) {
    var drawNow = function () {
      var old = $('.now-line', grid);
      if (old) old.remove();
      var now = new Date();
      var key = now.getFullYear() + '-' + pad(now.getMonth() + 1) + '-' + pad(now.getDate());
      var col = $('.day-col[data-date="' + key + '"]', grid);
      if (!col) return null;
      var top = ((now.getHours() * 60 + now.getMinutes()) - startHour * 60) / 60 * HOUR;
      if (top < 0 || top > col.offsetHeight) return null;
      var line = document.createElement('div');
      line.className = 'now-line';
      line.style.top = top + 'px';
      col.appendChild(line);
      return line;
    };
    var line = drawNow();
    if (line && line.getBoundingClientRect().top > window.innerHeight) line.scrollIntoView({ block: 'center' });
    setInterval(drawNow, 60000);
  }

  /* ---------- Glisser-déposer / redimensionner ---------- */
  var SNAP = 15;
  var modal = $('#scope-modal');

  function askScope() {
    return new Promise(function (resolve) {
      modal.hidden = false;
      var done = function (val) {
        modal.hidden = true;
        $$('[data-scope]', modal).forEach(function (b) { b.onclick = null; });
        document.removeEventListener('keydown', onKey);
        resolve(val);
      };
      var onKey = function (e) { if (e.key === 'Escape') done(''); };
      document.addEventListener('keydown', onKey);
      $$('[data-scope]', modal).forEach(function (b) { b.onclick = function () { done(b.dataset.scope); }; });
      $('[data-scope="occurrence"]', modal).focus();
    });
  }

  function send(payload) {
    return fetch((document.body.dataset.ajax || 'ajax') + '?action=move', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': csrf },
      body: JSON.stringify(payload),
      credentials: 'same-origin'
    }).then(function (r) { return r.json(); });
  }

  if (grid) {
    var cols = $$('.day-col', grid);

    $$('.event.is-draggable', grid).forEach(function (ev) {
      var state = null;
      // Un créneau est un lien : on bloque le glisser natif des liens du navigateur
      ev.setAttribute('draggable', 'false');
      ev.addEventListener('dragstart', function (e) { e.preventDefault(); });

      ev.addEventListener('pointerdown', function (e) {
        if (e.button !== 0) return;
        e.preventDefault();
        var resize = e.target.classList.contains('ev-resize');
        state = {
          resize: resize,
          x: e.clientX, y: e.clientY,
          start: +ev.dataset.start, end: +ev.dataset.end,
          col: ev.parentElement, top: ev.offsetTop, height: ev.offsetHeight,
          moved: false, newStart: +ev.dataset.start, newEnd: +ev.dataset.end, newCol: ev.parentElement
        };
        ev.setPointerCapture(e.pointerId);
      });

      ev.addEventListener('pointermove', function (e) {
        if (!state) return;
        var dy = e.clientY - state.y;
        var dx = e.clientX - state.x;
        if (!state.moved && Math.abs(dy) < 5 && Math.abs(dx) < 5) return;
        if (!state.moved) {
          state.moved = true;
          ev.classList.add('dragging');
          state.label = document.createElement('span');
          state.label.className = 'drag-label';
          ev.appendChild(state.label);
        }
        var dMin = Math.round(dy / HOUR * 60 / SNAP) * SNAP;
        var dur = state.end - state.start;
        if (state.resize) {
          state.newStart = state.start;
          state.newEnd = Math.min(1440, Math.max(state.start + SNAP, state.end + dMin));
          ev.style.height = Math.max(20, (state.newEnd - state.newStart) / 60 * HOUR - 2) + 'px';
        } else {
          var min = startHour * 60;
          var max = Math.min(1440, endHour * 60) - dur;
          state.newStart = Math.max(min, Math.min(max, state.start + dMin));
          if (state.newStart < 0) state.newStart = 0;
          state.newEnd = state.newStart + dur;
          // Colonne (jour) sous le pointeur
          var target = state.col;
          cols.forEach(function (c) {
            var r = c.getBoundingClientRect();
            if (e.clientX >= r.left && e.clientX < r.right) target = c;
          });
          cols.forEach(function (c) { c.classList.toggle('drop-target', c === target && c !== state.col); });
          state.newCol = target;
          var offsetX = target.getBoundingClientRect().left - state.col.getBoundingClientRect().left;
          ev.style.transform = 'translate(' + offsetX + 'px, ' + ((state.newStart - state.start) / 60 * HOUR) + 'px)';
        }
        state.label.textContent = fmt(state.newStart) + ' – ' + (state.newEnd === 1440 ? '24:00' : fmt(state.newEnd));
      });

      var finish = function (e) {
        if (!state) return;
        var s = state;
        state = null;
        if (!s.moved) return; // simple clic : le lien s'ouvre normalement
        ev.addEventListener('click', function block(ce) { ce.preventDefault(); ev.removeEventListener('click', block, true); }, true);
        cols.forEach(function (c) { c.classList.remove('drop-target'); });

        var newDate = s.newCol.dataset.date;
        var unchanged = s.newStart === s.start && s.newEnd === s.end && s.newCol === s.col;
        var reset = function () {
          ev.classList.remove('dragging');
          ev.style.transform = '';
          ev.style.height = s.height + 'px';
          if (s.label) s.label.remove();
        };
        if (unchanged || e.type === 'pointercancel') { reset(); return; }

        var go = function (scopeVal) {
          if (scopeVal === '') { reset(); return; }
          send({ id: +ev.dataset.id, occ: ev.dataset.occ, scope: scopeVal, date: newDate, start: s.newStart, end: s.newEnd })
            .then(function (res) {
              if (res.ok) { window.location.reload(); }
              else { reset(); toast(res.error || 'Déplacement impossible.'); }
            })
            .catch(function () { reset(); toast('Erreur réseau, réessayez.'); });
        };
        if (ev.dataset.recurring === '1') askScope().then(go); else go('occurrence');
      };
      ev.addEventListener('pointerup', finish);
      ev.addEventListener('pointercancel', finish);
    });
  }

  /* ---------- Raccourcis clavier : ← → période précédente / suivante, T = aujourd'hui ---------- */
  var navBtns = $$('.toolbar-left > a.btn');
  if (navBtns.length === 3) {
    document.addEventListener('keydown', function (e) {
      if (e.ctrlKey || e.metaKey || e.altKey || e.shiftKey) return;
      if (/^(input|textarea|select)$/i.test(e.target.tagName) || e.target.isContentEditable) return;
      var scopeModal = $('#scope-modal');
      if (scopeModal && !scopeModal.hidden) return;
      var target = { ArrowLeft: navBtns[0], ArrowRight: navBtns[2], t: navBtns[1], T: navBtns[1] }[e.key];
      if (target) {
        e.preventDefault();
        window.location.href = target.href;
      }
    });
  }

  /* ---------- Notifications (Web Push) : page Compte ---------- */
  var pushBox = $('.push-box');
  if (pushBox) {
    var statusEl = $('.push-status', pushBox);
    var btn = function (name) { return $('[data-push="' + name + '"]', pushBox); };
    var post = function (action, payload) {
      return fetch((document.body.dataset.ajax || 'ajax') + '?action=' + action, {
        method: 'POST', credentials: 'same-origin',
        headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': csrf },
        body: JSON.stringify(payload || {})
      }).then(function (r) { return r.json(); });
    };
    var keyBytes = function (b64) {
      var s = (b64 + '='.repeat((4 - b64.length % 4) % 4)).replace(/-/g, '+').replace(/_/g, '/');
      var raw = atob(s), out = new Uint8Array(raw.length);
      for (var i = 0; i < raw.length; i++) out[i] = raw.charCodeAt(i);
      return out;
    };
    var show = function (state, text) {
      statusEl.textContent = text;
      btn('on').hidden = state !== 'off';
      btn('test').hidden = btn('off').hidden = state !== 'on';
    };
    var refresh = function () {
      if (!('serviceWorker' in navigator) || !('PushManager' in window) || !('Notification' in window)) {
        var ios = /iPhone|iPad/.test(navigator.userAgent);
        show('none', ios
          ? "Sur iPhone, installez d'abord l'application : Partager > « Sur l'écran d'accueil », puis ouvrez-la depuis son icône."
          : "Ce navigateur ne prend pas en charge les notifications.");
        return;
      }
      if (Notification.permission === 'denied') {
        show('none', 'Les notifications sont bloquées pour ce site : autorisez-les dans les réglages du navigateur, puis rechargez la page.');
        return;
      }
      navigator.serviceWorker.ready
        .then(function (reg) { return reg.pushManager.getSubscription(); })
        .then(function (sub) {
          if (sub) {
            post('push_subscribe', sub.toJSON());          // garde le serveur à jour (clés renouvelées)
            show('on', 'Activées sur cet appareil.');
          } else {
            show('off', 'Désactivées sur cet appareil.');
          }
        });
    };
    btn('on').addEventListener('click', function () {
      statusEl.textContent = 'Activation…';
      Notification.requestPermission()
        .then(function (perm) {
          if (perm !== 'granted') throw new Error('refus');
          return navigator.serviceWorker.ready;
        })
        .then(function (reg) {
          return reg.pushManager.subscribe({ userVisibleOnly: true, applicationServerKey: keyBytes(pushBox.dataset.pushKey) });
        })
        .then(function (sub) { return post('push_subscribe', sub.toJSON()); })
        .then(function (res) {
          if (!res.ok) throw new Error(res.error || 'erreur');
          toast('Notifications activées.');
          refresh();
        })
        .catch(function (err) {
          toast(err.message === 'refus' ? 'Autorisation refusée.' : 'Activation impossible : ' + err.message, 5000);
          refresh();
        });
    });
    btn('off').addEventListener('click', function () {
      navigator.serviceWorker.ready
        .then(function (reg) { return reg.pushManager.getSubscription(); })
        .then(function (sub) {
          if (!sub) return null;
          return post('push_unsubscribe', { endpoint: sub.endpoint }).then(function () { return sub.unsubscribe(); });
        })
        .then(function () { toast('Notifications désactivées sur cet appareil.'); refresh(); });
    });
    btn('test').addEventListener('click', function () {
      post('push_test').then(function (res) { toast(res.ok ? 'Notification envoyée.' : res.error, 5000); });
    });
    refresh();
  }

  /* ---------- Appli installable / hors ligne ---------- */
  if ('serviceWorker' in navigator) {
    navigator.serviceWorker.register('sw.js').then(function (reg) {
      // Sur les pages de connexion, on efface les pages mémorisées (appareil partagé)
      if (document.body.classList.contains('is-guest') && reg.active) reg.active.postMessage('clear-pages');
    }).catch(function () {});
  }
  var banner = $('.offline-banner');
  var updateOnline = function () { if (banner) banner.hidden = navigator.onLine; };
  window.addEventListener('online', updateOnline);
  window.addEventListener('offline', updateOnline);
  updateOnline();
})();
