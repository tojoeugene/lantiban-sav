---
id: 3
type: story
title: "L'agent ajoute des notes internes jamais envoyées et ferme, rouvre ou priorise la conversation"
parent: epic-conversations
covers: [E03-REQ-34, E03-REQ-35, E03-REQ-36, E03-REQ-37, E03-REQ-38, E03-REQ-39, E03-REQ-40, E03-REQ-41, E03-REQ-42]
invariants: [INV-1, INV-2, INV-5, INV-6]
context: [_bmad-output/initiative-sav-v1/ux-system-sav/DESIGN.md, _bmad-output/initiative-sav-v1/ux-system-sav/EXPERIENCE.md, _bmad-output/initiative-sav-v1/ux-system-sav/mockups/prototype/index.html, _bmad-output/initiative-sav-v1/arch-spine-sav/arch-spine-sav.md]
after: [2]
refined: true
hitl: false
risk: high
---

# L'agent ajoute des notes internes jamais envoyées et ferme, rouvre ou priorise la conversation

## Description

Dans le composeur, l'onglet « Note interne » ajoute une note visible seulement dans l'application, jamais transmise à Telegram ; l'en-tête du fil permet de fermer, rouvrir et changer la priorité de la conversation (R25). La story réutilise le composeur et l'historique de la story 2.

## Requirements

- **E03-REQ-34 — Onglet note :** WHILE l'utilisateur peut ajouter une note, le composeur shall proposer l'onglet « Note interne », au fond jaune, avec le bouton « Ajouter la note ».
- **E03-REQ-34 — Rappel :** WHILE l'onglet « Note interne » est actif, le champ shall rappeler que la note ne sera jamais envoyée sur Telegram.
- **E03-REQ-34 — Raccourci :** WHEN l'utilisateur appuie sur `N`, l'application shall ouvrir le composeur sur l'onglet « Note interne ».
- **E03-REQ-34 — Enregistrement :** WHEN un utilisateur autorisé ajoute une note, l'application shall enregistrer un message `internal` avec son texte, son auteur interne et sa date.
- **E03-REQ-34 — Affichage :** WHEN une note est enregistrée, le fil shall l'afficher à sa place chronologique avec « Note interne · jamais envoyée au client ».
- **E03-REQ-34 — Note vide :** IF la note est vide ou ne contient que des espaces, THEN l'application shall la refuser avec un message sous le champ.
- **E03-REQ-35 — Jamais en file :** IF un message est `internal`, THEN l'application shall ne jamais placer de job dans `telegram-outbound` pour lui (R09).
- **E03-REQ-35 — Jamais d'appel :** WHEN une note est ajoutée, l'application shall n'émettre aucune requête vers l'API Telegram.
- **E03-REQ-35 — Sans statut d'envoi :** L'application shall enregistrer une note sans statut d'envoi ni identifiant de message Telegram.
- **E03-REQ-36 — Droit de note :** IF l'utilisateur n'a pas la permission d'ajouter une note, THEN l'application shall répondre 403 sans enregistrer de message.
- **E03-REQ-36 — Hors périmètre :** IF la conversation est hors du périmètre de l'utilisateur, THEN l'application shall répondre 404 sans enregistrer de message.
- **E03-REQ-37 — Note sans effet :** WHEN une note est ajoutée, l'application shall laisser inchangés les non-lus, la date du dernier message et le statut de la conversation (Q41).
- **E03-REQ-38 — Fermer :** WHEN un utilisateur autorisé clique « Fermer » sur une conversation ouverte, l'application shall passer son statut à `closed`.
- **E03-REQ-38 — Rouvrir :** WHEN un utilisateur autorisé clique « Rouvrir » sur une conversation fermée, l'application shall passer son statut à `open`.
- **E03-REQ-38 — Statut affiché :** L'en-tête du fil shall afficher le statut « Ouverte » ou « Fermée » par son libellé d'enum, avec le bouton correspondant.
- **E03-REQ-39 — Priorité :** WHEN un utilisateur autorisé choisit une priorité dans le menu « Priorité », l'application shall enregistrer cette priorité.
- **E03-REQ-39 — Valeurs :** Le menu « Priorité » shall proposer seulement « Basse », « Normale », « Haute » et « Urgente », venues de l'enum exportée (AD-11).
- **E03-REQ-39 — Valeur refusée :** IF la priorité ou le statut reçu n'est pas une valeur de l'enum, THEN l'application shall refuser la requête sans rien modifier.
- **E03-REQ-40 — Droit de statut :** IF l'utilisateur n'a pas la permission de changer statut ou priorité, THEN l'application shall répondre 403 sans rien modifier.
- **E03-REQ-40 — Hors périmètre :** IF la conversation est hors du périmètre de l'utilisateur, THEN l'application shall répondre 404 sans rien modifier.
- **E03-REQ-40 — Boutons masqués :** WHILE l'utilisateur n'a pas la permission de changer statut ou priorité, l'en-tête shall masquer « Fermer », « Rouvrir » et « Priorité ».
- **E03-REQ-41 — Fermée reste fermée :** WHEN une réponse ou une note est ajoutée à une conversation fermée, l'application shall laisser son statut `closed` (Q41).
- **E03-REQ-41 — Réouverture entrante intacte :** WHEN un message entrant arrive dans une conversation fermée par un agent, l'application shall la rouvrir, comme au Lot 2 (R25).
- **E03-REQ-42 — Historique de la note :** WHEN une note est ajoutée, l'application shall inscrire dans `activity_logs`, dans la même transaction, l'auteur, l'action, la note et la date (F18).
- **E03-REQ-42 — Historique du statut :** WHEN le statut ou la priorité change, l'application shall inscrire dans `activity_logs` l'auteur, l'ancienne et la nouvelle valeur, et la date.
- **E03-REQ-42 — Sans changement :** IF le statut ou la priorité demandé est déjà celui de la conversation, THEN l'application shall n'inscrire aucune ligne d'historique.

## Invariants & Boundaries

- Binding invariants: `INV-1` (permissions « ajouter une note » et « changer statut ou priorité » et périmètre vérifiés côté serveur), `INV-2` (une note n'atteint jamais la file ni l'API Telegram), `INV-5` (dates en UTC), `INV-6` (tests sur PostgreSQL).
- Must not change: l'envoi des réponses et sa file (story 2) ; la réouverture d'une conversation par un message entrant (Lot 2).
- Hors story: mentions dans une note (`@collègue`, epic-organisation-du-travail), fichier joint à une note (refusé, story 5), mise à jour sans rechargement chez les collègues (story 6), affichage de l'historique (epic-organisation-du-travail).

## Verification

| Case / ID | Input / Condition | Expected Observable Output | Check Method |
| --- | --- | --- | --- |
| E03-REQ-34 | Agent ajoute « Client rappelé » | Message `internal`, auteur l'agent ; affiché « Note interne · jamais envoyée au client » | Test Pest + test JS |
| E03-REQ-34 | Note vide | Erreur sous le champ, aucun message | Test Pest (négatif) |
| E03-REQ-35 | Note ajoutée avec `Queue::fake` et `Http::preventStrayRequests()` | Aucun job sur `telegram-outbound`, aucune requête HTTP ; `send_status` vide | Test Pest |
| E03-REQ-35 | Job d'envoi lancé sur un chat qui n'a qu'une note | Aucun appel Telegram, note inchangée | Test Pest |
| E03-REQ-36 | Observateur ; agent d'une autre équipe | 403 ; 404 ; aucun message | Test Pest (négatif, dataset R17) |
| E03-REQ-37 | Conversation fermée à 2 non-lus reçoit une note | Non-lus = 2, dernier message inchangé, statut `closed` | Test Pest |
| E03-REQ-38 | Agent ferme puis rouvre | `closed` puis `open` ; libellés « Fermée » puis « Ouverte » | Test Pest |
| E03-REQ-39 | Agent choisit « Urgente » ; requête avec priorité `critique` | `urgent` ; refus de `critique`, rien ne change | Test Pest |
| E03-REQ-40 | Observateur et intervenant changent la priorité ; agent d'une autre équipe | 403, 403, 404 ; rien ne change | Test Pest (négatif, dataset R17) |
| E03-REQ-41 | Réponse dans une conversation fermée ; puis message entrant (fixture) | Toujours `closed` après la réponse ; `open` après le message entrant | Test Pest |
| E03-REQ-42 | Note ajoutée ; priorité de `normal` à `urgent` ; priorité redemandée `urgent` | Deux lignes d'historique, avec ancienne et nouvelle valeur ; aucune troisième | Test Pest |

Verify: le test ajoute une note avec le faux Telegram en mode strict : la note apparaît « Note interne · jamais envoyée au client », aucun job ni appel Telegram, non-lus et statut inchangés ; l'agent ferme puis rouvre la conversation et met la priorité à « Urgente » ; un observateur reçoit 403 sur chaque action. En développement, une note ajoutée dans la conversation du bot de test n'apparaît pas dans Telegram.

## References

- parent — _bmad-output/initiative-sav-v1/tickets/epic-conversations/epic-conversations.md, section Requirements
- spec — docs/01-besoins-et-acceptation.md, sections F06 et F08
- spec — docs/02-regles-metier.md, sections R09, R17, R21, R25 et R27
- spec — docs/03-ecrans-et-parcours.md, section 3.2 Détail et parcours P02
- spec — docs/06-plan-de-realisation-et-tests.md, sections Telegram sortant et Conversations
- spec — docs/07-questions-ouvertes.md, Q01, Q12, Q41
- design — _bmad-output/initiative-sav-v1/ux-system-sav/DESIGN.md
- design — _bmad-output/initiative-sav-v1/ux-system-sav/EXPERIENCE.md#component-patterns
- design — _bmad-output/initiative-sav-v1/ux-system-sav/EXPERIENCE.md#voice-and-tone
- design — _bmad-output/initiative-sav-v1/ux-system-sav/mockups/prototype/index.html (écran #/conversations, onglet « Note interne », boutons « Priorité » et « Fermer »)
- architecture — _bmad-output/initiative-sav-v1/arch-spine-sav/arch-spine-sav.md (AD-4, AD-8, AD-11, AD-12)

## Notes

- Assumption: R17 « Ajouter une note interne » et « Changer le statut ou la priorité d'une conversation » sont testés ici pour les cinq rôles.
- Assumption: noms d'action de l'historique (AD-12) : `message.note_added`, `conversation.closed`, `conversation.reopened`, `conversation.priority_changed` ; chaque action publie un événement de domaine après validation, sans listener jusqu'à la story 6.
- Assumption: la fermeture d'une conversation ne touche ni ses réponses `pending` ni ses non-lus.
- Risque élevé (note envoyée au client) : en plus des critères, un test traite un chat dont toutes les lignes sont des notes et des réponses mêlées, et vérifie que seules les réponses atteignent le faux Telegram.
