---
id: 5
type: story
title: "Les commentaires internes du ticket sont partagés avec l'équipe et ne partent jamais vers Telegram"
parent: epic-tickets-et-clients
covers: [E04-REQ-52, E04-REQ-53, E04-REQ-54, E04-REQ-55, E04-REQ-56, E04-REQ-57]
invariants: [INV-1, INV-2, INV-5, INV-6]
context: [_bmad-output/initiative-sav-v1/ux-system-sav/DESIGN.md, _bmad-output/initiative-sav-v1/ux-system-sav/EXPERIENCE.md, _bmad-output/initiative-sav-v1/ux-system-sav/mockups/prototype/index.html, _bmad-output/initiative-sav-v1/arch-spine-sav/arch-spine-sav.md]
after: [4]
refined: true
hitl: false
risk: high
---

# Les commentaires internes du ticket sont partagés avec l'équipe et ne partent jamais vers Telegram

## Description

Le détail du ticket porte un fil de commentaires internes, au fond jaune comme les notes, où l'équipe, le demandeur et l'intervenant rendent compte ; un commentaire n'atteint jamais Telegram et entre à l'historique du ticket (story 4) sans son texte.

## Requirements

- **E04-REQ-52 — Composeur :** WHILE l'utilisateur peut commenter le ticket, le détail shall afficher le champ « Ajouter un commentaire » et son bouton, au fond jaune des notes internes.
- **E04-REQ-52 — Enregistrement :** WHEN un utilisateur autorisé ajoute un commentaire, l'application shall enregistrer dans `ticket_comments` son texte, son auteur et sa date.
- **E04-REQ-52 — Fil :** Le détail shall afficher les commentaires du plus ancien au plus récent, avec auteur et date courte, la date complète au survol.
- **E04-REQ-52 — Visibles :** WHEN un utilisateur qui voit le ticket ouvre son détail, l'application shall lui afficher tous les commentaires du ticket (R32).
- **E04-REQ-52 — Raccourci :** WHEN l'utilisateur appuie sur `Ctrl + Entrée` dans le champ, l'application shall ajouter le commentaire.
- **E04-REQ-53 — Jamais en file :** IF un contenu est un commentaire de ticket, THEN l'application shall ne jamais placer de job dans `telegram-outbound` pour lui.
- **E04-REQ-53 — Jamais d'appel :** WHEN un commentaire est ajouté, l'application shall n'émettre aucune requête vers l'API Telegram.
- **E04-REQ-53 — Hors des messages :** L'application shall enregistrer un commentaire hors de la table `messages`, sans statut d'envoi ni identifiant Telegram (R32).
- **E04-REQ-54 — Vide :** IF le commentaire est vide ou ne contient que des espaces, THEN l'application shall le refuser avec « Saisissez un commentaire. » sous le champ.
- **E04-REQ-54 — Trop long :** IF le commentaire dépasse 4 096 caractères, THEN l'application shall le refuser avec « Le commentaire ne doit pas dépasser 4 096 caractères. ».
- **E04-REQ-54 — Sans fichier :** IF une requête de commentaire porte un fichier, THEN l'application shall la refuser sans rien enregistrer (Q52).
- **E04-REQ-55 — Droit de commenter :** IF l'utilisateur n'a pas la permission de commenter un ticket, THEN l'application shall répondre 403 sans rien enregistrer.
- **E04-REQ-55 — Hors périmètre :** IF le ticket est hors du périmètre de l'utilisateur, THEN l'application shall répondre 404 sans rien enregistrer.
- **E04-REQ-55 — Demandeur et intervenant :** WHEN le demandeur ou l'intervenant responsable commente un ticket de son périmètre, l'application shall enregistrer le commentaire (R17, Q24, Q25).
- **E04-REQ-55 — Lecture seule :** WHILE l'utilisateur ne peut pas commenter, le détail shall masquer le composeur et garder le fil visible.
- **E04-REQ-56 — Sans effet :** WHEN un commentaire est ajouté, l'application shall laisser inchangés statut, priorité, échéance, équipe et responsable du ticket.
- **E04-REQ-56 — Immuable :** Le fil shall n'offrir ni modification ni suppression d'un commentaire (Q52).
- **E04-REQ-57 — Historique :** WHEN un commentaire est ajouté, l'application shall inscrire `ticket.comment_added` avec l'identifiant du commentaire, sans son texte, dans la même transaction.
- **E04-REQ-57 — Historique affiché :** WHEN un commentaire est ajouté, la section « Historique » shall afficher « a ajouté un commentaire ».
- **E04-REQ-57 — Événement :** WHEN l'ajout est validé, l'application shall publier `TicketCommentAdded`, sans diffusion temps réel (AD-4, Q53).

## Invariants & Boundaries

- Binding invariants: `INV-1` (permission « commenter un ticket » et périmètre, demandeur compris, vérifiés côté serveur), `INV-2` (un commentaire n'atteint jamais la file ni l'API Telegram), `INV-5` (dates en UTC), `INV-6` (tests sur PostgreSQL).
- Must not change: les notes internes des conversations et la file d'envoi (Lot 3) ; l'historique et le statut du ticket (story 4).
- Hors story: mention `@collègue` et notification (epic-organisation-du-travail, F14, F15) ; mise à jour en direct chez les collègues (Q53).

## Verification

| Case / ID | Input / Condition | Expected Observable Output | Check Method |
| --- | --- | --- | --- |
| E04-REQ-52 | Agent ajoute « Client rappelé » ; superviseur de l'équipe ouvre le ticket | Commentaire enregistré avec auteur ; affiché au superviseur, du plus ancien au plus récent | Test Pest + test JS |
| E04-REQ-53 | Ajout avec `Queue::fake` et `Http::preventStrayRequests()` | Aucun job `telegram-outbound`, aucune requête HTTP ; aucune ligne `messages` créée | Test Pest |
| E04-REQ-54 | Commentaire vide ; 4 097 caractères ; requête avec fichier | Trois refus, aucun commentaire | Test Pest (négatif) |
| E04-REQ-55 | Observateur commente ; agent d'une autre équipe | 403 ; 404 ; rien n'est enregistré | Test Pest (négatif, dataset R17) |
| E04-REQ-55 | Agent Support demandeur d'un ticket Direction ; intervenante responsable | Les deux commentaires enregistrés | Test Pest |
| E04-REQ-56 | Ticket « En attente », échéance vendredi, reçoit un commentaire | Statut, échéance et affectation inchangés ; aucun bouton de modification ou suppression | Test Pest + test JS |
| E04-REQ-57 | Ajout d'un commentaire | `ticket.comment_added` sans texte dans `details` ; « a ajouté un commentaire » affiché ; événement publié après validation | Test Pest (`Event::fake`) |

Verify: le test ajoute un commentaire avec `Queue::fake` et `Http::preventStrayRequests()` : aucun job ni appel Telegram ; le demandeur d'un ticket confié à Direction et l'intervenant responsable commentent ; un observateur reçoit 403 ; un commentaire vide est refusé ; statut et échéance restent inchangés.

## References

- parent — _bmad-output/initiative-sav-v1/tickets/epic-tickets-et-clients/epic-tickets-et-clients.md, section Requirements
- spec — docs/01-besoins-et-acceptation.md, sections F09 et F10
- spec — docs/02-regles-metier.md, sections R17 et R32
- spec — docs/03-ecrans-et-parcours.md, section 4.3 Détail, parcours P07
- spec — docs/04-donnees-et-relations.md, section Tickets (`ticket_comments`)
- spec — docs/06-plan-de-realisation-et-tests.md, section Tickets
- spec — docs/07-questions-ouvertes.md, Q24, Q25 et Q52
- design — _bmad-output/initiative-sav-v1/ux-system-sav/EXPERIENCE.md#component-patterns
- design — _bmad-output/initiative-sav-v1/ux-system-sav/EXPERIENCE.md#key-flows
- design — _bmad-output/initiative-sav-v1/ux-system-sav/mockups/prototype/index.html (écran #/tickets, commentaires du ticket)
- architecture — _bmad-output/initiative-sav-v1/arch-spine-sav/arch-spine-sav.md (AD-4, AD-12)

## Notes

- Assumption: R17 « Commenter un ticket » et la lecture des commentaires (« Voir tickets, messages liés, commentaires… ») sont testés ici pour les cinq rôles.
- Risque élevé (commentaire interne montré au client) : en plus des critères, un test ajoute commentaires, notes et réponses sur un ticket lié à une conversation et vérifie que seules les réponses atteignent le faux Telegram.
