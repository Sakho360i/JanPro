# JàngPro

Logiciel de gestion scolaire pensé pour les écoles privées du Sénégal (Laravel 13, PHP 8.3).
École de démonstration : **Groupe scolaire Les Baobabs, Thiès, année 2026-2027**.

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
`DEMO_PASSWORD` dans `.env`, sinon `demo-baobabs-2026`) :

| Rôle | E-mail | Voit |
|---|---|---|
| Direction | directeur@baobabs.test | tableau de bord, tous les élèves |
| Secrétariat | secretariat@baobabs.test | tableau de bord, tous les élèves |
| Enseignant | enseignant@baobabs.test | élèves de la CM2 A seulement |
| Enseignante de maths | maths@baobabs.test | élèves de 4e B et 3e A seulement |
| Parent | parent@baobabs.test | ses enfants Awa (CM2 A) et Ibou (CE1 B) seulement |

Tests : `php artisan test`.

## Ce qui est en place

- **Modèles** : années scolaires, classes (cycle élémentaire /10, collège et lycée /20),
  élèves, tuteurs (liés aux élèves, avec compte parent optionnel), mensualités en FCFA,
  paiements (Wave, Orange Money, espèces), relances, appel du jour.
- **Tableau de bord de la direction** d'après la maquette : élèves inscrits, présents du
  jour, encaissé du mois, familles en retard, mensualités en retard avec bouton
  « Relancer », répartition par moyen de paiement.
- **Accueil parent** (mobile) : mensualité, reste à payer, appel du jour, pour ses enfants uniquement.
- **Accueil enseignant** : ses classes.

## Sécurité et protection des données des élèves

- Pas d'inscription publique : les comptes sont créés par l'école.
- Un rôle par compte (`admin`, `secretariat`, `enseignant`, `parent`), non modifiable par
  formulaire (pas d'assignation en masse).
- Refus par défaut : middleware `role:` sur chaque groupe de routes, plus des policies
  (`StudentPolicy`, `FeePolicy`) sur chaque fiche. Les listes passent par
  `Student::visibleTo($user)`.
- Un parent ne voit que les enfants rattachés à son compte ; un enseignant ne voit que les
  élèves de ses classes, sans téléphone des tuteurs ni situation financière.
- Connexion limitée à 5 essais par 15 min, comptes désactivables, session régénérée,
  sessions chiffrées, en-têtes de sécurité (CSP stricte, anti-iframe, `no-store` sur les pages connectées).
- Le seeder de démonstration refuse de tourner en production.
- Chaque règle d'accès est couverte par un test (`tests/Feature/AccessControlTest.php`).

## Points à trancher avec l'école

- Règle d'échéance : la mensualité est exigible le **15 du mois** (`config/jangpro.php`),
  en attendant la règle réelle (les maquettes ne sont pas cohérentes sur ce point).
- Montants par niveau : provisoires (25 000 FCFA à l'élémentaire, 35 000 à 50 000 au-delà).
- Liste « À faire aujourd'hui » : exemple statique, à relier aux futurs modules.

## Modules à venir

Inscriptions en ligne, bulletins en un clic, facturation automatique, communication
parents, appel sur mobile hors-ligne, saisie des notes, cahier de textes, cantine,
emplois du temps.
