---
id: 4
type: story
title: "Statut, priorité, échéance et « en retard » se modifient et s'inscrivent à l'historique du ticket"
parent: epic-tickets-et-clients
covers: [E04-REQ-43, E04-REQ-44, E04-REQ-45, E04-REQ-46, E04-REQ-47, E04-REQ-48, E04-REQ-49, E04-REQ-50, E04-REQ-51]
invariants: [INV-1, INV-5, INV-6]
context: [_bmad-output/initiative-sav-v1/ux-system-sav/DESIGN.md, _bmad-output/initiative-sav-v1/ux-system-sav/EXPERIENCE.md, _bmad-output/initiative-sav-v1/ux-system-sav/mockups/prototype/index.html, _bmad-output/initiative-sav-v1/arch-spine-sav/arch-spine-sav.md]
after: [3]
refined: true
hitl: false
risk: medium
---

# Statut, priorité, échéance et « en retard » se modifient et s'inscrivent à l'historique du ticket

## Description

Depuis le détail, un utilisateur autorisé modifie titre, description, priorité, échéance et client, et un agent ou un intervenant change le statut ; « En retard » se calcule au jour du fuseau d'affichage (AD-15) et l'historique du ticket s'affiche dans son détail, avec les lignes déjà écrites par les stories 2 et 3.

## Requirements

- **E04-REQ-43 — Modifier :** WHEN un utilisateur autorisé enregistre « Modifier » sur le détail, l'application shall remplacer titre, description, priorité, échéance et client par les valeurs saisies.
- **E04-REQ-43 — Vider l'échéance :** WHEN l'utilisateur efface l'échéance, l'application shall enregistrer le ticket sans échéance.
- **E04-REQ-43 — Limites :** IF une valeur modifiée enfreint une limite de la création (Q51), THEN l'application shall refuser la modification avec un message sous le champ.
- **E04-REQ-43 — Équipe et responsable intacts :** WHEN un ticket est modifié, l'application shall laisser inchangés son équipe et son responsable.
- **E04-REQ-44 — Droit de modifier :** IF l'utilisateur n'a pas la permission de modifier un ticket, THEN l'application shall répondre 403 sans rien modifier.
- **E04-REQ-44 — Hors périmètre :** IF le ticket est hors du périmètre de l'utilisateur, THEN l'application shall répondre 404 sans rien modifier.
- **E04-REQ-44 — Bouton masqué :** WHILE l'utilisateur n'a pas la permission de modifier le ticket, le détail shall masquer « Modifier ».
- **E04-REQ-45 — Menu « Statut » :** WHILE l'utilisateur peut changer le statut, le détail shall proposer les cinq statuts de l'enum exportée : Nouveau, Ouvert, En attente, Résolu, Fermé.
- **E04-REQ-45 — Toute transition :** WHEN un utilisateur autorisé choisit un statut différent, l'application shall l'enregistrer, quel que soit le statut de départ (Q52).
- **E04-REQ-45 — Valeur refusée :** IF le statut ou la priorité reçu n'est pas une valeur de l'enum, THEN l'application shall refuser la requête sans rien modifier.
- **E04-REQ-46 — Droit de statut :** IF l'utilisateur n'a pas la permission de changer le statut d'un ticket, THEN l'application shall répondre 403 sans rien modifier.
- **E04-REQ-46 — Intervenant :** WHEN un intervenant change le statut d'un ticket de son périmètre, l'application shall l'enregistrer (R17).
- **E04-REQ-47 — Résolu :** WHEN le ticket passe à « Résolu », l'application shall enregistrer la date de résolution.
- **E04-REQ-47 — Fermé :** WHEN le ticket passe à « Fermé », l'application shall enregistrer la date de fermeture en gardant la date de résolution.
- **E04-REQ-47 — Rouvert :** WHEN le ticket revient à « Nouveau », « Ouvert » ou « En attente », l'application shall effacer les dates de résolution et de fermeture.
- **E04-REQ-48 — Déjà en place :** IF le statut, la priorité ou l'échéance demandé est déjà celui du ticket, THEN l'application shall n'écrire aucune modification ni ligne d'historique.
- **E04-REQ-49 — En retard :** WHILE l'échéance est antérieure au jour courant dans `APP_DISPLAY_TIMEZONE` et que le statut n'est ni « Résolu » ni « Fermé », le détail shall afficher « En retard » (AD-15).
- **E04-REQ-49 — Un seul calcul :** L'application shall calculer « en retard » par le seul scope `Ticket::overdue()`, sans colonne stockée (AD-15).
- **E04-REQ-49 — Échéance affichée :** Le détail shall afficher l'échéance en date complète, par exemple « 12 déc. 2026 » (Q52).
- **E04-REQ-50 — Historique du statut :** WHEN le statut change, l'application shall inscrire `ticket.status_changed` avec l'ancienne et la nouvelle valeur, dans la même transaction.
- **E04-REQ-50 — Historique des champs :** WHEN des champs changent, l'application shall inscrire `ticket.updated` avec leurs noms, et l'ancienne et la nouvelle valeur pour priorité, échéance et client.
- **E04-REQ-50 — Sans texte :** L'application shall ne jamais copier le texte du titre ou de la description dans l'historique (Q52).
- **E04-REQ-50 — Événements :** WHEN une modification ou un changement de statut est validé, l'application shall publier `TicketUpdated` ou `TicketStatusChanged`, sans diffusion temps réel (AD-4, Q53).
- **E04-REQ-51 — Historique affiché :** Le détail du ticket shall afficher sa section « Historique », du plus récent au plus ancien, avec auteur, phrase française et date courte, la date complète au survol.
- **E04-REQ-51 — Phrases :** La section « Historique » shall afficher pour chaque action la phrase fixée par Q52, par exemple « a changé le statut de Nouveau à Ouvert ».
- **E04-REQ-51 — Qui la voit :** WHEN un utilisateur qui voit le ticket ouvre son détail, l'application shall lui afficher l'historique du ticket (R17).

## Invariants & Boundaries

- Binding invariants: `INV-1` (permissions « modifier un ticket » et « changer le statut d'un ticket » et périmètre vérifiés côté serveur), `INV-5` (dates de résolution et de fermeture en UTC ; « en retard » au jour du fuseau d'affichage), `INV-6` (tests sur PostgreSQL).
- Must not change: la création et le numéro (story 2) ; les messages liés et les pastilles (story 3), qui affichent le nouveau statut au rechargement.
- Hors story: changement d'équipe ou de responsable (epic-organisation-du-travail, F11) ; notification du demandeur (Q25, Lot 5) ; filtre « En retard » de la liste (story 6).

## Verification

| Case / ID | Input / Condition | Expected Observable Output | Check Method |
| --- | --- | --- | --- |
| E04-REQ-43 | Agent change titre, priorité « Haute », échéance vidée, client | Valeurs enregistrées et conservées après rechargement ; équipe et responsable inchangés | Test Pest |
| E04-REQ-44 | Intervenant et observateur modifient ; agent d'une autre équipe | 403, 403, 404 ; rien ne change | Test Pest (négatif, dataset R17) |
| E04-REQ-45, E04-REQ-46 | Intervenant passe son ticket de « Nouveau » à « En attente » puis « Résolu » ; requête `bloque` | Statuts enregistrés ; `bloque` refusé | Test Pest |
| E04-REQ-46 | Observateur change le statut | 403 | Test Pest (négatif) |
| E04-REQ-47 | « Résolu », « Fermé », puis « Ouvert » | Date de résolution, puis date de fermeture avec résolution gardée, puis les deux effacées | Test Pest |
| E04-REQ-48 | Statut « Ouvert » redemandé ; priorité identique | Aucune écriture, aucune ligne d'historique | Test Pest |
| E04-REQ-49 | Échéance le 10, horloge figée au 10 à 23:59 puis au 11 à 00:00, heure de Madagascar ; puis « Résolu » | Pas en retard ; « En retard » ; plus en retard | Test Pest (`travelTo`) |
| E04-REQ-50 | Priorité de « Normale » à « Haute » ; statut de « Nouveau » à « Ouvert » ; titre changé | `ticket.updated` avec `priority` from/to et le nom `title` sans son texte ; `ticket.status_changed` from/to | Test Pest |
| E04-REQ-51 | Détail après création, ajout de messages et changement de statut | Quatre lignes, plus récente d'abord : « a changé le statut de Nouveau à Ouvert », « a ajouté 2 messages », « a affecté le ticket à Support », « a créé le ticket » | Test Pest + test JS |

Verify: le test fixe une échéance au 10 : pas « En retard » le 10 à 23:59, heure de Madagascar, « En retard » le 11 à 00:00, plus après « Résolu » ; « Résolu » puis « Ouvert » renseigne puis efface la date de résolution ; un statut déjà en place n'écrit rien ; un observateur reçoit 403 ; l'historique affiché montre « a changé le statut de Nouveau à Ouvert ».

## References

- parent — _bmad-output/initiative-sav-v1/tickets/epic-tickets-et-clients/epic-tickets-et-clients.md, section Requirements
- spec — docs/01-besoins-et-acceptation.md, sections F09, F10 et F18
- spec — docs/02-regles-metier.md, sections R15, R17, R20 et R21
- spec — docs/03-ecrans-et-parcours.md, section 4.3 Détail, parcours P07
- spec — docs/04-donnees-et-relations.md, sections Tickets et Tags, mentions et suivi (`activity_logs`)
- spec — docs/06-plan-de-realisation-et-tests.md, section Tickets
- spec — docs/07-questions-ouvertes.md, Q23, Q29 et Q52
- design — _bmad-output/initiative-sav-v1/ux-system-sav/EXPERIENCE.md#component-patterns
- design — _bmad-output/initiative-sav-v1/ux-system-sav/EXPERIENCE.md#voice-and-tone
- design — _bmad-output/initiative-sav-v1/ux-system-sav/mockups/prototype/index.html (écran #/tickets, détail du ticket)
- architecture — _bmad-output/initiative-sav-v1/arch-spine-sav/arch-spine-sav.md (AD-4, AD-11, AD-12, AD-15)

## Notes

- Assumption: R17 « Modifier un ticket : titre, description, priorité, échéance, tags » (sans les tags, Lot 5) et « Changer le statut d'un ticket » sont testés ici pour les cinq rôles ; le demandeur hors de l'équipe du ticket peut modifier et changer le statut, car le ticket est dans son périmètre (Q25).
- Assumption: l'historique affiché d'un ticket ne montre que les lignes dont il est le sujet ; un commentaire y apparaît dès la story 5.
