---
id: 3
type: story
title: "Chacun est notifié de ce qu'on lui confie, et le demandeur de chaque changement de statut de son ticket"
parent: epic-organisation-du-travail
covers: [E05-REQ-13, E05-REQ-14, E05-REQ-15, E05-REQ-16, E05-REQ-17, E05-REQ-18, E05-REQ-19]
invariants: [INV-1, INV-4, INV-5, INV-6]
context: [_bmad-output/initiative-sav-v1/ux-system-sav/DESIGN.md, _bmad-output/initiative-sav-v1/ux-system-sav/EXPERIENCE.md, _bmad-output/initiative-sav-v1/ux-system-sav/mockups/prototype/index.html, _bmad-output/initiative-sav-v1/arch-spine-sav/arch-spine-sav.md, docs/03-ecrans-et-parcours.md, docs/04-donnees-et-relations.md]
after: [2]
refined: true
hitl: false
risk: high
---

# Chacun est notifié de ce qu'on lui confie, et le demandeur de chaque changement de statut de son ticket

## Description

Une cloche et une page `/notifications` signalent à l'utilisateur les conversations et tickets qui lui sont affectés ou retirés, et au demandeur chaque changement de statut de son ticket ; un clic ouvre l'élément. Le module Notifications naît ici, en écouteur des événements de domaine.

## Requirements

- **E05-REQ-13 — Affectation :** WHEN un utilisateur devient responsable d'une conversation ou d'un ticket par l'action d'un autre, l'application shall lui créer une notification.
- **E05-REQ-13 — À la création :** WHEN un ticket est créé avec un responsable autre que son créateur, l'application shall notifier ce responsable (P06).
- **E05-REQ-13 — Équipe seule :** IF un élément est affecté à une équipe sans agent, THEN l'application shall ne notifier aucun membre de cette équipe (Q62).
- **E05-REQ-14 — Réaffectation :** WHEN un élément change de responsable, l'application shall notifier l'ancien responsable s'il voit encore l'élément (Q62).
- **E05-REQ-15 — Changement de statut :** WHEN un autre utilisateur change le statut d'un ticket, l'application shall notifier le demandeur avec l'ancien et le nouveau statut (Q25).
- **E05-REQ-16 — Auteur :** IF le destinataire est l'auteur de l'action, THEN l'application shall ne créer aucune notification pour lui.
- **E05-REQ-16 — Hors périmètre :** IF le destinataire est désactivé ou ne voit pas l'élément, THEN l'application shall ne créer aucune notification (AD-2).
- **E05-REQ-16 — Une seule fois :** WHEN le traitement d'un événement est relancé, l'application shall garder une seule notification par destinataire (Q62).
- **E05-REQ-16 — Action préservée :** IF la création d'une notification échoue, THEN l'application shall conserver l'action d'origine et journaliser l'échec par identifiants.
- **E05-REQ-17 — Cloche :** La cloche shall afficher les 10 dernières notifications de l'utilisateur, les non lues en gras, avec un lien vers `/notifications`.
- **E05-REQ-17 — Point :** WHILE l'utilisateur a une notification non lue, la navigation shall afficher un point cyan sur « Notifications ».
- **E05-REQ-17 — Page :** La page `/notifications` shall lister les notifications de l'utilisateur, les plus récentes d'abord, par pages de 50.
- **E05-REQ-17 — Aucune :** WHILE l'utilisateur n'a aucune notification, la cloche et la page shall afficher « Aucune notification. ».
- **E05-REQ-17 — Données minces :** L'application shall enregistrer dans `notifications.data` des identifiants et des valeurs d'enum, jamais un texte, un titre ni un nom (Q62).
- **E05-REQ-17 — Élément devenu inaccessible :** IF l'utilisateur ne voit plus l'élément, THEN la notification shall afficher « Cet élément n'est plus accessible. » sans lien ni numéro.
- **E05-REQ-18 — Ouvrir :** WHEN l'utilisateur clique une notification, l'application shall la marquer comme lue et ouvrir la conversation ou le ticket.
- **E05-REQ-18 — Tout lire :** WHEN l'utilisateur choisit « Tout marquer comme lu », l'application shall marquer comme lues ses seules notifications.
- **E05-REQ-18 — Notification d'autrui :** IF un utilisateur vise la notification d'un autre, THEN l'application shall répondre 404 sans rien modifier.
- **E05-REQ-19 — En direct :** WHEN une notification est créée, l'application shall diffuser `notification.created` sur `user.{id}`, avec son seul identifiant (AD-5).
- **E05-REQ-19 — Rechargement :** WHEN `notification.created` arrive, l'interface shall recharger le point et la cloche sans interrompre une saisie.

## Invariants & Boundaries

- Binding invariants: `INV-1` (permission et périmètre R17 vérifiés côté serveur, jamais un nom de rôle), `INV-4` (ni texte, ni token, ni nom dans les journaux et les événements), `INV-5` (dates en UTC, affichées dans `APP_DISPLAY_TIMEZONE`), `INV-6` (tests sur PostgreSQL).
- Must not change: les actions du Lot 4 et des stories 1 et 2, hors ajout de l'auteur à leurs événements ; l'autorisation du canal `user.{id}` (Q49).
- Hors story: notification de mention (story 5) ; diffusion des événements de ticket (story 4) ; e-mail, notification du navigateur et réglages de notification (hors F15).

## Verification

| Case / ID | Input / Condition | Expected Observable Output | Check Method |
| --- | --- | --- | --- |
| E05-REQ-13, E05-REQ-16 | Mamy affecte une conversation et un ticket à Fanja ; Hery s'affecte un ticket | Deux notifications pour Fanja ; aucune pour Mamy ni Hery | Test Pest |
| E05-REQ-13 | Agent Support crée un ticket Direction pour Mamy ; ticket affecté à une équipe seule | Mamy notifié ; aucun membre notifié | Test Pest |
| E05-REQ-14 | Ticket passé de Hery à Fanja dans Support, puis à Direction | Hery notifié la première fois ; Fanja, qui ne voit plus le ticket, ne l'est pas | Test Pest (périmètre) |
| E05-REQ-15 | Tiana passe à « Résolu » le ticket demandé par Fanja ; Fanja change elle-même le statut | Une notification « de En attente à Résolu » ; aucune la seconde fois | Test Pest |
| E05-REQ-16 | Job rejoué ; destinataire désactivé ; échec d'écriture simulé | Une seule notification ; aucune ; action conservée | Test Pest |
| E05-REQ-17 | 12 notifications dont 3 non lues ; ticket sorti du périmètre | 10 dans la cloche, 3 en gras, point cyan ; texte générique sans lien | Test Pest + test JS |
| E05-REQ-18 | Clic ; « Tout marquer comme lu » ; identifiant d'un autre utilisateur | Lue et élément ouvert ; seules les siennes ; 404 | Test Pest (négatif) |
| E05-REQ-19 | Notification créée ; charge diffusée inspectée | `notification.created` sur `user.{id}` du seul destinataire, sans texte | Test Pest + test JS |

Verify: le test affecte un ticket à Fanja, qui voit le point cyan, ouvre la notification et arrive sur le ticket ; Hery, non concerné, ne reçoit rien ; la demandeuse est notifiée quand l'intervenante passe le ticket à « Résolu », pas quand elle change elle-même le statut ; une notification dont l'élément n'est plus visible ne montre rien de lui.

## References

- parent — _bmad-output/initiative-sav-v1/tickets/epic-organisation-du-travail/epic-organisation-du-travail.md, section Requirements
- spec — docs/01-besoins-et-acceptation.md, F15
- spec — docs/02-regles-metier.md, R17 et R21
- spec — docs/03-ecrans-et-parcours.md, section 10 Notifications, parcours P04, P06 et P08
- spec — docs/06-plan-de-realisation-et-tests.md, Lot 5 et section 2 Tests fonctionnels obligatoires
- spec — docs/07-questions-ouvertes.md, Q25, Q49, Q62
- design — _bmad-output/initiative-sav-v1/ux-system-sav/DESIGN.md
- design — _bmad-output/initiative-sav-v1/ux-system-sav/EXPERIENCE.md#component-patterns
- design — _bmad-output/initiative-sav-v1/ux-system-sav/EXPERIENCE.md#information-architecture
- design — _bmad-output/initiative-sav-v1/ux-system-sav/mockups/prototype/index.html (cloche et écran #/notifications)
- architecture — _bmad-output/initiative-sav-v1/arch-spine-sav/arch-spine-sav.md (AD-2, AD-4, AD-5, AD-7)

## Notes

- Assumption: Q62 (docs/07, à confirmer) — destinataires, ancien responsable, équipe seule, contenu enregistré, élément devenu inaccessible, conservation.
- Assumption: la table suit docs/04 (modèle propre au module, pas la table polymorphe de Laravel) ; le plan fixe colonnes, index et garde contre les doublons.
- Risque élevé (fuite vers un non-concerné) : en plus des critères, un test vérifie pour chaque type et chaque rôle que le ciblage passe par `visibleTo`.
