/*
 * JàngPro — service worker de l'appli installable (PWA).
 *
 * - Garde l'habillage de l'appli (feuilles de style, scripts, icônes) pour qu'elle s'ouvre sans réseau.
 * - Garde une copie des pages parents, enseignants et accompagnateurs de bus déjà ouvertes (réseau d'abord, copie si pas de réseau).
 *   Les pages de la direction ne sont jamais gardées.
 * - Les copies (noms d'élèves, notes…) sont effacées dès que la page de connexion s'affiche
 *   (déconnexion ou session expirée).
 * - Les envois (formulaires) ne passent pas par ici : l'appel a sa propre file d'envoi (js/appel.js),
 *   les autres formulaires sont bloqués hors-ligne par js/pwa.js avec un message clair.
 * Remplace sw-appel.js (même portée), dont il reprend le fonctionnement pour l'appel.
 */
var VERSION = 'v2';
var SHELL_CACHE = 'jangpro-shell-' + VERSION;
var PAGES_CACHE = 'jangpro-pages-v1'; // même nom dans js/pwa.js et js/appel.js
var BASE = new URL(self.registration.scope);
var BASE_PATH = BASE.pathname.replace(/\/$/, '');

function abs(p) { return new URL(p, BASE).href; }
function path(p) { return BASE_PATH + p; }

var SHELL = [
    'css/app.css', 'css/theme.css', 'css/messages.css', 'css/pwa.css', 'css/notes.css',
    'css/cahier.css', 'css/cantine.css', 'css/emplois.css', 'css/transport.css',
    'js/pwa.js', 'js/appel.js', 'js/notes.js', 'js/messages.js', 'js/emplois.js',
    'icons/icon-192.png', 'manifest.json'
].map(abs);

var HOME = path('/');
var LOGIN = path('/connexion');
// Accueils des rôles : leur dernière copie sert aussi pour « / » (ouverture de l'appli hors-ligne).
var HOMES = ['/parent', '/enseignant', '/transport'].map(path);
// Pages que l'on peut rouvrir hors-ligne (copie de la dernière visite).
var OFFLINE_PREFIXES = ['/parent', '/enseignant', '/transport', '/messages', '/annonces'].map(path);
// Pages qui ne doivent jamais être gardées (paiement en cours, fichiers).
var NEVER = [/\/parent\/paiements\//, /\.pdf$/, /\/vocal(\/|$)/];

function isOfflinePath(p) {
    if (NEVER.some(function (re) { return re.test(p); })) { return false; }
    return OFFLINE_PREFIXES.some(function (prefix) { return p === prefix || p.indexOf(prefix + '/') === 0; });
}

function isAsset(url) {
    return SHELL.indexOf(url.origin + url.pathname) !== -1
        || /^\/(css|js|icons)\//.test(url.pathname.slice(BASE_PATH.length));
}

self.addEventListener('install', function (event) {
    event.waitUntil(caches.open(SHELL_CACHE).then(function (c) {
        // Un fichier manquant ne doit pas empêcher l'installation.
        return Promise.all(SHELL.map(function (u) { return c.add(u).catch(function () {}); }));
    }).then(function () { return self.skipWaiting(); }));
});

self.addEventListener('activate', function (event) {
    event.waitUntil(caches.keys().then(function (keys) {
        return Promise.all(keys.filter(function (k) { return k !== SHELL_CACHE && k !== PAGES_CACHE; })
            .map(function (k) { return caches.delete(k); }));
    }).then(function () { return self.clients.claim(); }));
});

self.addEventListener('message', function (event) {
    if (event.data === 'oublier-pages') { event.waitUntil(caches.delete(PAGES_CACHE)); }
});

/*
 * Copie à garder : une réponse suivie d'une redirection ne peut pas resservir une navigation,
 * on la recopie. La page est marquée data-copy="1" pour que js/pwa.js affiche « copie enregistrée ».
 */
function storable(res) {
    return res.text().then(function (html) {
        return new Response(html.replace('data-copy="0"', 'data-copy="1"'), {
            status: res.status, statusText: res.statusText, headers: res.headers
        });
    });
}

function isHtml(res) {
    return res.ok && (res.headers.get('Content-Type') || '').indexOf('text/html') === 0;
}

function offlinePage() {
    return new Response(
        '<!DOCTYPE html><html lang="fr"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">' +
        '<meta name="theme-color" content="#0f3a2c"><title>Hors-ligne · JàngPro</title>' +
        '<link rel="stylesheet" href="' + abs('css/app.css') + '"><link rel="stylesheet" href="' + abs('css/pwa.css') + '"></head>' +
        '<body><div class="mobile offline-page"><div class="brand"><span class="logo">J</span> JàngPro</div>' +
        '<h1>Pas de réseau</h1><p>Cette page n\'a pas encore été ouverte sur ce téléphone avec du réseau.</p>' +
        '<p class="note">Les pages déjà consultées (accueil, notes, absences, devoirs, emploi du temps, messages, appel) ' +
        'restent disponibles hors-ligne. Ouvrez-les une fois avec du réseau.</p>' +
        '<p><a class="btn primary block" href="' + HOME + '">Revenir à l\'accueil</a></p></div></body></html>',
        { status: 503, headers: { 'Content-Type': 'text/html; charset=utf-8', 'Cache-Control': 'no-store' } }
    );
}

function failedSubmitPage() {
    return new Response(
        '<!DOCTYPE html><html lang="fr"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">' +
        '<meta name="theme-color" content="#0f3a2c"><title>Envoi impossible · JàngPro</title>' +
        '<link rel="stylesheet" href="' + abs('css/app.css') + '"><link rel="stylesheet" href="' + abs('css/pwa.css') + '"></head>' +
        '<body><div class="mobile offline-page"><div class="brand"><span class="logo">J</span> JàngPro</div>' +
        '<h1>Envoi impossible</h1><p>Le réseau a manqué : l\'école n\'a pas pu recevoir votre envoi.</p>' +
        '<p class="note">Revenez en arrière et vérifiez la page avant de réessayer quand la connexion revient ' +
        '(pour un paiement, regardez d\'abord vos reçus).</p>' +
        '<p><a class="btn primary block" href="' + HOME + '">Revenir à l\'accueil</a></p></div></body></html>',
        { status: 503, headers: { 'Content-Type': 'text/html; charset=utf-8', 'Cache-Control': 'no-store' } }
    );
}

function fromCache(req, url) {
    return caches.open(PAGES_CACHE).then(function (c) {
        return c.match(req).then(function (hit) {
            return hit || c.match(url.origin + url.pathname, { ignoreSearch: true });
        });
    });
}

function handleNavigation(event, url) {
    var req = event.request;
    var isHome = url.pathname === HOME || url.pathname === BASE_PATH;

    return fetch(req).then(function (res) {
        var finalPath = res.url ? new URL(res.url).pathname : url.pathname;
        if (finalPath === LOGIN) {
            // Session expirée ou déconnexion : on oublie les copies.
            event.waitUntil(caches.delete(PAGES_CACHE));
            return res;
        }
        if (isHtml(res) && isOfflinePath(finalPath)) {
            var copy = res.clone();
            event.waitUntil(Promise.all([storable(copy), caches.open(PAGES_CACHE)]).then(function (r) {
                var stored = r[0];
                var cache = r[1];
                // L'accueil « / » redirige vers l'accueil du rôle : on garde aussi la copie sous « / ».
                var keys = [finalPath === url.pathname ? req.url : res.url];
                if (isHome || HOMES.indexOf(finalPath) !== -1) { keys.push(abs('./')); }
                return Promise.all(keys.map(function (k, i) {
                    return cache.put(k, i === keys.length - 1 ? stored : stored.clone());
                }));
            }));
        }
        return res;
    }).catch(function () {
        if (!isHome && !isOfflinePath(url.pathname)) { return offlinePage(); }
        return fromCache(req, isHome ? new URL(abs('./')) : url).then(function (hit) { return hit || offlinePage(); });
    });
}

self.addEventListener('fetch', function (event) {
    var req = event.request;
    var url = new URL(req.url);
    if (url.origin !== BASE.origin) { return; }
    if (req.method !== 'GET') {
        // Formulaire envoyé alors que le réseau vient de tomber : message clair plutôt que la page d'erreur du navigateur.
        if (req.mode === 'navigate') { event.respondWith(fetch(req).catch(failedSubmitPage)); }
        return;
    }

    if (req.mode === 'navigate') {
        if (url.pathname === LOGIN) {
            event.waitUntil(caches.delete(PAGES_CACHE));
            return;
        }
        event.respondWith(handleNavigation(event, url));
        return;
    }

    // Habillage : copie locale tout de suite, mise à jour en arrière-plan.
    if (isAsset(url) || url.pathname === path('/manifest.json')) {
        event.respondWith(caches.open(SHELL_CACHE).then(function (c) {
            return c.match(req, { ignoreSearch: true }).then(function (hit) {
                var net = fetch(req).then(function (res) {
                    if (res.ok) { event.waitUntil(c.put(req, res.clone())); }
                    return res;
                });
                if (hit) { net.catch(function () {}); return hit; }
                return net;
            });
        }));
    }
});
