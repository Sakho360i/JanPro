# Test de charge (k6)

À lancer **uniquement en local**, jamais contre la démo en ligne ni une vraie école.

1. Base PostgreSQL avec une grande école fictive :

   ```sh
   DEMO_EFFECTIF=3000 php artisan migrate:fresh --seed
   ```

   3 000 élèves, 67 classes, 2 500 familles avec un compte parent (`parent.0001@copak.test`…),
   tout l'historique d'appel depuis la rentrée, notes du 1er trimestre, paiements.

2. Liste des enseignants et de leurs élèves pour le scénario de l'appel :

   ```sh
   psql jangpro -Atc "select json_agg(x) from (select distinct on (ct.classroom_id) u.email, ct.classroom_id as c,
     (select json_agg(s.id) from students s where s.classroom_id = ct.classroom_id) as s
     from classroom_teacher ct join users u on u.id = ct.user_id join classrooms cl on cl.id = ct.classroom_id
     join school_years y on y.id = cl.school_year_id and y.is_current order by ct.classroom_id, u.id) x" > tests/charge/enseignants.json
   ```

3. Serveur comme en production (`APP_ENV=production`, `php artisan optimize`, FrankenPHP),
   avec `TRUSTED_PROXIES=*` : chaque utilisateur simulé a sa propre adresse (en-tête
   `X-Forwarded-For`), sinon la limite de débit par adresse les bloquerait tous.

4. Scénarios (`SCEN`) :

   | SCEN | Ce qui est simulé |
   |---|---|
   | `bulletins` | parents qui se connectent, ouvrent l'accueil, les notes, les notifications (`RATE` visites/s) |
   | `paiements` | le 15 : parents qui paient en ligne + le secrétariat au guichet |
   | `matin` | appel des 67 classes en même temps + parents prévenus qui ouvrent l'appli |
   | `rentree` | formulaire d'inscription public + guichet + parents |
   | `capacite` | montée progressive jusqu'à saturation |

   ```sh
   k6 run -e SCEN=bulletins -e RATE=3 -e DUR=2m -e BASE=http://127.0.0.1:8080 -e TEACHERS=tests/charge/enseignants.json tests/charge/jangpro.js
   ```
