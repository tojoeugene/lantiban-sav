---
title: "Socle d'architecture — SAV V1"
template: arch-spine
version: 1.0.0
status: final
created: "2026-12-17"
updated: "2026-12-17"
parent: initiative-sav-v1
sources:
  - _bmad-output/initiative-sav-v1/initiative-sav-v1.md
  - _bmad-output/initiative-sav-v1/tickets/epic-acces-et-comptes/epic-acces-et-comptes.md
  - _bmad-output/initiative-sav-v1/tickets/epic-reception-telegram/epic-reception-telegram.md
  - _bmad-output/initiative-sav-v1/tickets/epic-conversations/epic-conversations.md
  - _bmad-output/initiative-sav-v1/tickets/epic-tickets-et-clients/epic-tickets-et-clients.md
  - _bmad-output/initiative-sav-v1/tickets/epic-organisation-du-travail/epic-organisation-du-travail.md
  - _bmad-output/initiative-sav-v1/tickets/epic-exploitation-production/epic-exploitation-production.md
  - _bmad-output/initiative-sav-v1/ux-system-sav/EXPERIENCE.md
  - _bmad-output/initiative-sav-v1/ux-system-sav/mockups/prototype/index.html
  - docs/README.md
  - docs/01-besoins-et-acceptation.md
  - docs/02-regles-metier.md
  - docs/04-donnees-et-relations.md
  - docs/05-architecture-et-deploiement.md
  - docs/06-plan-de-realisation-et-tests.md
  - docs/07-questions-ouvertes.md
  - .github/workflows/ci.yml
  - AGENTS.md
  - https://laravel.com/docs/13.x/releases
  - https://github.com/laravel/vue-starter-kit (composer.json, package.json, branche main, lus le 2026-12-17)
  - https://www.postgresql.org/docs/18/release-18-7.html
---

# Socle d'architecture — SAV V1

## Table of Contents

- [Context and inherited invariants](#context-and-inherited-invariants) — volumes, INV-1 à INV-7, noms partagés
- [Coupling radar](#coupling-radar) — signaux transverses entre epics
- [Design paradigm and boundaries](#design-paradigm-and-boundaries) — modules, tables possédées, sens des dépendances
- [Invariants and decisions](#invariants-and-decisions) — AD-1 à AD-15 (périmètre, temps réel, files, envoi, réception)
- [Consistency conventions](#consistency-conventions) — langue, URL, dates, erreurs, journaux, tests
- [Stack](#stack) — versions vérifiées
- [Structural seed and operations](#structural-seed-and-operations) — environnements, enveloppe, sauvegardes, ERD
- [Contract index](#contract-index) — contrats partagés et epic propriétaire
- [Capability map](#capability-map) — epic → modules → AD
- [Explicitly deferred decisions](#explicitly-deferred-decisions) — ce qui attend les epics
- [Open questions](#open-questions) — message modifié inconnu, nombre de bots, mesure de succès

## Context and inherited invariants

Ce socle s'applique à l'initiative [initiative-sav-v1](../initiative-sav-v1.md) et à ses six epics. La spécification fait foi : [docs/README.md](../../../docs/README.md). [docs/05](../../../docs/05-architecture-et-deploiement.md) décrit déjà la stack, le monolithe modulaire, les flux entrant et sortant, Docker Compose et la sécurité. Ce socle ne les répète pas : il fixe seulement ce que deux epics construits séparément pourraient faire de façon incompatible.

**Mesures de succès :** l'initiative n'a pas d'`OKR-N` chiffré (question ouverte, owner : responsable du projet). Les conditions de livraison de [docs/06 §5](../../../docs/06-plan-de-realisation-et-tests.md#5-conditions-de-livraison-v1) servent de seuil.

**Volumes donnés par le responsable (2026-12-17) :** 5 à 11 agents connectés en même temps ; une vingtaine de groupes actifs ou plus ; une cinquantaine de messages par jour au total, variable selon les jours. Nombre de bots : probablement un seul ; l'architecture en accepte plusieurs (R23).

**Invariants hérités** (texte complet dans [initiative-sav-v1 § Invariants](../initiative-sav-v1.md#invariants)) :

| ID | Handle |
| --- | --- |
| INV-1 | Droits côté serveur, par permission et périmètre R17 |
| INV-2 | Note interne et commentaire jamais envoyés à Telegram |
| INV-3 | Envoi confirmé : `pending` jusqu'à la réponse de Telegram |
| INV-4 | Secrets protégés (tokens, secret webhook, pièces jointes) |
| INV-5 | Dates en UTC, affichage dans `APP_DISPLAY_TIMEZONE` |
| INV-6 | Tests sur PostgreSQL, jamais SQLite |
| INV-7 | Affectation centralisée dans `app/Domain/Assignments` |

**Noms partagés** (définis dans [docs/02](../../../docs/02-regles-metier.md) et [docs/04](../../../docs/04-donnees-et-relations.md)) : bot, update, chat, participant, client, conversation, message (`incoming` / `outgoing` / `internal`), pièce jointe, ticket, commentaire de ticket, demandeur, périmètre, affectation.

**Conventions déjà ratifiées** (dépôt encore sans code, Lot 0 livré) :
- Pas d'`arch-enterprise` parent.
- [AGENTS.md](../../../AGENTS.md) : enums PHP uniques exposées au frontend, Conventional Commits en anglais, interface en français, une branche par story.
- [ci.yml](../../../.github/workflows/ci.yml) : PHP 8.3, Node 22, PostgreSQL 18, Redis 7, check « Tests et qualité ».

**Report dans la spécification** (confirmé par le responsable du projet le 2026-12-17) : les décisions de ce socle sont inscrites dans [docs/07](../../../docs/07-questions-ouvertes.md#questions-issues-du-socle-darchitecture), puis reportées dans docs/02, 04, 05 et 06.

| Question | Décisions du socle |
| --- | --- |
| Q26 — Outils de vérification | Stack : Pest et ESLint ajoutés au kit |
| Q27 — Envoi incertain | AD-8 (au plus une fois, `send_attempted_at`) |
| Q28 — Décisions techniques transverses | AD-2, AD-4 à AD-14, conventions URL |
| Q29 — « En retard » | AD-15 |

## Coupling radar

Aucune note « Saved for this epic » n'existe encore. Signaux transverses relevés dans les epics, leurs touch points et la spécification :

| Signal | Epics touchés | Réglé par |
| --- | --- | --- |
| Périmètre R17 (équipe, affecté, demandeur) | E01–E05 | AD-2 |
| Canaux temps réel et coupure R30 | E01, E03–E05 | AD-5 |
| Historique des actions (F18) | E03–E05 | AD-4, AD-12 |
| Notifications (F15) déclenchées avant que le module existe | E04, E05 | AD-4 |
| Client HTTP Telegram | E02, E03 | AD-6 |
| Files Redis, ordre par chat, `retry_after` | E02, E03, E06 | AD-7, AD-8, AD-9 |
| Enums statut / priorité exposées au frontend | E03–E05 | AD-11 |
| Pièces jointes privées, accès de l'intervenant | E03, E04 | AD-2, AD-13 |
| Compteurs du tableau de bord et de la charge | E04, E05 | AD-14 |
| « En retard » calculé (Q23) | E04, E05 | AD-15 |

## Design paradigm and boundaries

**Paradigme :** monolithe modulaire Laravel ([docs/05 §2](../../../docs/05-architecture-et-deploiement.md#2-architecture-retenue)). Les pages passent par Inertia ; seuls le webhook Telegram et l'autorisation des canaux sont des points d'entrée hors Inertia.

**Modules** (`app/Domain/*`, liste de [docs/05 §3](../../../docs/05-architecture-et-deploiement.md#3-organisation-du-code), plus `Activity`) :

| Module | Possède (tables) | Epic qui le crée |
| --- | --- | --- |
| Identity | `users`, `roles`, permissions (code), périmètre de l'utilisateur | E01 |
| Teams | `teams`, `team_members` | E01 |
| Telegram | `telegram_bots`, `telegram_updates`, `telegram_chats`, `telegram_participants`, `telegram_chat_members`, client HTTP | E02 |
| Conversations | `conversations` | E02 (création), E03 (écrans) |
| Messages | `messages`, `attachments`, file d'envoi | E02 (entrants), E03 (sortants, notes) |
| Activity | `activity_logs`, `ActivityLogger` | E03 (Q28) |
| Customers | `customers`, `customer_identities` | E04 |
| Tickets | `tickets`, `ticket_messages`, `ticket_comments`, séquence des numéros | E04 |
| Assignments | `conversation_assignments`, `ticket_assignments`, service d'affectation | E04 (création initiale), E05 (réaffectation) |
| Tags | `tags`, `taggables` | E05 |
| Mentions | `message_mentions` | E05 |
| Notifications | `notifications` | E05 |
| CannedResponses | `canned_responses` | E05 |

**Sens des dépendances :** les contrôleurs appellent des actions de domaine. Un module n'appelle un autre module que vers le bas du schéma ci-dessous. Les effets de bord vers un module « plus haut » (notifications, diffusion temps réel) passent par des événements de domaine (AD-4).

```mermaid
flowchart TD
  HTTP["Http : contrôleurs Web, Webhooks, canaux"] --> Tickets
  HTTP --> Conversations
  HTTP --> Telegram
  Notifications -. "écoute les événements" .-> Tickets
  Notifications -. "écoute les événements" .-> Conversations
  Tags --> Identity
  Tags --> Activity
  CannedResponses --> Identity
  Tickets --> Tags
  Messages --> Mentions
  Tickets --> Mentions
  Notifications -. "écoute les événements" .-> Mentions
  Mentions --> Identity
  Mentions --> Telegram
  Tickets --> Assignments
  Tickets --> Customers
  Tickets --> Messages
  Conversations --> Assignments
  Assignments --> Teams
  Messages --> Conversations
  Messages --> Telegram
  Conversations --> Telegram
  Customers --> Telegram
  Tickets --> Activity
  Messages --> Activity
  Assignments --> Activity
  Teams --> Identity
  Activity --> Identity
  Telegram --> Teams
```

*Une flèche pleine signifie « appelle » ; une flèche pointillée signifie « réagit à un événement ».*

**Colonne vertébrale transverse :**
- **Droits :** table permission → rôle et périmètre dans Identity (AD-2).
- **Historique :** `ActivityLogger` dans Activity (AD-12).
- **Temps réel :** canaux et événements minces (AD-5).
- **Télémétrie :** `telegram_updates.status`, `messages.send_status`, `failed_jobs` et le journal applicatif. Il n'y a pas d'`OKR-N` à mesurer.

## Invariants and decisions

### AD-1 — Monolithe modulaire, actions de domaine [ADOPTED]
- **Binds:** all
- **Prevents:** logique métier dispersée dans les contrôleurs, les jobs et les composants Vue.
- **Rule:** Chaque cas d'usage qui modifie des données est une classe d'action dans son module (`app/Domain/<Module>/Actions/ReplyToConversation`). Le contrôleur valide (Form Request), autorise, appelle l'action et renvoie une réponse Inertia. L'action ouvre la transaction.
- **Why:** docs/05 §2–3 ; une seule porte d'entrée par règle, réutilisée par le webhook, `telegram:poll` et les tests.

### AD-2 — Un seul calcul du périmètre par type d'élément
- **Binds:** E01, E03, E04, E05
- **Prevents:** une liste, un compteur, une policy ou un canal qui filtre différemment des autres (fuite ou élément invisible).
- **Rule:** Identity fournit `Perimeter::for($user)` : l'accès global (permission `*.view_all`) et la liste des équipes de l'utilisateur. Chaque module expose un scope Eloquent `visibleTo(User $user)` (`Conversation`, `Ticket`, `Message`, `Attachment`). Les listes, les compteurs, les policies (`exists` sur le même scope), l'autorisation des canaux et le ciblage des notifications utilisent ce scope et aucun autre filtre.
- **Rule:** `Ticket::visibleTo` = équipe du ticket dans les équipes de l'utilisateur, ou ticket affecté à l'utilisateur, ou `created_by` = utilisateur (Q25).
- **Rule:** `Message::visibleTo` = message d'une conversation visible, ou message lié par `ticket_messages` à un ticket visible (accès de l'intervenant, Q21). `Attachment::visibleTo` suit son message.
- **Why:** INV-1 ; R17 « appliquées de façon cohérente ».

### AD-3 — Permissions par table, jamais par rôle [ADOPTED]
- **Binds:** all
- **Prevents:** un contrôle sur `role === 'admin'` qui contourne la matrice.
- **Rule:** `app/Domain/Identity` contient l'enum `Permission` et la seule table rôle → permissions (Q03). Un test d'architecture Pest refuse toute chaîne de nom de rôle hors de cette table.

### AD-4 — Événements de domaine après validation de la transaction
- **Binds:** E02–E05
- **Prevents:** E04 qui code des notifications avant que E05 existe ; une notification ou une diffusion envoyée pour une transaction annulée.
- **Rule:** Chaque action publie un événement au passé (`TicketStatusChanged`, `MessageReceived`, `ConversationAssigned`) qui implémente `ShouldDispatchAfterCommit`. Les notifications (E05) et la diffusion temps réel (E03+) sont des listeners. E04 publie ses événements dès sa livraison ; E05 ajoute les listeners sans modifier E04.
- **Rule:** L'historique (AD-12) n'est pas un listener : il s'écrit dans la transaction de l'action.

### AD-5 — Temps réel : événements minces et rechargement autorisé
- **Binds:** E01, E03, E04, E05
- **Prevents:** un compte désactivé (R30) ou un agent retiré d'une équipe qui continue de recevoir du contenu sur une connexion déjà ouverte ; une deuxième logique d'autorisation côté WebSocket.
- **Rule:** Un événement diffusé ne contient que `type`, `id` et l'identifiant de l'élément parent. Il ne contient jamais de texte de message, de nom de client ni de pièce jointe.
- **Rule:** À la réception, le client recharge les props concernées par un rechargement partiel Inertia (`router.reload({ only: [...] })`), qui passe par les policies (AD-2).
- **Rule:** Canaux privés : `user.{id}` ; `conversation.{id}` (détail ouvert) ; `team.{id}.conversations` (permission de voir les conversations) ; `team.{id}.tickets`. L'intervenant n'est jamais autorisé sur un canal de conversation (Q21). L'autorisation des canaux réutilise `visibleTo`.
- **Rule:** Lors de la désactivation, l'action diffuse `SessionTerminated` sur `user.{id}`, et le client se déconnecte. Les événements minces rendent sans danger une connexion restée ouverte. (Vérifier en E03 si Reverb permet aussi de fermer la connexion côté serveur ; d'après mes connaissances, non.)
- **Rule:** Secours : WHILE la connexion Echo n'est pas `connected`, le client recharge les mêmes props toutes les 30 secondes (`usePoll`) et affiche le bandeau d'EXPERIENCE.md.
- **Why:** docs/05 §6 ; R30 ; EXPERIENCE.md « Temps réel coupé ». Avec 5 à 11 agents, la requête de rechargement en plus est négligeable.

### AD-6 — Un client Telegram mince, sans SDK tiers
- **Binds:** E02, E03, E06
- **Prevents:** deux façons d'appeler l'API ; un token qui fuit dans une exception ou un journal.
- **Rule:** `app/Domain/Telegram/TelegramClient` enveloppe le client HTTP de Laravel. Il expose seulement les méthodes utilisées : `getMe`, `setWebhook`, `getWebhookInfo`, `deleteWebhook`, `getUpdates`, `getFile`, le téléchargement de fichier, `sendMessage` et l'envoi de fichiers.
- **Rule:** L'URL de la Bot API contient le token. Le client intercepte chaque erreur et lève une `TelegramApiException` sans URL ni token, avec le code et la description de Telegram.
- **Rule:** Les tests utilisent `Http::fake()` et les fixtures de `tests/Fixtures/telegram/`. Un test garde-fou refuse toute requête HTTP non simulée (`Http::preventStrayRequests()`).
- **Why:** INV-4 ; le périmètre utilisé est petit et un SDK ajouterait une dépendance pour quelques méthodes.

### AD-7 — Files Redis et workers
- **Binds:** E02, E03, E05, E06
- **Prevents:** un téléchargement de 20 Mo ou une notification qui retarde l'envoi d'une réponse ; des noms de files différents selon les epics.
- **Rule:** Trois files : `telegram-outbound`, `telegram-inbound` et `default` (pièces jointes, notifications, tâches générales).
- **Rule:** Le service `queue-telegram` lit `telegram-outbound,telegram-inbound`, dans cet ordre de priorité. Le service `queue-default` lit `default`. Chaque service lance 1 processus par défaut, réglable par variable d'environnement ; 2 pour `queue-telegram` en production (Q82).
- **Why:** docs/05 §7 ; une cinquantaine de messages par jour tient largement dans un processus par service.

### AD-8 — Envoi : un job par chat, dans l'ordre, au plus une fois
- **Binds:** E03, E05
- **Prevents:** deux réponses qui arrivent dans le désordre chez le client ; un message envoyé deux fois après un redémarrage du worker ; une note interne dans la file (INV-2).
- **Rule:** Envoyer un message, c'est l'enregistrer en `pending`, puis lancer `SendPendingMessages(chatId)`, unique par chat (`ShouldBeUnique`). Le job envoie les messages `pending` du chat par ordre d'`id`, un par un.
- **Rule:** Le job ne lit que `direction = outgoing`. Un test d'architecture vérifie qu'aucun autre code ne pousse dans `telegram-outbound` (INV-2).
- **Rule:** IF Telegram répond 429, THEN le job se remet en file après `retry_after` secondes, pour tout le bot.
- **Rule:** IF une erreur temporaire survient, THEN le job réessaie au plus 3 fois (5 s, 30 s, 120 s), puis marque le message `failed` avec l'erreur.
- **Rule:** Avant l'appel, le job enregistre `send_attempted_at`. IF un job trouve un message `pending` avec `send_attempted_at` déjà renseigné, THEN il le marque `failed` (« Envoi incertain : vérifiez dans Telegram avant de réessayer ») au lieu de le renvoyer. L'agent relance avec « Réessayer » (EXPERIENCE.md). (Q27)
- **Why:** INV-3, R10, R12 ; test docs/06 « Redémarrage d'un worker pendant un envoi ».

### AD-9 — Réception : enregistrer d'abord, traiter ensuite, une seule fois
- **Binds:** E02, E03
- **Prevents:** un update perdu, traité deux fois ou traité différemment entre le webhook et `telegram:poll`.
- **Rule:** Le webhook et `telegram:poll` appellent la même action `IngestUpdate`. Le contrôleur du webhook vérifie le secret (`X-Telegram-Bot-Api-Secret-Token`, comparaison `hash_equals`) avant de l'appeler ; `telegram:poll` ne passe pas par cette vérification, puisqu'il lit `getUpdates` directement. L'action insère dans `telegram_updates` avec `ON CONFLICT (telegram_bot_id, update_id) DO NOTHING`, puis lance `ProcessUpdate` seulement si la ligne est nouvelle. Le webhook répond 200 sans attendre le traitement.
- **Rule:** `ProcessUpdate` (`app/Jobs/Telegram/`, point d'entrée comme les contrôleurs : il appelle les actions de Telegram, de Conversations (`RecordTopicName`) et de Messages) tourne sous un verrou Redis par chat (`Cache::lock("telegram:chat:{bot}:{chat}")->block()`, et non `WithoutOverlapping`, qui relâche le job à chaque contention et consomme une des 3 tentatives, Q38) et écrit par upsert sur les clés uniques de docs/04. Le compteur de non lus s'incrémente en SQL (`unread_count + 1`).
- **Rule:** IF le traitement échoue 3 fois, THEN l'update passe en `failed` avec `error_message` et reste en base. Un type d'update hors V1 passe en `ignored`.
- **Rule:** WHEN un update est un message de service, un `my_chat_member` ou un `chat_member`, `ProcessUpdate` met à jour seulement le chat, ses membres (`telegram_chat_members`) ou le nom du sujet (`conversations.topic_name`), sans créer de message ni changer les non-lus (Q34, Q36, Q39). La conversation d'un sujet est celle de (`telegram_chat_id`, `message_thread_id`) seulement si le chat est un forum et le message `is_topic_message` (Q39).
- **Rule:** WHEN un message modifié vise un message enregistré, `ProcessUpdate` ne remplace que son contenu et sa date de modification, sans non-lu ni réouverture ; WHEN il vise un message inconnu, il l'enregistre comme message entrant avec sa date d'origine et sa date de modification. Un fichier reçu donne une pièce jointe `pending`, sans appel à Telegram pendant la réception (Q35, Q40 ; téléchargement : AD-13).

### AD-10 — Identifiants : entiers en base et dans les URL
- **Binds:** all
- **Prevents:** un epic en UUID et un autre en entiers ; des canaux et des routes incompatibles.
- **Rule:** Clés primaires `bigint` auto-incrémentées. Les URL et les canaux utilisent ces `id`. La protection repose sur les policies (AD-2), pas sur l'opacité. Le ticket s'affiche par son numéro (`SAV-000123`) ; sa route utilise l'`id` (Q28).
- **Rule:** Les identifiants Telegram sont en `bigint` et ne servent jamais de clé primaire.
- **Why:** docs/04 §1 ne rend les UUID obligatoires dans aucun cas ; c'est la solution la plus simple qui reste sûre.

### AD-11 — Enums définies une fois, exportées en TypeScript
- **Binds:** E02–E05
- **Prevents:** des statuts ou libellés recopiés à la main en TypeScript, qui divergent.
- **Rule:** Chaque statut, priorité, direction et type est une enum PHP adossée à une chaîne, avec une méthode `label()` en français. La commande `php artisan enums:export` écrit `resources/js/types/enums.generated.ts` (valeurs, types et libellés). La CI relance la commande et échoue si le fichier change (`git diff --exit-code`). Commande maison, sans paquet tiers (Q28).

### AD-12 — Historique écrit dans la transaction, jamais modifiable
- **Binds:** E03, E04, E05
- **Prevents:** une action réussie sans trace, ou une trace sans action ; des noms d'action différents par epic.
- **Rule:** `ActivityLogger::record($user, $action, $subject, $details)` est appelé par l'action, dans sa transaction. Le nom d'action suit `<sujet>.<verbe_au_passé>` (`ticket.status_changed`, `conversation.assigned`, `message.sent`).
- **Rule:** Aucune route ni action ne modifie ou ne supprime une ligne d'`activity_logs` (R21).

### AD-13 — Pièces jointes sur un disque privé, téléchargement contrôlé
- **Binds:** E02, E03, E04, E06
- **Prevents:** une URL publique permanente (R19) ; un intervenant privé d'une pièce jointe liée à son ticket.
- **Rule:** Disque Laravel `attachments` (local, hors `public`), chemin `attachments/{yyyy}/{mm}/{uuid}` sans nom d'origine. Le téléchargement passe par un contrôleur qui applique `Attachment::visibleTo` et répond avec `Content-Disposition: attachment`, sauf l'aperçu des images JPEG, PNG, WebP et GIF, servi `inline` par le même contrôleur avec `X-Content-Type-Options: nosniff` (Q42).
- **Rule:** Le téléchargement depuis Telegram est un job sur la file `default`. IF la taille dépasse 20 Mo, THEN le job enregistre `too_large` sans appeler `getFile` (R29).

### AD-14 — Compteurs calculés par requête, pas stockés
- **Binds:** E04, E05
- **Prevents:** un tableau de bord ou un écran de charge dont les chiffres divergent des listes (F17).
- **Rule:** Le tableau de bord, « Mes tâches » et la charge de l'équipe comptent avec les mêmes scopes que les listes (`visibleTo` + filtres nommés). Seul `unread_count` est stocké (R27).
- **Why:** au volume annoncé, les comptages directs sur des colonnes indexées suffisent.

### AD-15 — « En retard » : un seul calcul, au jour du fuseau d'affichage
- **Binds:** E04, E05
- **Prevents:** un ticket « en retard » dans la liste mais pas dans la charge, ou un décalage de 3 heures autour de minuit.
- **Rule:** `tickets.due_at` est une `date`. Le scope `Ticket::overdue()` retient `due_at < aujourd'hui dans APP_DISPLAY_TIMEZONE` et un statut ni `resolved` ni `closed`. Un ticket dû vendredi devient en retard samedi à 00:00, heure de Madagascar (Q29).

## Consistency conventions

| Concern | Convention |
| --- | --- |
| Langue | Code, identifiants, tables, routes nommées, événements et commits en anglais. Textes visibles, libellés d'enum et messages de validation en français (`lang/fr`). |
| Tables et modèles | Tables au pluriel en `snake_case` (docs/04) ; modèles au singulier dans `app/Domain/<Module>/Models`. |
| URL | Segments en français, comme la maquette : `/conversations`, `/tickets`, `/clients`, `/participants`, `/charge`, `/notifications`, `/admin/utilisateurs`, `/admin/bots`, `/admin/tags`, `/admin/reponses`. Routes nommées en anglais (`tickets.show`) (Q28). |
| Routes vers le frontend | Le frontend construit ses URL par Wayfinder (fourni par le kit), jamais par une chaîne écrite à la main. |
| Événements | Classes au passé (`TicketStatusChanged`) ; nom diffusé `broadcastAs` = `ticket.status_changed`, comme le nom d'action de l'historique (AD-12). |
| Dates | Colonnes `timestampTz` ; `APP_TIMEZONE=UTC`. Le serveur envoie l'ISO 8601 UTC (`Z`). Le frontend formate par un seul utilitaire et le fuseau partagé par Inertia (E01-REQ-10). Les dates sans heure (échéance) sont des `date`. |
| Props partagées Inertia | `auth.user`, `auth.permissions` (liste de permissions, jamais le rôle pour décider), `app.displayTimezone`, `flash`. |
| Validation et erreurs | Form Requests ; erreurs de champ par le sac d'erreurs Inertia ; refus = 403 et page « Vous n'avez pas accès à cette page. » ; élément absent ou hors périmètre = 404. Pas d'enveloppe JSON maison : seul le webhook répond en JSON. |
| Configuration | `env()` seulement dans `config/*.php`. Réglages métier dans `config/sav.php` : `ticket_number_prefix`, `display_timezone`, `attachments.max_size_mb`. |
| Journaux | Jamais de token, de secret, de mot de passe, de payload Telegram brut ni de contenu de message. Contexte : identifiants internes seulement. |
| Secrets en base | `token_encrypted` et `webhook_secret` par le cast `encrypted`. Ces attributs sont dans `$hidden` et ne sont jamais envoyés à Inertia. |
| Transactions | L'action ouvre la transaction ; événements après validation (AD-4) ; verrou `lockForUpdate` sur l'élément affecté ou modifié en concurrence. |
| Tests | Pest. Un test feature par route ; jeux de données R17 par rôle (dataset) ; tests d'architecture (AD-3, AD-8, pas d'`env()` hors config) ; fixtures Telegram JSON ; `Http::preventStrayRequests()`. |
| Pages Vue | `resources/js/pages/<Zone>/<Écran>.vue` ; données par props Inertia seulement (pas d'appel `fetch` direct) ; composants shadcn-vue / Reka UI ; jetons de DESIGN.md. |

## Stack

Versions vérifiées en ligne le 2026-12-17. Le choix de la stack est [ADOPTED] (docs/05 §1, Q06).

| Name | Version |
| --- | --- |
| PHP | 8.3 minimum (Laravel 13 accepte 8.3 à 8.6) ; CI en 8.3 |
| Laravel | 13.x (sorti le 2026-03-17 ; kit : `^13.17`) |
| Kit de démarrage | `laravel/vue-starter-kit` (branche `main`) |
| Inertia | 3.x (`inertiajs/inertia-laravel ^3.0`, `@inertiajs/vue3 ^3.0`) |
| Laravel Fortify | `^1.45` (authentification du kit) |
| Laravel Wayfinder | `^0.1.14` (routes typées pour le frontend) |
| Vue | 3.5 |
| TypeScript | 5.x ; `vue-tsc ^3.3` |
| Tailwind CSS | 4.1 |
| Reka UI (shadcn-vue) | 2.9 |
| Larastan | `^3.9` ; Pint `^1.27` |
| Pest | 4.x — à ajouter au kit, qui livre PHPUnit 12 (Q26) |
| ESLint | à ajouter au kit, qui livre `vite-plus` (`vp check`) à la place (Q26) |
| Laravel Reverb | 1.x ; `laravel-echo` à ajouter avec `php artisan install:broadcasting` |
| PostgreSQL | 18 (dernière mineure : 18.7, 2026-11-12) |
| Redis | 7 (comme la CI) |
| Node | 22 (comme la CI) |
| Serveur | Ubuntu 24.04 LTS, Nginx, Docker Compose |

Sources : [notes de version Laravel 13](https://laravel.com/docs/13.x/releases), [laravel/vue-starter-kit](https://github.com/laravel/vue-starter-kit), [PostgreSQL 18.7](https://www.postgresql.org/docs/18/release-18-7.html), [Pest 4](https://laravel-news.com/pest-4).

## Structural seed and operations

**Environnements :**
- Développement : Docker Compose avec `app`, `postgres` et `redis`, plus `reverb` et les workers à partir d'E03. `telegram:poll` remplace le webhook (Q07).
- CI : GitHub Actions ([ci.yml](../../../.github/workflows/ci.yml)).
- Production : un seul VPS, sans environnement de préproduction. La recette manuelle se fait avec le bot et le groupe de test (Q07), puis le service ouvre sur une base vide (Q80).

**Services de production :** les huit services de [docs/05 §7](../../../docs/05-architecture-et-deploiement.md#7-déploiement-docker-compose) [ADOPTED]. PostgreSQL et Redis restent sur le réseau interne Docker.

**Enveloppe d'exploitation :**

| Sujet | Règle |
| --- | --- |
| Capacité | 2 vCPU, 4 Go RAM, 60 Go SSD (docs/05 §8) pour 5 à 11 agents et environ 50 messages par jour. 1 processus par worker, 1 Reverb. Passage à 4 vCPU / 8 Go seulement sur mesure réelle. |
| Disque | Le stockage des pièces jointes est la seule croissance notable. Seuil : 80 % du disque, contrôlé par `sav:health` (Q82). |
| Sauvegardes | `pg_dump` quotidien et copie du disque `attachments`, envoyés hors du VPS (docs/05 §11). Outil, rétention et clés : Q81. |
| Restauration | Une restauration complète testée avant la mise en production (condition de livraison V1). |
| Santé | Route `/up` de Laravel ; `restart: unless-stopped` sur chaque service ; `sav:health` contrôle chaque composant, scheduler compris (Q82). |
| Diagnostic | Updates `failed` (avec `error_message`), messages `failed` et table `failed_jobs`. Pas de Horizon en V1. |
| Coût mesuré | Aucune dépendance facturée à l'usage : la Bot API est gratuite. Coûts fixes : VPS, domaine et stockage externe des sauvegardes. |
| Verrous avant livraison | Check CI « Tests et qualité » vert ; tests R17 par rôle ; test « aucune note dans la file » (AD-8) ; restauration testée (E06). |

**Arborescence de départ** (complète [docs/05 §3](../../../docs/05-architecture-et-deploiement.md#3-organisation-du-code)) :

```text
app/Domain/<Module>/{Models,Actions,Enums,Events,Policies?,Jobs?}
app/Domain/Activity/                  # AD-12
app/Domain/Telegram/TelegramClient.php # AD-6
config/sav.php
routes/channels.php                   # AD-5
resources/js/types/enums.generated.ts # AD-11
tests/Fixtures/telegram/*.json
tests/Arch/                           # AD-3, AD-8
```

**Entités principales :**

```mermaid
erDiagram
  USER }o--o{ TEAM : "membre de"
  TELEGRAM_BOT }o--|| TEAM : "équipe par défaut"
  TELEGRAM_BOT ||--o{ TELEGRAM_UPDATE : reçoit
  TELEGRAM_BOT ||--o{ TELEGRAM_CHAT : "a"
  TELEGRAM_CHAT ||--o{ CONVERSATION : "un par sujet"
  TELEGRAM_CHAT }o--o{ TELEGRAM_PARTICIPANT : membres
  CONVERSATION ||--o{ MESSAGE : contient
  MESSAGE ||--o{ ATTACHMENT : porte
  CONVERSATION }o--o| TEAM : "rattachée à"
  CUSTOMER ||--o{ TELEGRAM_PARTICIPANT : "identités"
  TICKET }o--o| CONVERSATION : "créé depuis"
  TICKET }o--o{ MESSAGE : "ticket_messages"
  TICKET ||--o{ TICKET_COMMENT : "commentaires"
  TICKET }o--o| CUSTOMER : concerne
  TICKET }o--|| USER : "demandeur"
  TICKET }o--o| TEAM : "équipe"
```

## Contract index

Contrats partagés entre epics. Aucun fichier n'existe encore : chaque contrat naît avec l'epic qui le possède.

| Contract | Status | Owning epic | Canonical path |
| --- | --- | --- | --- |
| Enum `Permission` et table rôle → permissions | planned | E01 | `app/Domain/Identity/` |
| `Perimeter::for($user)` | planned | E01 | `app/Domain/Identity/` |
| Scopes `visibleTo` (conversation, message, pièce jointe) | planned | E03 | `app/Domain/Conversations/`, `app/Domain/Messages/` |
| Scope `visibleTo` et `overdue` des tickets | planned | E04 | `app/Domain/Tickets/` |
| `TelegramClient` et fixtures | planned | E02 | `app/Domain/Telegram/`, `tests/Fixtures/telegram/` |
| Action `IngestUpdate` | planned | E02 | `app/Domain/Telegram/Actions/` |
| Canaux privés et événements diffusés | planned | E03 | `routes/channels.php` |
| Événements de domaine (liste) | planned | E03, E04 | `app/Domain/*/Events/` |
| `ActivityLogger` et noms d'action | planned | E03 | `app/Domain/Activity/` |
| Service d'affectation | planned | E04 | `app/Domain/Assignments/` |
| Export des enums | planned | E03 | `resources/js/types/enums.generated.ts` |

## Capability map

| Epic | Modules | Décisions et conventions |
| --- | --- | --- |
| E01 — Accès et comptes | Identity, Teams | AD-1, AD-2 (`Perimeter`), AD-3, AD-5 (`SessionTerminated` dès que Reverb existe), AD-10 ; conventions Dates, Props partagées, Tests |
| E02 — Réception Telegram | Telegram, Conversations, Messages | AD-6, AD-7, AD-9, AD-13 (téléchargement) ; conventions Secrets, Journaux |
| E03 — Conversations | Conversations, Messages, Activity | AD-2, AD-4, AD-5, AD-8, AD-11, AD-12, AD-13 |
| E04 — Tickets et clients | Tickets, Customers, Assignments | AD-2, AD-4, AD-12, AD-14, AD-15 ; numéro par séquence PostgreSQL (docs/04 §4) |
| E05 — Organisation du travail | Assignments, Tags, Mentions, Notifications | AD-4 (listeners), AD-5, AD-14, AD-15 ; INV-7 |
| E06 — Exploitation | (infrastructure) | AD-7, enveloppe d'exploitation |

## Explicitly deferred decisions

| Décision | Owner | Quand la revoir |
| --- | --- | --- |
| Colonnes exactes, index et migrations de chaque table | epic qui crée la table (`arch-epic` ou plan de story) | Au plan de la première story de l'epic |
| Pagination des listes (curseur ou pages) | E03 | Liste des conversations |
| Méthodes Telegram de chaque type de fichier envoyé | E03 | Story des pièces jointes |
| Traitement des sujets (forum topics) au-delà de `message_thread_id` | E02 | Tranché au plan de la story 2.3 : `is_topic_message`, `topic_name` (Q36, Q39) |
| Stockage des notifications (table de Laravel ou modèle propre conforme à docs/04) | E05 | Modèle propre conforme à docs/04 (Q62) ; colonnes au plan de la story 5.3 |
| Analyse des mentions et entités Telegram (R18) | E05 | Règles en Q64 et Q65 ; détail au plan des stories 5.5 et 5.6 |
| Fournisseur et rétention des sauvegardes externes | E06 | `restic`, 7/4/3 sauvegardes (Q81) ; fournisseur choisi par le responsable à la story 6.6 |
| Supervision (Horizon ou non), certificats TLS, rotation des journaux | E06 | `sav:health` sans Horizon, journaux bornés (Q82) ; Let's Encrypt (Q80) |
| Passage à 4 vCPU / 8 Go | E06 | Sur mesure réelle de charge |
| Fermeture côté serveur d'une connexion Reverb d'un compte désactivé (en plus de `SessionTerminated`) | E03 | Story du temps réel |
| Diffusion des événements de ticket sur `team.{id}.tickets` et `user.{id}` (E04 les publie sans les diffuser, Q53) | E05 | Story 5.4 (Q63) |
| Préproduction, seuil d'alerte disque, contrôle du scheduler | E06 | Sans préproduction (Q80) ; 80 % et scheduler contrôlés par `sav:health` (Q82) |

## Open questions

- **Message modifié dont l'original est inconnu :** R13 ne couvre pas ce cas, qui arrive pour un message antérieur à la mise en service (R06). Proposition : l'enregistrer comme un nouveau message avec sa date de modification (AD-9). Owner : responsable du projet ; inscrit dans docs/07 (Q35, précisé par Q40), à confirmer.
- **Nombre de bots :** un seul en V1 ? Ne bloque rien : l'architecture en accepte plusieurs (R23). Owner : responsable du projet.
- **Mesure de succès V1 :** héritée de l'initiative. Owner : responsable du projet.
