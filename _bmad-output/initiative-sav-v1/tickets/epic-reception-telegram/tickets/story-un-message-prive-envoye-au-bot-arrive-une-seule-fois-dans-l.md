---
id: 2
type: story
title: "Un message privé envoyé au bot arrive une seule fois dans l'équipe par défaut"
parent: epic-reception-telegram
covers: [E02-REQ-09, E02-REQ-10, E02-REQ-11, E02-REQ-12, E02-REQ-13, E02-REQ-14, E02-REQ-15, E02-REQ-16, E02-REQ-17, E02-REQ-19, E02-REQ-20, E02-REQ-21, E02-REQ-22, E02-REQ-23, E02-REQ-24, E02-REQ-25]
invariants: [INV-4, INV-5, INV-6]
context: [_bmad-output/initiative-sav-v1/arch-spine-sav/arch-spine-sav.md, docs/04-donnees-et-relations.md, docs/05-architecture-et-deploiement.md]
after: [1]
refined: true
hitl: false
risk: high
---

# Un message privé envoyé au bot arrive une seule fois dans l'équipe par défaut

## Description

Le webhook propre à chaque bot vérifie son secret, conserve chaque update brut une seule fois et le traite en file Redis : un message privé crée ou rouvre la conversation de la discussion, dans l'équipe par défaut du bot. La commande `telegram:poll` fait passer les updates par le même chemin en développement. Cette story pose la réception (AD-9) que les stories 3 et 4 étendent à d'autres types d'update.

## Requirements

- **E02-REQ-09 — Adresse par bot :** L'application shall recevoir les updates de chaque bot sur l'adresse webhook déclarée pour ce bot par la story 1.
- **E02-REQ-09 — Sans session :** Le webhook shall accepter les requêtes de Telegram sans session ni jeton CSRF.
- **E02-REQ-09 — Secret refusé :** IF l'en-tête `X-Telegram-Bot-Api-Secret-Token` manque ou diffère du secret du bot, THEN le webhook shall répondre 403 sans rien enregistrer.
- **E02-REQ-09 — Bot inconnu :** IF l'adresse vise un bot qui n'existe pas, THEN le webhook shall répondre 404 sans rien enregistrer.
- **E02-REQ-10 — Update enregistré :** WHEN un update valide arrive, l'application shall l'enregistrer avec son bot, son identifiant, son type, son contenu brut et le statut `received`.
- **E02-REQ-10 — Brut jamais journalisé :** L'application shall ne jamais écrire le contenu brut d'un update ni le texte d'un message dans les journaux.
- **E02-REQ-11 — Doublon ignoré :** IF un update déjà enregistré pour ce bot arrive de nouveau, THEN le webhook shall répondre 200 sans créer de ligne ni relancer le traitement.
- **E02-REQ-11 — Unicité en base :** La base shall refuser deux updates d'un même bot avec le même identifiant d'update.
- **E02-REQ-11 — Bots séparés :** WHEN deux bots reçoivent le même identifiant d'update, l'application shall enregistrer et traiter chacun des deux updates.
- **E02-REQ-12 — Traitement en file :** WHEN un nouvel update est enregistré, l'application shall placer son traitement dans la file `telegram-inbound`.
- **E02-REQ-12 — Réponse rapide :** WHEN le webhook a enregistré un update, il shall répondre 200 sans attendre le traitement.
- **E02-REQ-13 — Update mal formé :** IF le corps reçu n'a pas d'`update_id` entier, THEN le webhook shall répondre 422 sans rien enregistrer.
- **E02-REQ-14 — Update traité :** WHEN le traitement d'un update réussit, l'application shall le marquer `processed` avec sa date de traitement.
- **E02-REQ-14 — Échec conservé :** IF le traitement d'un update échoue 3 fois, THEN l'application shall le marquer `failed` avec le nombre de tentatives et le message d'erreur.
- **E02-REQ-14 — Rien de partiel :** IF le traitement d'un update échoue, THEN l'application shall n'enregistrer ni participant, ni chat, ni conversation, ni message de cet update.
- **E02-REQ-15 — Canal ignoré :** IF un update est un `channel_post` ou un `edited_channel_post`, THEN l'application shall le marquer `ignored` sans créer de chat ni de conversation.
- **E02-REQ-15 — Type non traité :** IF un update n'est pas d'un type traité, THEN l'application shall le marquer `ignored` sans créer de conversation.
- **E02-REQ-16 — Même chemin :** WHEN un développeur lance `telegram:poll` pour un bot, la commande shall passer chaque update de `getUpdates` par l'enregistrement utilisé par le webhook.
- **E02-REQ-16 — Reprise :** WHEN `telegram:poll` démarre, la commande shall demander à Telegram les updates qui suivent le dernier update enregistré pour ce bot.
- **E02-REQ-16 — Webhook actif :** IF Telegram refuse `getUpdates` parce qu'un webhook est actif, THEN la commande shall s'arrêter avec un message clair sans supprimer le webhook.
- **E02-REQ-17 — Jamais en production :** IF `telegram:poll` est lancé avec `APP_ENV=production`, THEN la commande shall s'arrêter avec un code d'erreur, sans appeler Telegram.
- **E02-REQ-19 — Message privé :** WHEN un utilisateur envoie un message texte privé au bot, l'application shall enregistrer un message entrant avec son texte et sa date Telegram en UTC.
- **E02-REQ-19 — Auteur :** WHEN un message privé est enregistré, l'application shall le relier au participant retrouvé ou créé par l'identifiant numérique Telegram de l'auteur.
- **E02-REQ-19 — Chat :** WHEN un message privé arrive, l'application shall retrouver ou créer le chat Telegram de ce bot, de type `private`.
- **E02-REQ-19 — Message unique :** La base shall refuser deux messages entrants avec le même identifiant de message Telegram dans un même chat.
- **E02-REQ-20 — Une conversation :** L'application shall rattacher tous les messages d'une discussion privée avec un bot à une seule conversation.
- **E02-REQ-20 — Une conversation par bot :** WHEN une même personne écrit à deux bots, l'application shall créer une conversation distincte pour chaque bot.
- **E02-REQ-21 — Équipe par défaut :** WHEN le premier message d'une discussion arrive, l'application shall créer sa conversation dans l'équipe par défaut du bot, sans agent affecté.
- **E02-REQ-21 — Valeurs initiales :** WHEN l'application crée une conversation, elle shall lui donner le statut `open` et la priorité `normal`.
- **E02-REQ-22 — Réouverture :** WHEN un message entrant arrive dans une conversation `closed`, l'application shall la repasser `open`.
- **E02-REQ-23 — Non lus :** WHEN un message entrant est enregistré, l'application shall augmenter de 1 le compteur de non-lus de sa conversation.
- **E02-REQ-24 — Dernier message :** WHEN un message entrant est enregistré, l'application shall mettre la date du dernier message de la conversation à sa date Telegram.
- **E02-REQ-25 — Réponse liée :** WHEN un message répond à un message enregistré de la même conversation, l'application shall conserver le lien vers ce message.
- **E02-REQ-25 — Original inconnu :** IF le message cité n'est pas enregistré, THEN l'application shall enregistrer la réponse sans lien.

## Invariants & Boundaries

- Binding invariants: `INV-4` (secret webhook vérifié, jamais journalisé ; contenu brut et texte hors des journaux), `INV-5` (date Telegram convertie et stockée en UTC), `INV-6` (tests sur PostgreSQL : unicité, `ON CONFLICT`, JSONB).
- Must not change: l'écran des bots et le client Telegram de la story 1, sauf pour ajouter `getUpdates` et `deleteWebhook` s'il le faut.
- Hors story: messages de groupe, sujets, membres et statut du bot (story 3) ; messages modifiés et fichiers (story 4) ; affichage des conversations, remise à zéro des non-lus et temps réel (epic-conversations).

## Verification

| Case / ID | Input / Condition | Expected Observable Output | Check Method |
| --- | --- | --- | --- |
| E02-REQ-09 | Fixture de message privé sans en-tête secret, puis avec un faux secret | 403, aucune ligne dans `telegram_updates` | Test Pest (négatif) |
| E02-REQ-09 | Adresse d'un bot inexistant | 404, rien enregistré | Test Pest (négatif) |
| E02-REQ-10, E02-REQ-12 | Fixture de message privé avec le bon secret | 200 ; update `received` avec contenu brut ; un job sur `telegram-inbound` | Test Pest (`Queue::fake`) |
| E02-REQ-10 | Traitement complet d'un message, journal simulé | Journal sans payload, sans texte, sans secret | Test Pest (journal simulé) |
| E02-REQ-11 | Même fixture envoyée deux fois au même bot | Une ligne, un seul job ; puis un seul message en base | Test Pest |
| E02-REQ-11 | Même `update_id` pour deux bots | Deux updates, deux conversations distinctes | Test Pest |
| E02-REQ-13 | Corps sans `update_id`, ou `update_id` texte | 422, rien enregistré | Test Pest (négatif) |
| E02-REQ-14 | Traitement réussi | Update `processed`, `processed_at` renseigné | Test Pest |
| E02-REQ-14 | Fixture de message sans `chat`, traitée 3 fois | Update `failed`, 3 tentatives, erreur conservée ; aucun participant, chat, conversation ni message | Test Pest (négatif) |
| E02-REQ-15 | Fixture `channel_post` ; fixture `callback_query` | Update `ignored`, aucun chat ni conversation | Test Pest |
| E02-REQ-16 | `telegram:poll --once` avec `getUpdates` simulé de 2 updates, dont 1 déjà enregistré | Demande avec `offset` = dernier `update_id` + 1 ; un seul nouvel update enregistré | Test Pest (`Http::fake`) |
| E02-REQ-16 | `getUpdates` simulé en 409 (webhook actif) | Message clair, code d'erreur, aucun `deleteWebhook` envoyé | Test Pest (négatif) |
| E02-REQ-17 | `telegram:poll` avec `APP_ENV=production` | Code d'erreur, aucune requête HTTP | Test Pest (négatif) |
| E02-REQ-19 | Message privé texte d'Andry, date Telegram 1766040000 | Participant Andry, chat `private`, message `incoming` avec texte et date UTC | Test Pest |
| E02-REQ-20 | Deux messages d'Andry au même bot ; un message d'Andry à un second bot | Deux messages dans une conversation ; une seconde conversation pour l'autre bot | Test Pest |
| E02-REQ-21 | Premier message, bot d'équipe par défaut Support | Conversation Support, sans agent, `open`, `normal` | Test Pest |
| E02-REQ-22 | Conversation fermée, nouveau message | Conversation `open` | Test Pest |
| E02-REQ-23, E02-REQ-24 | Trois messages entrants successifs | Non-lus = 3, dernier message = date du troisième | Test Pest |
| E02-REQ-25 | Réponse à un message connu ; réponse à un message inconnu | Lien vers le message d'origine ; réponse enregistrée sans lien | Test Pest |

Verify: le test rejoue la fixture d'un message privé deux fois sur le webhook avec le bon secret : un seul update, une seule conversation dans l'équipe par défaut, un seul message avec auteur et date ; sans secret, 403 et rien en base ; `telegram:poll` refuse de tourner en production. En développement, un message envoyé au bot de test et lu par `telegram:poll` apparaît une fois en base.

## References

- parent — _bmad-output/initiative-sav-v1/tickets/epic-reception-telegram/epic-reception-telegram.md, section Requirements
- spec — docs/01-besoins-et-acceptation.md, section F04
- spec — docs/02-regles-metier.md, sections R07, R08, R11, R14, R20, R22, R23, R25, R26 et R27
- spec — docs/04-donnees-et-relations.md, sections Bots et données Telegram et Conversations et messages ; section 4 Points d'attention
- spec — docs/05-architecture-et-deploiement.md, sections 4 Traitement des messages entrants et 7 Déploiement Docker Compose
- spec — docs/06-plan-de-realisation-et-tests.md, section Telegram entrant
- spec — docs/07-questions-ouvertes.md, Q02, Q07, Q11, Q12
- architecture — _bmad-output/initiative-sav-v1/arch-spine-sav/arch-spine-sav.md (AD-1, AD-4, AD-6, AD-7, AD-9, AD-10, AD-11 ; conventions Journaux et Tests)

## Notes

- Assumption: le secret est vérifié à l'entrée du webhook (`hash_equals`) ; `telegram:poll`, qui n'a pas d'en-tête, appelle directement la même action `IngestUpdate` (AD-9).
- Assumption: les types traités par cette story sont les `message` de chats privés ; les messages de groupe passent `ignored` jusqu'à la story 3, les `edited_message` jusqu'à la story 4.
- Assumption: le service `queue-telegram` de docs/05 §7 (files `telegram-outbound,telegram-inbound`) est ajouté au Docker Compose de développement, pour traiter les updates de `telegram:poll` (décision de l'epic).
- Assumption: le traitement publie `MessageReceived` après validation de la transaction (AD-4), sans listener ni diffusion pour l'instant (epic-conversations).
- Assumption: le traitement tourne sous verrou Redis par chat et écrit par upsert sur les clés uniques ; le compteur de non-lus s'incrémente en SQL (AD-9).
- Assumption: statut d'update, direction de message, statut et priorité de conversation sont des enums PHP exportées par `enums:export` (AD-11).
- Risque élevé (doublons, secret) : en plus des critères, lancer deux traitements simultanés du même update dans un test et vérifier un seul message.
