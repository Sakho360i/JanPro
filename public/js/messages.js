/* JàngPro — module Messages : compteur SMS et choix des destinataires d'une annonce.
   Aucun script en ligne (CSP stricte). Même calcul que App\Support\SmsText. */
(function () {
  'use strict';
  document.documentElement.classList.add('js');

  var GSM = '@£$¥èéùìòÇ\nØø\rÅåΔ_ΦΓΛΩΠΨΣΘΞÆæßÉ !"#¤%&\'()*+,-./0123456789:;<=>?¡ABCDEFGHIJKLMNOPQRSTUVWXYZÄÖÑÜ§¿abcdefghijklmnopqrstuvwxyzäöñüà';
  var EXT = '^{}\\[~]|€\f';
  var SIMPLIFY = { 'ç': 'c', 'ê': 'e', 'ë': 'e', 'â': 'a', 'î': 'i', 'ï': 'i', 'ô': 'o', 'û': 'u', 'È': 'E', 'Ê': 'E', 'À': 'A', 'Â': 'A', 'Î': 'I', 'Ô': 'O', 'Û': 'U',
    '’': "'", '‘': "'", '“': '"', '”': '"', '«': '"', '»': '"', '–': '-', '—': '-', '…': '...', ' ': ' ', ' ': ' ' };

  function simplify(text) {
    return Array.from(text).map(function (c) { return SIMPLIFY[c] !== undefined ? SIMPLIFY[c] : c; }).join('')
      .replace(/[ \t]+/g, ' ').replace(/\n{3,}/g, '\n\n').trim();
  }

  function measure(text) {
    var chars = Array.from(text), gsm = true, len = 0;
    chars.forEach(function (c) {
      if (GSM.indexOf(c) === -1 && EXT.indexOf(c) === -1) { gsm = false; }
    });
    if (!gsm) { len = chars.length; } else { chars.forEach(function (c) { len += EXT.indexOf(c) !== -1 ? 2 : 1; }); }
    var single = gsm ? 160 : 70, multi = gsm ? 153 : 67;
    var segments = len === 0 ? 0 : (len <= single ? 1 : Math.ceil(len / multi));
    return { length: len, segments: segments, gsm: gsm };
  }

  document.querySelectorAll('[data-sms-counter]').forEach(function (area) {
    var out = document.querySelector('[data-sms-output="' + area.getAttribute('data-sms-counter') + '"]');
    if (!out) { return; }
    var max = parseInt(area.getAttribute('data-sms-max') || '2', 10);
    var prefix = area.getAttribute('data-sms-prefix') || '';
    function update() {
      var raw = area.value.trim();
      if (raw === '') { out.hidden = true; return; }
      var m = measure(simplify(prefix + raw));
      out.hidden = false;
      out.textContent = 'Par SMS : ' + m.length + ' caractères, ' + m.segments + ' SMS' +
        (m.gsm ? '' : ' (caractère spécial : 70 caractères par SMS)') +
        (m.segments > max ? ' · trop long, ' + max + ' SMS au plus' : '');
      out.classList.toggle('over', m.segments > max);
    }
    area.addEventListener('input', update);
    update();
  });

  var audience = document.querySelector('[data-audience]');
  if (audience) {
    var picks = document.querySelectorAll('[data-audience-for]');
    var sync = function () {
      var checked = audience.querySelector('input:checked');
      picks.forEach(function (p) { p.classList.toggle('on', !!checked && p.getAttribute('data-audience-for') === checked.value); });
    };
    audience.addEventListener('change', sync);
    sync();
  }
})();
