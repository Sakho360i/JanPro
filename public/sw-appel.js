/*
 * JàngPro — service worker de l'appel hors-ligne.
 * Garde la feuille de style, le script d'appel et les pages « Faire l'appel » déjà ouvertes,
 * pour que l'enseignant puisse rouvrir l'appel sans réseau. Les envois sont gérés par js/appel.js.
 * Les pages gardées (noms d'élèves) sont effacées dès que la page de connexion s'affiche
 * (déconnexion ou session expirée).
 */
var CACHE = 'jangpro-appel-v1';
var BASE = new URL(self.registration.scope);
var SHELL = ['css/app.css', 'js/appel.js', 'appel.webmanifest'].map(function (p) { return new URL(p, BASE).href; });
var APPEL = new URL('enseignant/appel', BASE).pathname;
var LOGIN = new URL('connexion', BASE).pathname;

self.addEventListener('install', function (event) {
    event.waitUntil(caches.open(CACHE).then(function (c) { return c.addAll(SHELL); }).then(function () { return self.skipWaiting(); }));
});

self.addEventListener('activate', function (event) {
    event.waitUntil(caches.keys().then(function (keys) {
        return Promise.all(keys.filter(function (k) { return k !== CACHE; }).map(function (k) { return caches.delete(k); }));
    }).then(function () { return self.clients.claim(); }));
});

function forgetPages() {
    return caches.open(CACHE).then(function (c) {
        return c.keys().then(function (reqs) {
            return Promise.all(reqs.filter(function (r) { return new URL(r.url).pathname.indexOf(APPEL) === 0; })
                .map(function (r) { return c.delete(r); }));
        });
    });
}

function offlinePage() {
    return new Response(
        '<!DOCTYPE html><html lang="fr"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">' +
        '<title>Hors-ligne · JàngPro</title><link rel="stylesheet" href="' + SHELL[0] + '"></head><body><div class="mobile">' +
        '<h1>Hors-ligne</h1><p>Cette page d\'appel n\'a pas encore été ouverte sur ce téléphone avec du réseau.</p>' +
        '<p class="note">Ouvrez une fois « Faire l\'appel » et chaque classe avec du réseau : elles resteront ensuite disponibles hors-ligne.</p>' +
        '</div></body></html>',
        { status: 503, headers: { 'Content-Type': 'text/html; charset=utf-8', 'Cache-Control': 'no-store' } }
    );
}

self.addEventListener('fetch', function (event) {
    var req = event.request;
    if (req.method !== 'GET') { return; }
    var url = new URL(req.url);
    if (url.origin !== BASE.origin) { return; }

    if (url.pathname === LOGIN) {
        event.waitUntil(forgetPages());
        return;
    }

    // Pages d'appel : réseau d'abord, copie locale si pas de réseau.
    if (req.mode === 'navigate' && url.pathname.indexOf(APPEL) === 0) {
        event.respondWith(fetch(req).then(function (res) {
            if (res.ok && !res.redirected) {
                var copy = res.clone();
                event.waitUntil(caches.open(CACHE).then(function (c) { return c.put(req, copy); }));
            }
            return res;
        }).catch(function () {
            return caches.match(req, { ignoreSearch: true }).then(function (hit) { return hit || offlinePage(); });
        }));
        return;
    }

    // Feuille de style et script : copie locale tout de suite, mise à jour en arrière-plan.
    if (SHELL.indexOf(url.origin + url.pathname) !== -1) {
        event.respondWith(caches.match(req, { ignoreSearch: true }).then(function (hit) {
            var net = fetch(req).then(function (res) {
                if (res.ok) {
                    var copy = res.clone();
                    caches.open(CACHE).then(function (c) { return c.put(req, copy); });
                }
                return res;
            }).catch(function () { return hit; });
            return hit || net;
        }));
    }
});
