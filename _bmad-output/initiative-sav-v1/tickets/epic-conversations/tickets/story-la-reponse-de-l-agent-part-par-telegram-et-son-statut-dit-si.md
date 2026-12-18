---
id: 2
type: story
title: "La réponse de l'agent part par Telegram et son statut dit si elle est arrivée"
parent: epic-conversations
covers: [E03-REQ-18, E03-REQ-19, E03-REQ-20, E03-REQ-21, E03-REQ-22, E03-REQ-23, E03-REQ-24, E03-REQ-25, E03-REQ-26, E03-REQ-27, E03-REQ-28, E03-REQ-29, E03-REQ-30, E03-REQ-31, E03-REQ-32, E03-REQ-33]
invariants: [INV-1, INV-2, INV-3, INV-4, INV-5, INV-6]
context: [_bmad-output/initiative-sav-v1/ux-system-sav/DESIGN.md, _bmad-output/initiative-sav-v1/ux-system-sav/EXPERIENCE.md, _bmad-output/initiative-sav-v1/ux-system-sav/mockups/prototype/index.html, _bmad-output/initiative-sav-v1/arch-spine-sav/arch-spine-sav.md, docs/05-architecture-et-deploiement.md]
after: [1]
refined: true
hitl: false
risk: high
---

# La réponse de l'agent part par Telegram et son statut dit si elle est arrivée

## Description

L'agent écrit une réponse, éventuellement à un message précis ; elle reste en attente jusqu'à la réponse de Telegram, puis passe à envoyée ou en échec avec une indication en français et un bouton « Réessayer ». Cette story pose la file d'envoi par chat (AD-8), le composeur et le module Activity (AD-12), que les stories 3 et 5 réutilisent.

## Requirements

- **E03-REQ-18 — Composeur :** WHILE l'utilisateur peut répondre dans la conversation, le fil shall afficher le composeur avec l'onglet « Répondre sur Telegram » et le bouton « Envoyer ».
- **E03-REQ-18 — Raccourcis :** WHEN l'utilisateur appuie sur `R`, puis sur `Ctrl+Entrée`, l'application shall placer le curseur dans le composeur, puis envoyer la réponse.
- **E03-REQ-18 — Enregistrement :** WHEN un utilisateur autorisé envoie une réponse, l'application shall enregistrer un message `outgoing` `pending` avec son texte et son auteur interne.
- **E03-REQ-18 — Avant Telegram :** L'application shall enregistrer la réponse en base avant de placer son envoi dans la file `telegram-outbound`.
- **E03-REQ-18 — Bot comme expéditeur :** L'application shall envoyer la réponse au nom du bot de la conversation, sans signature automatique (R03).
- **E03-REQ-19 — Droit de répondre :** IF l'utilisateur n'a pas la permission de répondre, THEN l'application shall répondre 403 sans enregistrer de message.
- **E03-REQ-19 — Hors périmètre :** IF la conversation est hors du périmètre de l'utilisateur, THEN l'application shall répondre 404 sans enregistrer de message.
- **E03-REQ-20 — Réponse vide :** IF la réponse est vide ou ne contient que des espaces, THEN l'application shall la refuser avec un message sous le champ (Q41).
- **E03-REQ-20 — Réponse trop longue :** IF la réponse dépasse 4 096 caractères, THEN l'application shall la refuser avec un message sous le champ, sans découpage (Q41).
- **E03-REQ-20 — Texte conservé :** IF une réponse est refusée ou échoue, THEN l'application shall conserver le texte saisi ou enregistré.
- **E03-REQ-21 — Envoyée :** WHEN Telegram accepte l'envoi, l'application shall marquer la réponse `sent` et enregistrer l'identifiant du message Telegram et sa date.
- **E03-REQ-22 — Refus de Telegram :** IF Telegram refuse définitivement l'envoi, THEN l'application shall marquer la réponse `failed` et conserver la description d'origine de Telegram.
- **E03-REQ-22 — Indication en français :** WHEN une réponse est en échec, le fil shall afficher l'indication française de Q41 qui correspond à l'erreur de Telegram.
- **E03-REQ-23 — Limitation :** IF Telegram répond 429, THEN l'application shall remettre l'envoi en file après le délai `retry_after`, pour tout le bot.
- **E03-REQ-23 — Rien de perdu :** WHILE un envoi attend la fin d'une limitation, l'application shall garder la réponse `pending`.
- **E03-REQ-24 — Erreur temporaire :** IF une erreur temporaire survient, THEN l'application shall réessayer au plus 3 fois, après 5 s, 30 s puis 120 s.
- **E03-REQ-24 — Échec final :** IF la troisième nouvelle tentative échoue, THEN l'application shall marquer la réponse `failed` avec son erreur.
- **E03-REQ-25 — Tentative enregistrée :** WHEN l'application appelle Telegram pour une réponse, elle shall enregistrer d'abord la date de tentative de cette réponse.
- **E03-REQ-25 — Envoi incertain :** IF une réponse `pending` a déjà une date de tentative, THEN l'application shall la marquer `failed` « Envoi incertain », sans appeler Telegram (Q27).
- **E03-REQ-26 — Un envoi par chat :** L'application shall envoyer les réponses `pending` d'un chat une par une, par un seul job d'envoi à la fois pour ce chat.
- **E03-REQ-26 — Ordre :** WHEN deux réponses sont enregistrées coup sur coup dans un même chat, l'application shall les envoyer à Telegram dans leur ordre d'enregistrement.
- **E03-REQ-26 — Sortants seulement :** Le job d'envoi shall lire seulement les messages `outgoing` ; aucun autre code ne place de job dans `telegram-outbound` (INV-2).
- **E03-REQ-27 — Réessayer :** WHEN un utilisateur qui peut répondre clique « Réessayer » sur une réponse en échec, l'application shall la remettre `pending`, sans date de tentative ni erreur (Q41).
- **E03-REQ-27 — Même message :** WHEN une réponse est relancée, l'application shall garder son texte, son auteur et sa date d'enregistrement, sans créer de nouveau message.
- **E03-REQ-27 — Relance refusée :** IF la réponse n'est pas en échec ou l'utilisateur ne peut pas répondre dans la conversation, THEN l'application shall refuser la relance sans rien modifier.
- **E03-REQ-28 — Statut affiché :** Le fil shall afficher sous chaque réponse « Envoi en cours… », « Envoyé » ou « Échec de l'envoi · Réessayer », avec une icône.
- **E03-REQ-28 — Plusieurs échecs :** WHEN plusieurs réponses du fil sont en échec, le fil shall afficher une bannière en haut du fil.
- **E03-REQ-29 — Répondre à un message :** WHEN l'agent choisit « Répondre à ce message » sur un message de la conversation qui a un identifiant Telegram, le composeur shall afficher ce message cité.
- **E03-REQ-29 — Citation transmise :** WHEN une réponse cite un message, l'application shall envoyer la citation à Telegram et enregistrer le lien vers ce message (R14).
- **E03-REQ-29 — Citation refusée :** IF le message cité appartient à une autre conversation ou n'a pas d'identifiant Telegram, THEN l'application shall refuser la réponse.
- **E03-REQ-30 — Message cité disparu :** IF Telegram ne trouve plus le message cité, THEN l'application shall envoyer la réponse sans citation et garder le lien enregistré (Q41).
- **E03-REQ-31 — Sujet :** WHEN la conversation est un sujet d'un groupe à sujets, l'application shall envoyer la réponse dans ce sujet.
- **E03-REQ-32 — Non-lus :** WHEN une réponse est enregistrée, l'application shall remettre les non-lus de la conversation à zéro (R27).
- **E03-REQ-32 — Dernier message :** WHEN une réponse est enregistrée, l'application shall mettre la date du dernier message de la conversation à sa date d'enregistrement (Q41).
- **E03-REQ-33 — Historique :** WHEN une réponse est enregistrée, l'application shall inscrire dans `activity_logs`, dans la même transaction, l'auteur, l'action, le message et la date (F18).
- **E03-REQ-33 — Historique de la relance :** WHEN une réponse est relancée, l'application shall inscrire la relance, son auteur et sa date dans `activity_logs`.
- **E03-REQ-33 — Historique figé :** L'application shall n'offrir aucune route ni action qui modifie ou supprime une ligne d'`activity_logs` (R21).

## Invariants & Boundaries

- Binding invariants: `INV-1` (permission de répondre et périmètre vérifiés côté serveur), `INV-2` (seul le job d'envoi lit la file, et seulement les `outgoing` ; test d'architecture AD-8), `INV-3` (`pending` jusqu'à la réponse de Telegram, au plus un appel par message), `INV-4` (ni token ni URL de la Bot API dans les erreurs et les journaux ; aucun texte de message dans les journaux), `INV-5` (dates en UTC), `INV-6` (tests sur PostgreSQL).
- Must not change: la liste, le détail et les scopes `visibleTo` de la story 1, sauf pour afficher les réponses et leur statut ; le client Telegram, sauf pour ajouter `sendMessage`.
- Hors story: notes internes et statut de la conversation (story 3), fichiers joints (story 5), mise à jour du statut sans rechargement (story 6), réponses prédéfinies et mentions Telegram (epic-organisation-du-travail).

## Verification

| Case / ID | Input / Condition | Expected Observable Output | Check Method |
| --- | --- | --- | --- |
| E03-REQ-18 | Agent de l'équipe envoie « Bonjour » | Message `outgoing` `pending` avec l'agent comme auteur ; un job sur `telegram-outbound` | Test Pest (`Queue::fake`) |
| E03-REQ-19 | Observateur ; agent d'une autre équipe | 403 ; 404 ; aucun message | Test Pest (négatif, dataset R17) |
| E03-REQ-20 | Texte vide ; texte de 4 097 caractères | Erreur sous le champ, aucun message | Test Pest (négatif) |
| E03-REQ-21 | Faux Telegram accepte (`message_id` 555) | `sent`, identifiant 555 ; « Envoyé » affiché | Test Pest (`Http::fake`) |
| E03-REQ-22 | Faux Telegram 403 « bot was blocked by the user » | `failed`, description d'origine conservée ; « Le bot ne peut plus écrire dans cette discussion. » | Test Pest (négatif) |
| E03-REQ-23 | Faux Telegram 429, `retry_after` 7 | Job relâché 7 s ; message `pending` | Test Pest |
| E03-REQ-24 | Faux Telegram 500 quatre fois | 3 nouvelles tentatives (5 s, 30 s, 120 s), puis `failed` | Test Pest |
| E03-REQ-25 | Message `pending` avec date de tentative, job relancé (worker redémarré) | `failed` « Envoi incertain… », aucune requête HTTP | Test Pest (`Http::assertNothingSent`) |
| E03-REQ-26 | Deux réponses enregistrées coup sur coup dans un chat | Requêtes `sendMessage` dans l'ordre d'enregistrement | Test Pest (`Http::assertSentInOrder`) |
| E03-REQ-26 | Recherche de tout code qui place un job dans `telegram-outbound` | Seule l'action de réponse le fait ; le job ne lit que `outgoing` | Test d'architecture Pest |
| E03-REQ-27 | « Réessayer » sur une réponse `failed` | Même `id`, `pending`, date de tentative vide ; un seul message en base | Test Pest |
| E03-REQ-27 | « Réessayer » sur une réponse `sent` ; par un observateur | Refus, rien ne change | Test Pest (négatif) |
| E03-REQ-28 | Réponses `pending`, `sent`, deux `failed` | Trois libellés ; bannière d'échecs | Test JS (Vitest) |
| E03-REQ-29 | Réponse au message entrant d'`id` Telegram 42 | Requête avec citation du message 42 ; lien enregistré | Test Pest (`Http::assertSent`) |
| E03-REQ-29 | Citation d'un message d'une autre conversation | Refus, aucun message | Test Pest (négatif) |
| E03-REQ-30 | Faux Telegram : message cité introuvable | Requête avec envoi autorisé sans citation ; réponse `sent`, lien conservé | Test Pest |
| E03-REQ-31 | Réponse dans le sujet 12 d'un groupe à sujets | Requête avec `message_thread_id` 12 | Test Pest |
| E03-REQ-32 | Conversation à 3 non-lus reçoit une réponse | Non-lus = 0 ; dernier message = date de la réponse | Test Pest |
| E03-REQ-33 | Réponse enregistrée puis relancée | Deux lignes d'historique avec auteur, action et date ; aucune route de modification | Test Pest |
| INV-4 | Envoi en échec avec journal simulé | Journal sans token, sans URL de la Bot API, sans texte | Test Pest (journal simulé) |

Verify: le test envoie deux réponses coup sur coup avec le faux Telegram : elles partent dans l'ordre et passent « Envoyé » ; un refus 403 affiche « Le bot ne peut plus écrire dans cette discussion. » puis « Réessayer » renvoie le même message ; un 429 attend `retry_after` ; un envoi déjà tenté passe « Envoi incertain » sans second appel ; un observateur reçoit 403. En développement, une réponse au bot de test arrive dans Telegram et passe « Envoyé » après rechargement.

## References

- parent — _bmad-output/initiative-sav-v1/tickets/epic-conversations/epic-conversations.md, section Requirements
- spec — docs/01-besoins-et-acceptation.md, section F07
- spec — docs/02-regles-metier.md, sections R03, R09, R10, R12, R14, R17, R21, R25 et R27
- spec — docs/03-ecrans-et-parcours.md, section 3.2 Détail et parcours P01
- spec — docs/04-donnees-et-relations.md, sections Conversations et messages et Tags, mentions et suivi (`activity_logs`)
- spec — docs/05-architecture-et-deploiement.md, section 5 Traitement des messages sortants
- spec — docs/06-plan-de-realisation-et-tests.md, sections Telegram sortant et Conversations
- spec — docs/07-questions-ouvertes.md, Q27, Q28, Q41
- design — _bmad-output/initiative-sav-v1/ux-system-sav/DESIGN.md
- design — _bmad-output/initiative-sav-v1/ux-system-sav/EXPERIENCE.md#component-patterns
- design — _bmad-output/initiative-sav-v1/ux-system-sav/EXPERIENCE.md#state-patterns
- design — _bmad-output/initiative-sav-v1/ux-system-sav/EXPERIENCE.md#key-flows
- design — _bmad-output/initiative-sav-v1/ux-system-sav/mockups/prototype/index.html (écran #/conversations, composeur)
- architecture — _bmad-output/initiative-sav-v1/arch-spine-sav/arch-spine-sav.md (AD-1, AD-4, AD-6, AD-7, AD-8, AD-12 ; conventions Journaux, Transactions et Tests)

## Notes

- Assumption: R17 « Répondre sur Telegram » est testé ici pour les cinq rôles : administrateur oui, superviseur et agent dans leur périmètre, intervenant et observateur non.
- Assumption: une erreur temporaire est une erreur réseau ou une réponse 5xx de Telegram ; toute autre réponse 4xx sauf 429 est un refus définitif.
- Assumption: l'envoi publie un événement de domaine après validation (`MessageSent`, `MessageSendFailed`), sans listener jusqu'à la story 6 (AD-4) ; avant elle, le statut se met à jour au rechargement.
- Assumption: les noms d'action de l'historique suivent AD-12 (`message.sent` à l'enregistrement de la réponse, `message.retried` à la relance) ; l'affichage de l'historique arrive avec epic-organisation-du-travail.
- Risque élevé (message perdu ou envoyé deux fois) : en plus des critères, lancer deux jobs d'envoi du même chat en même temps dans un test et vérifier un seul appel Telegram par réponse.
