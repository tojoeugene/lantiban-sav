# 04 — Données et relations

Ce document donne le modèle fonctionnel minimal à mettre en base. Les noms peuvent être adaptés aux conventions Laravel, mais les informations et relations doivent être conservées.

## 1. Principes

- PostgreSQL.
- Migrations Laravel pour toutes les tables.
- Clés étrangères et contraintes d'unicité.
- Dates enregistrées en UTC.
- Identifiants Telegram numériques conservés en BIGINT.
- Clés primaires entières (`bigint` auto-incrémenté), utilisées aussi dans les URL et les canaux temps réel ; la protection repose sur le contrôle des droits, pas sur des identifiants opaques. Pas d'UUID en V1 (Q28).
- Pas de suppression en cascade qui ferait perdre l'historique des messages ou des tickets.
- Les secrets Telegram sont chiffrés avec les mécanismes Laravel.

## 2. Tables

### Utilisateurs et équipes

**users**
- id
- name
- email
- password
- role_id
- is_active
- timestamps

**roles**
- id
- name : admin, supervisor, agent, intervenant, observer (`intervenant` : Q21)

Les permissions de chaque rôle ne sont pas stockées en base en V1. Elles sont définies dans une table de correspondance unique dans le code (R17, Q03).

**teams**
- id
- name
- description nullable
- timestamps

**team_members**
- id
- team_id
- user_id
- timestamps
- contrainte unique team_id + user_id

### Bots et données Telegram

**telegram_bots**
- id
- name
- telegram_bot_id
- username nullable
- token_encrypted
- webhook_secret nullable : propre au bot, régénéré à chaque déclaration du webhook, nul tant qu'aucun webhook n'a été accepté (Q37)
- default_team_id : équipe par défaut des nouvelles conversations (R26, Q02)
- status : connected, webhook_error, token_rejected, webhook_not_configured (Q37)
- token_registered_at nullable (Q37)
- status_checked_at nullable (Q37)
- webhook_last_error_at nullable (Q37)
- timestamps

**telegram_updates**
- id
- telegram_bot_id
- update_id
- update_type
- payload JSONB
- status : received, processed, failed, ignored (`ignored` pour les updates hors V1, par exemple `channel_post`, Q11)
- attempts
- error_message nullable
- received_at
- processed_at nullable
- contrainte unique telegram_bot_id + update_id

**telegram_chats**
- id
- telegram_bot_id
- telegram_chat_id BIGINT
- type : private, group, supergroup, channel
- title nullable
- username nullable
- is_forum
- timestamps
- contrainte unique telegram_bot_id + telegram_chat_id

**telegram_participants**
- id
- telegram_user_id BIGINT unique
- username nullable
- first_name nullable
- last_name nullable
- language_code nullable : conservé quand un update ne le fournit pas (Q39)
- is_bot
- updated_from_telegram_at nullable
- timestamps

**telegram_chat_members**
- id
- telegram_chat_id
- telegram_participant_id
- status nullable : statut Telegram, creator, administrator, member, restricted, left, kicked (Q34, Q39)
- joined_at nullable : date Telegram de l'arrivée vue par l'application ; vide si le membre a été vu en écrivant (Q39)
- left_at nullable : date Telegram du départ ou de l'exclusion ; vide tant que le membre est présent (Q34, Q39)
- contrainte unique telegram_chat_id + telegram_participant_id

Le bot est un participant (`is_bot`) : sa présence dans un chat est sa ligne de `telegram_chat_members`, tenue à jour par les updates `my_chat_member` ; les autres membres le sont par les messages qu'ils écrivent, les messages de service d'arrivée et de départ et les updates `chat_member`, que Telegram ne livre que pour les chats où le bot est administrateur. Un message de service d'arrivée donne `member`, un message de départ `left` ; leur auteur n'est pas enregistré comme membre ; un événement plus ancien que la date enregistrée ne change rien, et à date égale un message de service ne remplace pas un `my_chat_member` ou `chat_member` (Q34, Q39).

### Clients

**customers**
- id
- name
- email nullable
- phone nullable
- notes nullable
- timestamps

**customer_identities**
- id
- customer_id
- telegram_participant_id
- timestamps
- contrainte unique customer_id + telegram_participant_id

Un participant Telegram peut exister sans fiche client. Ne pas créer automatiquement une fiche client complète à partir d'un simple message.

`name` obligatoire (255 caractères au plus, sans unicité), `email` au format d'une adresse, `phone` 50 caractères au plus, `notes` 4 096 caractères au plus. Une identité peut être liée à plusieurs fiches ; un lien se retire (ligne supprimée de `customer_identities`, action inscrite à l'historique) ; une fiche n'est jamais supprimée en V1 (Q50). Deux liaisons identiques simultanées n'enregistrent qu'une ligne (contrainte d'unicité) ; un index sur `messages (sender_participant_id, conversation_id)` sert les conversations liées d'une fiche (Q54).

### Conversations et messages

**conversations**
- id
- telegram_chat_id
- telegram_message_thread_id nullable : sujet d'un groupe à sujets ; vide pour une discussion privée, un groupe sans sujets et le sujet « Général » (Q38, Q39)
- topic_name nullable : nom du sujet, quand Telegram le fournit (Q36, Q39)
- team_id nullable
- assigned_user_id nullable
- status : open, closed (R25)
- priority : low, normal, high, urgent ; normal par défaut (R25)
- unread_count (R27)
- last_message_at nullable : date du dernier message entrant ou de la dernière réponse enregistrée ; une note ne la change pas (Q41, Q43)
- timestamps
- contrainte unique telegram_chat_id + telegram_message_thread_id, avec traitement correct des valeurs nulles

**messages**
- id
- conversation_id
- telegram_chat_id : chat Telegram de la conversation, porte l'unicité du message dans son chat (Q38)
- telegram_message_id nullable
- sender_participant_id nullable
- sender_user_id nullable
- direction : incoming, outgoing, internal
- message_type : `text`, `photo`, `document`, `video`, `audio`, `voice`, `video_note`, `animation`, `sticker`, `location`, `venue`, `contact`, `poll`, `dice`, `unsupported` pour tout autre contenu (Q40)
- content nullable : le texte, sinon la légende ; vide pour un message sans l'un ni l'autre (Q40). Une réponse avec fichier a pour type `photo` ou `document`, selon la façon dont elle part, et son texte (1 024 caractères au plus) est la légende, éventuellement vide (Q48)
- reply_to_message_id nullable
- telegram_date nullable
- edited_at nullable : date Telegram de la dernière modification (R13) ; une modification ne remplace que `content` et `edited_at` (Q35, Q40)
- send_status nullable : pending, sent, failed
- send_attempted_at nullable : date du premier appel à Telegram ; un envoi repris avec cette date renseignée n'est pas renvoyé (Q27)
- error_message nullable : pour un envoi refusé, la description d'origine de Telegram ; l'interface affiche un texte français (Q41) ; vide pour un envoi incertain (Q45)
- send_failure nullable : motif d'un envoi en échec, qui choisit le texte français : `bot_blocked`, `chat_not_found`, `refused`, `uncertain`, `unreachable` (Q45), et `file_missing` quand le fichier joint n'est plus sur le disque au moment de l'envoi (Q48)
- raw_payload JSONB nullable : l'objet message tel que reçu à l'enregistrement, inchangé par une modification (Q40)
- timestamps
- contrainte unique telegram_chat_id + telegram_message_id (Q38) ; les valeurs nulles restent distinctes : notes internes et réponses en attente

Les messages internes ont direction = internal et ne sont jamais envoyés à Telegram : type `text`, contenu de 4 096 caractères au plus, `sender_user_id` renseigné, sans `send_status`, `telegram_message_id` ni `telegram_date` (Q46). Les réponses rédigées par les agents ont sender_user_id renseigné.

Ordre d'une conversation : `telegram_date`, sinon `created_at` (note interne, réponse en attente), puis `id` ; un index sur (`conversation_id`, cette date, `id`) sert le fil et le dernier message de la liste (Q44).

Une réponse confirmée par Telegram reçoit `telegram_message_id` et `telegram_date` de la réponse de Telegram. Un index partiel sur (`telegram_chat_id`, `id`) des réponses `outgoing` en attente sert la file d'envoi par chat (Q45).

**attachments**
- id
- message_id
- telegram_file_id nullable
- storage_path nullable
- original_name nullable
- mime_type nullable
- size nullable
- status : pending, stored, too_large, unsupported, failed (R29)
- error_message nullable : description du dernier échec de récupération, sans adresse, token, identifiant ni chemin de fichier Telegram ; jamais affichée (Q47)
- timestamps

Un message reçu de type `photo`, `document`, `video`, `audio`, `voice`, `video_note`, `animation` ou `sticker` a au plus une pièce jointe, créée `pending` avec `telegram_file_id` et, quand Telegram les fournit, `original_name`, `mime_type` et `size` ; d'une photo, seule la plus grande taille est gardée. `storage_path` reste vide jusqu'au téléchargement (Lot 3, R29). Un fichier envoyé par un agent est la pièce jointe de sa réponse, stockée avant l'envoi au statut `stored` ; une réponse porte au plus un fichier et une note aucun (Q42). Un message de type fichier sans identifiant de fichier exploitable est enregistré avec son type mais sans pièce jointe ; pour une photo, on retient la plus grande surface, et à surface égale la dernière taille ; seules les valeurs de type chaîne ou entier sont conservées pour le nom, le type MIME et la taille (Q40).

Au passage à `stored`, `storage_path` reçoit le chemin `{année}/{mois}/{uuid}` sur le disque privé `attachments`, sans nom d'origine ; `mime_type` et `size` sont remplacés par le type lu dans le contenu du fichier stocké et par sa taille réelle. `too_large` et `failed` ne stockent aucun fichier. Le statut `unsupported` n'est attribué par aucun traitement en V1 (Q47).

Un fichier envoyé par un agent est écrit sur le disque privé avant la transaction qui enregistre la réponse et sa pièce jointe `stored` (`storage_path`, nom d'origine, type lu dans le contenu, taille réelle, `telegram_file_id` vide) ; si la transaction échoue, le fichier est effacé. Quand Telegram accepte l'envoi, `telegram_file_id` reçoit l'identifiant de fichier renvoyé, celui de la plus grande taille pour une photo (Q48).

### Tickets

**tickets**
- id
- ticket_number unique, format `<préfixe>-<numéro sur 6 chiffres>` (R28)
- customer_id nullable
- conversation_id nullable
- title
- description nullable
- status : new, open, pending, resolved, closed
- priority : low, normal, high, urgent
- team_id nullable
- assigned_user_id nullable
- created_by : le demandeur ; le ticket reste dans son périmètre (R17, Q25)
- due_at nullable : échéance (type `date`), « en retard » calculé, jamais stocké, à partir de 00:00 le lendemain dans le fuseau d'affichage (R15, Q23, Q29)
- resolved_at nullable : renseigné au passage à « Résolu », effacé au retour à nouveau, ouvert ou en attente (Q52)
- closed_at nullable : renseigné au passage à « Fermé », effacé au retour à nouveau, ouvert ou en attente (Q52) et au passage à « Résolu » (Q57)
- timestamps

`title` obligatoire, 200 caractères au plus ; `description` 10 000 caractères au plus ; `team_id` obligatoire à la création ; le numéro vient d'une séquence PostgreSQL lue dans la transaction de création, et une création annulée laisse un trou dans la suite (Q51). Une seule séquence (`ticket_number_seq`) sert tous les préfixes ; `ticket_number` garde le préfixe en vigueur à la création ; un ticket créé « Résolu » reçoit `resolved_at`, créé « Fermé » seulement `closed_at` ; `team_id` et `assigned_user_id` ne sont écrits que par le service d'affectation (Q55).

**ticket_messages**
- id
- ticket_id
- message_id
- contrainte unique ticket_id + message_id
- un même message peut figurer dans plusieurs tickets (Q19)
- le message doit appartenir à la conversation du ticket (`tickets.conversation_id`), vérifié par le serveur ; aucun message pour un ticket sans conversation (R31, Q18, Q20)
- seulement des messages `incoming` ou `outgoing`, jamais `internal` ; une ligne n'est jamais supprimée en V1 (Q51)
- écrite par une seule classe du module Tickets, dans la transaction de la création ou de l'ajout, qui revérifie la conversation du ticket et celle de chaque message ; un lien déjà présent est ignoré grâce à la contrainte unique ; index sur `message_id` pour les pastilles du fil (Q56)

**ticket_comments** (Q24)
- id
- ticket_id
- user_id
- body
- timestamps

Commentaires internes du ticket, jamais envoyés à Telegram (R32). Les mentions internes d'un commentaire suivent R18 et créent une notification.

`body` : texte de 1 à 4 096 caractères ; un commentaire n'est ni modifié ni supprimé en V1 (Q52). La table n'a ni direction, ni statut d'envoi, ni identifiant Telegram ; `ticket_id` et `user_id` sont des clés étrangères (sans suppression en cascade), index sur `(ticket_id, id)` pour le fil ; écrire un commentaire ne touche pas `tickets.updated_at` (Q58).

**ticket_assignments**
- id
- ticket_id
- team_id nullable
- user_id nullable
- assigned_by
- assigned_at
- unassigned_at nullable

**conversation_assignments** (Q09)
- id
- conversation_id
- team_id nullable
- user_id nullable
- assigned_by
- assigned_at
- unassigned_at nullable

Les deux tables d'affectation ont la même structure et sont alimentées par un seul service d'affectation partagé (`app/Domain/Assignments`). Chaque affectation est aussi enregistrée dans `activity_logs` (F18). La création d'un ticket écrit sa première ligne `ticket_assignments`, même sans responsable (`user_id` vide), avec le créateur dans `assigned_by` (Q55).

Une seule ligne est ouverte (`unassigned_at` vide) par élément ; une réaffectation la clôt et en ouvre une autre. L'équipe par défaut posée à la réception n'écrit pas de ligne `conversation_assignments` (Q61). Pour les conversations, un index unique partiel sur `conversation_id` (lignes où `unassigned_at` est vide) le garantit en base ; la ligne close et la nouvelle portent la même date (Q70). Le même index existe sur `ticket_id` pour les tickets (Q71).

### Tags, mentions et suivi

**tags**
- id
- name unique
- color nullable
- timestamps

**taggables**
- tag_id
- taggable_type
- taggable_id
- contrainte unique tag_id + taggable_type + taggable_id

Le serveur doit vérifier que l'objet ciblé existe et que l'utilisateur a le droit de le modifier.

`name` : 50 caractères au plus, unique sans tenir compte de la casse ; `color` reste vide en V1 ; supprimer un tag supprime ses lignes de `taggables`, jamais un élément (Q66).

**message_mentions**
- id
- message_id nullable (Q64)
- ticket_comment_id nullable : commentaire de ticket qui porte la mention (Q64)
- mentioned_user_id nullable
- mentioned_telegram_user_id nullable
- mention_type : internal, telegram
- offset nullable
- length nullable
- timestamps
- contrainte : exactement un de message_id et ticket_comment_id (Q64)

`offset` et `length` sont en unités UTF-16. Une mention interne renseigne `mentioned_user_id` (Q64), une mention Telegram `mentioned_telegram_user_id`, l'identifiant numérique Telegram en BIGINT (Q65). La base impose le compte qui correspond au type, une position positive ou nulle, une longueur positive et une seule mention par position d'un même texte ; une mention `telegram` ne se rattache qu'à un message (Q74). Le texte à la position d'une mention `telegram` dit sa forme : s'il commence par `@`, c'est un nom d'utilisateur ; sinon, un nom envoyé en `text_mention` (Q75).

**notifications**
- id
- user_id
- event_id UUID : événement d'origine ; contrainte unique user_id + event_id (Q72)
- type
- data JSONB : identifiants et valeurs d'enum seulement, jamais un texte, un titre ni un nom (Q62)
- read_at nullable
- timestamps

Un même événement ne crée qu'une notification par destinataire ; aucune n'est supprimée en V1 (Q62). `type` : `conversation.assigned`, `conversation.unassigned`, `ticket.assigned`, `ticket.unassigned`, `ticket.status_changed`. `data` porte `conversation_id` ou `ticket_id`, `by_user_id` et, pour un statut, `from` et `to`. Index sur `(user_id, id)`, et index partiel sur `user_id` pour les non lues (Q72). Une mention ajoute les types `conversation.mentioned` et `ticket.mentioned`, sans l'identifiant de la note ni du commentaire (Q74).

**activity_logs**
- id
- user_id nullable
- action
- subject_type
- subject_id
- details JSONB nullable
- created_at

Noms d'action `<sujet>.<verbe_au_passé>` ; une réponse donne `message.sent` à son enregistrement et `message.retried` à sa relance, avec la conversation dans `details`, jamais le texte du message. Aucune ligne n'est modifiée ni supprimée (R21, Q45). Une note donne `message.note_added` (sujet : la note, la conversation dans `details`) ; un changement de statut ou de priorité donne `conversation.closed`, `conversation.reopened` ou `conversation.priority_changed` (sujet : la conversation, `details` = `{"from": …, "to": …}`, valeurs des enums) ; une valeur déjà en place et la réouverture automatique par un message entrant n'écrivent aucune ligne (Q46).

Un ticket donne `ticket.created`, `ticket.assigned` (service d'affectation), `ticket.updated` (champs modifiés, avec ancienne et nouvelle valeur pour la priorité, l'échéance et le client, jamais le texte du titre ni de la description), `ticket.status_changed` (`{"from": …, "to": …}`), `ticket.messages_added` (identifiants des messages) et `ticket.comment_added` (identifiant du commentaire, jamais son texte) (Q51, Q52) ; `ticket.created` n'a pas de détail, `ticket.assigned` porte `{"team_id": …, "user_id": …}` (Q55) ; depuis des messages, `ticket.created` porte `{"message_ids": […]}`, et `ticket.messages_added` ne porte que les messages réellement ajoutés, aucun ajout n'écrivant rien (Q56). `ticket.updated` s'écrit une fois par enregistrement : `{"fields": [...]}` (colonnes modifiées dans l'ordre `title`, `description`, `priority`, `due_at`, `customer_id`), plus `{"from": …, "to": …}` sous `priority`, `due_at` et `customer_id` quand ils changent ; une modification sans changement n'écrit rien (Q57). `ticket.comment_added` a le ticket pour sujet et `{"comment_id": …}` pour seul détail (Q58). Une fiche client donne `customer.created`, `customer.updated`, `customer.identity_linked` et `customer.identity_unlinked` (Q50) : sujet la fiche ; `customer.updated` porte les noms des champs modifiés (`{"fields": ["phone"]}`), jamais leurs valeurs, et une modification sans changement n'écrit rien ; un lien porte `{"participant_id": …}` (Q54).

Une affectation donne `conversation.assigned` ou `ticket.assigned` avec `{"team_id": …, "user_id": …}` et, pour un changement, `"from": {"team_id": …, "user_id": …}` (Q61) ; `from` est absent si l'élément n'avait ni équipe ni responsable (Q70). Un tag ajouté ou retiré donne `<sujet>.tag_added` ou `<sujet>.tag_removed`, avec l'identifiant et le nom du tag (Q66). Le type `participant` désigne une fiche participant ; une fiche n'affiche que les lignes dont elle est le sujet (Q76).

**canned_responses**
- id
- title : 100 caractères au plus (Q67)
- content : 4 096 caractères au plus (Q67)
- le titre n'est pas unique (Q77)
- created_by
- updated_by nullable
- timestamps

## 3. Relations essentielles

- Un bot reçoit plusieurs updates, chats et messages.
- Un bot a une équipe par défaut.
- Un chat Telegram peut avoir plusieurs participants et plusieurs conversations si des sujets/topics existent.
- Une conversation contient plusieurs messages.
- Un message peut contenir plusieurs pièces jointes.
- Un ticket appartient éventuellement à un client et à une conversation.
- Un ticket peut être lié à plusieurs messages de sa conversation, et un message à plusieurs tickets (Q19).
- Un ticket a plusieurs commentaires internes (Q24) et un demandeur (`created_by`, Q25).
- Un client peut être lié à plusieurs identités Telegram.
- Un participant Telegram peut intervenir dans plusieurs chats.
- Une équipe contient plusieurs utilisateurs.
- Une conversation et un ticket peuvent être affectés à une équipe et à un utilisateur. L'historique des affectations est conservé pour les deux.
- Un tag peut être appliqué à plusieurs types d'objets.

## 4. Points d'attention pour les migrations

1. Vérifier les types exacts des clés étrangères, notamment tous les identifiants Telegram en BIGINT.
2. Prévoir un index sur `conversation_id, telegram_date`.
3. Prévoir un index sur les statuts et les responsables des conversations et tickets, sur `tickets.created_by` (vue « Mes demandes ») et sur `tickets.due_at` (filtre « En retard »).
4. Garantir l'unicité des updates par bot.
5. Garantir l'unicité des identifiants de messages Telegram dans leur chat.
6. Gérer explicitement l'unicité des conversations sans topic et avec topic.
7. Ne pas utiliser un champ `username` comme identifiant stable.
8. Tester les migrations sur une base vide et sur une base contenant des données de test.
9. Ajouter les index et contraintes dans les migrations, pas seulement dans le code PHP.
10. Les noms de colonnes et statuts doivent être définis une fois et réutilisés par le backend et le frontend.
11. Générer le numéro de ticket à partir d'une séquence PostgreSQL, pour qu'aucun doublon ne soit possible en cas de créations simultanées (R28).
