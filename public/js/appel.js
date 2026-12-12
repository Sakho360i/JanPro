/*
 * JàngPro — appel hors-ligne (maquette page 3). Aucun script en ligne : compatible CSP stricte.
 * Sert aussi au pointage dans le bus (module transport) : l'ordre des statuts vient alors
 * de l'attribut data-order du formulaire (« monte,absent »).
 * - Un toucher sur un élève fait tourner son statut : présent → absent → retard → présent.
 * - Le brouillon est gardé sur le téléphone (localStorage) à chaque changement.
 * - « Valider » met l'appel dans une file d'envoi ; la file part tout de suite si le réseau
 *   est là, sinon dès son retour (événement « online », nouvel essai toutes les 20 s,
 *   ou à la prochaine ouverture d'une page d'appel).
 * - Chaque envoi porte un identifiant unique : le serveur ignore un envoi déjà traité.
 * Le service worker (sw.js) garde les pages d'appel pour les rouvrir sans réseau.
 */
(function () {
    'use strict';

    var body = document.body;
    var userId = body.getAttribute('data-appel-user') || '0';
    var QUEUE_KEY = 'jangpro:appel:file:' + userId;
    var DRAFT_PREFIX = 'jangpro:appel:brouillon:' + userId + ':';
    var DEFAULT_ORDER = ['present', 'absent', 'retard'];
    var flushing = false;

    document.documentElement.classList.add('js');

    if ('serviceWorker' in navigator && body.getAttribute('data-sw')) {
        navigator.serviceWorker.register(body.getAttribute('data-sw'), { scope: body.getAttribute('data-sw-scope') || '/' })
            .then(function () { return navigator.serviceWorker.ready; })
            .then(keepForOffline)
            .catch(function () { /* l'appel reste utilisable en ligne */ });
    }

    /*
     * Garde pour le hors-ligne la page affichée et les pages d'appel de chaque classe listée,
     * pour qu'elles s'ouvrent sans réseau même si l'enseignant ne les a pas encore visitées.
     * Même nom de cache que sw.js, qui les efface à la déconnexion.
     */
    function keepForOffline() {
        if (!window.caches || navigator.onLine === false) { return; }
        var urls = [window.location.href.split('#')[0]];
        Array.prototype.forEach.call(document.querySelectorAll('a.roll-class, a.roll-back'), function (a) { urls.push(a.href); });
        urls = urls.filter(function (u) {
            var p = new URL(u).pathname;
            return p.indexOf('/enseignant/appel') !== -1 || /\/transport(\/|$)/.test(p);
        });
        caches.open('jangpro-pages-v1').then(function (cache) {
            urls.forEach(function (url) {
                fetch(url, { credentials: 'same-origin' }).then(function (res) {
                    if (res.ok && !res.redirected) {
                        res.text().then(function (html) {
                            cache.put(url, new Response(html.replace('data-copy="0"', 'data-copy="1"'), { status: res.status, headers: res.headers }));
                        });
                    }
                }).catch(function () {});
            });
        });
    }

    function load(key, fallback) {
        try {
            var raw = window.localStorage.getItem(key);
            return raw ? JSON.parse(raw) : fallback;
        } catch (e) {
            return fallback;
        }
    }

    function save(key, value) {
        try {
            if (value === null) {
                window.localStorage.removeItem(key);
            } else {
                window.localStorage.setItem(key, JSON.stringify(value));
            }
            return true;
        } catch (e) {
            return false;
        }
    }

    function uuid() {
        if (window.crypto && typeof window.crypto.randomUUID === 'function') {
            return window.crypto.randomUUID();
        }
        var b = new Uint8Array(16);
        window.crypto.getRandomValues(b);
        b[6] = (b[6] & 0x0f) | 0x40;
        b[8] = (b[8] & 0x3f) | 0x80;
        var h = Array.prototype.map.call(b, function (x) { return (x + 0x100).toString(16).slice(1); }).join('');
        return h.slice(0, 8) + '-' + h.slice(8, 12) + '-' + h.slice(12, 16) + '-' + h.slice(16, 20) + '-' + h.slice(20);
    }

    function csrf() {
        var m = document.querySelector('meta[name="csrf-token"]');
        return m ? m.getAttribute('content') : '';
    }

    /* ---------- Bandeau d'état (réseau, file d'envoi) ---------- */

    var banner = document.querySelector('[data-sync]');
    var sticky = null; // message d'erreur à garder affiché

    function say(text, kind) {
        if (!banner) { return; }
        banner.textContent = text || '';
        banner.hidden = !text;
        banner.className = 'sync-banner' + (kind ? ' ' + kind : '');
    }

    function render(message, kind) {
        var online = navigator.onLine !== false;
        Array.prototype.forEach.call(document.querySelectorAll('[data-net]'), function (el) {
            el.textContent = online ? 'En ligne' : 'Hors-ligne · envoi auto';
            el.classList.toggle('off', !online);
        });
        if (message) {
            say(message, kind);
            return;
        }
        var queue = load(QUEUE_KEY, []);
        if (sticky) {
            say(sticky, 'error');
        } else if (queue.length) {
            say(queue.length === 1
                ? '1 ' + (queue[0].noun || 'appel') + ' en attente d\'envoi (' + queue[0].classroom + '). Il partira automatiquement au retour du réseau.'
                : queue.length + ' envois en attente. Ils partiront automatiquement au retour du réseau.', 'wait');
        } else {
            say('');
        }
    }

    /* ---------- File d'envoi ---------- */

    function send(item) {
        return fetch(item.url, {
            method: 'POST',
            credentials: 'same-origin',
            headers: {
                'Content-Type': 'application/json',
                'Accept': 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
                'X-CSRF-TOKEN': csrf()
            },
            body: JSON.stringify({ date: item.date, statuses: item.statuses, client_uuid: item.id, taken_at: item.taken_at })
        }).then(function (res) {
            return res.json().catch(function () { return {}; }).then(function (data) {
                if (res.ok) {
                    return { state: 'sent', message: data.message || 'Envoyé.' };
                }
                if (res.status === 419 || res.status === 401) {
                    return { state: 'auth', message: 'Session expirée : reconnectez-vous, puis rouvrez cette page pour envoyer : ' + item.classroom + '.' };
                }
                if (res.status === 403 || res.status === 404 || res.status === 422) {
                    var detail = data.errors ? Object.keys(data.errors).map(function (k) { return data.errors[k][0]; })[0] : (data.message || '');
                    return { state: 'rejected', message: item.classroom + ' du ' + item.date.split('-').reverse().join('/') + ' : envoi refusé par le serveur. ' + detail };
                }
                return { state: 'retry', message: null };
            });
        }, function () {
            return { state: 'retry', message: null };
        });
    }

    function dequeue(id) {
        save(QUEUE_KEY, load(QUEUE_KEY, []).filter(function (q) { return q.id !== id; }));
    }

    function flush(onSent) {
        var queue = load(QUEUE_KEY, []);
        if (flushing || !queue.length || navigator.onLine === false) {
            render();
            return Promise.resolve(null);
        }
        flushing = true;
        var item = queue[0];
        return send(item).then(function (res) {
            flushing = false;
            if (res.state === 'sent' || res.state === 'rejected') {
                dequeue(item.id);
                if (res.state === 'rejected') { sticky = res.message; }
                if (onSent) { onSent(item, res); }
                render(res.state === 'sent' ? res.message : null, res.state === 'sent' ? 'ok' : 'error');
                return load(QUEUE_KEY, []).length ? flush(onSent) : res;
            }
            if (res.state === 'auth') { sticky = res.message; }
            render();
            return res;
        });
    }

    /* ---------- Écran d'appel ---------- */

    var form = document.querySelector('[data-roll]');
    if (form) {
        setupRoll(form);
    }

    function setupRoll(form) {
        var draftKey = DRAFT_PREFIX + form.getAttribute('data-classroom') + ':' + form.getAttribute('data-date');
        var ORDER = form.getAttribute('data-order') ? form.getAttribute('data-order').split(',') : DEFAULT_ORDER;
        var noun = form.getAttribute('data-noun') || 'appel';
        var Noun = noun.charAt(0).toUpperCase() + noun.slice(1);
        var rows = Array.prototype.slice.call(form.querySelectorAll('.roll-row'));
        var draft = load(draftKey, null);
        var submit = form.querySelector('[data-submit]');

        function statuses() {
            var out = {};
            rows.forEach(function (row) { out[row.getAttribute('data-student')] = row.querySelector('select').value; });
            return out;
        }

        function paint(row) {
            var select = row.querySelector('select');
            var pill = row.querySelector('.roll-pill');
            var label = select.options[select.selectedIndex].text;
            row.className = 'roll-row s-' + select.value;
            pill.textContent = label;
            pill.setAttribute('aria-label', row.querySelector('.roll-name').textContent + ' : ' + label + '. Toucher pour changer.');
        }

        function count() {
            var c = {};
            ORDER.forEach(function (k) { c[k] = 0; });
            var toNotify = 0; // les parents déjà prévenus aujourd'hui ne le sont pas une 2e fois
            rows.forEach(function (row) {
                var v = row.querySelector('select').value;
                c[v] = (c[v] || 0) + 1;
                if (v !== ORDER[0] && !row.hasAttribute('data-notified')) { toNotify++; }
            });
            Object.keys(c).forEach(function (k) {
                var el = document.querySelector('[data-count="' + k + '"]');
                if (el) { el.textContent = c[k]; }
            });
            var n = document.querySelector('[data-notify]');
            if (n) { n.textContent = toNotify; }
            var pl = document.querySelector('[data-notify-plural]');
            if (pl) { pl.textContent = toNotify > 1 ? 's' : ''; }
        }

        rows.forEach(function (row) {
            var select = row.querySelector('select');
            var pill = row.querySelector('.roll-pill');
            pill.hidden = false;
            if (draft && draft[row.getAttribute('data-student')] && ORDER.indexOf(draft[row.getAttribute('data-student')]) !== -1) {
                select.value = draft[row.getAttribute('data-student')];
            }
            paint(row);
            row.addEventListener('click', function (e) {
                e.preventDefault();
                select.value = ORDER[(ORDER.indexOf(select.value) + 1) % ORDER.length];
                paint(row);
                count();
                save(draftKey, statuses());
            });
        });
        count();
        if (draft) {
            render('Brouillon non envoyé repris depuis ce téléphone (' + noun + ').', 'wait');
        }

        var clock = document.querySelector('[data-clock]');
        if (clock) {
            setInterval(function () {
                var d = new Date();
                clock.textContent = d.getHours() + ' h ' + String(d.getMinutes()).padStart(2, '0');
            }, 30000);
        }

        form.addEventListener('submit', function (e) {
            e.preventDefault();
            var item = {
                id: uuid(),
                noun: noun,
                url: form.action,
                classroom: form.getAttribute('data-classroom-name'),
                date: form.getAttribute('data-date'),
                taken_at: new Date().toISOString(),
                statuses: statuses()
            };
            var queue = load(QUEUE_KEY, []);
            queue.push(item);
            if (!save(QUEUE_KEY, queue)) {
                // Stockage indisponible (navigation privée…) : envoi classique du formulaire.
                form.submit();
                return;
            }
            save(draftKey, null);
            sticky = null;
            if (submit) { submit.disabled = true; }

            if (navigator.onLine === false) {
                render('Pas de réseau : le ' + noun + ' est gardé sur ce téléphone et partira automatiquement.', 'wait');
                if (submit) { submit.textContent = Noun + ' gardé · envoi automatique'; }
                return;
            }
            render('Envoi en cours…', 'wait');
            flush(function (sent, res) {
                if (sent.id === item.id && res.state === 'sent' && submit) {
                    submit.textContent = Noun + ' envoyé ✓';
                }
            }).then(function () {
                var stillQueued = load(QUEUE_KEY, []).some(function (q) { return q.id === item.id; });
                if (stillQueued && submit) {
                    submit.textContent = Noun + ' gardé · envoi automatique';
                    if (!sticky) { render('Réseau instable : le ' + noun + ' est gardé sur ce téléphone et partira automatiquement.', 'wait'); }
                }
            });
        });
    }

    /* ---------- Déclencheurs d'envoi ---------- */

    window.addEventListener('online', function () { flush(); });
    window.addEventListener('offline', function () { render(); });
    document.addEventListener('visibilitychange', function () {
        if (document.visibilityState === 'visible') { flush(); }
    });
    setInterval(function () {
        if (load(QUEUE_KEY, []).length) { flush(); }
    }, 20000);
    flush();
}());
