/*
 * JàngPro — appli installable (PWA). Aucun script en ligne : compatible CSP stricte.
 * - Enregistre le service worker (sw.js) qui garde les pages pour le hors-ligne.
 * - Bouton « Installer l'appli » (Android/Chrome) et explication pour iPhone.
 * - Bandeau quand la page affichée est une copie enregistrée ou que le réseau manque.
 * - Garde à l'avance les pages marquées data-offline (onglets, boutons de l'accueil).
 * - Bloque les envois de formulaire sans réseau, avec un message clair (sauf l'appel,
 *   qui a sa propre file d'envoi dans js/appel.js).
 */
(function () {
    'use strict';

    var body = document.body;
    var PAGES_CACHE = 'jangpro-pages-v1'; // même nom que dans sw.js
    var deferredPrompt = null;

    var standalone = window.matchMedia('(display-mode: standalone)').matches || window.navigator.standalone === true;
    if (standalone) { document.documentElement.classList.add('pwa-standalone'); }

    /* ---------- Service worker ---------- */
    var swUrl = body.getAttribute('data-sw');
    if ('serviceWorker' in navigator && swUrl) {
        navigator.serviceWorker.register(swUrl, { scope: body.getAttribute('data-sw-scope') || '/' })
            .then(function () { return navigator.serviceWorker.ready; })
            .then(prefetchOfflinePages)
            .catch(function () { /* l'appli reste utilisable en ligne */ });
    }

    /* ---------- Installation ---------- */
    var installButtons = document.querySelectorAll('[data-install]');
    var iosHints = document.querySelectorAll('[data-install-ios]');
    var isIos = /iphone|ipad|ipod/i.test(window.navigator.userAgent);

    function show(nodes, visible) {
        Array.prototype.forEach.call(nodes, function (n) { n.hidden = !visible; });
    }

    if (!standalone && isIos) { show(iosHints, true); }
    if (standalone) { show(document.querySelectorAll('[data-installed]'), true); }

    window.addEventListener('beforeinstallprompt', function (e) {
        e.preventDefault();
        deferredPrompt = e;
        show(installButtons, true);
    });

    Array.prototype.forEach.call(installButtons, function (btn) {
        btn.addEventListener('click', function () {
            if (!deferredPrompt) { return; }
            deferredPrompt.prompt();
            deferredPrompt.userChoice.then(function () {
                deferredPrompt = null;
                show(installButtons, false);
            });
        });
    });

    window.addEventListener('appinstalled', function () {
        show(installButtons, false);
        show(document.querySelectorAll('[data-installed]'), true);
    });

    /* ---------- Bandeau hors-ligne ---------- */
    var banner = document.querySelector('[data-offline-banner]');
    var renderedAt = body.getAttribute('data-rendered-at');

    function formatDate(iso) {
        var d = new Date(iso);
        if (isNaN(d.getTime())) { return ''; }
        var pad = function (n) { return (n < 10 ? '0' : '') + n; };
        return pad(d.getDate()) + '/' + pad(d.getMonth() + 1) + ' à ' + d.getHours() + ' h ' + pad(d.getMinutes());
    }

    // sw.js marque data-copy="1" les pages qu'il garde : la page affichée vient du téléphone.
    var isCopy = body.getAttribute('data-copy') === '1';

    function refreshBanner() {
        if (!banner) { return; }
        var offline = navigator.onLine === false;
        if (!offline && !isCopy) { banner.hidden = true; return; }
        var when = renderedAt ? formatDate(renderedAt) : '';
        banner.textContent = offline
            ? 'Hors-ligne' + (when ? ' · page enregistrée le ' + when : '') + '. Vous pouvez consulter ; pour envoyer, attendez le réseau.'
            : 'Pas de réseau · copie enregistrée le ' + when + '. Les données du jour reviendront avec le réseau.';
        banner.hidden = false;
    }
    refreshBanner();
    window.addEventListener('online', function () {
        // Le réseau revient sur une copie : on recharge pour avoir les données du jour.
        if (isCopy) { window.location.reload(); return; }
        refreshBanner();
    });
    window.addEventListener('offline', refreshBanner);

    /* ---------- Pages gardées à l'avance ---------- */
    function prefetchOfflinePages() {
        if (!window.caches || navigator.onLine === false || isCopy) { return; }
        var conn = navigator.connection;
        if (conn && conn.saveData) { return; } // forfait « économie de données » : on ne télécharge rien de plus
        var seen = {};
        var urls = [];
        var homeUrl = null;
        Array.prototype.forEach.call(document.querySelectorAll('a[data-offline]'), function (a) {
            var url = a.href.split('#')[0];
            if (a.getAttribute('data-offline') === 'home') { homeUrl = url; }
            if (!seen[url] && new URL(url).origin === window.location.origin) { seen[url] = true; urls.push(url); }
        });
        var scopeUrl = new URL(body.getAttribute('data-sw-scope') || '/', window.location.href).href;
        if (!urls.length) { return; }
        caches.open(PAGES_CACHE).then(function (cache) {
            urls.slice(0, 12).forEach(function (url) {
                fetch(url, { credentials: 'same-origin' }).then(function (res) {
                    var type = res.headers.get('Content-Type') || '';
                    if (!res.ok || res.redirected || type.indexOf('text/html') !== 0) { return; }
                    return res.text().then(function (html) {
                        var copy = html.replace('data-copy="0"', 'data-copy="1"');
                        cache.put(url, new Response(copy, { status: res.status, headers: res.headers }));
                        // L'accueil sert aussi pour « / » : l'appli s'ouvre hors-ligne sur l'accueil.
                        if (url === homeUrl) { cache.put(scopeUrl, new Response(copy, { status: res.status, headers: res.headers })); }
                    });
                }).catch(function () {});
            });
        });
    }

    /* ---------- Formulaires sans réseau ---------- */
    document.addEventListener('submit', function (e) {
        if (e.defaultPrevented || navigator.onLine !== false) { return; }
        var form = e.target;
        if (form.hasAttribute('data-offline-queue')) { return; }
        e.preventDefault();
        var msg = form.querySelector('.offline-error');
        if (!msg) {
            msg = document.createElement('p');
            msg.className = 'offline-error';
            msg.setAttribute('role', 'alert');
            form.appendChild(msg);
        }
        msg.textContent = 'Pas de réseau : rien n\'a été envoyé. Réessayez quand la connexion revient.';
    });
})();
