---
id: 10
type: story
title: "Un superviseur voit la charge de son équipe et répartit les tickets non affectés"
parent: epic-organisation-du-travail
covers: [E05-REQ-52, E05-REQ-53, E05-REQ-54, E05-REQ-55, E05-REQ-56]
invariants: [INV-1, INV-5, INV-6, INV-7]
context: [_bmad-output/initiative-sav-v1/ux-system-sav/DESIGN.md, _bmad-output/initiative-sav-v1/ux-system-sav/EXPERIENCE.md, _bmad-output/initiative-sav-v1/ux-system-sav/mockups/prototype/index.html, _bmad-output/initiative-sav-v1/arch-spine-sav/arch-spine-sav.md, docs/03-ecrans-et-parcours.md, docs/04-donnees-et-relations.md]
after: [9]
refined: true
hitl: false
risk: medium
---

# Un superviseur voit la charge de son équipe et répartit les tickets non affectés

## Description

L'écran `/charge` montre pour l'équipe choisie la charge de chaque membre, dont chaque nombre ouvre la liste correspondante, et permet d'affecter les tickets libres. La story clôt le Lot 5 par sa recette et son compte rendu.

## Requirements

- **E05-REQ-52 — Accès refusé :** IF un agent, un intervenant ou un observateur ouvre `/charge`, THEN l'application shall répondre 403.
- **E05-REQ-52 — Navigation :** La navigation shall afficher « Charge de l'équipe » aux seuls utilisateurs qui peuvent voir la charge.
- **E05-REQ-53 — Ligne :** Chaque ligne shall afficher conversations ouvertes, tickets nouveaux, ouverts, en attente, dont haute ou urgente, dont en retard.
- **E05-REQ-53 — Équipe choisie :** L'application shall compter pour chaque membre les seuls éléments de l'équipe choisie (Q69).
- **E05-REQ-53 — Sans conversations :** WHILE un membre ne peut pas répondre aux conversations, sa colonne « Conversations » shall afficher « — » (Q69).
- **E05-REQ-53 — Ancien membre :** IF un compte désactivé ou retiré garde des éléments en cours de l'équipe, THEN l'écran shall afficher sa ligne avec une mention (Q69).
- **E05-REQ-53 — Barre :** La barre de charge shall montrer les tickets nouveaux, ouverts et en attente, à l'échelle du membre le plus chargé.
- **E05-REQ-54 — Superviseur :** Le menu « Équipe » shall proposer à un superviseur ses seules équipes, la première par nom sélectionnée.
- **E05-REQ-54 — Équipe étrangère :** IF l'URL vise une équipe que l'utilisateur ne peut pas suivre, THEN l'application shall répondre 404.
- **E05-REQ-54 — Sans équipe :** WHILE un superviseur n'a aucune équipe, l'écran shall afficher « Vous n'êtes membre d'aucune équipe. ».
- **E05-REQ-55 — Lien :** WHEN l'utilisateur clique un nombre, l'application shall ouvrir la liste filtrée dont le total est ce nombre.
- **E05-REQ-55 — Plusieurs priorités :** Le filtre `priorite` des tickets shall accepter plusieurs valeurs séparées par des virgules (Q69).
- **E05-REQ-56 — Tickets non affectés :** L'écran shall lister les tickets en cours sans responsable de l'équipe, en retard et urgents d'abord, 50 au plus.
- **E05-REQ-56 — Affecter :** WHEN l'utilisateur choisit un membre actif dans « Affecter à… », le service partagé shall lui affecter le ticket.
- **E05-REQ-56 — Déjà pris :** IF le ticket a reçu un responsable entre-temps, THEN l'application shall refuser avec « Ce ticket est déjà affecté à {nom}. ».
- **E05-REQ-56 — Effets :** WHEN un ticket est affecté depuis la charge, l'application shall mettre à jour les nombres, l'historique et la notification du responsable.

## Invariants & Boundaries

- Binding invariants: `INV-1` (permission et périmètre R17 vérifiés côté serveur, jamais un nom de rôle), `INV-5` (dates en UTC, affichées dans `APP_DISPLAY_TIMEZONE`), `INV-6` (tests sur PostgreSQL), `INV-7` (équipe et responsable écrits par le seul service `app/Domain/Assignments`).
- Must not change: le service d'affectation et ses droits (stories 1 et 2) ; les scopes de liste et `Ticket::overdue()` ; les liens déjà partagés avec une seule priorité.
- Hors story: SLA, moyennes, exports, répartition automatique (docs/01 §5).

## Verification

| Case / ID | Input / Condition | Expected Observable Output | Check Method |
| --- | --- | --- | --- |
| E05-REQ-52 | Cinq rôles sur `/charge` | Superviseur et administrateur : page ; autres : 403 et entrée absente | Test Pest (dataset R17) |
| E05-REQ-53, E05-REQ-54 | Hery membre de Support et Logistique ; superviseur de Support seulement | Seuls les éléments Support comptés ; Logistique non proposée, 404 par l'URL | Test Pest (périmètre) |
| E05-REQ-53 | Intervenante membre ; compte désactivé avec 2 tickets en cours | « — » ; ligne « Compte désactivé » avec 2 | Test Pest |
| E05-REQ-55 | Clic sur chaque nombre, superviseur et administrateur ; `priorite=high,urgent` | Total de la liste égal au nombre | Test Pest |
| E05-REQ-56 | `SAV-000126` affecté à Fanja ; puis tentative sur un ticket déjà pris | Nombre de Fanja +1, historique, notification ; refus avec le nom | Test Pest + test JS |
| E05-REQ-54 | Superviseur sans équipe | « Vous n'êtes membre d'aucune équipe. » | Test Pest |

Verify: le test compare chaque nombre de la charge à la base et à la liste ouverte par son lien ; un superviseur affecte un ticket libre à Fanja, qui est notifiée ; un agent reçoit 403. Recette du Lot 5 (docs/06) : droits, notifications, affectations, persistance des tags et chiffres de la charge, puis compte rendu de docs/06 §4.

## References

- parent — _bmad-output/initiative-sav-v1/tickets/epic-organisation-du-travail/epic-organisation-du-travail.md, section Requirements
- spec — docs/01-besoins-et-acceptation.md, F11 et F17
- spec — docs/02-regles-metier.md, R15, R16 et R17
- spec — docs/03-ecrans-et-parcours.md, section 12 Charge de l'équipe, parcours P08
- spec — docs/06-plan-de-realisation-et-tests.md, Lot 5 et section 2 Tests fonctionnels obligatoires
- spec — docs/07-questions-ouvertes.md, Q22, Q23, Q29, Q61, Q69
- design — _bmad-output/initiative-sav-v1/ux-system-sav/DESIGN.md
- design — _bmad-output/initiative-sav-v1/ux-system-sav/EXPERIENCE.md#component-patterns
- design — _bmad-output/initiative-sav-v1/ux-system-sav/EXPERIENCE.md#key-flows
- design — _bmad-output/initiative-sav-v1/ux-system-sav/mockups/prototype/index.html (écran #/charge)
- architecture — _bmad-output/initiative-sav-v1/arch-spine-sav/arch-spine-sav.md (AD-2, AD-14, AD-15)

## Notes

- Assumption: Q69 (docs/07, à confirmer) — éléments comptés par équipe, anciens membres, filtre à plusieurs priorités, tickets libres listés.
