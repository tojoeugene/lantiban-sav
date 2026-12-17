<!-- bmad:context -->
<!-- Vérifié le 2026-12-17 contre e82b02c. Géré par bmad-project-context ; le contenu entre ces marqueurs est remplacé à chaque rafraîchissement. Écrire hors des marqueurs ce qui doit être conservé. -->

## lantiban-sav

Helpdesk Telegram interne : les agents de l'entreprise traitent depuis un tableau de bord web les messages privés et de groupes reçus par ses bots, et créent des tickets SAV. Stack décidée : Laravel 13, PHP 8.3+, Vue 3 + TypeScript via Inertia, Tailwind, PostgreSQL 18, Redis, Reverb, Pest. La spécification fait foi : `docs/` (commencer par `docs/README.md`). Les artefacts de planification BMad sont dans `_bmad-output/`.

## Politique

- Ne coder que les fonctionnalités F01–F19 de `docs/01-besoins-et-acceptation.md`. Une règle manquante qui bloque : s'arrêter et poser une question courte, ne pas l'inventer.
- Ne pas changer la stack ni ajouter d'infrastructure (microservices, GraphQL, moteur de recherche, file autre que Redis, second backend JS) sans décision écrite dans `docs/07-questions-ouvertes.md`.
- Une décision nouvelle s'écrit dans `docs/07` puis se reporte dans `docs/01`–`06` avec le renvoi `(Qxx)`. Jamais de règle qui n'existe qu'en code.
- Une branche par story, fusion dans `main` par pull request. Un agent peut fusionner lui-même **uniquement si le workflow « Vérification » est vert** ; jamais si elle est rouge ou en cours.
- Ne jamais écrire un token de bot, un secret webhook ou une pièce jointe dans le code, les logs, les fixtures ou une réponse HTTP. Les tokens sont chiffrés en base et jamais réaffichés.
- Ne jamais lire, copier ou référencer de fichier hors de ce dépôt : le dossier parent contient des cookies et des données personnelles sans rapport avec le projet.
- Réaliser les lots de `docs/06` dans l'ordre, un à la fois. Terminer un lot par le compte rendu de `docs/06` §4.

## Où sont les choses

- Règles métier R01–R30 : `docs/02-regles-metier.md` ; matrice des droits par rôle : R17.
- Tables, statuts et contraintes : `docs/04-donnees-et-relations.md`.
- Écrans et parcours : `docs/03-ecrans-et-parcours.md`.

## Lancer et vérifier

- TODO Lot 1 : commandes locales de test et de lint. D'ici là, `.github/workflows/ci.yml` est la référence (Pint, Larastan, ESLint, vue-tsc, build Vite, Pest).
- Lancer les tests sur PostgreSQL, comme la CI, jamais sur SQLite : unicité, JSONB et séquence des numéros de ticket en dépendent.
- Ne jamais appeler l'API Telegram dans les tests : utiliser les updates JSON de `tests/Fixtures/telegram/` (TODO Lot 2) et le faux client HTTP.

## Conventions qui diffèrent des défauts

- Les policies et les canaux Reverb vérifient une permission et le périmètre (R17), jamais un nom de rôle. Table unique rôle → permissions dans `app/Domain/Identity`.
- Toute affectation de conversation ou de ticket passe par le service de `app/Domain/Assignments` ; ne jamais écrire directement dans `*_assignments`.
- Un message sortant reste `pending` jusqu'à la réponse positive de Telegram. Une note interne (`direction = internal`) ne doit jamais atteindre la file Telegram.
- Dates en UTC en base ; conversion vers `APP_DISPLAY_TIMEZONE` uniquement à l'affichage.
- Statuts et priorités définis une seule fois (enums PHP) et exposés au frontend ; ne pas recopier les chaînes en TypeScript.
- Code, identifiants et messages de commit en anglais (Conventional Commits : `feat:`, `fix:`, `chore:`…) ; textes de l'interface uniquement en français.

<!-- /bmad:context -->
