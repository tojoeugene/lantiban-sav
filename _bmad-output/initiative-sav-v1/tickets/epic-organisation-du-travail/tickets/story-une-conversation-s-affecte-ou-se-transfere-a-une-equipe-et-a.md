---
id: 1
type: story
title: "Une conversation s'affecte ou se transfère à une équipe et à un agent, avec son historique"
parent: epic-organisation-du-travail
covers: [E05-REQ-01, E05-REQ-02, E05-REQ-03, E05-REQ-04, E05-REQ-05, E05-REQ-06]
invariants: [INV-1, INV-5, INV-6, INV-7]
context: [_bmad-output/initiative-sav-v1/ux-system-sav/DESIGN.md, _bmad-output/initiative-sav-v1/ux-system-sav/EXPERIENCE.md, _bmad-output/initiative-sav-v1/ux-system-sav/mockups/prototype/index.html, _bmad-output/initiative-sav-v1/arch-spine-sav/arch-spine-sav.md, docs/03-ecrans-et-parcours.md, docs/04-donnees-et-relations.md]
after: ["4.7"]
refined: true
hitl: false
risk: high
---

# Une conversation s'affecte ou se transfère à une équipe et à un agent, avec son historique

## Description

Depuis le détail d'une conversation, un superviseur ou un administrateur l'affecte ou la transfère à une équipe et à un agent, et un agent s'affecte une conversation non affectée. Le service d'affectation partagé s'ouvre aux conversations et à la réaffectation, et le panneau de contexte montre l'historique.

## Requirements

- **E05-REQ-01 — Dialogue « Affecter » :** WHEN un utilisateur autorisé ouvre « Affecter », l'application shall proposer Équipe puis Agent, les valeurs en place présélectionnées.
- **E05-REQ-01 — Équipes proposées :** Le dialogue shall proposer à un superviseur ses seules équipes, et toutes les équipes à qui peut tout réaffecter (Q61).
- **E05-REQ-01 — Agents proposés :** Le menu « Agent » shall proposer « Personne en particulier », puis les membres actifs de l'équipe choisie qui peuvent répondre (Q61).
- **E05-REQ-01 — Enregistrement :** WHEN l'affectation est validée, le service `app/Domain/Assignments` shall écrire l'équipe et l'agent de la conversation dans une transaction (INV-7).
- **E05-REQ-01 — Confirmation :** WHEN l'affectation est enregistrée, l'application shall afficher « Conversation affectée à {agent ou équipe}. ».
- **E05-REQ-01 — Sans autre effet :** WHEN une conversation est affectée, l'application shall laisser inchangés statut, priorité, non-lus et tickets liés (Q61).
- **E05-REQ-02 — M'affecter :** WHILE une conversation est sans agent et que l'utilisateur, membre de son équipe, peut se l'affecter, le détail shall proposer « M'affecter ».
- **E05-REQ-02 — Déjà prise :** IF un collègue s'est affecté la conversation entre-temps, THEN l'application shall refuser avec « Cette conversation est déjà affectée à {nom}. ».
- **E05-REQ-03 — Agent hors équipe :** IF l'agent n'est pas un membre actif de l'équipe choisie, THEN l'application shall refuser avec « Cet agent n'appartient pas à l'équipe choisie. ».
- **E05-REQ-03 — Agent sans droit de réponse :** IF l'agent ne peut pas répondre aux conversations, THEN l'application shall refuser avec « Cet agent ne peut pas traiter les conversations. » (Q61).
- **E05-REQ-04 — Permission absente :** IF l'utilisateur n'a aucune permission d'affectation, THEN l'application shall répondre 403 sans rien modifier.
- **E05-REQ-04 — Hors de ses équipes :** IF un superviseur vise une équipe dont il n'est pas membre, THEN l'application shall refuser avec « Choisissez une de vos équipes. » (Q61).
- **E05-REQ-04 — Hors périmètre :** IF la conversation est hors du périmètre de l'utilisateur, THEN l'application shall répondre 404.
- **E05-REQ-04 — Boutons masqués :** WHILE l'utilisateur ne peut pas affecter la conversation, le détail shall masquer « Affecter » et « M'affecter ».
- **E05-REQ-05 — Ligne d'affectation :** WHEN une conversation est affectée, le service shall clore la ligne ouverte de `conversation_assignments` puis en ouvrir une nouvelle (Q09).
- **E05-REQ-05 — Action inscrite :** WHEN une conversation est affectée, le service shall inscrire `conversation.assigned` avec l'ancienne et la nouvelle affectation (Q61).
- **E05-REQ-05 — Sans changement :** IF l'équipe et l'agent demandés sont déjà en place, THEN l'application shall ne rien écrire.
- **E05-REQ-05 — Demandes simultanées :** WHEN deux réaffectations arrivent en même temps, le service shall les appliquer l'une après l'autre, chacune avec la valeur qu'elle remplace.
- **E05-REQ-05 — Événement :** WHEN l'affectation est validée, l'application shall publier `ConversationAssigned` avec identifiants et auteur, sans diffusion ni notification dans cette story (AD-4).
- **E05-REQ-06 — Historique :** Le panneau de contexte shall afficher les 50 dernières actions de la conversation, de la plus récente à la plus ancienne (Q61).
- **E05-REQ-06 — Phrases :** Chaque ligne d'historique shall afficher auteur, phrase en français et date, par exemple « a affecté la conversation à Support · Hery R. ».

## Invariants & Boundaries

- Binding invariants: `INV-1` (permission et périmètre R17 vérifiés côté serveur, jamais un nom de rôle), `INV-5` (dates en UTC, affichées dans `APP_DISPLAY_TIMEZONE`), `INV-6` (tests sur PostgreSQL), `INV-7` (équipe et responsable écrits par le seul service `app/Domain/Assignments`).
- Must not change: l'équipe par défaut posée à la réception (R26) et le périmètre `Conversation::visibleTo` ; la première affectation d'un ticket à sa création (Q51).
- Hors story: affectation des tickets (story 2) ; notifications (story 3) ; mise à jour en direct chez les collègues (story 4).

## Verification

| Case / ID | Input / Condition | Expected Observable Output | Check Method |
| --- | --- | --- | --- |
| E05-REQ-01, E05-REQ-05 | Superviseur Support et Logistique transfère une conversation de Support · Hery à Logistique · Lova | Équipe et agent conservés après rechargement ; une ligne close et une ouverte ; `conversation.assigned` avec `from` | Test Pest + test JS |
| E05-REQ-01 | Conversation fermée avec 3 non-lus et un ticket lié, puis affectée | Toujours fermée, 3 non-lus, ticket inchangé | Test Pest |
| E05-REQ-02 | Deux agents Support s'affectent la même conversation | Le premier est responsable ; le second lit « Cette conversation est déjà affectée à Hery R. » | Test Pest (négatif) |
| E05-REQ-03 | Agent d'une autre équipe ; membre désactivé ; intervenant et observateur membres de l'équipe | Refus avec le message prévu ; aucune ligne écrite | Test Pest (négatif) |
| E05-REQ-04 | Les cinq rôles ; superviseur vers une équipe étrangère ; conversation hors périmètre | Matrice R17 respectée : 403, refus sous le champ, 404 | Test Pest (dataset R17) |
| E05-REQ-05 | Même équipe et même agent ; réaffectations concurrentes sur deux connexions | Aucune ligne ; deux lignes chaînées, une seule ouverte | Test Pest |
| E05-REQ-05 | Transaction annulée | Aucun événement `ConversationAssigned` | Test Pest (`Event::fake`) |
| E05-REQ-06 | Conversation affectée, fermée, puis rouverte | Trois phrases, la plus récente en tête, avec auteur et date | Test Pest + test JS |

Verify: le test transfère une conversation de Support · Hery à Logistique · Lova : l'affectation tient après rechargement, `conversation_assignments` garde les deux lignes et l'historique montre l'ancien et le nouveau responsable ; un agent hors de l'équipe est refusé ; un second « M'affecter » est refusé ; un observateur reçoit 403.

## References

- parent — _bmad-output/initiative-sav-v1/tickets/epic-organisation-du-travail/epic-organisation-du-travail.md, section Requirements
- spec — docs/01-besoins-et-acceptation.md, F11 et F18
- spec — docs/02-regles-metier.md, R16, R17 et R26
- spec — docs/03-ecrans-et-parcours.md, section 3.2 Détail, parcours P04
- spec — docs/06-plan-de-realisation-et-tests.md, Lot 5 et section 2 Tests fonctionnels obligatoires
- spec — docs/07-questions-ouvertes.md, Q01, Q09, Q61
- design — _bmad-output/initiative-sav-v1/ux-system-sav/DESIGN.md
- design — _bmad-output/initiative-sav-v1/ux-system-sav/EXPERIENCE.md#component-patterns
- design — _bmad-output/initiative-sav-v1/ux-system-sav/EXPERIENCE.md#key-flows
- design — _bmad-output/initiative-sav-v1/ux-system-sav/mockups/prototype/index.html (écran #/conversations, dialogue « Affecter » et panneau de contexte)
- architecture — _bmad-output/initiative-sav-v1/arch-spine-sav/arch-spine-sav.md (AD-1, AD-2, AD-4, AD-12)

## Notes

- Assumption: Q61 (docs/07, à confirmer) — qui affecte quoi, équipes et agents proposés, première ligne d'affectation, effets et textes.
- Risque élevé (perte d'accès ou affectation incohérente) : en plus des critères, un test d'architecture vérifie que seuls le service et la création à la réception (R26) écrivent `conversations.team_id` et `assigned_user_id`.
