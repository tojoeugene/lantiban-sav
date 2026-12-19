---
id: 6
type: story
title: "La liste des tickets offre les vues Mes tickets, Mes demandes, Mon équipe, Non affectés et le filtre En retard"
parent: epic-tickets-et-clients
covers: [E04-REQ-58, E04-REQ-59, E04-REQ-60, E04-REQ-61, E04-REQ-62]
invariants: [INV-1, INV-5, INV-6]
context: [_bmad-output/initiative-sav-v1/ux-system-sav/DESIGN.md, _bmad-output/initiative-sav-v1/ux-system-sav/EXPERIENCE.md, _bmad-output/initiative-sav-v1/ux-system-sav/mockups/prototype/index.html, _bmad-output/initiative-sav-v1/arch-spine-sav/arch-spine-sav.md]
after: [5]
refined: true
hitl: false
risk: medium
---

# La liste des tickets offre les vues Mes tickets, Mes demandes, Mon équipe, Non affectés et le filtre En retard

## Description

La liste simple de la story 2 devient la liste de docs/03 §4.1 : vues rapides et filtres combinables, conservés dans l'URL et limités au périmètre ; chaque ligne montre client, responsable, échéance et demandeur, et la navigation affiche le nombre de mes tickets ouverts.

## Requirements

- **E04-REQ-58 — Vues :** La liste shall proposer les vues « Mes tickets », « Mes demandes », « Mon équipe » et « Non affectés », « Mes tickets » par défaut (Q53).
- **E04-REQ-58 — Mes tickets :** WHEN la vue « Mes tickets » est choisie, la liste shall retenir les tickets dont l'utilisateur est le responsable.
- **E04-REQ-58 — Mes demandes :** WHEN la vue « Mes demandes » est choisie, la liste shall retenir les tickets créés par l'utilisateur (Q25).
- **E04-REQ-58 — Mon équipe :** WHEN la vue « Mon équipe » est choisie, la liste shall retenir les tickets dont l'équipe est l'une des équipes de l'utilisateur.
- **E04-REQ-58 — Non affectés :** WHEN la vue « Non affectés » est choisie, la liste shall retenir les tickets sans responsable des équipes de l'utilisateur, de toutes les équipes avec l'accès global.
- **E04-REQ-58 — Tous :** WHILE l'utilisateur a l'accès global aux tickets, la liste shall proposer la vue « Tous », absente pour les autres.
- **E04-REQ-59 — Filtres :** La liste shall proposer les filtres Statut (plusieurs valeurs), Priorité, Équipe, Agent et « En retard », combinables entre eux et avec la vue.
- **E04-REQ-59 — En retard :** WHEN le filtre « En retard » est actif, la liste shall retenir les seuls tickets du scope `Ticket::overdue()` (AD-15).
- **E04-REQ-59 — Menus :** Le menu « Équipe » shall proposer toutes les équipes, et le menu « Agent » les membres de l'équipe choisie, sinon de toutes les équipes proposées.
- **E04-REQ-59 — URL :** WHEN l'utilisateur change de vue ou de filtre, l'application shall inscrire la vue et les filtres dans l'URL, qui les restitue au rechargement.
- **E04-REQ-59 — Valeur invalide :** IF une valeur de vue ou de filtre de l'URL est inconnue, THEN l'application shall l'ignorer sans erreur.
- **E04-REQ-59 — Effacer :** WHILE au moins un filtre est actif, la liste shall afficher « Effacer les filtres ».
- **E04-REQ-60 — Périmètre :** L'application shall appliquer `Ticket::visibleTo` à chaque vue, chaque filtre, chaque page et au compteur de navigation (AD-2).
- **E04-REQ-60 — Vue interdite :** IF un utilisateur sans accès global demande la vue « Tous » par l'URL, THEN l'application shall afficher la vue par défaut.
- **E04-REQ-61 — Ligne :** Chaque ligne shall afficher numéro, titre, client, statut, priorité, équipe, responsable ou « Non affecté », échéance, date de création et demandeur.
- **E04-REQ-61 — En retard :** WHILE un ticket est en retard, sa ligne shall afficher « En retard » à côté de l'échéance.
- **E04-REQ-61 — Tri et pages :** La liste shall trier les tickets par date de création, la plus récente en tête, par pages de 50 lignes (Q53).
- **E04-REQ-61 — Page au-delà :** IF la page demandée dépasse la dernière, THEN l'application shall afficher la dernière page.
- **E04-REQ-61 — Liste vide :** WHILE aucun ticket n'est visible, la liste shall afficher « Aucun ticket pour l'instant. ».
- **E04-REQ-61 — Aucun résultat :** WHILE des filtres ne retiennent aucun ticket, la liste shall afficher « Aucun ticket ne correspond à ces filtres. » et « Effacer les filtres ».
- **E04-REQ-62 — Compteur :** L'entrée « Tickets » de la navigation shall afficher le nombre de tickets « Nouveau », « Ouvert » ou « En attente » dont l'utilisateur est le responsable (Q53).
- **E04-REQ-62 — Calculé :** L'application shall calculer ce compteur par requête, avec les mêmes scopes que la liste, sans valeur stockée (AD-14).

## Invariants & Boundaries

- Binding invariants: `INV-1` (`Ticket::visibleTo` et accès global vérifiés côté serveur pour chaque vue et filtre), `INV-5` (« en retard » au jour du fuseau d'affichage, dates affichées dans `APP_DISPLAY_TIMEZONE`), `INV-6` (tests sur PostgreSQL).
- Must not change: `Ticket::visibleTo` et `Ticket::overdue()` (stories 2 et 4) ; la liste des conversations et son compteur (Lot 3).
- Hors story: « Mes tâches », « Mes demandes » du tableau de bord et charge de l'équipe (epic-organisation-du-travail, F17) ; filtre par tag (F13) ; mise à jour en direct de la liste (Q53).

## Verification

| Case / ID | Input / Condition | Expected Observable Output | Check Method |
| --- | --- | --- | --- |
| E04-REQ-58 | Tickets de Support, Logistique et Direction ; agent Support demandeur d'un ticket Direction | « Mes tickets » : ses tickets ; « Mes demandes » : le ticket Direction ; « Mon équipe » : Support seulement ; « Non affectés » : Support sans responsable | Test Pest |
| E04-REQ-58, E04-REQ-60 | Administrateur ; agent qui force `vue=tous` | « Tous » pour l'administrateur ; vue par défaut pour l'agent | Test Pest |
| E04-REQ-59 | « Mon équipe » + « En retard » + priorité « Haute » ; URL rechargée ; `statut=inconnu` | Seuls les tickets en retard de priorité haute de l'équipe ; filtres restitués ; valeur inconnue ignorée | Test Pest + test JS |
| E04-REQ-60 | Superviseur Logistique filtre sur l'équipe Support | Aucun ticket Support hors de son périmètre | Test Pest (périmètre) |
| E04-REQ-61 | 55 tickets ; ticket sans responsable et en retard ; page 9 demandée | Deux pages triées par création ; « Non affecté » et « En retard » ; dernière page affichée | Test Pest + test JS |
| E04-REQ-61 | Aucun ticket ; filtres sans résultat | « Aucun ticket pour l'instant. » ; « Aucun ticket ne correspond à ces filtres. » | Test JS |
| E04-REQ-62 | Agent responsable de 2 tickets ouverts, 1 résolu, plus 1 ticket d'équipe non affecté | Compteur 2 | Test Pest |

Verify: avec des tickets de trois équipes, le test vérifie chaque vue pour un agent, un superviseur et un administrateur : « Mes demandes » montre le ticket confié à Direction, « Non affectés » les seuls tickets sans responsable de ses équipes, « Tous » n'existe que pour l'accès global ; le filtre « En retard » combiné à « Mon équipe » ne retient que les tickets en retard ; le compteur de navigation compte les tickets ouverts dont l'utilisateur est responsable.

## References

- parent — _bmad-output/initiative-sav-v1/tickets/epic-tickets-et-clients/epic-tickets-et-clients.md, section Requirements
- spec — docs/01-besoins-et-acceptation.md, section F10
- spec — docs/02-regles-metier.md, sections R15 et R17
- spec — docs/03-ecrans-et-parcours.md, section 4.1 Liste
- spec — docs/04-donnees-et-relations.md, section Points d'attention pour les migrations (index de `tickets`)
- spec — docs/06-plan-de-realisation-et-tests.md, section Tickets
- spec — docs/07-questions-ouvertes.md, Q23, Q25, Q44 et Q53
- design — _bmad-output/initiative-sav-v1/ux-system-sav/DESIGN.md
- design — _bmad-output/initiative-sav-v1/ux-system-sav/EXPERIENCE.md#component-patterns
- design — _bmad-output/initiative-sav-v1/ux-system-sav/EXPERIENCE.md#state-patterns
- design — _bmad-output/initiative-sav-v1/ux-system-sav/mockups/prototype/index.html (écran #/tickets)
- architecture — _bmad-output/initiative-sav-v1/arch-spine-sav/arch-spine-sav.md (AD-2, AD-14, AD-15)

## Notes

- Assumption: R17 « Voir tickets » est vérifié ici vue par vue pour les cinq rôles, intervenant compris (sa vue « Mes tickets » montre ses tâches ; il n'a pas « Tous »).
- Assumption: les paramètres d'URL suivent les noms français de la liste des conversations (story 3.1) ; le plan les fixe.
