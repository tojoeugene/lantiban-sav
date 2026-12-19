---
id: 3
type: story
title: "L'agent crée un ticket depuis des messages choisis, y ajoute une relance et lie un message à deux tickets"
parent: epic-tickets-et-clients
covers: [E04-REQ-27, E04-REQ-28, E04-REQ-29, E04-REQ-30, E04-REQ-31, E04-REQ-32, E04-REQ-33, E04-REQ-34, E04-REQ-35, E04-REQ-36, E04-REQ-37, E04-REQ-38, E04-REQ-39, E04-REQ-40, E04-REQ-41, E04-REQ-42]
invariants: [INV-1, INV-6, INV-7]
context: [_bmad-output/initiative-sav-v1/ux-system-sav/DESIGN.md, _bmad-output/initiative-sav-v1/ux-system-sav/EXPERIENCE.md, _bmad-output/initiative-sav-v1/ux-system-sav/mockups/prototype/index.html, _bmad-output/initiative-sav-v1/arch-spine-sav/arch-spine-sav.md, docs/03-ecrans-et-parcours.md]
after: [2]
refined: true
hitl: false
risk: high
---

# L'agent crée un ticket depuis des messages choisis, y ajoute une relance et lie un message à deux tickets

## Description

Dans le détail d'une conversation, le mode sélection permet de créer un ticket à partir de messages choisis, avec le dialogue de la story 2, ou de les ajouter à un ticket existant de la même conversation ; chaque message lié porte une pastille par ticket visible, et le panneau de contexte liste les tickets de la conversation. Le détail du ticket montre ses messages liés.

## Requirements

- **E04-REQ-27 — Bouton de sélection :** WHILE l'utilisateur peut créer un ticket ou ajouter des messages à un ticket et voit la conversation, l'en-tête du fil shall afficher « Sélectionner des messages ».
- **E04-REQ-27 — Raccourci :** WHEN l'utilisateur appuie sur `S` hors d'un champ de saisie, l'application shall ouvrir le mode sélection.
- **E04-REQ-27 — Cases :** WHILE le mode sélection est ouvert, le fil shall afficher une case sur chaque message entrant et chaque réponse, jamais sur une note interne (Q51).
- **E04-REQ-27 — Barre de sélection :** WHILE au moins un message est coché, la barre du bas shall afficher « {n} messages sélectionnés », « Créer un ticket », « Ajouter à un ticket existant » et « Annuler ».
- **E04-REQ-27 — Quitter :** WHEN l'utilisateur clique « Annuler » ou appuie sur `Échap`, l'application shall fermer le mode sélection et décocher tous les messages.
- **E04-REQ-27 — Action rapide :** WHEN l'utilisateur survole un message entrant ou une réponse, le fil shall proposer « Créer un ticket à partir de ce message ».
- **E04-REQ-27 — Absent sinon :** WHILE l'utilisateur ne peut ni créer de ticket ni ajouter de messages, le fil shall masquer le mode sélection et l'action rapide.
- **E04-REQ-28 — Note refusée :** IF un message envoyé à la création ou à l'ajout est une note interne, THEN l'application shall refuser l'action sans rien enregistrer.
- **E04-REQ-29 — Créer depuis la sélection :** WHEN l'utilisateur valide le dialogue ouvert depuis la sélection, l'application shall créer le ticket avec la conversation et les messages sélectionnés.
- **E04-REQ-29 — Aperçu :** WHEN le dialogue s'ouvre depuis la sélection, il shall afficher en tête l'aperçu des messages sélectionnés.
- **E04-REQ-29 — Même création :** WHEN un ticket est créé depuis des messages, l'application shall appliquer les règles de la story 2 : numéro, champs, équipe, responsable par le service d'affectation, demandeur.
- **E04-REQ-29 — Fin de sélection :** WHEN le ticket est créé, l'application shall fermer le mode sélection et afficher « Ticket {numéro} créé. ».
- **E04-REQ-30 — Équipe proposée :** WHEN le dialogue s'ouvre depuis la sélection, le menu « Équipe » shall proposer d'abord l'équipe de la conversation, modifiable.
- **E04-REQ-30 — Client proposé :** WHEN tous les auteurs des messages entrants sélectionnés sont liés à une seule et même fiche, le champ « Client » shall la proposer (Q50).
- **E04-REQ-30 — Aucun client proposé :** IF les auteurs mènent à plusieurs fiches ou à aucune, THEN le champ « Client » shall rester vide.
- **E04-REQ-31 — Conversation non visible :** IF l'utilisateur ne voit pas la conversation des messages, THEN l'application shall répondre 404 sans rien enregistrer.
- **E04-REQ-31 — Sans droit de créer :** IF l'utilisateur n'a pas la permission de créer un ticket, THEN l'application shall répondre 403 sans rien enregistrer.
- **E04-REQ-32 — Message d'une autre conversation :** IF un message envoyé n'appartient pas à la conversation de l'action, THEN l'application shall refuser l'action sans rien enregistrer (R31).
- **E04-REQ-33 — Ajouter à un ticket existant :** WHEN l'utilisateur choisit un ticket dans « Ajouter à un ticket existant », l'application shall lier à ce ticket les messages sélectionnés non encore liés (Q18).
- **E04-REQ-33 — Tickets proposés :** Le dialogue « Ajouter à un ticket existant » shall proposer les tickets de la conversation visibles par l'utilisateur, quel que soit leur statut, les plus récents d'abord.
- **E04-REQ-33 — Confirmation :** WHEN des messages sont ajoutés, l'application shall afficher « {n} messages ajoutés à {numéro}. » et fermer le mode sélection.
- **E04-REQ-33 — Ticket inchangé :** WHEN des messages sont ajoutés, l'application shall laisser inchangés le statut, l'échéance et l'affectation du ticket (Q51).
- **E04-REQ-34 — Autre conversation :** IF le ticket choisi est lié à une autre conversation ou à aucune, THEN l'application shall refuser l'ajout sans rien lier (Q18).
- **E04-REQ-35 — Tous déjà liés :** IF tous les messages sélectionnés sont déjà liés au ticket, THEN l'application shall refuser avec « Ces messages sont déjà liés à ce ticket. ».
- **E04-REQ-35 — Déjà lié ignoré :** WHEN une partie des messages est déjà liée au ticket, l'application shall lier seulement les autres, sans doublon dans `ticket_messages`.
- **E04-REQ-36 — Plusieurs tickets :** WHEN un message lié à un ticket est sélectionné pour un autre ticket, l'application shall le lier aussi au second (Q19).
- **E04-REQ-37 — Droit d'ajouter :** IF l'utilisateur n'a pas la permission d'ajouter des messages, THEN l'application shall répondre 403 sans rien lier.
- **E04-REQ-37 — Ticket non visible :** IF le ticket choisi est hors du périmètre de l'utilisateur, THEN l'application shall répondre 404 sans rien lier.
- **E04-REQ-38 — Limite :** IF une action porte plus de 50 messages ou aucun, THEN l'application shall la refuser sans rien enregistrer (Q51).
- **E04-REQ-39 — Pastilles :** WHILE un message est lié à des tickets visibles par l'utilisateur, le fil shall afficher sous lui une pastille par ticket, avec numéro et statut, triées par numéro.
- **E04-REQ-39 — Ticket invisible :** IF un ticket lié n'est pas visible par l'utilisateur, THEN le fil et le panneau de contexte shall n'en afficher ni pastille ni ligne.
- **E04-REQ-39 — Ouvrir le ticket :** WHEN l'utilisateur clique une pastille, l'application shall ouvrir le détail du ticket.
- **E04-REQ-40 — Tickets de cette conversation :** Le panneau de contexte shall afficher « Tickets de cette conversation ({n}) » avec les tickets visibles de la conversation, les plus récents d'abord, numéro, titre et statut.
- **E04-REQ-41 — Messages liés :** Le détail du ticket shall afficher ses messages liés que l'utilisateur voit, du plus ancien au plus récent, avec auteur, date, texte et pièces jointes.
- **E04-REQ-41 — Vers la conversation :** WHILE l'utilisateur voit la conversation du ticket, le détail shall afficher « Voir dans la conversation », qui ouvre la conversation.
- **E04-REQ-42 — Historique :** WHEN des messages sont liés à un ticket existant, l'application shall inscrire `ticket.messages_added` avec leurs identifiants, dans la transaction de l'ajout.
- **E04-REQ-42 — Événement :** WHEN l'ajout est validé, l'application shall publier `TicketMessagesAdded`, sans diffusion temps réel (AD-4, Q53).

## Invariants & Boundaries

- Binding invariants: `INV-1` (permissions « créer un ticket » et « ajouter des messages à un ticket existant », périmètre de la conversation et du ticket vérifiés côté serveur), `INV-6` (tests sur PostgreSQL, contrainte unique de `ticket_messages`), `INV-7` (affectation initiale par le service, comme en story 2).
- Must not change: le fil, le composeur, les notes et les pièces jointes de la conversation (Lot 3) ; le temps réel des conversations (story 3.6) ; la création sans conversation (story 2).
- Hors story: lecture des messages liés par qui ne voit pas la conversation, intervenant compris (story 7) ; diffusion en direct des pastilles (epic-organisation-du-travail, Q53) ; retrait d'un message lié (Q51).

## Verification

| Case / ID | Input / Condition | Expected Observable Output | Check Method |
| --- | --- | --- | --- |
| E04-REQ-27 | Agent ouvre un groupe avec messages, réponse et note ; `S` | Cases sur les messages et la réponse, aucune sur la note ; barre « 2 messages sélectionnés » | Test JS + test Pest (props) |
| E04-REQ-27 | Observateur ouvre le même groupe | Ni bouton, ni action rapide | Test JS |
| E04-REQ-28 | Requête avec l'identifiant d'une note | Refus, aucun ticket ni lien | Test Pest (négatif) |
| E04-REQ-29 | Deux messages de Lova cochés, « Créer un ticket » | Ticket lié à la conversation et aux deux messages ; deux lignes `ticket_messages` | Test Pest |
| E04-REQ-30 | Auteurs liés à la même fiche ; à deux fiches | Client proposé ; champ vide | Test Pest + test JS |
| E04-REQ-31 | Agent d'une autre équipe ; observateur | 404 ; 403 ; rien n'est créé | Test Pest (négatif, dataset R17) |
| E04-REQ-32 | Un message d'une autre conversation dans la sélection | Refus, aucun ticket | Test Pest (négatif) |
| E04-REQ-33 | Relance ajoutée à `SAV-000124` | Trois messages liés ; statut, échéance et affectation inchangés ; « 1 message ajouté à SAV-000124. » | Test Pest |
| E04-REQ-34 | Ajout vers un ticket d'une autre conversation ; vers un ticket sans conversation | Refus, aucun lien | Test Pest (négatif) |
| E04-REQ-35 | Deux messages déjà liés ; un déjà lié et un nouveau | « Ces messages sont déjà liés à ce ticket. » ; un seul lien ajouté | Test Pest |
| E04-REQ-36 | Un message lié à `SAV-000124`, puis à `SAV-000125` | Deux pastilles sous le message | Test Pest + test JS |
| E04-REQ-37 | Intervenant envoie un ajout ; agent vers un ticket hors périmètre | 403 ; 404 ; rien n'est lié | Test Pest (négatif, dataset R17) |
| E04-REQ-38 | 51 messages ; aucun message | Refus, rien n'est enregistré | Test Pest (négatif) |
| E04-REQ-39, E04-REQ-40 | Agent Support ; second ticket confié à Direction par un autre agent | Pastille et ligne du seul ticket visible ; compteur du panneau à 1 | Test Pest (périmètre) |
| E04-REQ-41 | Détail du ticket par l'agent | Messages liés dans l'ordre, « Voir dans la conversation » | Test Pest + test JS |
| E04-REQ-42 | Ajout de messages | Ligne `ticket.messages_added` avec les identifiants ; événement publié après validation | Test Pest (`Event::fake`) |

Verify: le test sélectionne deux messages d'un groupe et crée `SAV-000124`, puis ajoute une relance au même ticket et lie un des messages à un second ticket : deux pastilles sous ce message ; un ajout vers un ticket d'une autre conversation et une note interne sont refusés ; un agent qui ne voit pas le second ticket n'en voit pas la pastille. En développement, dans le groupe de test, deux demandes différentes deviennent deux tickets (P05).

## References

- parent — _bmad-output/initiative-sav-v1/tickets/epic-tickets-et-clients/epic-tickets-et-clients.md, section Requirements
- spec — docs/01-besoins-et-acceptation.md, section F09
- spec — docs/02-regles-metier.md, sections R17 et R31
- spec — docs/03-ecrans-et-parcours.md, sections 3.2 Détail et 4.2 Création, parcours P03 et P05
- spec — docs/04-donnees-et-relations.md, section Tickets (`ticket_messages`)
- spec — docs/06-plan-de-realisation-et-tests.md, section Tickets
- spec — docs/07-questions-ouvertes.md, Q18, Q19, Q50 et Q51
- design — _bmad-output/initiative-sav-v1/ux-system-sav/EXPERIENCE.md#component-patterns
- design — _bmad-output/initiative-sav-v1/ux-system-sav/EXPERIENCE.md#interaction-primitives
- design — _bmad-output/initiative-sav-v1/ux-system-sav/EXPERIENCE.md#key-flows
- design — _bmad-output/initiative-sav-v1/ux-system-sav/mockups/prototype/index.html (écran #/conversations, mode sélection et pastilles)
- architecture — _bmad-output/initiative-sav-v1/arch-spine-sav/arch-spine-sav.md (AD-2, AD-4, AD-12)

## Notes

- Assumption: R17 « Ajouter des messages à un ticket existant » et « Créer un ticket » depuis une conversation (périmètre de la conversation) sont testés ici pour les cinq rôles.
- Assumption: le raccourci `T` (créer un ticket depuis la sélection, EXPERIENCE.md) ouvre le dialogue quand au moins un message est coché.
- Assumption: les textes au singulier (« 1 message sélectionné », « 1 message ajouté à … ») suivent la règle de pluriel du français ; le plan les fixe.
- Risque élevé (lien vers un ticket d'une autre conversation ou pastille d'un ticket invisible) : en plus des critères, un test vérifie que chaque écriture dans `ticket_messages` contrôle côté serveur la conversation du message et celle du ticket dans la même transaction.
