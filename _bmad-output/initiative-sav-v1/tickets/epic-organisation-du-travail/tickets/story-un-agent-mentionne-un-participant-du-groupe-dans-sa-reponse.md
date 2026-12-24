---
id: 6
type: story
title: "Un agent mentionne un participant du groupe dans sa réponse Telegram, avec la bonne entité"
parent: epic-organisation-du-travail
covers: [E05-REQ-31, E05-REQ-32, E05-REQ-33, E05-REQ-34, E05-REQ-35]
invariants: [INV-1, INV-2, INV-3, INV-4, INV-6]
context: [_bmad-output/initiative-sav-v1/ux-system-sav/DESIGN.md, _bmad-output/initiative-sav-v1/ux-system-sav/EXPERIENCE.md, _bmad-output/initiative-sav-v1/ux-system-sav/mockups/prototype/index.html, _bmad-output/initiative-sav-v1/arch-spine-sav/arch-spine-sav.md, docs/03-ecrans-et-parcours.md, docs/04-donnees-et-relations.md]
after: [5]
refined: true
hitl: false
risk: high
---

# Un agent mentionne un participant du groupe dans sa réponse Telegram, avec la bonne entité

## Description

Dans une réponse à un groupe, `@` propose les participants présents ; la mention part par nom d'utilisateur ou, à défaut, par une entité Telegram fondée sur l'identifiant du participant, à des positions calculées en UTF-16.

## Requirements

- **E05-REQ-31 — Saisie :** WHILE l'agent répond dans un groupe, `@` shall proposer les membres présents du chat, hors bots, filtrés par nom ou nom d'utilisateur (Q65).
- **E05-REQ-31 — Discussion privée :** WHILE la conversation est privée, le composeur de réponse shall ne proposer aucune mention (Q65).
- **E05-REQ-31 — Listes séparées :** Le composeur shall proposer des participants dans « Répondre sur Telegram » et des collègues dans « Note interne », jamais mélangés (R18).
- **E05-REQ-31 — Enregistrement :** WHEN la réponse est enregistrée, l'application shall enregistrer chaque mention avec identifiant Telegram, position, longueur et type `telegram`.
- **E05-REQ-31 — Envoi avec fichier :** WHEN la réponse porte un fichier, l'application shall envoyer les entités avec la légende.
- **E05-REQ-32 — Unités UTF-16 :** L'application shall calculer côté serveur position et longueur en unités UTF-16, emoji et retours à la ligne compris (R18).
- **E05-REQ-32 — Texte nettoyé :** WHEN le serveur retire des espaces au début du texte, l'application shall décaler les positions d'autant.
- **E05-REQ-33 — Avec nom d'utilisateur :** WHEN le participant a un nom d'utilisateur connu, l'application shall insérer `@nom_utilisateur` tel que Telegram l'a fourni.
- **E05-REQ-33 — Sans nom d'utilisateur :** WHEN le participant n'a pas de nom d'utilisateur, l'application shall insérer son nom affiché et envoyer une entité `text_mention` avec son identifiant.
- **E05-REQ-34 — Participant refusé :** IF le participant n'est pas un membre présent du groupe, THEN l'application shall refuser avec « Ce participant ne fait plus partie du groupe. ».
- **E05-REQ-34 — Trop de mentions :** IF une réponse porte plus de 20 mentions, THEN l'application shall la refuser avec « Mentionnez 20 participants au plus. » (Q65).
- **E05-REQ-34 — Position fausse :** IF le texte à la position reçue ne correspond pas à la mention, THEN l'application shall l'envoyer comme texte simple (Q65).
- **E05-REQ-35 — Relance :** WHEN une réponse en échec est relancée, l'application shall renvoyer les entités enregistrées avec le même texte.
- **E05-REQ-35 — Statut d'envoi :** L'application shall garder une réponse avec mention `pending` jusqu'à la réponse de Telegram, comme toute réponse (INV-3).

## Invariants & Boundaries

- Binding invariants: `INV-1` (permission et périmètre R17 vérifiés côté serveur, jamais un nom de rôle), `INV-2` (note, commentaire et mention interne jamais envoyés à Telegram), `INV-3` (réponse `pending` jusqu'à la réponse de Telegram), `INV-4` (ni texte, ni token, ni nom dans les journaux et les événements), `INV-6` (tests sur PostgreSQL).
- Must not change: l'ordre d'envoi, la limitation et l'envoi incertain (Q27, Q45) ; une réponse sans mention, envoyée exactement comme avant ; les limites de 4 096 et 1 024 caractères.
- Hors story: affichage enrichi des mentions reçues de Telegram ; mention dans une discussion privée ; notification interne pour un participant.

## Verification

| Case / ID | Input / Condition | Expected Observable Output | Check Method |
| --- | --- | --- | --- |
| E05-REQ-31 | Groupe avec Lova, Andry parti, et le bot ; discussion privée | Lova seule proposée ; aucun menu en privé | Test Pest + test JS |
| E05-REQ-31, E05-REQ-33 | Réponse « Bonjour @lova_tana » ; réponse à un participant sans nom d'utilisateur | Texte inchangé ; `text_mention` avec l'identifiant du participant | Test Pest (`Http::fake`) |
| E05-REQ-32 | « 👨‍👩‍👧 Merci Andry » avec espaces en tête et retour à la ligne | Position et longueur UTF-16 exactes sur le texte envoyé | Test Pest |
| E05-REQ-31 | Photo avec légende et mention | `caption_entities` envoyées avec la photo | Test Pest (`Http::fake`) |
| E05-REQ-34 | Identifiant d'un participant d'un autre groupe ; 21 mentions ; position décalée | Refus sans message ni job pour les deux premiers ; envoi en texte simple | Test Pest (négatif) |
| E05-REQ-35 | Refus de Telegram puis « Réessayer » | Même texte et mêmes entités ; `pending` puis « Envoyé » | Test Pest |
| E05-REQ-31 | Réponse sans mention | Requête identique à celle du Lot 3, sans champ d'entité | Test Pest |

Verify: le test envoie au faux Telegram une réponse avec emoji mentionnant un participant sans nom d'utilisateur : l'entité `text_mention` porte son identifiant et des positions UTF-16 exactes ; un participant parti est refusé ; la relance garde l'entité. En développement, avec le groupe de test, la personne mentionnée reçoit l'alerte Telegram.

## References

- parent — _bmad-output/initiative-sav-v1/tickets/epic-organisation-du-travail/epic-organisation-du-travail.md, section Requirements
- spec — docs/01-besoins-et-acceptation.md, F07 et F14
- spec — docs/02-regles-metier.md, R08, R10, R14 et R18
- spec — docs/03-ecrans-et-parcours.md, section 3.2 Détail
- spec — docs/06-plan-de-realisation-et-tests.md, Lot 5 et section 2 Tests fonctionnels obligatoires
- spec — docs/07-questions-ouvertes.md, Q07, Q41, Q48, Q65
- design — _bmad-output/initiative-sav-v1/ux-system-sav/DESIGN.md
- design — _bmad-output/initiative-sav-v1/ux-system-sav/EXPERIENCE.md#component-patterns
- design — _bmad-output/initiative-sav-v1/ux-system-sav/mockups/prototype/index.html (écran #/conversations, composeur)
- architecture — _bmad-output/initiative-sav-v1/arch-spine-sav/arch-spine-sav.md (AD-6, AD-7, AD-8)

## Notes

- Assumption: Q65 (docs/07, à confirmer) — groupes seulement, membres présents, choix entre nom d'utilisateur et `text_mention`.
- Assumption: le plan vérifie dans la documentation officielle de la Bot API les champs `entities`, `caption_entities` et `text_mention` avant de coder.
- Risque élevé (mention de la mauvaise personne chez le client) : en plus des critères, une vérification manuelle dans le groupe de test (Q07), jamais dans les tests automatisés.
