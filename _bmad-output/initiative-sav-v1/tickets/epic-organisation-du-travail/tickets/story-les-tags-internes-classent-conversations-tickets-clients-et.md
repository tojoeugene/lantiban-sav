---
id: 7
type: story
title: "Les tags internes classent conversations, tickets, clients et participants"
parent: epic-organisation-du-travail
covers: [E05-REQ-36, E05-REQ-37, E05-REQ-38, E05-REQ-39, E05-REQ-40, E05-REQ-41]
invariants: [INV-1, INV-5, INV-6]
context: [_bmad-output/initiative-sav-v1/ux-system-sav/DESIGN.md, _bmad-output/initiative-sav-v1/ux-system-sav/EXPERIENCE.md, _bmad-output/initiative-sav-v1/ux-system-sav/mockups/prototype/index.html, _bmad-output/initiative-sav-v1/arch-spine-sav/arch-spine-sav.md, docs/03-ecrans-et-parcours.md, docs/04-donnees-et-relations.md]
after: [6]
refined: true
hitl: false
risk: medium
---

# Les tags internes classent conversations, tickets, clients et participants

## Description

Administrateurs et superviseurs gèrent les tags dans `/admin/tags` ; agents et superviseurs les appliquent aux conversations, tickets, clients et participants, y compris à la création d'un ticket. Les fiches client et participant montrent leur historique.

## Requirements

- **E05-REQ-36 — Écran :** WHILE l'utilisateur peut gérer les tags, l'application shall proposer `/admin/tags`, avec chaque tag, son nombre d'utilisations et ses actions.
- **E05-REQ-36 — Créer et renommer :** WHEN un nom valide est enregistré, l'application shall créer ou renommer le tag, visible aussitôt partout où il est appliqué.
- **E05-REQ-36 — Supprimer :** WHEN la suppression est confirmée, l'application shall supprimer le tag et le retirer des éléments, sans supprimer aucun élément.
- **E05-REQ-37 — Nom vide ou long :** IF le nom est vide ou dépasse 50 caractères, THEN l'application shall le refuser avec un message sous le champ (Q66).
- **E05-REQ-37 — Nom déjà pris :** IF un tag de même nom existe, sans tenir compte de la casse, THEN l'application shall refuser avec « Ce tag existe déjà. » (Q66).
- **E05-REQ-38 — Ajouter :** WHEN un utilisateur autorisé choisit un tag existant, l'application shall l'appliquer à la conversation, au ticket, au client ou au participant.
- **E05-REQ-38 — Retirer :** WHEN un utilisateur autorisé retire un tag, l'application shall l'enlever de cet élément seulement.
- **E05-REQ-38 — Nouveau ticket :** WHEN un ticket est créé avec des tags choisis, l'application shall les appliquer dans la transaction de création (docs/03 §4.2).
- **E05-REQ-38 — Déjà appliqué :** IF le tag est déjà sur l'élément, THEN l'application shall ne rien écrire.
- **E05-REQ-39 — Gérer sans droit :** IF l'utilisateur n'a pas la permission de gérer les tags, THEN l'application shall répondre 403 sans rien modifier.
- **E05-REQ-39 — Appliquer sans droit :** IF l'utilisateur n'a pas la permission d'appliquer des tags, THEN l'application shall répondre 403 sans rien modifier.
- **E05-REQ-39 — Élément hors périmètre :** IF la conversation ou le ticket est hors du périmètre, THEN l'application shall répondre 404 sans rien modifier.
- **E05-REQ-40 — Affichage :** Le détail d'une conversation, d'un ticket, d'un client et d'un participant shall afficher ses tags, triés par nom.
- **E05-REQ-40 — Jamais envoyés :** WHEN un tag est appliqué à une conversation, l'application shall ne lancer aucun envoi vers Telegram.
- **E05-REQ-41 — Tag dans l'historique :** WHEN un tag est ajouté ou retiré, l'application shall l'inscrire à l'historique de l'élément, avec l'auteur (F18, Q66).
- **E05-REQ-41 — Historique des fiches :** Les fiches client et participant shall afficher leurs 50 dernières actions, de la plus récente à la plus ancienne (F18, Q66).

## Invariants & Boundaries

- Binding invariants: `INV-1` (permission et périmètre R17 vérifiés côté serveur, jamais un nom de rôle), `INV-5` (dates en UTC, affichées dans `APP_DISPLAY_TIMEZONE`), `INV-6` (tests sur PostgreSQL).
- Must not change: les champs et l'historique de création d'un ticket (Q55) ; la visibilité commune des fiches client et participant (Q04) ; la date de modification d'un ticket, inchangée par un tag.
- Hors story: filtre par tag dans les listes et choix d'une couleur (Q66) ; tags dans les listes ; création de tag par un agent (Q15).

## Verification

| Case / ID | Input / Condition | Expected Observable Output | Check Method |
| --- | --- | --- | --- |
| E05-REQ-36, E05-REQ-37 | Superviseur crée « livraison », puis « Livraison », puis un nom de 51 caractères | Premier créé ; les deux autres refusés avec leur message | Test Pest |
| E05-REQ-36 | Tag porté par 2 tickets et 1 client, renommé puis supprimé | Nouveau nom partout ; tag retiré, éléments intacts, historique conservé | Test Pest |
| E05-REQ-38, E05-REQ-40 | Agent applique un tag aux quatre types d'éléments, puis recharge | Tags présents, triés ; retrait limité à l'élément | Test Pest + test JS |
| E05-REQ-38 | Ticket créé avec deux tags ; création refusée | Deux tags appliqués ; aucun tag ni ticket | Test Pest |
| E05-REQ-39 | Les cinq rôles ; conversation et ticket hors périmètre | Lignes « Appliquer des tags » et « Gérer les tags » de R17 ; 404 | Test Pest (dataset R17) |
| E05-REQ-40 | Tag appliqué avec `Queue::fake` | Aucun job Telegram | Test Pest (négatif) |
| E05-REQ-41 | Fiche client modifiée, identité liée, tag ajouté | Trois phrases avec auteur et date | Test Pest + test JS |

Verify: le test crée « livraison », l'applique à une conversation, un ticket, un client et un participant : le tag reste après rechargement ; un agent ne peut pas créer de tag et un intervenant ne peut pas en appliquer ; supprimer le tag laisse les éléments intacts ; la fiche client montre son historique.

## References

- parent — _bmad-output/initiative-sav-v1/tickets/epic-organisation-du-travail/epic-organisation-du-travail.md, section Requirements
- spec — docs/01-besoins-et-acceptation.md, F13 et F18
- spec — docs/02-regles-metier.md, R17 et R21
- spec — docs/03-ecrans-et-parcours.md, sections 3.2 Détail, 4.2 Création, 5 Clients et participants, 8 Tags et 11 Historique
- spec — docs/06-plan-de-realisation-et-tests.md, Lot 5 et section 2 Tests fonctionnels obligatoires
- spec — docs/07-questions-ouvertes.md, Q04, Q15, Q50, Q54, Q66
- design — _bmad-output/initiative-sav-v1/ux-system-sav/DESIGN.md
- design — _bmad-output/initiative-sav-v1/ux-system-sav/EXPERIENCE.md#component-patterns
- design — _bmad-output/initiative-sav-v1/ux-system-sav/EXPERIENCE.md#information-architecture
- design — _bmad-output/initiative-sav-v1/ux-system-sav/mockups/prototype/index.html (écran #/admin/tags et ajout de tag dans une conversation)
- architecture — _bmad-output/initiative-sav-v1/arch-spine-sav/arch-spine-sav.md (AD-1, AD-2, AD-12)

## Notes

- Assumption: Q66 (docs/07, à confirmer) — longueur, unicité, suppression, absence de couleur et de filtre, historique des tags et des fiches.
