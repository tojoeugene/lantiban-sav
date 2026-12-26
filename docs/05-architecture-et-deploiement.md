# 05 — Architecture et déploiement

## 1. Stack retenue

- Backend : Laravel 13.
- PHP : 8.3 ou version compatible requise par la version Laravel retenue.
- Frontend : Vue 3 + TypeScript.
- Liaison web : Inertia.js.
- CSS : Tailwind CSS.
- Composants : shadcn-vue / Reka UI si un composant est nécessaire.
- Compilation : Vite.
- Base : PostgreSQL 18.
- Files de traitement et cache : Redis.
- Temps réel : Laravel Reverb.
- Tests : Pest.
- Serveur : Ubuntu 24.04 LTS, Nginx et Docker Compose.

Avant de commencer, vérifier les versions stables et compatibles des dépendances dans leurs documentations officielles. Ne pas installer une version bêta ou expérimentale.

**Point de départ (Q06) :** le kit de démarrage officiel Laravel Vue (Inertia, Vue 3, TypeScript, Tailwind, shadcn-vue). Supprimer dès le Lot 1 l'inscription publique, la vérification d'e-mail et la réinitialisation du mot de passe par e-mail.

**Outils de vérification (Q26) :** le kit livre PHPUnit et `vite-plus` (`vp check`). Le projet garde Pest et ESLint, exigés par la vérification automatique (§13), et les ajoute dès le Lot 1.

Versions vérifiées le 17 décembre 2026 : Laravel 13 (PHP 8.3 minimum), Inertia 3, Fortify et Wayfinder (fournis par le kit), Tailwind 4, Pest 4, PostgreSQL 18. Détail : [socle d'architecture § Stack](../_bmad-output/initiative-sav-v1/arch-spine-sav/arch-spine-sav.md#stack).

## 2. Architecture retenue

Utiliser un **monolithe modulaire** :
- une application Laravel ;
- une interface Vue servie par Inertia ;
- une API JSON pour les webhooks Telegram et les intégrations futures ;
- des workers séparés pour exécuter les traitements en arrière-plan ;
- PostgreSQL pour les données ;
- Redis pour les files d'attente et le cache ;
- Reverb pour les mises à jour en direct.

Ne pas créer un backend Node séparé. Ne pas créer de microservices.

## 3. Organisation du code

```text
app/
  Domain/
    Identity/
    Teams/
    Customers/
    Telegram/
    Conversations/
    Messages/
    Tickets/
    Assignments/
    Tags/
    Mentions/
    Notifications/
    Activity/        # historique des actions (Q28)
  Http/
    Controllers/
      Web/
      Api/
      Webhooks/
    Middleware/
    Requests/
  Jobs/
  Events/
  Listeners/
  Policies/

resources/
  js/
    components/
    layouts/
    pages/
      Dashboard/
      Conversations/
      Tickets/
      Customers/
      Teams/
      Settings/
    composables/
    stores/
    types/
    lib/

routes/
  web.php
  api.php
  channels.php

database/
  migrations/
  seeders/
  factories/

tests/
  Feature/
  Unit/
```

Ne pas créer de classes ou de couches supplémentaires sans besoin concret. Les règles d'accès restent centralisées et testées.

**Droits (Q03) :** une liste unique de permissions et une seule table de correspondance rôle → permissions, dans `app/Domain/Identity`. Les policies et les autorisations des canaux temps réel vérifient des permissions et le périmètre (R17), jamais un nom de rôle. Le périmètre des tickets inclut leur demandeur (Q25) ; le rôle intervenant n'a aucune permission sur les conversations et n'est jamais abonné à leurs canaux (Q21). Les commentaires de ticket (Q24) ne passent jamais par la file d'envoi Telegram.

**Affectations (Q09) :** un seul service dans `app/Domain/Assignments` gère les affectations des conversations et des tickets. Il vérifie R16, écrit dans `conversation_assignments` ou `ticket_assignments`, enregistre l'action dans `activity_logs` et déclenche les notifications. Il verrouille l'élément pendant l'écriture ; seule la création d'une conversation à la réception (R26) pose une équipe sans passer par lui (Q61). Il relit l'élément sous verrou dans le périmètre de l'auteur et revérifie ses droits avant d'écrire (Q70). La création d'un ticket publie seulement l'événement de création ; l'événement d'affectation part des affectations suivantes (Q71). Les notifications partent d'un écouteur de l'événement publié (Q62).

**Règles transverses (Q28)** — détail et justification dans le [socle d'architecture](../_bmad-output/initiative-sav-v1/arch-spine-sav/arch-spine-sav.md#invariants-and-decisions) :
- **Actions :** chaque cas d'usage qui modifie des données est une action de son module ; le contrôleur valide, autorise et l'appelle. L'action ouvre la transaction.
- **Périmètre :** un seul calcul par type d'élément (`visibleTo`), utilisé par les listes, les compteurs, les policies, les canaux temps réel et les notifications. Un message est visible s'il appartient à une conversation visible ou s'il est lié à un ticket visible (intervenant, Q21). Cette seconde branche ne sert qu'au détail du ticket et aux pièces jointes ; le fil et le choix des messages d'un ticket ne lisent que les conversations visibles. Le module Messages définit le contrat, le module Tickets le remplit (Q60).
- **Événements :** chaque action publie un événement de domaine après la validation de sa transaction. Les notifications et la diffusion temps réel l'écoutent. Une note ou un commentaire avec mention publie en plus un événement propre aux mentions, avec des identifiants seulement ; il ne sert qu'aux notifications, jamais à la file Telegram ni à la diffusion (Q74).
- **Historique :** `app/Domain/Activity` écrit `activity_logs` dans la transaction de l'action ; noms d'action `<sujet>.<verbe_au_passé>`. Aucune ligne n'est modifiée ni supprimée (R21).
- **Compteurs :** le tableau de bord et la charge de l'équipe comptent par requête avec les mêmes filtres que les listes. Seul `unread_count` est stocké.
- **Statuts et priorités :** enums PHP avec libellé français, exportées vers `resources/js/types/enums.generated.ts` par une commande ; la vérification automatique échoue si le fichier n'est pas à jour.
- **URL :** segments en français, comme la maquette (`/conversations`, `/tickets`, `/clients`, `/charge`, `/admin/utilisateurs`) ; noms de routes en anglais ; le frontend construit les URL avec Wayfinder.

## 4. Traitement des messages entrants

1. Telegram appelle une route webhook HTTPS propre au bot.
2. Vérifier le secret du webhook.
3. Valider le minimum nécessaire et enregistrer l'update brut.
4. Garantir l'unicité par bot et update_id.
5. Mettre le traitement dans la file Redis.
6. Répondre rapidement au webhook.
7. Le worker normalise l'update et met à jour les participants, chats, conversations et messages dans une transaction adaptée.
8. Publier l'événement temps réel après validation de la transaction.
9. Marquer l'update comme traité ou en erreur.

Un échec de traitement ne doit pas faire disparaître l'update. Prévoir un nombre de tentatives limité et conserver l'erreur.

**Reprise et rejeu (Q82) :** un update resté `received` plus de 10 minutes après sa réception est remis en file par le scheduler (§11). Un update `failed` se rejoue, une fois sa cause corrigée, par `php artisan sav:retry-failed-updates` : du plus ancien au plus récent, dans le processus de la commande, qui affiche le nombre de réussites et d'échecs et sort avec un code non nul s'il reste un échec ; un update qui échoue encore redevient `failed` avec sa nouvelle erreur. Avec 2 processus `queue-telegram`, un message modifié peut être traité avant son original : il reste un seul message avec son texte modifié (Q35, Q40). Deux messages d'un chat datés de la même seconde peuvent s'afficher dans l'ordre de traitement.

**Précisions (Q28) :** le webhook et `telegram:poll` appellent la même action d'enregistrement. L'insertion ignore un doublon (`ON CONFLICT DO NOTHING`) et ne lance le traitement que pour un update nouveau. Le traitement tourne sous un verrou Redis par chat, écrit par upsert sur les clés uniques et s'arrête après 3 tentatives (statut `failed`). Les appels à Telegram passent par un seul client HTTP (`app/Domain/Telegram`), sans SDK tiers ; ses erreurs ne contiennent jamais l'URL de la Bot API, qui porte le token.

Les updates de canaux (`channel_post`, `edited_channel_post`) sont enregistrés puis marqués `ignored` sans autre traitement (Q11). Une nouvelle conversation est rattachée à l'équipe par défaut du bot (R26) ; une conversation fermée qui reçoit un message entrant se rouvre (R25).

**Groupes (Q34, Q36, Q39) :** un message de groupe va dans la conversation du groupe, ou dans celle de son sujet si le chat est un forum et que le message est marqué `is_topic_message`. L'auteur devient membre du chat. Un message de service ne crée pas de message : il actualise seulement le chat, les membres (`new_chat_members`, `left_chat_member`) ou le nom du sujet (`forum_topic_created`, `forum_topic_edited`). Les updates `my_chat_member` et `chat_member` mettent à jour le statut et les dates du membre concerné, sans toucher à la conversation ; dans un canal, ils sont ignorés (Q11), comme un chat de type inconnu. Le webhook et `getUpdates` demandent explicitement `message`, `edited_message`, `my_chat_member` et `chat_member` (`allowed_updates`) ; Telegram ne livre `chat_member` que pour les chats où le bot est administrateur, les autres membres étant suivis par leurs messages et les messages de service d'arrivée et de départ (Q39). À date égale, un statut déduit d'un message de service ne remplace pas celui d'un `my_chat_member` ou `chat_member`.

**Modifications et fichiers (Q35, Q40) :** un `edited_message` passe par le même traitement qu'un message : s'il vise un message enregistré du même chat, seuls son contenu et sa date de modification changent (une modification plus ancienne que la date enregistrée est sans effet), sans non-lu, réouverture ni événement ; sinon il est enregistré comme un message entrant avec ses deux dates. Un message portant un fichier enregistre sa pièce jointe `pending` dans la même transaction ; aucun appel à Telegram (`getFile`, téléchargement) n'a lieu pendant la réception, le téléchargement relève du Lot 3 (AD-13).

**En développement (Q07) :** la commande `telegram:poll` récupère les updates avec `getUpdates` et les fait passer à l'étape 3 ci-dessus, exactement comme le webhook. Elle refuse de s'exécuter lorsque `APP_ENV=production`. Les tests automatisés n'appellent jamais Telegram : ils utilisent des exemples d'updates en JSON (`tests/Fixtures/telegram/`) et un faux client HTTP.

## 5. Traitement des messages sortants

1. Le contrôleur vérifie les droits de l'utilisateur.
2. Enregistrer le message avec le statut pending.
3. Ajouter un job dans la file Telegram.
4. Le worker appelle la méthode Telegram adaptée.
5. En cas de succès, enregistrer l'identifiant du message Telegram et le statut sent.
6. En cas d'échec, enregistrer failed et l'erreur.
7. Informer l'interface du résultat.

Ne pas envoyer les notes internes. Respecter les limites Telegram et le délai retry_after en cas de limitation.

**Ordre et reprise (Q27, Q28) :** un seul job d'envoi par chat envoie les messages `pending` dans l'ordre de leur enregistrement. Il ne lit que les messages `outgoing`. Avant l'appel, il enregistre `send_attempted_at`. Un envoi repris avec cette date déjà renseignée passe en échec « Envoi incertain » au lieu d'être renvoyé (R10). Les erreurs temporaires sont réessayées 3 fois au plus (5 s, 30 s, 120 s).

**Relance et citation (Q41) :** « Réessayer » remet le même message en `pending`, efface `send_attempted_at` et l'erreur, puis relance le job du chat. Une réponse dans un sujet part dans ce sujet (`message_thread_id`). Une réponse à un message précis demande à Telegram de l'envoyer même si le message cité n'existe plus (`allow_sending_without_reply`).

**Mentions (Q65) :** une réponse qui mentionne un participant sans nom d'utilisateur envoie une entité `text_mention` (`entities`, ou `caption_entities` avec un fichier), en unités UTF-16. Les entités sont enregistrées avec la réponse et renvoyées à la relance ; une réponse sans mention part comme avant. Une mention par nom d'utilisateur part sans entité : Telegram la reconnaît lui-même. Les entités sont construites avant la réservation de l'envoi, à partir des seules mentions `telegram` enregistrées, et jamais avec `parse_mode` (Q75).

**Erreurs et limitation (Q45) :** le job d'envoi tourne sous un verrou Redis par chat et envoie une réponse à la fois, la plus ancienne en attente. Une erreur temporaire (5xx, ou connexion à Telegram impossible à établir) efface `send_attempted_at` et repousse le chat de 5 s, 30 s puis 120 s ; à la quatrième erreur, la réponse passe `failed` (`send_failure = unreachable`). Une erreur sans réponse de Telegram (délai de réponse dépassé, connexion coupée) passe `failed` « Envoi incertain » (`uncertain`), sans nouvel appel. Un 429 efface `send_attempted_at`, ne compte pas comme une tentative et retient tous les envois du bot pendant `retry_after`. Un refus 4xx passe `failed` avec `bot_blocked` (403), `chat_not_found` ou `refused`, et la description de Telegram. Le service `queue-telegram` lit déjà `telegram-outbound` avant `telegram-inbound` (§7).

**Travail perdu et plusieurs processus (Q82) :** toutes les 5 minutes, le scheduler relance le job de chaque chat qui a une réponse `pending` inchangée depuis plus de 10 minutes. La reprise n'appelle pas Telegram et ne change aucun statut : une réponse jamais tentée part, une réponse déjà tentée devient « Envoi incertain » (R10). Si le job d'origine est encore en file, attend (délai ou 429) ou envoie, le doublon reste sans effet et les attentes comme l'ordre sont gardés. Ce n'est pas vrai d'une pièce jointe : son attente 429 n'est qu'un `release` et le verrou d'unicité du job dure 600 s ; si le job d'origine attend encore après 10 minutes, le second appelle Telegram aussitôt (l'état final reste unique). Un job d'envoi abandonné ne met les réponses de son chat en échec que s'il prend le verrou du chat sans attendre : sinon un autre processus envoie, et les réponses lui restent. Seule exception, le dépassement de son propre délai : le job tient alors encore le verrou et les met en échec sans l'exiger. Si Redis perd ses données pendant un envoi, la réponse peut s'afficher « Envoi incertain » alors qu'elle est partie ; elle n'est jamais envoyée deux fois.

**Fichiers envoyés (Q48) :** le contrôleur vérifie le fichier (un seul, taille, type lu par `finfo`) et le texte, écrit le fichier sur le disque privé `attachments`, puis enregistre la réponse et sa pièce jointe `stored` dans une transaction ; le fichier est effacé si elle échoue. Le job d'envoi choisit la méthode selon le type du message : `sendMessage` (texte), `sendPhoto` (photo) ou `sendDocument` (document, avec `disable_content_type_detection`). Il ouvre le fichier sur le disque avant de réserver l'envoi : un fichier absent met la réponse en échec (`file_missing`) sans appel. L'envoi d'un fichier attend la réponse de Telegram 60 s ; le job et le verrou du chat sont dimensionnés pour cette durée (job 80 s, sous le `retry_after` de 90 s de Redis ; verrou 90 s). Telegram ayant accepté, `attachments.telegram_file_id` reçoit l'identifiant de fichier renvoyé.

## 6. Temps réel

Utiliser Reverb uniquement pour informer l'interface des nouveaux messages, réponses envoyées, changements d'affectation et notifications internes.

Les canaux contenant des données privées doivent être protégés par une autorisation serveur. Un agent ne doit jamais pouvoir s'abonner à une conversation hors de son périmètre.

Le fonctionnement principal doit rester utilisable même si la connexion WebSocket est momentanément indisponible. Prévoir une actualisation de secours simple.

**Événements minces (Q28) :** un événement diffusé ne contient que son type et des identifiants, jamais de contenu. À sa réception, l'interface recharge les données concernées par Inertia, ce qui repasse par le contrôle des droits. Canaux privés : `user.{id}`, `conversation.{id}`, `team.{id}.conversations` et `team.{id}.tickets`. Lors de la désactivation d'un compte, l'événement `SessionTerminated` sur `user.{id}` déconnecte l'interface (R30). Quand la connexion temps réel est perdue, l'interface recharge les mêmes données toutes les 30 secondes.

**Canaux, événements et secours (Q49) :** `routes/channels.php` autorise `user.{id}` pour son seul titulaire, `conversation.{id}` par la policy de lecture de la conversation (permission et `visibleTo`) et `team.{id}.conversations` par l'accès global ou la permission de voir les conversations et l'appartenance à l'équipe ; un compte désactivé est refusé partout. Les événements de domaine (`MessageReceived`, `MessageSent`, `MessageSendFailed`, `NoteAdded`, `ConversationClosed`, `ConversationReopened`, `ConversationPriorityChanged`, `AttachmentStored`, `AttachmentFailed`, `UserDeactivated`) sont écoutés par un abonné de diffusion qui envoie `{type, id, conversationId}` sous les noms `message.received`, `message.send_confirmed`, `message.send_failed`, `message.note_added`, `conversation.closed`, `conversation.reopened`, `conversation.priority_changed`, `attachment.stored`, `attachment.failed` et `session.terminated`, sur les canaux fixés par Q49 ; l'agent affecté reçoit sur son canal personnel les événements d'équipe de sa conversation, s'il est actif et peut encore la voir (Q60). La diffusion part sans file, avec 2 s au plus vers Reverb ; un échec est journalisé (nom et identifiants) sans annuler l'action. Le navigateur regroupe les événements reçus en 300 ms dans un seul rechargement partiel, sans interrompre un envoi ; le bandeau de connexion perdue s'affiche après 3 s sans connexion. Reverb ne ferme pas côté serveur la connexion d'un compte désactivé : `session.terminated` et les événements minces suffisent (AD-5).

**Tickets (Q53) :** le Lot 4 publie les événements de domaine des tickets après validation (AD-4) sans les diffuser ; le canal `team.{id}.tickets` et la diffusion des événements de ticket sur `user.{id}` arrivent au Lot 5, avec les affectations et les notifications. En attendant, les écrans de ticket se mettent à jour au rechargement.

**Lot 5 (Q62, Q63) :** `team.{id}.tickets` est autorisé par l'accès global aux tickets, ou la permission de les voir et l'appartenance à l'équipe. `ticket.created`, `ticket.updated`, `ticket.status_changed`, `ticket.messages_added`, `ticket.comment_added` et `ticket.assigned` portent `{type, id, ticketId}` et partent vers l'équipe, et vers le responsable et le demandeur qui voient le ticket ; rien ne part sur le canal de la conversation. `conversation.assigned` part sur le canal de la conversation et ceux des deux équipes. L'ancien responsable reçoit ce seul dernier signal. `id` désigne le commentaire pour `ticket.comment_added`, sinon le ticket ou la conversation ; la création d'un ticket ne diffuse que `ticket.created`. Un 404 reçu par un rechargement en direct ramène à la liste (Q73). `notification.created` part sur `user.{id}` avec l'identifiant de la notification ; les notifications sont créées dans la file `default`. Un écouteur donne un identifiant à chaque événement et met en file un job par destinataire, avec des identifiants seulement ; le job vérifie le compte et `visibleTo`, puis écrit une seule ligne même relancé (3 tentatives). Un échec est journalisé par identifiants et n'annule rien (Q72).

## 7. Déploiement Docker Compose

Services à prévoir :
- nginx : entrée HTTPS et fichiers statiques ;
- app : Laravel/PHP-FPM ;
- queue-default : worker des tâches générales ;
- queue-telegram : worker d'envoi et de traitement Telegram ;
- scheduler : tâches planifiées Laravel ;
- reverb : serveur WebSocket ;
- postgres : base de données ;
- redis : files d'attente et cache.

Le nombre de workers doit être réglable par configuration. Éviter de lancer un nombre excessif de processus sur le VPS de départ. En production, `queue-telegram` lance 2 processus pour que l'envoi d'un fichier ne retienne pas la réception, `queue-default` un seul (Q82). Chaque processus est un conteneur, relancé par Docker ; les nombres se règlent par `SAV_QUEUE_TELEGRAM_PROCESSES` (2) et `SAV_QUEUE_DEFAULT_PROCESSES` (1) dans le fichier de réglages, puis `up -d` (neuf conteneurs par défaut).

**Files (Q28) :** `queue-telegram` lit `telegram-outbound` puis `telegram-inbound` ; `queue-default` lit `default` (téléchargement des pièces jointes, notifications). Pour le volume prévu (5 à 11 agents, une cinquantaine de messages par jour), un processus `queue-default` suffit ; `queue-telegram` en compte 2 en production (Q82).

**Pièces jointes reçues (Q47) :** chaque pièce jointe `pending` met sa récupération dans `default` après validation de la réception (3 tentatives, 10 s puis 60 s ; une limitation 429 attend `retry_after` sans compter). Le service `queue-default` existe aussi dans le Docker Compose de développement. Le service `reverb` aussi : `php artisan reverb:start`, une seule instance sans répartition par Redis, port 8080 dans le réseau Compose, publié sur le port 8081 du poste (Q49). La commande `php artisan sav:fetch-pending-attachments` remet en file les pièces jointes restées `pending` ; elle se lance une fois au déploiement du Lot 3 et se relance sans risque.

**Pile de production (Q80) :** `compose.prod.yaml` (projet `lantiban-sav-prod`) démarre les huit services, sans rien partager avec `compose.yaml` : images et volumes nommés distincts (`postgres`, `redis`, `attachments`, `certs`, `backup`). Le volume `backup`, monté dans `/backup` du seul `scheduler`, porte la clé SFTP ou un dépôt local ; `SAV_BACKUP_DIR` le remplace par un dossier du serveur, qui doit appartenir à l'utilisateur 33 (Q81). Les images viennent de `docker/prod/Dockerfile` : la cible `app` (PHP-FPM, workers, scheduler, Reverb) porte le code, les dépendances de production et les assets Vite, sous un utilisateur sans privilège ; la cible `nginx` porte le seul dossier `public/`. `.dockerignore` est une liste d'autorisation : aucun `.env`, ni `.git`, `docs/` ou `_bmad-output/` n'entre dans une image.

Nginx est la seule entrée, et seuls ses deux ports sont publiés (80 et 443 ; `SAV_HTTP_PORT` et `SAV_HTTPS_PORT` pour une répétition) :
- HTTP répond 301 vers `APP_URL`, même chemin et même requête, jamais vers l'en-tête `Host` reçu ;
- HTTPS en TLS 1.2 ou plus, avec `Strict-Transport-Security` d'un an sans les sous-domaines ;
- temps réel en WSS sur `/app/{clé}`, relayé vers `reverb` ; l'API HTTP de Reverb (`/apps/…`) n'est pas relayée ; Reverb n'accepte qu'une page dont l'hôte est celui de `APP_URL` (port ignoré), en production comme en développement ;
- corps de requête de 30 Mo au plus, au-dessus des 25 Mo de PHP (Q48) ;
- seul `index.php` s'exécute ; fichiers cachés et pièces jointes ne se lisent pas par une adresse (404).

**Reprise après panne ou redémarrage (Q82) :** les huit services ont `restart: unless-stopped` : un processus tué ou un serveur redémarré repart sans intervention, dans n'importe quel ordre. Un service arrêté à la main (`docker compose stop`, `docker kill`) reste arrêté. À l'arrêt, `queue-telegram` et `queue-default` ont 90 s pour finir le travail en cours. Redis écrit ses files sur le disque (`appendonly yes`, `appendfsync everysec`) et ne supprime jamais une clé faute de mémoire (`noeviction`), en développement aussi. PostgreSQL journalise sans les lignes de détail, qui citent les valeurs (`log_error_verbosity=terse`).

En développement, pour un volume Redis existant : `docker compose exec redis redis-cli CONFIG SET appendonly yes` avant de recréer le service ; démarrer directement avec l'option ignorerait le `dump.rdb` déjà là.

Le certificat se lit dans le volume `certs` (`fullchain.pem`, `privkey.pem`). Sans certificat, Nginx ne démarre pas. Pour une répétition seulement, `sav-selfsigned-cert` en crée un autosigné pour l'hôte de `APP_URL`, sans jamais en écraser un.

**Premier démarrage**, depuis le dossier du dépôt, `.env` rempli (§9) :

```sh
docker compose -f compose.prod.yaml build
# Certificat : autosigné pour une répétition ; Let's Encrypt sur le serveur (story 6.5).
docker compose -f compose.prod.yaml run --rm --no-deps nginx sav-selfsigned-cert
# Les migrations ne sont jamais automatiques (§12) ; une configuration refusée s'affiche ici.
docker compose -f compose.prod.yaml run --rm app php artisan migrate --force
docker compose -f compose.prod.yaml up -d --wait --wait-timeout 180
docker compose -f compose.prod.yaml exec app php artisan sav:create-admin
```

Sur un poste de développement, `.env` appartient à `compose.yaml` : ajouter `--env-file .env.prod-local` à chaque commande, avec `SAV_ENV_FILE=.env.prod-local` dans ce fichier.

Une configuration refusée ne démarre pas : avec la politique de redémarrage, chaque conteneur PHP se relance avec le délai croissant de Docker et redit le nom de la variable dans ses journaux ; `app` n'est jamais saine et, sur une pile arrêtée, aucun port ne s'ouvre. L'étape `migrate` du premier démarrage l'affiche une fois dans le terminal ; `--wait-timeout` évite d'attendre sans fin.

## 8. Environnement VPS

Base recommandée :
- Ubuntu 24.04 LTS.
- 2 vCPU.
- 4 Go RAM.
- 60 Go SSD/NVMe.
- Nom de domaine et certificat HTTPS.

Prévoir une montée en capacité vers 4 vCPU et 8 Go RAM si l'usage réel le nécessite.

**Mise en ligne (Q80) :** sous-domaine dédié fourni par le responsable ; certificat Let's Encrypt renouvelé automatiquement par certbot, lancé à la demande ; ports 80 (validation et redirection) et 443 seulement, plus SSH par clé ; aucun filtre d'adresse IP ; pas de préproduction, la pile de production démarrée en local sert de répétition. Recette avec le bot de test, puis ouverture sur une base vide.

## 9. Variables de configuration

Fournir un fichier `.env.example` sans secret réel. Prévoir au minimum :
- APP_ENV, APP_KEY, APP_URL.
- paramètres PostgreSQL.
- paramètres Redis.
- paramètres de queue.
- paramètres Reverb : `BROADCAST_CONNECTION=reverb`, `REVERB_APP_ID`, `REVERB_APP_KEY`, `REVERB_APP_SECRET` (vides dans `.env.example`, générés au premier démarrage en développement), `REVERB_HOST`, `REVERB_PORT`, `REVERB_SCHEME` (adresse vue par l'application), `REVERB_SERVER_HOST`, `REVERB_SERVER_PORT` (écoute du serveur), `REVERB_PUBLIC_PORT` et `VITE_REVERB_APP_KEY`, `VITE_REVERB_HOST`, `VITE_REVERB_PORT`, `VITE_REVERB_SCHEME` (adresse vue par le navigateur) (Q49).
- adresse publique de base des webhooks Telegram : `TELEGRAM_WEBHOOK_BASE_URL` (vide : `APP_URL`). Le webhook de chaque bot est `{base}/webhooks/telegram/{id du bot}` ; le secret webhook est propre à chaque bot, chiffré en base (`telegram_bots.webhook_secret`), jamais en configuration (Q37).
- fuseau horaire de l'application : `APP_TIMEZONE=UTC` pour le stockage et `APP_DISPLAY_TIMEZONE=Indian/Antananarivo` pour l'affichage (R20, Q16).
- chemin de stockage privé des pièces jointes : `ATTACHMENT_STORAGE_PATH` (vide : `storage/app/attachments`, hors du dossier public) (Q47).
- taille maximale des pièces jointes : `ATTACHMENT_MAX_SIZE_MB=20` (R29). Les réglages PHP `upload_max_filesize` et `post_max_size` (25 Mo, `docker/app/php.ini`) et la taille de requête du serveur web de production restent au-dessus de cette limite, pour que le serveur réponde lui-même « Le fichier dépasse 20 Mo. » (Q48).
- préfixe des numéros de ticket : `TICKET_NUMBER_PREFIX=SAV` (R28).

Ne jamais versionner le fichier `.env` de production.

**Production (Q80) :** le modèle est `docker/prod/env.example` (secrets vides, commandes pour les générer) ; l'exploitant le copie en `.env`. `compose.prod.yaml` fixe et fait primer les hôtes, les pilotes, `DB_DATABASE` et `DB_USERNAME` (`sav`), `BROADCAST_CONNECTION`, `REVERB_HOST/PORT/SCHEME`, `SESSION_SECURE_COOKIE`, `SESSION_ENCRYPT`, `LOG_CHANNEL=stderr`, `LOG_LEVEL=info`, `APP_TIMEZONE` et le dossier des pièces jointes (volume `attachments`). `APP_URL` et `REVERB_APP_KEY` sont inscrites dans les assets : les changer impose de reconstruire les images. Ce sont les seuls arguments de construction.

`SAV_QUEUE_TELEGRAM_PROCESSES` et `SAV_QUEUE_DEFAULT_PROCESSES` fixent le nombre de conteneurs des deux workers (§7, Q82).

**Sauvegardes (Q81) :** `RESTIC_REPOSITORY` (destination) et `RESTIC_PASSWORD` (clé de chiffrement, `openssl rand -base64 32`), plus `AWS_ACCESS_KEY_ID` et `AWS_SECRET_ACCESS_KEY` pour un stockage S3 ; vides dans le modèle. Ils ne sont pas exigés au démarrage : la pile tourne sans, et `sav:health` reste en défaut. `compose.prod.yaml` les vide dans tous les services sauf `scheduler`, et fixe dans celui-ci `TZ=Indian/Antananarivo` (jours de la rétention) et `RESTIC_CACHE_DIR`. Une valeur qui contient `$` s'écrit entre apostrophes.

**Réglages refusés (Q80) :** chaque conteneur PHP lance `php artisan sav:check-config` avant de démarrer, et s'arrête, avec un code non nul et le nom des variables en cause, sans aucune valeur, si :
- l'une de ces variables est vide : `APP_KEY`, `APP_URL`, `DB_HOST`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD`, `REDIS_HOST`, `REVERB_APP_ID`, `REVERB_APP_KEY`, `REVERB_APP_SECRET`, `REVERB_HOST` ;
- `APP_ENV` n'est pas `production`, ou `APP_DEBUG` est actif ;
- `APP_URL` n'est pas en `https://` ;
- le cookie de session n'est pas `Secure`, ou la session n'est pas chiffrée.

Au démarrage, Nginx attend que `app` soit sain : une pile arrêtée dont la configuration est refusée n'ouvre aucun port. Sur une pile déjà en marche, Nginx reste en service et ne répond aux pages que par des erreurs tant que `app` est arrêtée. `DB_PASSWORD`, `APP_URL` et `REVERB_APP_KEY`, dont Docker Compose a besoin, sont refusées vides par lui, avant tout conteneur.

## 10. Sécurité

- HTTPS obligatoire.
- Accès PostgreSQL et Redis limité au réseau interne Docker.
- Tokens de bots chiffrés en base.
- Secret webhook vérifié.
- Sessions protégées.
- Validation serveur de toutes les entrées.
- Contrôle des droits sur chaque lecture et écriture.
- Protection contre les tentatives répétées de connexion : 5 essais par minute (Q05).
- Mots de passe d'au moins 12 caractères en production, avec majuscules, minuscules, chiffres et symboles, sans appel à un service externe de vérification des fuites (Q31).
- Aucun compte par défaut : le premier administrateur se crée avec `php artisan sav:create-admin` (Q32).
- Fermeture immédiate des sessions et des canaux temps réel d'un compte désactivé (R30).
- Pièces jointes hors dossier public.
- Vérification du type et de la taille des fichiers, sur leur contenu.
- Aperçu en ligne réservé aux images JPEG, PNG, WebP et GIF, par la route contrôlée du téléchargement ; tout autre fichier est servi en téléchargement (Q42).
- Fichier reçu : type lu dans le contenu, taille vérifiée pendant le téléchargement ; téléchargement en `application/octet-stream` sous le nom d'origine nettoyé, avec `X-Content-Type-Options: nosniff` et `Cache-Control: private, no-store` ; l'adresse de téléchargement de Telegram, qui contient le token, n'est jamais enregistrée, journalisée ni renvoyée au navigateur (Q47).
- Fichier envoyé : taille vérifiée avant toute écriture sur le disque, type lu dans le contenu par `finfo` dans une liste fermée (jamais l'extension ni le type annoncé par le navigateur), stocké sous un nom `uuid` sans extension, envoyé à Telegram sous le nom d'origine nettoyé ; ni le contenu, ni le nom, ni la légende, ni l'identifiant de fichier Telegram dans les journaux ; une note interne ne porte jamais de fichier (Q48).
- Logs sans tokens ni secrets.
- Sauvegardes hors du VPS, chiffrées avant l'envoi (Q81). Les mots de passe ne passent à `restic`, `pg_dump` et `pg_restore` que par l'environnement ; `sav:backup` et `sav:restore` n'affichent et ne journalisent que des phrases fixes, une étape et un code, jamais la sortie d'un outil. La clé de chiffrement et les secrets du stockage sont dans le `.env` du serveur, avec une copie dans le gestionnaire de mots de passe, à côté d'`APP_KEY` ; le `.env` n'est pas dans la sauvegarde. SFTP : clé privée `/backup/ssh/id_ed25519` (lisible par son seul propriétaire) et empreinte du serveur dans `/backup/ssh/known_hosts` ; un serveur inconnu est refusé.
- Secrets de production générés sur le serveur, dans un `.env` lisible par son seul propriétaire, copiés dans le gestionnaire de mots de passe du responsable ; jamais par Git, GitHub ou un agent IA (Q80).

## 11. Sauvegardes et exploitation

- Sauvegarde quotidienne PostgreSQL.
- Sauvegarde des fichiers privés.
- Copie des sauvegardes vers un stockage externe.
- Politique de rétention documentée.
- Test de restauration régulier.
- Logs applicatifs avec rotation.
- Vérification de l'état des workers, du scheduler, de Reverb, PostgreSQL et Redis.

**Sauvegardes (Q81) :** chaque nuit à 02:00, heure de Madagascar, le scheduler lance `sav:backup` : `pg_dump` puis pièces jointes, dans un seul instantané chiffré par `restic`, vers un stockage S3 ou SFTP d'un autre fournisseur. `restic`, le client PostgreSQL 18 et `ssh` sont dans l'image de l'application : ni service ni image de plus. Rétention : 7 quotidiennes, 4 hebdomadaires, 3 mensuelles, en jours de Madagascar (14 sauvegardes au plus). La clé de chiffrement et `APP_KEY` sont gardées hors du serveur. Restauration de contrôle avant l'ouverture, puis tous les trois mois, sur une pile isolée de Telegram.

**Commandes,** depuis le dossier du dépôt, avec `P="docker compose -f compose.prod.yaml"` :

```sh
# Une seule fois, après avoir rempli les réglages (§9). Jamais automatique.
$P run --rm scheduler restic init
$P up -d --wait                                  # les services lisent les réglages
# Sauvegarde à la demande ; le code 0 est le seul succès.
$P exec scheduler php artisan sav:backup
# Liste des sauvegardes.
$P run --rm scheduler restic snapshots
```

**Stockage SFTP,** avant `restic init` (la clé et `known_hosts` restent sur le volume `/backup`) :

```sh
$P run --rm scheduler sh -c 'mkdir -p -m 700 /backup/ssh && ssh-keygen -t ed25519 -N "" -f /backup/ssh/id_ed25519'
$P run --rm scheduler cat /backup/ssh/id_ed25519.pub   # à déclarer chez le fournisseur
$P run --rm scheduler sh -c 'ssh-keyscan -p 22 HOTE >> /backup/ssh/known_hosts'
$P run --rm scheduler ssh-keygen -lf /backup/ssh/known_hosts   # comparer à l'empreinte donnée par le fournisseur
```

**Sauvegarde (Q81) :** la destination et la clé sont vérifiées avant l'export de la base. Des fichiers non lus donnent un instantané incomplet, supprimé aussitôt. Après un échec, aucun nettoyage. Un passage manqué n'est pas rattrapé. Phrases affichées et journalisées :
- « Sauvegarde faite. » ; « Sauvegarde faite, nettoyage en échec. » (la sauvegarde compte comme réussie) ;
- « Une sauvegarde est déjà en cours. » ;
- « La clé de chiffrement est fausse. » ;
- « Sauvegarde impossible, réglages vides : … » ;
- « Sauvegarde en échec à l'étape « … » (code N). » ou « (délai dépassé) ». Codes de `restic` : 3, des fichiers n'ont pas été lus ; 10, dépôt absent (`restic init`) ; 11, dépôt verrouillé.

**Restauration (Q81),** sur une pile neuve ou existante, avec la même `APP_KEY` (sinon les tokens des bots sont à saisir de nouveau) :

```sh
$P stop nginx app queue-default queue-telegram scheduler reverb
$P run --rm scheduler restic snapshots            # choisir l'identifiant
$P run --rm scheduler php artisan sav:restore <identifiant>   # --overwrite si la base a des données
$P run --rm app php artisan migrate --force       # sauvegarde plus ancienne que le code
$P up -d --wait
# Puis « Vérifier la connexion » sur chaque bot, et une nouvelle sauvegarde.
$P exec scheduler php artisan sav:backup
```

- Un service arrêté à la main ne repart pas seul : le `up` les relance.
- `sav:restore` prépare la base à côté (`sav_restore`), y passe les réponses `pending` en « Envoi incertain », vide les deux bases Redis, puis l'échange avec la base en service en une seule transaction. Interrompue, elle se relance sans risque. Les fichiers présents sont réécrits, les fichiers en plus gardés.
- Le vidage de Redis efface aussi la date de la dernière sauvegarde : `sav:health` reste en défaut jusqu'à la suivante. `cache:clear` et `optimize:clear` l'effacent de même.
- Refus : « La base contient déjà des données. Relancez avec --overwrite pour la remplacer. » (la base a au moins une table, même sans ligne) ; « Arrêtez d'abord les services : la base est utilisée. » ; « Identifiant de sauvegarde invalide. » ; « Sauvegarde introuvable. » ; « La clé de chiffrement est fausse. ».
- Une seule restauration à la fois : une seconde est refusée avant tout changement, avec « Une restauration est déjà en cours. » (Q81).
- « Restauration en échec à l'étape « … » » : la base en service n'a pas été modifiée. Un code 11 signale un verrou abandonné dans le dépôt : `$P run --rm scheduler restic unlock`, puis relancer.
- Les messages reçus depuis la sauvegarde ne reviennent pas ; ils restent lisibles dans Telegram.
- **Pile de contrôle :** vider `RESTIC_REPOSITORY` après la restauration et avant `up`, pour que son scheduler ne sauvegarde pas dans le vrai dépôt.

**Reprise et contrôle (Q82) :** Redis écrit ses files sur le disque (§7). Ni alerte automatique ni Horizon en V1 : le responsable lance `sav:health` chaque semaine et en cas de doute. En production, chaque commande `php artisan` se lance par `docker compose -f compose.prod.yaml exec app …`, sauf `sav:backup` et `sav:restore` : elles passent par `scheduler`, seul à recevoir les réglages de sauvegarde (Q81).

- **Reprise automatique :** toutes les 5 minutes, le scheduler lance `sav:requeue-lost-work`, qui remet en file les updates `received`, les chats ayant une réponse `pending` et les pièces jointes `pending` de plus de 10 minutes (âge compté depuis la réception, la dernière modification de la réponse ou l'enregistrement de la pièce jointe). Elle journalise des nombres, seulement s'il y a quelque chose. Redis indisponible : rien ne change, le passage suivant reprend. Aucun scheduler en développement.
- **Rejeu :** `sav:retry-failed-updates` (§4).
- **Contrôle :** `sav:health` affiche une ligne par composant (base, Redis, Reverb, `queue-telegram`, `queue-default`, scheduler, sauvegarde, disque, échecs) et sort avec un code non nul au moindre défaut. Sa ligne « Sauvegarde » donne la date de la dernière réussite, en défaut si elle a plus de 26 h, s'il n'y en a aucune, ou si une sauvegarde a échoué depuis (Q81). Elle n'affiche jamais le message d'une erreur.
  - Signes de vie, écrits dans le cache : un worker est signalé après 120 s sans tour de boucle, le scheduler après 180 s ; il faut donc une minute après un démarrage. Seul un service sans aucun processus actif est signalé, pas un processus sur deux.
  - Redis indisponible : les workers et le scheduler sont « non vérifié » ; base indisponible : les échecs aussi.
  - Disque : celui des pièces jointes, défaut au-delà de 80 %.
  - Échecs : les updates `failed`, plus les lignes de `failed_jobs` autres que le traitement d'un update. Après les avoir lues, `php artisan queue:flush` les efface ; `queue:retry` est sans danger, les jobs ignorant un travail déjà fini.
- **Journaux :** sortie standard des conteneurs, niveau `info`, 5 fichiers de 10 Mo au plus par conteneur (pilote `json-file`), soit 10 fichiers pour les 2 conteneurs `queue-telegram`. Une erreur SQL n'y laisse que sa classe, son SQLSTATE, le fichier et la ligne : ni requête, ni valeurs.

## 12. Déploiement d'une version

1. Récupérer la version validée du code.
2. Construire les assets Vue.
3. Installer les dépendances de production.
4. Exécuter les migrations après sauvegarde.
5. Vider et reconstruire les caches Laravel.
6. Redémarrer les workers et Reverb.
7. Vérifier la connexion, les webhooks et l'envoi Telegram.
8. Garder une procédure de retour à la version précédente.

**Précisions (Q83) :** le responsable lance la mise à jour par une commande sur le serveur, avec une version de `main` dont la vérification est verte ; l'image est construite sur le serveur, avant la page de maintenance. Une étape en échec remet la version précédente en service. Le retour arrière ne touche pas la base : une migration reste lisible par la version d'avant, sinon on restaure la sauvegarde préalable. Le guide `docs/08-exploitation.md` (story 6.4) décrit ces opérations.

À la première installation, créer le premier administrateur avec `php artisan sav:create-admin` (Q32).

## 13. Dépôt et intégration continue (Q08)

- Dépôt distant : `https://github.com/tojoeugene/lantiban-sav`.
- Une branche par story, fusionnée dans `main` par pull request.
- GitHub Actions exécute à chaque push et pull request : tests Pest (avec PostgreSQL et Redis), Pint, Larastan, ESLint, `vue-tsc` et la compilation Vite.
- Un second travail du même workflow construit les deux images de production avec des arguments factices, et échoue si l'image `app` s'exécute en root ou contient un `.env`, `.git`, `docs`, `_bmad-output`, `node_modules` ou `vendor/pestphp` (Q80). Aucune image n'est publiée.
- Une story n'est terminée que si cette vérification passe.
- Validation de la fusion dans `main` : les agents IA de l'équipe peuvent fusionner eux-mêmes, **uniquement si la vérification automatique passe** (Q08). Aucune fusion avec une vérification en échec ou en cours.

## 14. Limites de conception

- Pas de microservices.
- Pas de Kubernetes.
- Pas de GraphQL.
- Pas de moteur de recherche externe.
- Pas de Kafka ou RabbitMQ.
- Pas de second backend JavaScript.
- Pas de stockage public des pièces jointes.
