# Helpdesk Telegram — dossier de développement

> Document principal à lire avant toute intervention.  
> Version : 1.3 — 17 décembre 2026 (décisions Q01 à Q29 intégrées, contrat UX, socle d'architecture)  
> Périmètre : une entreprise, plusieurs équipes et agents, Telegram Bot API.

## Objectif

Construire une application web interne permettant à une entreprise de recevoir et traiter depuis une seule interface les messages Telegram privés et ceux des groupes dans lesquels ses bots sont présents. Les agents répondent depuis le tableau de bord, suivent les conversations et peuvent créer des tickets SAV à partir des messages.

L'application doit rester simple à développer, facile à maintenir et adaptée à une première mise en production sur un VPS.

## Documents du dossier

Lire les documents dans cet ordre :

1. [Cahier des besoins et critères d'acceptation](01-besoins-et-acceptation.md) — ce que l'application doit faire et comment vérifier que cela fonctionne.
2. [Règles métier](02-regles-metier.md) — règles obligatoires à respecter dans tous les écrans et traitements.
3. [Écrans et parcours](03-ecrans-et-parcours.md) — contenu attendu de chaque écran et actions des utilisateurs.
4. [Données et relations](04-donnees-et-relations.md) — informations à enregistrer et liens entre elles.
5. [Architecture et déploiement](05-architecture-et-deploiement.md) — technologies, organisation du code et mise en production.
6. [Plan de réalisation et tests](06-plan-de-realisation-et-tests.md) — ordre de développement et vérifications à effectuer.
7. [Questions ouvertes](07-questions-ouvertes.md) — décisions complémentaires (Q01 à Q29), leurs interprétations et les points encore ouverts ; une question bloquante sans réponse interdit de coder la partie concernée.

Contrat UX (rendu et comportement des écrans) : [`_bmad-output/initiative-sav-v1/ux-system-sav/`](../_bmad-output/initiative-sav-v1/ux-system-sav/ux-system-sav.md) — `DESIGN.md`, `EXPERIENCE.md` et maquette cliquable.

Socle d'architecture (décisions techniques communes à tous les lots, AD-1 à AD-15) : [`arch-spine-sav.md`](../_bmad-output/initiative-sav-v1/arch-spine-sav/arch-spine-sav.md).

## Décisions déjà prises

- Application pour **une seule entreprise**.
- Les agents utilisent le tableau de bord web. Ils n'ont pas besoin d'un compte Telegram.
- Connexion Telegram par **Telegram Bot API uniquement** pour la première version.
- Conversations privées et conversations de groupes.
- Les bots doivent recevoir les messages de groupe accessibles selon les règles Telegram. Pour recevoir les messages ordinaires, la confidentialité du bot doit être désactivée dans BotFather ou le bot doit être administrateur du groupe.
- Les réponses des agents sont envoyées par le bot. Sur Telegram, le nom du bot apparaît comme expéditeur, pas le nom personnel de l'agent.
- Le tableau de bord garde le nom de l'agent qui a rédigé chaque réponse.
- Plusieurs équipes et plusieurs agents.
- Les agents disposent de comptes individuels dans l'application.
- Stack : Laravel 13, PHP 8.3+, Vue 3, TypeScript, Inertia.js, Tailwind CSS, PostgreSQL, Redis et Laravel Reverb.
- Déploiement sur un VPS Linux avec Docker Compose et Nginx.

## Règles de travail pour les agents IA

1. Respecter strictement le périmètre du document 01.
2. Ne pas ajouter de fonctionnalités non décrites dans ce dossier.
3. Ne pas introduire de microservices, Kubernetes, GraphQL, moteur de recherche externe ou autre infrastructure non demandée.
4. Ne pas remplacer les technologies retenues sans demander une décision.
5. Ne pas inventer de règles métier. Si une règle manque et bloque le développement, la signaler dans une question courte au responsable.
6. Chaque fonctionnalité doit avoir des tests correspondant à ses critères d'acceptation.
7. Ne jamais considérer une réponse Telegram comme envoyée avant confirmation de Telegram.
8. Ne jamais envoyer une note interne à Telegram.
9. Ne jamais exposer un token de bot, un secret ou une pièce jointe privée.
10. Garder le code simple : une solution directe suffit tant qu'elle respecte les besoins.

## Définition de « terminé »

Une fonctionnalité est terminée lorsque :
- elle répond au besoin décrit ;
- ses critères d'acceptation sont vérifiés ;
- les droits d'accès sont contrôlés côté serveur ;
- les erreurs utiles sont visibles ;
- les tests passent ;
- aucune fonction hors périmètre n'a été ajoutée.

## Liens entre documents

- Les besoins sont détaillés dans [01](01-besoins-et-acceptation.md).
- Les règles applicables aux besoins sont dans [02](02-regles-metier.md).
- Les écrans correspondants sont dans [03](03-ecrans-et-parcours.md).
- Les données nécessaires sont dans [04](04-donnees-et-relations.md).
- La mise en œuvre technique est dans [05](05-architecture-et-deploiement.md).
- L'ordre de travail et les tests sont dans [06](06-plan-de-realisation-et-tests.md).
