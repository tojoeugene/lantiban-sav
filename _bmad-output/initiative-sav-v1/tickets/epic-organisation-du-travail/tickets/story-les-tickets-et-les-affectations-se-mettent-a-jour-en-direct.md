---
id: 4
type: story
title: "Les tickets et les affectations se mettent à jour en direct chez ceux qui les voient"
parent: epic-organisation-du-travail
covers: [E05-REQ-20, E05-REQ-21, E05-REQ-22, E05-REQ-23, E05-REQ-24]
invariants: [INV-1, INV-4, INV-6]
context: [_bmad-output/initiative-sav-v1/ux-system-sav/DESIGN.md, _bmad-output/initiative-sav-v1/ux-system-sav/EXPERIENCE.md, _bmad-output/initiative-sav-v1/ux-system-sav/mockups/prototype/index.html, _bmad-output/initiative-sav-v1/arch-spine-sav/arch-spine-sav.md, docs/03-ecrans-et-parcours.md, docs/04-donnees-et-relations.md]
after: [3]
refined: true
hitl: false
risk: medium
---

# Les tickets et les affectations se mettent à jour en direct chez ceux qui les voient

## Description

Les événements de ticket publiés depuis le Lot 4 et les affectations sont diffusés sur `team.{id}.tickets` et `user.{id}` ; liste, détail, compteur, pastilles et panneau de contexte se rechargent seuls, avec le même secours que les conversations.

## Requirements

- **E05-REQ-20 — Abonnement :** L'application shall autoriser `team.{id}.tickets` à l'accès global aux tickets, ou à un membre de l'équipe qui peut voir les tickets.
- **E05-REQ-20 — Refus :** IF le compte est désactivé, non connecté ou étranger à l'équipe, THEN l'application shall refuser l'abonnement.
- **E05-REQ-20 — Intervenant :** L'application shall autoriser un intervenant sur les canaux de tickets de ses équipes, jamais sur un canal de conversation (Q21).
- **E05-REQ-21 — Événements :** WHEN un ticket est créé, modifié, change de statut, reçoit des messages ou un commentaire, l'application shall diffuser l'événement correspondant (Q63).
- **E05-REQ-21 — Destinataires :** L'application shall diffuser chaque événement au canal de l'équipe, et aux canaux personnels du responsable et du demandeur qui voient le ticket.
- **E05-REQ-21 — Charge mince :** Un événement de ticket shall porter seulement son nom, l'identifiant de l'élément et celui du ticket (AD-5).
- **E05-REQ-21 — Pas de canal de conversation :** IF un ticket est lié à une conversation, THEN l'application shall ne rien diffuser de ce ticket sur le canal de la conversation (Q63).
- **E05-REQ-21 — Reverb arrêté :** IF la diffusion échoue, THEN l'application shall conserver l'action et journaliser le nom et les identifiants de l'événement (Q49).
- **E05-REQ-22 — Ticket affecté :** WHEN un ticket est affecté, l'application shall diffuser `ticket.assigned` aux équipes et responsables ancien et nouveau (Q63).
- **E05-REQ-22 — Conversation affectée :** WHEN une conversation est affectée, l'application shall diffuser `conversation.assigned` à son canal et aux équipes et agents ancien et nouveau (Q63).
- **E05-REQ-23 — Liste et compteur :** WHEN un événement de ticket arrive, l'interface shall recharger la liste ouverte et le compteur, avec la vue, les filtres et la page en cours.
- **E05-REQ-23 — Détail :** WHEN un événement concerne le ticket ouvert, l'interface shall recharger ses informations, messages liés, commentaires et historique.
- **E05-REQ-23 — Saisie préservée :** WHEN un rechargement en direct survient, l'interface shall conserver le commentaire en cours et le dialogue ouvert.
- **E05-REQ-23 — Pastilles :** WHEN un événement de ticket arrive, l'interface shall recharger les pastilles et « Tickets de cette conversation » de la conversation ouverte.
- **E05-REQ-23 — Regroupement :** WHEN plusieurs événements arrivent en moins de 300 ms, l'interface shall faire un seul rechargement (Q49).
- **E05-REQ-23 — Accès perdu :** WHEN l'élément ouvert quitte le périmètre de l'utilisateur, l'interface shall le remplacer par la liste avec « Cet élément n'est plus accessible. » (Q63).
- **E05-REQ-24 — Secours :** WHILE la connexion temps réel est perdue, la liste et le détail des tickets shall se recharger toutes les 30 secondes.

## Invariants & Boundaries

- Binding invariants: `INV-1` (permission et périmètre R17 vérifiés côté serveur, jamais un nom de rôle), `INV-4` (ni texte, ni token, ni nom dans les journaux et les événements), `INV-6` (tests sur PostgreSQL).
- Must not change: les canaux et événements des conversations (Q49) ; la remise à zéro des non-lus, jamais faite par un rechargement en direct (R27) ; les actions qui publient les événements.
- Hors story: tableau de bord et charge de l'équipe en direct (stories 9 et 10, qui réutilisent ces canaux) ; Reverb en production (epic-exploitation-production).

## Verification

| Case / ID | Input / Condition | Expected Observable Output | Check Method |
| --- | --- | --- | --- |
| E05-REQ-20 | Cinq rôles, équipe étrangère, compte désactivé, canal d'une conversation pour l'intervenant | Abonnement accordé ou refusé selon R17 ; intervenant refusé sur la conversation | Test Pest (dataset R17) |
| E05-REQ-21 | Chaque action de ticket ; ticket Direction demandé par Fanja | Un événement par action sur l'équipe, le responsable et la demandeuse ; aucun texte ni nom | Test Pest |
| E05-REQ-21 | Ticket lié à une conversation ; transaction annulée ; Reverb arrêté | Rien sur le canal de conversation ; aucun événement ; action réussie et échec journalisé | Test Pest (négatif) |
| E05-REQ-22 | Ticket puis conversation passés de Support · Hery à Logistique · Lova | Un événement pour chaque ancien et nouveau canal | Test Pest |
| E05-REQ-23 | Commentaire en cours de saisie, collègue qui change le statut | Statut à jour, saisie intacte, un seul rechargement pour trois événements | Test JS |
| E05-REQ-23 | Ticket ouvert réaffecté hors du périmètre | Retour à la liste avec « Cet élément n'est plus accessible. » | Test Pest + test JS |
| E05-REQ-24 | Connexion coupée puis rétablie sur `/tickets` | Rechargement toutes les 30 s, arrêté au retour | Test JS |

Verify: avec deux navigateurs, un superviseur réaffecte un ticket et change son statut : la liste, le détail et le compteur du collègue changent sans rechargement manuel et son commentaire en cours reste ; l'ancien responsable voit la ligne disparaître ; un intervenant ne peut pas s'abonner à une conversation ; aucune charge diffusée ne contient de texte.

## References

- parent — _bmad-output/initiative-sav-v1/tickets/epic-organisation-du-travail/epic-organisation-du-travail.md, section Requirements
- spec — docs/01-besoins-et-acceptation.md, F06, F10 et F11
- spec — docs/02-regles-metier.md, R17 et R30
- spec — docs/03-ecrans-et-parcours.md, sections 3.2 Détail et 4 Tickets
- spec — docs/06-plan-de-realisation-et-tests.md, Lot 5 et section 2 Tests fonctionnels obligatoires
- spec — docs/07-questions-ouvertes.md, Q28, Q49, Q53, Q60, Q63
- design — _bmad-output/initiative-sav-v1/ux-system-sav/DESIGN.md
- design — _bmad-output/initiative-sav-v1/ux-system-sav/EXPERIENCE.md#state-patterns
- design — _bmad-output/initiative-sav-v1/ux-system-sav/EXPERIENCE.md#component-patterns
- design — _bmad-output/initiative-sav-v1/ux-system-sav/mockups/prototype/index.html (écrans #/tickets et #/conversations)
- architecture — _bmad-output/initiative-sav-v1/arch-spine-sav/arch-spine-sav.md (AD-2, AD-4, AD-5)

## Notes

- Assumption: Q63 (docs/07, à confirmer) — événements, canaux, signal unique à l'ancien périmètre, écran dont l'accès est perdu.
