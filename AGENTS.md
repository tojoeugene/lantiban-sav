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

- Tout passe par Docker Compose ; rien n'est installé sur le poste. Premier démarrage : `docker compose up -d --build` (installe Composer et npm, crée `.env` et la clé, migre). Application sur `http://localhost:8080`, Vite sur 5173 ; PostgreSQL et Redis ne sont pas publiés sur l'hôte.
- Tests : `docker compose exec app vendor/bin/pest` (base `sav_test`). Tests JS : `docker compose exec app npm test` (non lancés par la CI).
- Qualité, dans l'ordre de `.github/workflows/ci.yml` : `docker compose exec app vendor/bin/pint --test`, `… vendor/bin/phpstan analyse --no-progress`, `… npx eslint .`, `… npx vue-tsc --noEmit`, `… npm run build`.
- Réception Telegram en développement : `docker compose exec app php artisan telegram:poll {id du bot}` (refusé en production ; échoue tant qu'un webhook est actif). Le worker `queue-telegram` traite les updates ; après une modification PHP : `docker compose restart queue-telegram`.
- Le worker `queue-default` récupère les fichiers reçus et crée les notifications ; après une modification PHP : `docker compose restart queue-default`. Fichiers restés en attente : `docker compose exec app php artisan sav:fetch-pending-attachments`.
- Premier administrateur : `docker compose exec app php artisan sav:create-admin` (aucun compte par défaut).
- Composer et npm s'exécutent dans le conteneur (`docker compose exec app composer …`) pour que les fichiers de verrou restent installables en PHP 8.3 et Node 22.
- Lancer les tests sur PostgreSQL, comme la CI, jamais sur SQLite : unicité, JSONB et séquence des numéros de ticket en dépendent.
- Ne jamais appeler l'API Telegram dans les tests : utiliser les updates JSON de `tests/Fixtures/telegram/` et le faux client HTTP.

## Conventions qui diffèrent des défauts

- Les policies et les canaux Reverb vérifient une permission et le périmètre (R17), jamais un nom de rôle. Table unique rôle → permissions dans `app/Domain/Identity`.
- Toute affectation de conversation ou de ticket passe par le service de `app/Domain/Assignments` ; ne jamais écrire directement dans `*_assignments`.
- Un message sortant reste `pending` jusqu'à la réponse positive de Telegram. Une note interne (`direction = internal`) ne doit jamais atteindre la file Telegram.
- Dates en UTC en base ; conversion vers `APP_DISPLAY_TIMEZONE` uniquement à l'affichage.
- Statuts et priorités définis une seule fois (enums PHP) et exposés au frontend ; ne pas recopier les chaînes en TypeScript.
- Code, identifiants et messages de commit en anglais (Conventional Commits : `feat:`, `fix:`, `chore:`…) ; textes de l'interface uniquement en français.

<!-- /bmad:context -->

## Exploration du code

- Explorer le code : si codebase-memory-mcp est disponible, l'utiliser d'abord (projet `D-LANTIBAN-SAV` : `search_graph`, `trace_path`, `get_code_snippet`) plutôt que lire des fichiers entiers ; Grep et Read pour les textes, la configuration, avant toute modification, et dès que l'index est en retard sur le code.
- Les outils de codebase-memory sont souvent différés : présents dans la liste, mais pas appelables tant qu'ils ne sont pas chargés. Tout agent, sous-agent compris, qui doit lire le code les charge donc en premier avec `ToolSearch` (`select:mcp__codebase-memory-mcp__search_graph,mcp__codebase-memory-mcp__trace_path,mcp__codebase-memory-mcp__get_code_snippet`), puis s'en sert. Si le chargement échoue, continuer avec Grep et Read et le dire dans le compte rendu.
