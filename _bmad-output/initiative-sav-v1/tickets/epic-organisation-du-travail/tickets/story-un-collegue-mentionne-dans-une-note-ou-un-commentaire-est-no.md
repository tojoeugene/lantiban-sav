---
id: 5
type: story
title: "Un collègue mentionné dans une note ou un commentaire est notifié et ouvre l'élément"
parent: epic-organisation-du-travail
covers: [E05-REQ-25, E05-REQ-26, E05-REQ-27, E05-REQ-28, E05-REQ-29, E05-REQ-30]
invariants: [INV-1, INV-2, INV-4, INV-6]
context: [_bmad-output/initiative-sav-v1/ux-system-sav/DESIGN.md, _bmad-output/initiative-sav-v1/ux-system-sav/EXPERIENCE.md, _bmad-output/initiative-sav-v1/ux-system-sav/mockups/prototype/index.html, _bmad-output/initiative-sav-v1/arch-spine-sav/arch-spine-sav.md, docs/03-ecrans-et-parcours.md, docs/04-donnees-et-relations.md]
after: [4]
refined: true
hitl: false
risk: high
---

# Un collègue mentionné dans une note ou un commentaire est notifié et ouvre l'élément

## Description

Dans une note interne ou un commentaire de ticket, `@` propose les collègues qui voient l'élément ; chaque collègue mentionné reçoit une notification. Le module Mentions naît ici, et deux défauts des champs de note relevés au Lot 4 sont corrigés.

## Requirements

- **E05-REQ-25 — Saisie :** WHEN l'utilisateur tape `@` dans une note ou un commentaire, le composeur shall proposer les collègues mentionnables, filtrés par nom.
- **E05-REQ-25 — Clavier :** Le menu des mentions shall se parcourir avec les flèches, se valider avec `Entrée` et se fermer avec `Échap`.
- **E05-REQ-25 — Enregistrement :** WHEN la note ou le commentaire est ajouté, l'application shall enregistrer pour chaque mention le compte, la position et la longueur (R18).
- **E05-REQ-25 — Texte effacé :** IF le texte d'une mention choisie a été modifié avant l'ajout, THEN l'application shall ne pas l'enregistrer comme mention (Q64).
- **E05-REQ-25 — Texte simple :** IF un `@` ne vient pas du menu, THEN l'application shall le garder comme texte sans mention.
- **E05-REQ-25 — Affichage :** L'application shall distinguer chaque mention enregistrée dans le fil et dans le ticket, sans interpréter de HTML.
- **E05-REQ-26 — Collègues d'une note :** Le menu shall proposer les comptes actifs qui voient la conversation, sauf l'auteur (Q64).
- **E05-REQ-26 — Collègues d'un commentaire :** Le menu shall proposer les comptes actifs qui voient le ticket, intervenant et demandeur compris, sauf l'auteur (Q64).
- **E05-REQ-27 — Collègue refusé :** IF un compte mentionné ne voit pas l'élément, THEN l'application shall refuser l'ajout avec « Ce collègue n'a pas accès à cet élément. ».
- **E05-REQ-27 — Trop de mentions :** IF un texte porte plus de 20 mentions, THEN l'application shall refuser l'ajout avec « Mentionnez 20 collègues au plus. » (Q64).
- **E05-REQ-28 — Notification :** WHEN un collègue est mentionné, l'application shall lui créer une notification sans le texte de la note ni du commentaire.
- **E05-REQ-28 — Une par texte :** IF un collègue est mentionné plusieurs fois dans un texte, THEN l'application shall lui créer une seule notification.
- **E05-REQ-28 — Ouvrir :** WHEN le collègue ouvre la notification, l'application shall afficher la conversation ou le ticket concerné.
- **E05-REQ-29 — Aucun envoi :** WHEN une note ou un commentaire avec mention est ajouté, l'application shall ne lancer aucun job Telegram ni appel à la Bot API.
- **E05-REQ-30 — Octet nul :** IF une note contient un octet nul, THEN l'application shall la refuser avec un message sous le champ, sans erreur 500.
- **E05-REQ-30 — Erreurs reliées :** Les champs de note et de commentaire shall référencer leur message d'erreur par `aria-describedby`.
- **E05-REQ-30 — Onglets du composeur :** Les onglets du composeur shall suivre le modèle `tablist` : panneaux reliés et navigation par flèches.

## Invariants & Boundaries

- Binding invariants: `INV-1` (permission et périmètre R17 vérifiés côté serveur, jamais un nom de rôle), `INV-2` (note, commentaire et mention interne jamais envoyés à Telegram), `INV-4` (ni texte, ni token, ni nom dans les journaux et les événements), `INV-6` (tests sur PostgreSQL).
- Must not change: limites et effets d'une note et d'un commentaire (Q46, Q58) ; historique sans texte ; brouillon propre à chaque onglet (Q46).
- Hors story: mention d'un participant Telegram (story 6) ; mention d'une équipe entière, mention dans la description d'un ticket (hors F14).

## Verification

| Case / ID | Input / Condition | Expected Observable Output | Check Method |
| --- | --- | --- | --- |
| E05-REQ-25 | Note « Vois avec @Fanja A. 👍 @inconnu » | Une mention (compte, position, longueur) ; « @inconnu » reste du texte | Test Pest + test JS |
| E05-REQ-25 | Mention choisie puis à moitié effacée | Aucune mention enregistrée | Test Pest + test JS |
| E05-REQ-26 | Conversation Support ; ticket Direction demandé par Fanja | Ni intervenant ni compte Logistique pour la note ; Fanja proposée pour le commentaire | Test Pest (périmètre) |
| E05-REQ-27 | Identifiant forcé d'un intervenant, d'un désactivé ; 21 mentions | Refus, rien d'enregistré | Test Pest (négatif) |
| E05-REQ-28 | Fanja mentionnée deux fois ; elle ouvre la notification | Une notification, sans texte ; conversation ouverte et notification lue | Test Pest |
| E05-REQ-29 | Note et commentaire avec mention, `Queue::fake` et `Http::preventStrayRequests()` | Aucun job `telegram-outbound`, aucun appel | Test Pest (négatif) |
| E05-REQ-30 | Note avec octet nul ; champ en erreur ; flèches sur les onglets | Refus sous le champ ; description reliée ; onglet suivant actif | Test Pest + test JS |

Verify: le test mentionne Fanja dans une note : elle reçoit une notification qui ouvre la conversation, et rien ne part vers Telegram ; un intervenant n'est ni proposé ni accepté dans une note, mais l'est dans le commentaire d'un ticket qu'il voit ; une note avec octet nul est refusée sans erreur 500.

## References

- parent — _bmad-output/initiative-sav-v1/tickets/epic-organisation-du-travail/epic-organisation-du-travail.md, section Requirements
- spec — docs/01-besoins-et-acceptation.md, F08, F14 et F15
- spec — docs/02-regles-metier.md, R09, R17, R18 et R32
- spec — docs/03-ecrans-et-parcours.md, sections 3.2 Détail, 4.3 Détail et 10 Notifications
- spec — docs/06-plan-de-realisation-et-tests.md, Lot 5 et section 2 Tests fonctionnels obligatoires
- spec — docs/07-questions-ouvertes.md, Q24, Q46, Q58, Q62, Q64
- design — _bmad-output/initiative-sav-v1/ux-system-sav/DESIGN.md
- design — _bmad-output/initiative-sav-v1/ux-system-sav/EXPERIENCE.md#component-patterns
- design — _bmad-output/initiative-sav-v1/ux-system-sav/EXPERIENCE.md#accessibility-floor
- design — _bmad-output/initiative-sav-v1/ux-system-sav/mockups/prototype/index.html (note interne et commentaires du ticket)
- architecture — _bmad-output/initiative-sav-v1/arch-spine-sav/arch-spine-sav.md (AD-2, AD-4, AD-8)

## Notes

- Assumption: Q64 (docs/07, à confirmer) — collègues mentionnables, stockage des mentions d'un commentaire, limite, texte modifié.
- Decision: 2026-12-24 — l'octet nul, `aria-describedby` et la sémantique des onglets (reportés par le compte rendu du Lot 4) sont traités ici, car la story modifie ces mêmes champs.
- Risque élevé (note transmise à Telegram) : en plus des critères, le test d'architecture de la file sortante est étendu au module Mentions.
