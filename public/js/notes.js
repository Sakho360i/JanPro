// JàngPro — saisie des notes : enregistrement automatique, file d'attente hors ligne.
(function () {
  'use strict';
  var form = document.getElementById('saisie');
  if (!form || !window.fetch) return;

  var url = form.action;
  var token = form.querySelector('input[name="_token"]').value;
  var key = 'jangpro-notes-' + form.dataset.evaluation;
  var scale = parseFloat(form.dataset.scale);
  var savedEl = document.getElementById('saved-at');
  var syncEl = document.getElementById('sync');
  var progressEl = document.getElementById('progress');
  var averageEl = document.getElementById('average');
  var inputs = Array.prototype.slice.call(form.querySelectorAll('input[data-student]'));
  var pending = load();
  var timer = null;
  var sending = false;

  function load() {
    try { return JSON.parse(localStorage.getItem(key)) || {}; } catch (e) { return {}; }
  }
  function store() {
    try {
      if (Object.keys(pending).length) localStorage.setItem(key, JSON.stringify(pending));
      else localStorage.removeItem(key);
    } catch (e) { /* stockage indisponible : on garde en mémoire */ }
  }
  function status(text, kind) {
    syncEl.hidden = !text;
    syncEl.textContent = text || '';
    syncEl.className = 'sync' + (kind ? ' ' + kind : '');
  }
  function valid(raw) {
    var v = raw.trim().toLowerCase();
    if (v === '' || v === 'abs' || v === 'absent' || v === 'a') return true;
    if (!/^\d{1,2}([.,]\d{1,2})?$/.test(v)) return false;
    return parseFloat(v.replace(',', '.')) <= scale;
  }
  function ago(iso) {
    if (!iso) return '';
    var min = Math.round((Date.now() - new Date(iso).getTime()) / 60000);
    if (min < 1) return 'Enregistré à l’instant';
    if (min < 60) return 'Enregistré il y a ' + min + ' min';
    return 'Enregistré à ' + new Date(iso).toLocaleTimeString('fr-FR', { hour: '2-digit', minute: '2-digit' });
  }
  function refreshAgo() { savedEl.textContent = ago(savedEl.dataset.saved); }

  function schedule(delay) {
    clearTimeout(timer);
    timer = setTimeout(send, delay);
  }

  function send() {
    var batch = Object.assign({}, pending);
    if (sending || !Object.keys(batch).length) return;
    if (!navigator.onLine) { offline(); return; }
    sending = true;
    status('Enregistrement…');
    fetch(url, {
      method: 'PUT',
      credentials: 'same-origin',
      headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': token },
      body: JSON.stringify({ notes: batch })
    }).then(function (res) {
      if (res.status === 419 || res.status === 401) throw new Error('session');
      if (res.status === 403) throw new Error('forbidden');
      return res.json().then(function (data) { return { ok: res.ok || res.status === 422, data: data }; });
    }).then(function (r) {
      if (!r.ok) throw new Error('server');
      var d = r.data;
      (d.saved || []).forEach(function (id) {
        if (pending[id] === batch[id]) delete pending[id];
        mark(id, false);
      });
      Object.keys(d.errors || {}).forEach(function (k) {
        var id = k.split('.')[1];
        delete pending[id];
        mark(id, true);
      });
      store();
      progressEl.textContent = d.entered + ' / ' + d.total + ' saisies';
      averageEl.textContent = (d.average || '—') + ' / ' + d.scale;
      savedEl.dataset.saved = d.saved_at;
      refreshAgo();
      status(Object.keys(d.errors || {}).length ? 'Certaines notes sont invalides (entre 0 et ' + scale + ', ou « abs »).' : '', Object.keys(d.errors || {}).length ? 'bad' : '');
    }).catch(function (err) {
      if (err.message === 'session') status('Session expirée : rechargez la page pour vous reconnecter. Vos notes restent sur ce téléphone.', 'bad');
      else if (err.message === 'forbidden') status('Ces notes ne sont plus modifiables.', 'bad');
      else offline();
    }).then(function () {
      sending = false;
      if (Object.keys(pending).length && navigator.onLine) schedule(1500);
    });
  }

  function offline() {
    var n = Object.keys(pending).length;
    status('Hors ligne : ' + n + ' note' + (n > 1 ? 's' : '') + ' en attente sur ce téléphone, envoi automatique au retour du réseau.', 'warn');
  }

  function mark(id, bad) {
    var input = form.querySelector('input[data-student="' + id + '"]');
    if (input) input.parentNode.classList.toggle('invalid', bad);
  }

  inputs.forEach(function (input, i) {
    var id = input.dataset.student;
    if (pending[id] !== undefined) input.value = pending[id]; // notes restées hors ligne
    input.addEventListener('input', function () {
      var ok = valid(input.value);
      mark(id, !ok);
      if (!ok) return;
      pending[id] = input.value.trim();
      store();
      schedule(900);
    });
    input.addEventListener('keydown', function (e) {
      if (e.key === 'Enter') {
        e.preventDefault();
        if (inputs[i + 1]) inputs[i + 1].focus(); else input.blur();
      }
    });
  });

  form.addEventListener('submit', function (e) {
    e.preventDefault();
    inputs.forEach(function (input) {
      if (valid(input.value)) pending[input.dataset.student] = input.value.trim();
    });
    store();
    send();
  });

  window.addEventListener('online', function () { schedule(200); });
  window.addEventListener('offline', offline);
  setInterval(refreshAgo, 30000);
  if (Object.keys(pending).length) schedule(300);
})();
