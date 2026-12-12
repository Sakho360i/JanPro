# JàngPro

Logiciel de gestion scolaire pensé pour les écoles privées du Sénégal (Laravel 13, PHP 8.3).
École de démonstration : **COPAK, Thiès, année 2026-2027**.

> Prototype. Toutes les données sont fictives. Aucun paiement réel (Wave, Orange Money)
> et aucun SMS ne sont envoyés : les relances sont seulement enregistrées.

## Démarrer en local

```bash
composer install
cp .env.example .env
php artisan key:generate
touch database/database.sqlite
php artisan migrate --seed
php artisan serve
```

Puis ouvrir http://localhost:8000. Comptes de démonstration (mot de passe : valeur de
`DEMO_PASSWORD` dans `.env`, sinon `demo-copak-2026`) :

| Rôle | E-mail | Voit |
|---|---|---|
| Direction | directeur@copak.test | tableau de bord, tous les élèves |
| Secrétariat | secretariat@copak.test | tableau de bord, tous les élèves |
| Enseignant | enseignant@copak.test | élèves de la CM2 A seulement |
| Enseignante de maths | maths@copak.test | élèves de 4e B et 3e A seulement |
| Parent | parent@copak.test | ses enfants Awa (CM2 A) et Ibou (CE1 B) seulement |
| Accompagnatrice du bus 1 | accompagnateur@copak.test | pointage de la ligne 1 seulement (`accompagnateur.2@…` à `.6@…` pour les autres lignes) |

Le jeu de démonstration crée aussi une trentaine d'enseignants fictifs (`prof.<nom>@copak.test`,
même mot de passe) pour que chaque classe ait un emploi du temps complet.

Tests : `php artisan test`.

## Démo en ligne (Render)

Pour montrer le prototype sans installation : `Dockerfile`, `deploy/demo-start.sh` et
`render.yaml` lancent l'application avec `APP_ENV=demo`. À chaque démarrage, la base SQLite
est recréée avec les données fictives et les comptes ci-dessus. Les données saisies pendant
la démo sont donc perdues au redémarrage (l'offre gratuite de Render met le service en veille
après 15 min sans visite ; le réveil prend environ une minute).
`TRUSTED_PROXIES=*` fait confiance au proxy HTTPS de l'hébergeur.

Ce montage est réservé à la démonstration : base SQLite éphémère, servie par FrankenPHP.

## Ce qui est en place

- **Modèles** : années scolaires, classes (cycle élémentaire /10, collège et lycée /20),
  élèves, tuteurs (liés aux élèves, avec compte parent optionnel), mensualités en FCFA,
  paiements (Wave, Orange Money, espèces), relances, appel du jour.
- **Tableau de bord de la direction** d'après la maquette : élèves inscrits, présents du
  jour, encaissé du mois, familles en retard, mensualités en retard avec bouton
  « Relancer », répartition par moyen de paiement.
- **Scolarité et paiements** (direction et secrétariat, maquette page 2) : une ligne par
  élève pour le mois en cours, filtres Toutes / Payées / En attente / En retard, recherche
  (nom, classe, matricule), encaissement au guichet (espèces, Wave, Orange Money) qui solde
  les mois les plus anciens d'abord et émet un reçu numéroté envoyé par SMS, export Excel
  (.xlsx) de la vue filtrée, relance individuelle ou groupée, journal des derniers messages.
- **Facturation automatique** : `php artisan jangpro:facturer [--mois=AAAA-MM]` crée les
  mensualités du mois (sans doublon), planifiée le 1er du mois à 6 h.
- **Relances automatiques** : `php artisan jangpro:relances [--simulation-seche]`, planifiée
  du lundi au vendredi à 9 h. Règles dans `config/jangpro.php` : le 1er du mois lien de
  paiement par SMS, J+5 rappel WhatsApp, J+10 SMS et appel du secrétariat (J+N compté
  depuis l'échéance). Une mensualité ne reçoit jamais deux fois la même règle.
  En production, lancer le planificateur (`php artisan schedule:work` ou une tâche cron).
- **Accueil parent** (mobile) : mensualité, reste à payer, appel du jour, pour ses enfants
  uniquement, avec « Payer avec Wave / Orange Money » et ses derniers reçus.
- **Aucun vrai paiement ni SMS** : les messages passent par `App\Contracts\MessageGateway`
  (implémentation simulée qui journalise dans `outbound_messages` et le log) et les
  paiements en ligne par `App\Contracts\PaymentProvider` (implémentation simulée avec une
  page de confirmation). Brancher Wave ou Orange Money = écrire une implémentation de ces
  interfaces, un contrôleur de webhook qui appelle `PaymentRecorder::completeIntent()`, puis
  changer `JANGPRO_PAYMENTS_DRIVER` / `JANGPRO_MESSAGING_DRIVER`.
- **Accueil enseignant** : ses classes, avec accès à l'appel et à la saisie des notes.
- **Notes et bulletins** (maquette page 4) :
  - *Saisie mobile par l'enseignant* (`/enseignant/notes`) : il crée une évaluation (devoir ou
    composition) pour une matière qui lui est affectée, puis saisit les notes élève par élève
    (virgule acceptée, « abs » pour un absent). Barème figé à la création : /10 à l'élémentaire,
    /20 au collège et au lycée. Compteur « 24 / 31 saisies », moyenne provisoire de la classe,
    enregistrement automatique à chaque note ; hors ligne, les notes attendent sur le téléphone
    et partent au retour du réseau (`public/js/notes.js`, sans étape de build).
  - *Direction et secrétariat* (`/admin/notes`) : avancement de la saisie par classe, moyennes
    par matière, moyenne générale, rang, appréciation et distinction par élève.
  - *Validation* par la direction seule : elle verrouille les notes du trimestre pour la classe
    et rend les bulletins visibles des parents ; elle peut rouvrir la saisie.
  - *Bulletins PDF en 1 clic* : un PDF par classe (une page par élève), ou par élève.
    « Provisoire » tant que la classe n'est pas validée. Générateur PDF interne
    (`App\Support\PdfWriter`), sans dépendance.
  - *Parent* : dernières notes sur l'accueil, onglet Notes (`/parent/notes`), bulletin
    « Disponible le 18 décembre » puis téléchargeable une fois validé.
  - Règles de calcul et coefficients dans `config/notes.php`.
- **Appel dématérialisé** (maquette page 3) :
  - *Enseignant* (`/enseignant/appel`, mobile) : une liste par classe, un toucher sur un élève
    fait tourner son statut présent → absent → retard, compteurs en direct, puis « Valider
    l'appel · prévenir N parents ». Seul un enseignant affecté à la classe peut faire l'appel.
  - *Hors-ligne* : `public/js/appel.js` garde le brouillon et la file d'envoi sur le téléphone
    (localStorage) et envoie automatiquement au retour du réseau ; `public/sw-appel.js`
    (service worker) garde les pages d'appel déjà ouvertes pour les rouvrir sans réseau, et les
    efface à l'affichage de la page de connexion. Chaque envoi porte un identifiant unique : un
    envoi rejoué n'est jamais traité deux fois. Un appel hors-ligne peut partir jusqu'à 3 jours
    plus tard. Aucun script ni style en ligne (CSP inchangée).
  - *Parents prévenus* : à la validation, le tuteur principal de chaque absent ou retardataire
    reçoit un SMS (simulé, journalisé dans `outbound_messages`, motif `absence`), une seule fois
    par jour et par enfant, même si l'appel est corrigé.
  - *Direction et secrétariat* (« Vie scolaire », `/admin/absences`) : appels faits ou non par
    classe, absents et retards du jour, parents prévenus, justificatifs à accepter ou refuser,
    élèves à surveiller (au moins 2 absences sur 30 jours).
  - *Parent* (`/parent/absences`) : absences et retards de ses enfants, justification en ligne
    (motif + commentaire), modifiable tant qu'elle n'est pas acceptée. Les enseignants ne voient
    pas les motifs.

- **Inscriptions en ligne** (« Dossiers d'inscription », `/admin/inscriptions`) :
  - *Formulaire public* (`/inscription`, sans compte, lien sur la page de connexion) : élève,
    tuteur, année et classe souhaitées, pièces jointes facultatives (extrait de naissance,
    bulletin, photo). Chaque demande reçoit un numéro de dossier (`INS-26-00012`).
  - *Protection anti-abus* : 5 envois par heure et par adresse IP, champ piège invisible,
    jeton chiffré qui refuse un envoi en moins de 4 s ou un formulaire de plus de 2 h,
    5 dossiers en attente au plus par téléphone, 200 dossiers en ligne par jour, pas de
    doublon (même élève, même année). Aucun SMS n'est envoyé à la soumission : le formulaire
    ne peut pas servir à écrire à un numéro inconnu. L'adresse IP n'est gardée que hachée.
  - *Pièces jointes* : PDF, JPEG ou PNG de 4 Mo au plus, type vérifié sur le contenu, stockées
    sous un nom aléatoire sur le disque privé (`storage/app/private/inscriptions`), téléchargées
    par la direction et le secrétariat seulement, toujours en pièce jointe.
  - *File des dossiers* (direction et secrétariat) : en attente, validés, refusés ; recherche ;
    alerte si un élève du même nom existe ; tuteurs déjà connus (même téléphone ou e-mail)
    proposés au rattachement, pour que les frères et sœurs partagent un compte.
    « + Nouvelle inscription » du tableau de bord ouvre le même formulaire côté guichet.
  - *Validation* : crée la fiche élève et son matricule (`COP-27-0001`), le tuteur, le compte
    parent (lien d'activation par SMS simulé, valable 7 jours, le parent choisit son mot de
    passe), affecte la classe et ajoute les **frais d'inscription** au module paiements
    (guichet, Wave, Orange Money, relances). Pour l'année en cours, la classe s'applique tout de
    suite ; pour l'année suivante, à la rentrée. Refus avec motif interne et SMS neutre.
  - *Réinscriptions* (`/admin/reinscriptions`) : la direction ouvre l'année suivante (mêmes
    classes et mensualités, ou `php artisan jangpro:preparer-annee`), puis le secrétariat crée
    les dossiers classe par classe (niveau supérieur proposé, redoublement possible) ; le parent
    peut aussi demander la réinscription de ses enfants depuis son espace (`/parent/reinscriptions`).
  - *Rentrée* : `php artisan jangpro:rentree 2027-2028` rend l'année courante et place chaque
    élève validé dans sa nouvelle classe.
  - *Frais d'inscription variables* : la direction fixe une grille par année et par niveau
    (nouvel élève et réinscription, `/admin/inscriptions/frais`, reprise à l'ouverture de l'année
    suivante) ; le montant prévu est proposé à la validation et reste modifiable pour chaque
    dossier (0 = pas de frais). Le secrétariat consulte la grille sans la modifier.
  - Réglages dans `config/inscriptions.php` (montants par défaut si la grille est vide).

- **Messages / Communication parents** :
  - *Conversations* (`/messages`, tous les rôles) : un fil = un tuteur, un enfant, et la direction
    ou un enseignant. Le parent écrit à la direction ou à un enseignant de la classe de son enfant ;
    l'enseignant aux parents de ses élèves ; la direction et le secrétariat à tous. Texte et/ou
    **message vocal** (fichier du dictaphone du téléphone, disque privé, lu après contrôle d'accès).
    Messages « Lu », non lus en gras.
  - *Canal* : l'école peut prévenir aussi par SMS ou WhatsApp (simulés, via `MessageGateway`).
    Si le parent a l'application, le SMS n'est qu'une alerte (le contenu reste dans l'app) ; sans
    compte, le texte part par SMS et doit tenir en 2 SMS.
  - *Annonces* (`/admin/annonces`, bouton « Envoyer un message » du tableau de bord) : toute
    l'école, un niveau ou une classe ; application toujours, SMS et WhatsApp en option avec une
    version courte (compteur de caractères, ç/ê/ô remplacés pour rester à 160 caractères par SMS).
    Un SMS par famille, même avec plusieurs enfants. Suivi : familles, lus dans l'app, SMS envoyés.
  - *Cloche* : notifications dans l'application (nouveau message, nouvelle annonce), pour les
    parents (en haut de l'écran mobile) et pour l'école (menu « Notifications »).
  - *Historique des envois* (`/admin/envois`) : tous les SMS / WhatsApp / appels (relances, reçus,
    absences, annonces, messages), filtres par canal, motif, dates, élève ou numéro.
  - Réglages dans `config/messages.php` (signature SMS, 2 SMS au plus, taille des vocaux).

- **Cantine** (`routes/cantine.php`, `config/cantine.php`) :
  - *Direction et secrétariat* (`/admin/cantine`) : menus de la semaine (entrée, plat, dessert,
    allergènes) publiés pour les parents, élèves inscrits et leurs allergies, repas du jour par
    classe, forfaits facturés et encaissés du mois.
  - *Pointage* (`/admin/cantine/pointage`, écran mobile) : par classe, on coche les inscrits qui
    ont mangé ; les absents de l'appel sont grisés, les allergies affichées, et une alerte
    apparaît si le menu du jour contient un allergène de l'élève. Corrigeable sur 31 jours.
  - *Facturation* : `php artisan jangpro:facturer-cantine [--mois=AAAA-MM]`, planifiée le 1er
    à 6 h 10, crée un forfait « cantine » par élève inscrit (table `fees`, `kind = cantine`).
    Il se paie comme une mensualité (guichet, Wave, Orange Money, reçu unique) et suit les
    mêmes relances ; il n'entre pas dans le taux de recouvrement des mensualités.
  - *Parent* (`/parent/cantine`) : menus de la semaine, repas pris ce mois-ci, forfait du mois,
    inscription ou arrêt (effet au 1er du mois suivant), allergies à signaler.

- **Emplois du temps** (`routes/emplois.php`, `config/emplois.php`) :
  - *Direction et secrétariat* (`/admin/emplois-du-temps`) : avancement par classe (heures
    placées / volume prévu, heures sans enseignant), grille de chaque classe où l'on clique sur
    un créneau pour placer une matière, un enseignant (par défaut celui de la matière pour les
    notes) et une salle, sur 1 ou 2 heures. Un enseignant ou une salle déjà pris ailleurs est
    signalé dans la liste et refusé à l'enregistrement (index uniques en base en plus).
    Plannings par enseignant (charge horaire) et par salle (occupation), gestion des salles.
  - *Enseignant* (`/enseignant/emploi-du-temps`) : sa semaine, jour courant en évidence.
  - *Parent* (`/parent/emploi-du-temps`) : semaine de la classe de chaque enfant, jour par jour.
  - Les grilles s'impriment proprement (menu Imprimer du navigateur).

## Appli mobile (appli web installable)

JàngPro s'installe sur le téléphone comme une appli, sans magasin d'applis (PWA) : une seule
appli pour les parents et les enseignants, tirée de la plateforme, qui tient sur les Android
d'entrée de gamme (moins de 1 Mo).

- Page publique à partager : `/appli` (instructions Android et iPhone, bouton « Installer
  l'appli » quand le navigateur le propose). Lien aussi sur la page de connexion.
- `public/manifest.json` + icônes `public/icons/` ; l'appli s'ouvre sur l'accueil du rôle.
- Barre d'onglets en bas : Accueil, Notes, Devoirs, Absences, Messages (parents) ;
  Classes, Appel, Notes, Cahier, Messages (enseignants).
- Hors-ligne (`public/sw.js`, `public/js/pwa.js`) : les pages parents et enseignants déjà ouvertes
  restent consultables (copie de la dernière visite, bandeau « Hors-ligne · page enregistrée le… ») ;
  les onglets du parent sont gardés à l'avance (sauf en mode « économie de données »).
  L'appel garde sa file d'envoi hors-ligne. Les autres formulaires sont bloqués sans réseau,
  avec un message clair. Les pages de la direction ne sont jamais gardées.
- Les copies gardées sur le téléphone sont effacées dès que la page de connexion s'affiche
  (déconnexion, session expirée). `sw-appel.js` (ancien service worker de l'appel) charge `sw.js`.
- Plus tard : publication sur le Play Store en emballant la même appli (Trusted Web Activity),
  notifications push.

## Sécurité et protection des données des élèves

- Pas de création de compte publique : le formulaire de pré-inscription crée un dossier, pas
  un compte. Le compte parent n'existe qu'après validation par l'école.
- Un rôle par compte (`admin`, `secretariat`, `enseignant`, `parent`), non modifiable par
  formulaire (pas d'assignation en masse).
- Refus par défaut : middleware `role:` sur chaque groupe de routes, plus des policies
  (`StudentPolicy`, `FeePolicy`) sur chaque fiche. Les listes passent par
  `Student::visibleTo($user)`.
- Un parent ne voit que les enfants rattachés à son compte ; un enseignant ne voit que les
  élèves de ses classes, sans téléphone des tuteurs ni situation financière.
- Connexion limitée à 5 essais par 15 min, comptes désactivables, session régénérée,
  sessions chiffrées, en-têtes de sécurité (CSP stricte, anti-iframe, `no-store` sur les pages connectées).
- Appli installable : rien n'est gardé sur le téléphone pour la direction ; les copies des pages
  parents/enseignants sont effacées à la déconnexion (voir « Appli mobile »).
- Le seeder de démonstration refuse de tourner en production.
- Chaque règle d'accès est couverte par un test (`tests/Feature/AccessControlTest.php`,
  `tests/Feature/AttendanceModuleTest.php` pour l'appel, `tests/Feature/MessagesModuleTest.php`
  pour les messages).
- Messages : un parent ne voit que les fils et annonces de ses enfants (accès perdu si l'enfant
  n'est plus rattaché) ; un enseignant ne voit que ses fils, pour des élèves de ses classes, sans
  téléphone des tuteurs ; le secrétariat voit les fils de la direction ; la direction voit tout,
  mais lit les fils des enseignants sans pouvoir y répondre. Un parent ne peut pas déclencher de SMS.

### Robots et scans automatisés

- `BlockScanners` : les adresses que seuls les robots essaient (`/.env`, `/wp-admin`, `/phpmyadmin`,
  fichiers `.php`, `.sql`, `.zip`…) reçoivent une page 404 neutre et sont notées dans le journal
  (`[sécurité]`). Après 10 essais en 10 minutes, l'adresse IP est bloquée 15 minutes. Réglages dans
  `config/securite.php`.
- Limite de débit sur toute l'application : 240 pages par minute par compte, 120 par adresse IP sans
  compte, en plus des limites propres à la connexion, aux paiements et aux formulaires.
- Pages d'erreur en français sans aucun détail technique ; version de PHP masquée.
- Dépendances : `composer audit` dans la CI (à chaque PR et chaque lundi) et Dependabot.

### Pour une vraie mise en service (pas la démo)

- Mettre le site derrière un pare-feu applicatif (WAF) : par exemple Cloudflare (offre gratuite :
  protection DDoS, règles gérées contre les attaques connues, blocage des robots malveillants).
  Dans ce cas, régler `TRUSTED_PROXIES` sur les adresses de Cloudflare, pas sur `*`.
- `TRUSTED_PROXIES` ne doit jamais valoir `*` derrière plusieurs relais (Render en a plusieurs) :
  l'application verrait l'adresse d'un relais au lieu de celle du visiteur, et un robot bloqué
  bloquerait tout le monde. Sur Render : plages privées + plages Cloudflare (voir `render.yaml`),
  vérifié le 11/12/2026 dans les journaux de la démo.
- Activer dans GitHub les alertes Dependabot et les correctifs de sécurité automatiques
  (Settings > Code security).
- Envoyer les journaux vers un service qui alerte (Render Log Streams, Better Stack, Papertrail…)
  avec une alerte sur `[sécurité] Adresse IP bloquée` et sur les erreurs 500.
- Base de données gérée (PostgreSQL) avec sauvegardes chiffrées, `APP_DEBUG=false`, une `APP_KEY`
  propre, des mots de passe uniques et une double authentification pour la direction.

## Points à trancher avec l'école

- Règle d'échéance : la mensualité est exigible le **15 du mois** (`config/jangpro.php`),
  en attendant la règle réelle (les maquettes ne sont pas cohérentes sur ce point).
- Montants par niveau : provisoires (25 000 FCFA à l'élémentaire, 35 000 à 50 000 au-delà).
- Liste « À faire aujourd'hui » : seule la ligne des pré-inscriptions est réelle.
- Inscriptions : montants par défaut 20 000 FCFA (nouvel élève) et 10 000 FCFA (réinscription)
  tant que la direction n'a pas rempli la grille, frais à payer sous 15 jours ; e-mail obligatoire en ligne pour créer
  l'espace parent (connexion par téléphone à étudier) ; durée de conservation des pièces des
  dossiers refusés ; ajout d'un CAPTCHA (Cloudflare Turnstile) si le spam apparaît malgré les
  protections. Le jeton du lien d'activation est masqué dans l'historique des envois (le
  personnel ne peut pas activer un compte à la place du parent) ; le log technique du pilote
  simulé, lui, contient le SMS complet.
- Relances : J+5 et J+10 comptés depuis l'échéance (le 20 et le 25 du mois avec l'échéance au 15),
  envois en semaine seulement. À confirmer.
- Paiement parent : le parent règle la totalité du reste dû (pas de paiement partiel en ligne).
- Appel : les parents des **retards** sont prévenus comme ceux des absents (la maquette annonce
  « prévenir 3 parents » pour 2 absents et 1 retard). Un appel par classe et par jour (pas
  d'appel par heure de cours au collège pour l'instant). Délai d'envoi hors-ligne : 3 jours.

- Notes (provisoire, `config/notes.php`) : moyenne de matière = (moyenne des devoirs +
  composition) / 2 ; moyenne générale = moyenne des matières pondérée par les coefficients
  (seulement les matières notées) ; rang sur la moyenne au centième, ex aequo au même rang
  (1, 2, 2, 4) ; appréciations Très bien ≥ 16/20, Bien ≥ 14, Assez bien ≥ 12, Passable ≥ 10,
  Insuffisant ≥ 8 ; distinctions Félicitations ≥ 16, Encouragements ≥ 14, Tableau d'honneur ≥ 12.
  Coefficients de démonstration (ex. maths 4 au collège, 5 en série S). Trimestres : 1er
  du 1er oct. au 19 déc. (bulletins le 18 déc.), 2e du 5 janv. au 26 mars, 3e du 6 avril au 10 juillet.
- Cantine (provisoire, `config/cantine.php`) : forfait mensuel de 15 000 FCFA à l'élémentaire
  et 17 500 FCFA au collège et au lycée, payé en entier quel que soit le nombre de repas ;
  service du lundi au vendredi ; inscription en cours de mois facturée au forfait complet ;
  inscription ou arrêt par le parent au 1er du mois suivant ; pointage par le secrétariat ;
  pas de repas « au ticket » pour les non-inscrits.

- Messages (provisoire) : la direction lit tous les fils (y compris ceux des enseignants, en lecture
  seule) ; le secrétariat seulement ceux de la direction. Annonces réservées à la direction et au
  secrétariat (pas aux enseignants). SMS signés « COPAK », 2 SMS au plus. Message vocal :
  fichier enregistré sur le téléphone (pas d'enregistrement dans le navigateur, le micro reste bloqué
  par les en-têtes de sécurité). Envoi des annonces synchrone (à passer en file d'attente avec un vrai
  fournisseur SMS).

- Emplois du temps (provisoire, `config/emplois.php`) : cours du lundi au vendredi, séances
  d'une heure (8 h – 10 h, récréation, 10 h 15 – 12 h 15, puis 15 h – 17 h), mercredi après-midi
  libre ; samedi matin facultatif (demandé par l'école le 11/12 : ouvert à la saisie, vide par
  défaut, masqué chez l'enseignant et le parent tant qu'aucun cours n'y est placé) ; séances de 2 heures au plus, dans une même demi-journée ; volumes horaires
  hebdomadaires de démonstration (ex. 5 h de français et de maths au collège) ; semaine type unique
  (pas de semaines A/B ni de changements ponctuels) ; la direction et le secrétariat peuvent tous
  deux modifier les grilles ; l'enseignant d'une heure peut différer de celui qui saisit les notes.

- Cahier de textes (provisoire, `config/cahier.php`) : une ligne par séance avec le travail à faire
  éventuel (exercices, leçon, contrôle) ; semaine du lundi au samedi ; pas de séance notée à
  l'avance, rattrapage jusqu'à 14 jours ; matière « en retard » après 7 jours sans séance ; le
  parent voit le travail des 14 prochains jours, sans notification à chaque devoir ; visa
  hebdomadaire par classe réservé à la direction, qui verrouille la semaine.
