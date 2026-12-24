---
id: 9
type: story
title: "Le tableau de bord montre à chacun ses chiffres, ses tâches, ses conversations et ses demandes"
parent: epic-organisation-du-travail
covers: [E05-REQ-46, E05-REQ-47, E05-REQ-48, E05-REQ-49, E05-REQ-50, E05-REQ-51]
invariants: [INV-1, INV-5, INV-6, INV-7]
context: [_bmad-output/initiative-sav-v1/ux-system-sav/DESIGN.md, _bmad-output/initiative-sav-v1/ux-system-sav/EXPERIENCE.md, _bmad-output/initiative-sav-v1/ux-system-sav/mockups/prototype/index.html, _bmad-output/initiative-sav-v1/arch-spine-sav/arch-spine-sav.md, docs/03-ecrans-et-parcours.md, docs/04-donnees-et-relations.md]
after: [8]
refined: true
hitl: false
risk: medium
---

# Le tableau de bord montre à chacun ses chiffres, ses tâches, ses conversations et ses demandes

## Description

La page d'accueil affiche les quatre chiffres du périmètre, chacun menant à la liste qui compte les mêmes éléments, puis « Mes tâches », « Mes conversations » et « Mes demandes » ; l'intervenant a ses propres chiffres et peut s'affecter un ticket libre.

## Requirements

- **E05-REQ-46 — Conversations :** Le tableau de bord shall afficher les conversations du périmètre ouvertes, ouvertes sans agent, et ouvertes de priorité urgente (F17).
- **E05-REQ-46 — Tickets :** Le tableau de bord shall afficher les tickets du périmètre aux statuts nouveau, ouvert ou en attente (F17).
- **E05-REQ-46 — Comptés par requête :** L'application shall calculer chaque chiffre avec les scopes des listes, sans valeur stockée (AD-14).
- **E05-REQ-47 — Chiffres de l'intervenant :** WHILE l'utilisateur ne peut pas voir les conversations, les chiffres shall être mes tickets ouverts, en retard, urgents, et non affectés de mon équipe.
- **E05-REQ-48 — Lien :** WHEN l'utilisateur clique un chiffre, l'application shall ouvrir la liste filtrée dont le total est ce chiffre.
- **E05-REQ-48 — Filtres de conversations :** La liste des conversations shall accepter les filtres `statut` et `priorite`, combinables et conservés dans l'URL (Q68).
- **E05-REQ-48 — Tout mon périmètre :** La liste des tickets shall proposer sans accès global la vue « Tout mon périmètre », limitée à `Ticket::visibleTo` (Q68).
- **E05-REQ-48 — Valeur inconnue :** IF une valeur de filtre est inconnue, THEN la liste shall l'ignorer sans erreur.
- **E05-REQ-49 — Contenu :** « Mes tâches » shall lister au plus 10 tickets nouveaux, ouverts ou en attente dont l'utilisateur est responsable, avec leur nombre total.
- **E05-REQ-49 — Ordre :** « Mes tâches » shall trier les tickets par retard, puis priorité décroissante, puis échéance la plus proche (Q68).
- **E05-REQ-49 — Aucune tâche :** WHILE l'utilisateur n'a aucun ticket en cours, « Mes tâches » shall afficher « Aucune tâche en cours. ».
- **E05-REQ-50 — Mes conversations :** WHILE l'utilisateur peut répondre, le tableau de bord shall lister au plus 10 conversations ouvertes qui lui sont affectées.
- **E05-REQ-50 — Mes demandes :** Le tableau de bord shall lister au plus 10 tickets en cours créés par l'utilisateur dont il n'est pas le responsable (Q68).
- **E05-REQ-50 — Observateur :** WHILE l'utilisateur est en lecture seule, le tableau de bord shall afficher les chiffres sans les trois listes de travail (Q68).
- **E05-REQ-51 — M'affecter :** WHEN l'utilisateur clique « M'affecter » sur un ticket non affecté de son équipe, l'application shall l'affecter par le service partagé (INV-7).
- **E05-REQ-46 — En direct :** WHEN un événement de conversation ou de ticket arrive, le tableau de bord shall recharger ses chiffres et ses listes (AD-5).

## Invariants & Boundaries

- Binding invariants: `INV-1` (permission et périmètre R17 vérifiés côté serveur, jamais un nom de rôle), `INV-5` (dates en UTC, affichées dans `APP_DISPLAY_TIMEZONE`), `INV-6` (tests sur PostgreSQL), `INV-7` (équipe et responsable écrits par le seul service `app/Domain/Assignments`).
- Must not change: les définitions de vues et de filtres existantes (Q44, Q53, Q59) ; « Tous », réservée à l'accès global ; les compteurs de navigation ; `Ticket::overdue()`.
- Hors story: charge de l'équipe (story 10) ; graphiques, périodes et statistiques (hors F17).

## Verification

| Case / ID | Input / Condition | Expected Observable Output | Check Method |
| --- | --- | --- | --- |
| E05-REQ-46 | Éléments de trois équipes, dont une conversation sans équipe ; cinq rôles | Chaque chiffre égale le compte en base du périmètre ; élément étranger non compté | Test Pest (dataset R17) |
| E05-REQ-47, E05-REQ-51 | Intervenante avec 4 tickets dont 1 en retard et 2 urgents ; 1 ticket libre | 4, 1, 2, 1 ; après « M'affecter » : 5 et 0 | Test Pest + test JS |
| E05-REQ-48 | Clic sur chacun des quatre chiffres, pour un agent et un administrateur | Total de la liste égal au chiffre | Test Pest |
| E05-REQ-48 | Agent sans accès global ; `vue=tous` forcé ; `statut=inconnu` sur les conversations | « Tout mon périmètre » proposée ; vue par défaut ; valeur ignorée | Test Pest (périmètre) |
| E05-REQ-49 | Tickets en retard, urgent, normal avec et sans échéance ; 12 tickets | Ordre fixé par Q68 ; 10 lignes et total 12 | Test Pest |
| E05-REQ-49, E05-REQ-46 | Ticket dû le 10 à 23:59 puis le 11 à 00:00, heure de Madagascar | En retard le 11 seulement | Test Pest |
| E05-REQ-50 | Demande confiée à Direction, demande que l'agent s'est affectée, observateur | La première seulement ; aucune liste pour l'observateur | Test Pest + test JS |

Verify: pour les cinq rôles et des éléments de trois équipes, le test compare chaque chiffre à la base et à la liste ouverte par son lien ; « Mes tâches » met en tête les tickets en retard puis urgents ; l'intervenante s'affecte un ticket libre depuis son tableau de bord.

## References

- parent — _bmad-output/initiative-sav-v1/tickets/epic-organisation-du-travail/epic-organisation-du-travail.md, section Requirements
- spec — docs/01-besoins-et-acceptation.md, F17
- spec — docs/02-regles-metier.md, R15, R17 et R25
- spec — docs/03-ecrans-et-parcours.md, section 2 Tableau de bord
- spec — docs/06-plan-de-realisation-et-tests.md, Lot 5 et section 2 Tests fonctionnels obligatoires
- spec — docs/07-questions-ouvertes.md, Q01, Q21, Q23, Q25, Q29, Q59, Q68
- design — _bmad-output/initiative-sav-v1/ux-system-sav/DESIGN.md
- design — _bmad-output/initiative-sav-v1/ux-system-sav/EXPERIENCE.md#component-patterns
- design — _bmad-output/initiative-sav-v1/ux-system-sav/EXPERIENCE.md#state-patterns
- design — _bmad-output/initiative-sav-v1/ux-system-sav/mockups/prototype/index.html (écran d'accueil #/)
- architecture — _bmad-output/initiative-sav-v1/arch-spine-sav/arch-spine-sav.md (AD-2, AD-5, AD-14, AD-15)

## Notes

- Assumption: Q68 (docs/07, à confirmer) — ordre des tâches, listes de 10, vue « Tout mon périmètre », filtres ajoutés aux conversations, tableau de l'observateur.
- Assumption: les variantes d'affichage dépendent des permissions (`conversations.view`, `messages.reply`), jamais d'un nom de rôle (INV-1).
