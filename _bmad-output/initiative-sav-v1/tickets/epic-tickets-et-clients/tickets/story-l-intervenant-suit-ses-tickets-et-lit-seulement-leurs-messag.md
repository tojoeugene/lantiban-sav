---
id: 7
type: story
title: "L'intervenant suit ses tickets et lit seulement leurs messages liés, jamais la conversation"
parent: epic-tickets-et-clients
covers: [E04-REQ-63, E04-REQ-64, E04-REQ-65, E04-REQ-66]
invariants: [INV-1, INV-6]
context: [_bmad-output/initiative-sav-v1/ux-system-sav/DESIGN.md, _bmad-output/initiative-sav-v1/ux-system-sav/EXPERIENCE.md, _bmad-output/initiative-sav-v1/ux-system-sav/mockups/prototype/index.html, _bmad-output/initiative-sav-v1/arch-spine-sav/arch-spine-sav.md]
after: [6]
refined: true
hitl: false
risk: high
---

# L'intervenant suit ses tickets et lit seulement leurs messages liés, jamais la conversation

## Description

Tout utilisateur qui voit un ticket lit ses messages liés et leurs pièces jointes en lecture seule, même sans voir la conversation : l'intervenant et le superviseur d'une autre équipe n'ont ni lien vers la conversation, ni rappel d'un message cité non lié. `Message::visibleTo` s'élargit aux messages liés à un ticket visible (AD-2), et la pièce jointe suit son message. La story clôt le parcours P07 avec le statut (story 4) et les commentaires (story 5).

## Requirements

- **E04-REQ-63 — Messages liés lisibles :** WHEN un utilisateur qui voit un ticket mais pas sa conversation ouvre le détail, l'application shall afficher les messages liés du plus ancien au plus récent, avec auteur, date et texte.
- **E04-REQ-63 — Lecture seule :** WHILE l'utilisateur ne voit pas la conversation du ticket, le détail shall afficher les messages liés sans « Voir dans la conversation », sans « Répondre à ce message » ni sélection.
- **E04-REQ-63 — Périmètre élargi :** L'application shall rendre visible un message lié à un ticket visible par l'utilisateur, par le seul scope `Message::visibleTo` (AD-2).
- **E04-REQ-63 — Note jamais visible :** IF un message est une note interne, THEN l'application shall ne jamais la montrer à un utilisateur qui ne voit pas sa conversation (R17).
- **E04-REQ-64 — Messages non liés cachés :** IF un message de la conversation n'est lié à aucun ticket visible par l'utilisateur et qu'il ne voit pas la conversation, THEN l'application shall ne jamais le montrer.
- **E04-REQ-64 — Rappel d'un message cité :** IF un message lié cite un message que l'utilisateur ne voit pas, THEN le détail shall afficher le message lié sans ce rappel (Q53).
- **E04-REQ-65 — Fichier d'un message lié :** WHEN un utilisateur qui voit un message lié demande son fichier ou son aperçu, l'application shall le servir par la route contrôlée existante (R19, AD-13).
- **E04-REQ-65 — Fichier non lié :** IF le fichier appartient à un message que l'utilisateur ne voit pas, THEN l'application shall répondre 404 sans révéler son existence.
- **E04-REQ-66 — Liste des conversations :** IF un intervenant demande la liste ou le détail d'une conversation, même liée à son ticket, THEN l'application shall répondre 403 (Q21).
- **E04-REQ-66 — Navigation :** WHILE l'utilisateur n'a pas la permission de voir les conversations, la navigation shall masquer l'entrée « Conversations ».
- **E04-REQ-66 — Canal refusé :** IF un intervenant demande l'abonnement au canal d'une conversation liée à son ticket, THEN l'application shall le refuser (Q21, Q49).

## Invariants & Boundaries

- Binding invariants: `INV-1` (lecture des messages liés, des pièces jointes et refus des conversations vérifiés côté serveur, par permission et périmètre, jamais par nom de rôle), `INV-6` (tests sur PostgreSQL).
- Must not change: le fil, les compteurs et les canaux des conversations, qui gardent `Conversation::visibleTo` (Lot 3) ; l'élargissement de `Message::visibleTo` ne doit ajouter aucun message au fil d'une conversation ni à la liste des conversations.
- Hors story: « Mes tâches » et « M'affecter » de l'intervenant (epic-organisation-du-travail, F11, F17).

## Verification

| Case / ID | Input / Condition | Expected Observable Output | Check Method |
| --- | --- | --- | --- |
| E04-REQ-63 | Intervenante responsable d'un ticket lié à deux messages d'un groupe de trois messages et une note | Deux messages, dans l'ordre, sans lien ni action ; ni le troisième message ni la note | Test Pest + test JS |
| E04-REQ-63 | Superviseur Direction voit un ticket Direction créé depuis une conversation Support | Messages liés affichés sans « Voir dans la conversation » ; URL de la conversation 404 | Test Pest (périmètre) |
| E04-REQ-64 | Message lié qui cite le troisième message non lié | Message lié affiché sans rappel | Test Pest |
| E04-REQ-65 | Intervenante télécharge la photo d'un message lié, puis le fichier du message non lié | Fichier servi ; 404 | Test Pest (négatif) |
| E04-REQ-66 | Intervenante ouvre `/conversations` et l'URL de la conversation liée ; demande le canal `conversation.{id}` | 403 ; 403 ; abonnement refusé ; aucune entrée « Conversations » | Test Pest (négatif, dataset R17) |
| Must not change | Agent Support ouvre la conversation après l'élargissement | Fil, compteur et non-lus identiques à avant | Test Pest (régression) |

Verify: le test affecte à une intervenante un ticket lié à deux messages d'un groupe : elle les lit avec leur photo, sans lien vers la conversation ni le troisième message du groupe ; l'URL de la conversation répond 403, la pièce jointe d'un message non lié 404 ; elle change le statut et commente ; l'abonnement au canal de la conversation reste refusé. En développement, un compte intervenant de test suit le parcours P07 sur un ticket créé depuis le groupe de test.

## References

- parent — _bmad-output/initiative-sav-v1/tickets/epic-tickets-et-clients/epic-tickets-et-clients.md, section Requirements
- spec — docs/01-besoins-et-acceptation.md, sections 2.4 Intervenant et F10
- spec — docs/02-regles-metier.md, sections R17 et R19
- spec — docs/03-ecrans-et-parcours.md, section 4.3 Détail, parcours P07
- spec — docs/05-architecture-et-deploiement.md, section 3 Organisation du code (Périmètre)
- spec — docs/06-plan-de-realisation-et-tests.md, sections Comptes et droits, Tickets et Fichiers
- spec — docs/07-questions-ouvertes.md, Q21, Q49 et Q53
- design — _bmad-output/initiative-sav-v1/ux-system-sav/EXPERIENCE.md#foundation
- design — _bmad-output/initiative-sav-v1/ux-system-sav/EXPERIENCE.md#key-flows
- design — _bmad-output/initiative-sav-v1/ux-system-sav/mockups/prototype/index.html (écran #/tickets, détail du ticket vu par un intervenant)
- architecture — _bmad-output/initiative-sav-v1/arch-spine-sav/arch-spine-sav.md (AD-2, AD-5, AD-13)

## Notes

- Assumption: R17 « Voir tickets, messages liés, commentaires, pièces jointes et historique » est vérifié ici pour l'intervenant (« des conversations, seulement les messages liés à ses tickets ») et pour un superviseur d'une autre équipe.
- Risque élevé (message ou fichier d'une conversation montré à qui ne doit pas le voir) : en plus des critères, un test parcourt toutes les requêtes qui lisent `messages` hors du détail de ticket (fil, liste, dernier message, compteurs, canaux) et vérifie qu'aucune ne passe par la branche « message lié » de `Message::visibleTo`.
