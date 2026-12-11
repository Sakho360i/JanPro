// Test de charge JàngPro (k6). Mode d'emploi : tests/charge/README.md. Données FICTIVES uniquement.
import http from 'k6/http';
import { check, sleep, group } from 'k6';
import { Trend, Counter } from 'k6/metrics';
import exec from 'k6/execution';

const BASE = __ENV.BASE || 'http://127.0.0.1:8080';
const PASS = __ENV.PASS || 'demo-copak-2026';
const PARENTS = parseInt(__ENV.PARENTS || '2531');
const SCEN = __ENV.SCEN || 'capacite';
const teachers = JSON.parse(open(__ENV.TEACHERS || './enseignants.json'));
const loginT = new Trend('t_connexion', true);
const pageT = new Trend('t_pages', true);
const writeT = new Trend('t_ecritures', true);
const errors = new Counter('erreurs');

function ip() { // une adresse par utilisateur simulé (la limite de débit est par adresse)
  const n = exec.vu.idInTest;
  return `10.${(n >> 16) & 255}.${(n >> 8) & 255}.${n & 255}`;
}
function hdr(extra) { return Object.assign({ 'X-Forwarded-For': ip() }, extra || {}); }
function token(res) { return res.html().find('input[name=_token]').first().attr('value') || res.html().find('meta[name=csrf-token]').attr('content'); }
function ok(res, what) {
  const good = check(res, { [what]: (r) => r.status >= 200 && r.status < 400 });
  if (!good) { errors.add(1, { what }); }
  return good;
}

function login(email) {
  http.cookieJar().clear(BASE);
  const page = http.get(`${BASE}/connexion`, { headers: hdr(), tags: { name: 'GET /connexion' } });
  const res = http.post(`${BASE}/connexion`, { _token: token(page), email, password: PASS }, { headers: hdr(), redirects: 0, tags: { name: 'POST /connexion' } });
  loginT.add(res.timings.duration);
  ok(res, 'connexion');
  return res;
}
function get(path, name) {
  const res = http.get(`${BASE}${path}`, { headers: hdr(), tags: { name: name || `GET ${path}` } });
  pageT.add(res.timings.duration);
  ok(res, name || path);
  return res;
}
function think() { sleep(1 + Math.random() * 3); }
function parentEmail() { return `parent.${String(1 + Math.floor(Math.random() * PARENTS)).padStart(4, '0')}@copak.test`; }

// Bulletins publiés : le parent se connecte, regarde l'accueil, les notes, les notifications.
export function bulletins() {
  login(parentEmail());
  get('/parent', 'GET /parent'); think();
  get('/parent/notes', 'GET /parent/notes'); think();
  get('/notifications', 'GET /notifications');
}

// Le 15 : le parent paie en ligne (Wave simulé) et consulte son reçu.
export function paiements() {
  login(parentEmail());
  const home = get('/parent', 'GET /parent'); think();
  const form = home.html().find('form.pay').first();
  if (form.size() === 0) { return; } // rien à payer
  const student = form.find('input[name=student]').attr('value');
  const t0 = Date.now();
  const r = http.post(`${BASE}/parent/paiements`, { _token: token(home), student, method: 'wave' }, { headers: hdr(), tags: { name: 'POST /parent/paiements' } });
  writeT.add(r.timings.duration);
  if (!ok(r, 'intention de paiement')) { return; }
  const confirmForm = r.html().find('form[action$="/confirmer"]').first();
  if (confirmForm.size() === 0) { return; }
  think();
  const c = http.post(confirmForm.attr('action'), { _token: token(r) }, { headers: hdr(), tags: { name: 'POST confirmer paiement' } });
  writeT.add(c.timings.duration);
  ok(c, 'confirmation paiement');
}

// Guichet du secrétariat pendant ce temps.
export function guichet() {
  login('secretariat@copak.test');
  for (let i = 0; i < 5; i++) { get('/admin/paiements', 'GET /admin/paiements'); think(); get('/admin', 'GET /admin'); think(); }
}

// Appel du matin : chaque classe, son enseignant, en ligne.
export function appel() {
  const t = teachers[exec.scenario.iterationInTest % teachers.length];
  login(t.email);
  const page = get(`/enseignant/appel/${t.c}`, 'GET /enseignant/appel/{classe}');
  const statuses = {};
  t.s.forEach((id) => { const r = Math.random(); statuses[id] = r < 0.06 ? 'absent' : (r < 0.08 ? 'retard' : 'present'); });
  const body = { date: page.html().find('input[name=date]').attr('value'), statuses };
  const r = http.post(`${BASE}/enseignant/appel/${t.c}`, JSON.stringify(body), {
    headers: hdr({ 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': token(page) }), tags: { name: 'POST appel' },
  });
  writeT.add(r.timings.duration);
  ok(r, 'appel');
}

// Parents prévenus d'une absence : ils ouvrent l'appli.
export function parentsPrevenus() {
  login(parentEmail());
  get('/parent', 'GET /parent'); think();
  get('/parent/absences', 'GET /parent/absences');
}

// Rentrée : inscriptions en ligne (formulaire public) + direction qui suit.
export function inscription() {
  const page = http.get(`${BASE}/inscription`, { headers: hdr(), tags: { name: 'GET /inscription' } });
  pageT.add(page.timings.duration);
  ok(page, 'formulaire inscription');
}

const S = {
  // Montée progressive jusqu'à saturation : visites « bulletins » (connexion + 3 pages).
  capacite: {
    capacite: { executor: 'ramping-arrival-rate', exec: 'bulletins', startRate: 1, timeUnit: '1s', preAllocatedVUs: 200, maxVUs: 1500,
      stages: [{ target: 2, duration: '1m' }, { target: 4, duration: '1m' }, { target: 6, duration: '1m' }, { target: 8, duration: '1m' }, { target: 10, duration: '1m' }, { target: 14, duration: '1m' }] },
  },
  // Pic réaliste x3 : 3 visites de parents par seconde (soit ~1 800 parents en 10 minutes).
  bulletins: {
    bulletins: { executor: 'constant-arrival-rate', exec: 'bulletins', rate: parseFloat(__ENV.RATE || '3'), timeUnit: '1s', duration: __ENV.DUR || '5m', preAllocatedVUs: 100, maxVUs: 1500 },
  },
  paiements: {
    paiements: { executor: 'constant-arrival-rate', exec: 'paiements', rate: parseFloat(__ENV.RATE || '1'), timeUnit: '1s', duration: __ENV.DUR || '5m', preAllocatedVUs: 50, maxVUs: 800 },
    guichet: { executor: 'constant-vus', exec: 'guichet', vus: 2, duration: __ENV.DUR || '5m' },
  },
  matin: {
    appel: { executor: 'shared-iterations', exec: 'appel', vus: parseInt(__ENV.TVUS || '67'), iterations: 67, maxDuration: '5m' },
    parents: { executor: 'constant-arrival-rate', exec: 'parentsPrevenus', rate: parseFloat(__ENV.PRATE || '2'), timeUnit: '1s', duration: '2m', preAllocatedVUs: 50, maxVUs: 500 },
  },
  rentree: {
    inscription: { executor: 'constant-arrival-rate', exec: 'inscription', rate: 5, timeUnit: '1s', duration: '2m', preAllocatedVUs: 20, maxVUs: 300 },
    guichet: { executor: 'constant-vus', exec: 'guichet', vus: 3, duration: '2m' },
    bulletins: { executor: 'constant-arrival-rate', exec: 'bulletins', rate: 1, timeUnit: '1s', duration: '2m', preAllocatedVUs: 50, maxVUs: 500 },
  },
};

export const options = {
  scenarios: S[SCEN],
  summaryTrendStats: ['avg', 'med', 'p(90)', 'p(95)', 'max'],
  thresholds: { http_req_failed: ['rate<0.01'] },
};
