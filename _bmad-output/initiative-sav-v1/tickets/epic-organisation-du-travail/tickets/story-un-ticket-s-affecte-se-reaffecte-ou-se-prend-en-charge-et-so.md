---
id: 2
type: story
title: "Un ticket s'affecte, se réaffecte ou se prend en charge, et son ancien responsable reste dans l'historique"
parent: epic-organisation-du-travail
covers: [E05-REQ-07, E05-REQ-08, E05-REQ-09, E05-REQ-10, E05-REQ-11, E05-REQ-12]
invariants: [INV-1, INV-5, INV-6, INV-7]
context: [_bmad-output/initiative-sav-v1/ux-system-sav/DESIGN.md, _bmad-output/initiative-sav-v1/ux-system-sav/EXPERIENCE.md, _bmad-output/initiative-sav-v1/ux-system-sav/mockups/prototype/index.html, _bmad-output/initiative-sav-v1/arch-spine-sav/arch-spine-sav.md, docs/03-ecrans-et-parcours.md, docs/04-donnees-et-relations.md]
after: [1]
refined: true
hitl: false
risk: high
---

# Un ticket s'affecte, se réaffecte ou se prend en charge, et son ancien responsable reste dans l'historique

## Description

Depuis le détail d'un ticket, un superviseur ou un administrateur l'affecte ou le réaffecte par le même dialogue et le même service que les conversations, et un agent ou un intervenant s'affecte un ticket non affecté de son équipe. Les raccourcis `A` et `?` sont ajoutés.

## Requirements

- **E05-REQ-07 — Dialogue :** WHEN un utilisateur autorisé ouvre « Affecter » ou « Réaffecter » sur un ticket, l'application shall proposer Équipe puis Agent, comme pour une conversation.
- **E05-REQ-07 — Enregistrement :** WHEN l'affectation est validée, le service d'affectation shall écrire l'équipe et le responsable du ticket dans une transaction (INV-7).
- **E05-REQ-07 — Confirmation :** WHEN l'affectation est enregistrée, l'application shall afficher « Ticket {numéro} affecté à {agent ou équipe}. ».
- **E05-REQ-07 — Sans autre effet :** WHEN un ticket est réaffecté, l'application shall laisser inchangés statut, échéance, demandeur et messages liés.
- **E05-REQ-08 — M'affecter :** WHILE un ticket est sans responsable et que l'utilisateur, membre de son équipe, peut se l'affecter, le détail shall proposer « M'affecter ».
- **E05-REQ-08 — Déjà pris :** IF un collègue s'est affecté le ticket entre-temps, THEN l'application shall refuser avec « Ce ticket est déjà affecté à {nom}. ».
- **E05-REQ-09 — Responsable hors équipe :** IF le responsable n'est pas un membre actif de l'équipe choisie, THEN l'application shall refuser avec « Cet agent n'appartient pas à l'équipe choisie. ».
- **E05-REQ-10 — Permission absente :** IF l'utilisateur n'a aucune permission d'affectation, THEN l'application shall répondre 403 sans rien modifier.
- **E05-REQ-10 — Ticket d'une autre équipe :** IF un superviseur demande la réaffectation d'un ticket dont l'équipe n'est pas la sienne, THEN l'application shall refuser sans rien modifier (Q61).
- **E05-REQ-10 — Hors périmètre :** IF le ticket est hors du périmètre de l'utilisateur, THEN l'application shall répondre 404.
- **E05-REQ-10 — Boutons masqués :** WHILE l'utilisateur ne peut pas affecter le ticket, le détail shall masquer « Affecter », « Réaffecter » et « M'affecter ».
- **E05-REQ-10 — Accès perdu :** WHEN un ticket quitte le périmètre d'un ancien responsable, l'application shall lui répondre 404 pour le ticket et ses fichiers liés (Q60).
- **E05-REQ-11 — Ligne d'affectation :** WHEN un ticket est réaffecté, le service shall clore la ligne ouverte de `ticket_assignments` puis en ouvrir une nouvelle.
- **E05-REQ-11 — Action inscrite :** WHEN un ticket est réaffecté, le service shall inscrire `ticket.assigned` avec l'ancienne et la nouvelle affectation (Q61).
- **E05-REQ-11 — Phrase :** L'historique du ticket shall afficher « a réaffecté le ticket de {ancien} à {nouveau} », la première affectation gardant sa phrase (Q52).
- **E05-REQ-11 — Sans changement :** IF l'équipe et le responsable demandés sont déjà en place, THEN l'application shall ne rien écrire.
- **E05-REQ-11 — Événement :** WHEN l'affectation est validée, l'application shall publier `TicketAssigned` avec identifiants et auteur, sans diffusion ni notification dans cette story (AD-4).
- **E05-REQ-12 — Affecter au clavier :** WHEN l'utilisateur tape `A` hors d'un champ, l'application shall ouvrir « Affecter » s'il peut affecter l'élément ouvert.
- **E05-REQ-12 — Aide :** WHEN l'utilisateur tape `?` hors d'un champ, l'application shall afficher « Raccourcis clavier », la liste des raccourcis disponibles.

## Invariants & Boundaries

- Binding invariants: `INV-1` (permission et périmètre R17 vérifiés côté serveur, jamais un nom de rôle), `INV-5` (dates en UTC, affichées dans `APP_DISPLAY_TIMEZONE`), `INV-6` (tests sur PostgreSQL), `INV-7` (équipe et responsable écrits par le seul service `app/Domain/Assignments`).
- Must not change: la création d'un ticket et ses deux lignes d'historique (Q55) ; `Ticket::visibleTo` ; le dialogue « Modifier le ticket », qui ne change ni équipe ni responsable (Q57).
- Hors story: notification du responsable et du demandeur (story 3) ; diffusion en direct (story 4) ; affectation depuis la charge de l'équipe (story 10).

## Verification

| Case / ID | Input / Condition | Expected Observable Output | Check Method |
| --- | --- | --- | --- |
| E05-REQ-07, E05-REQ-11 | Superviseur Support réaffecte `SAV-000001` de Hery à Fanja | Responsable conservé après rechargement ; une ligne close, une ouverte ; « a réaffecté le ticket de Support · Hery R. à Support · Fanja A. » | Test Pest + test JS |
| E05-REQ-08 | Agent puis intervenant de l'équipe s'affectent le même ticket libre | Le premier est responsable ; le second est refusé avec le nom du premier | Test Pest (négatif) |
| E05-REQ-08 | Superviseur demandeur d'un ticket Direction dont il n'est pas membre | « M'affecter » absent ; requête forcée refusée | Test Pest (négatif) |
| E05-REQ-09 | Responsable d'une autre équipe ; membre désactivé | « Cet agent n'appartient pas à l'équipe choisie. » ; rien d'écrit | Test Pest (négatif) |
| E05-REQ-10 | Les cinq rôles sur un ticket libre et sur un ticket déjà affecté | Lignes « S'affecter » et « Réaffecter » de R17 respectées | Test Pest (dataset R17) |
| E05-REQ-10 | Intervenant dont le ticket passe à une autre équipe | 404 sur le ticket et sur le fichier d'un message lié | Test Pest (périmètre) |
| E05-REQ-11 | Même affectation demandée ; transaction annulée | Aucune ligne ; aucun événement | Test Pest |
| E05-REQ-12 | `A` et `?` dans et hors d'un champ ; observateur | Dialogue ou aide hors champ seulement ; `A` sans effet pour l'observateur | Test JS |

Verify: le test réaffecte un ticket de Hery à Fanja : l'ancien et le nouveau responsable, l'auteur et la date sont dans l'historique ; un intervenant s'affecte un ticket libre de son équipe mais ne peut pas en réaffecter un ; un responsable hors de l'équipe est refusé ; l'ancien responsable hors de l'équipe reçoit 404.

## References

- parent — _bmad-output/initiative-sav-v1/tickets/epic-organisation-du-travail/epic-organisation-du-travail.md, section Requirements
- spec — docs/01-besoins-et-acceptation.md, F11 et F18
- spec — docs/02-regles-metier.md, R16 et R17
- spec — docs/03-ecrans-et-parcours.md, section 4.3 Détail, parcours P07 et P08
- spec — docs/06-plan-de-realisation-et-tests.md, Lot 5 et section 2 Tests fonctionnels obligatoires
- spec — docs/07-questions-ouvertes.md, Q20, Q25, Q60, Q61
- design — _bmad-output/initiative-sav-v1/ux-system-sav/DESIGN.md
- design — _bmad-output/initiative-sav-v1/ux-system-sav/EXPERIENCE.md#component-patterns
- design — _bmad-output/initiative-sav-v1/ux-system-sav/EXPERIENCE.md#interaction-primitives
- design — _bmad-output/initiative-sav-v1/ux-system-sav/mockups/prototype/index.html (écran #/tickets, détail du ticket et dialogue « Affecter »)
- architecture — _bmad-output/initiative-sav-v1/arch-spine-sav/arch-spine-sav.md (AD-1, AD-2, AD-4, AD-12)

## Notes

- Assumption: Q61 (docs/07, à confirmer) — affecter un ticket libre à un collègue demande le droit de réaffecter ; phrase de réaffectation.
- Risque élevé (accès aux messages liés après transfert) : en plus des critères, le test de lecture de la story 4.7 est rejoué après une réaffectation.
