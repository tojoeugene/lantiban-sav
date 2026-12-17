---
type: epic
title: "Les agents répondent aux clients avec un envoi confirmé et des notes internes séparées"
parent: initiative-sav-v1
covers:
  - CAP-3
okrs: []
invariants:
  - INV-1
  - INV-2
  - INV-3
  - INV-4
  - INV-5
  - INV-6
sources:
  - _bmad-output/initiative-sav-v1/initiative-sav-v1.md
  - docs/06-plan-de-realisation-et-tests.md
companions:
  - _bmad-output/initiative-sav-v1/ux-system-sav/DESIGN.md
  - _bmad-output/initiative-sav-v1/ux-system-sav/EXPERIENCE.md
after:
  - epic-reception-telegram
refined: false
risk: high
---

# Les agents répondent aux clients avec un envoi confirmé et des notes internes séparées

## Description

Boîte de conversations, détail, réponses envoyées par la file Redis et confirmées par Telegram, notes internes, pièces jointes privées et mises à jour en direct par Reverb. Lot 3 de [docs/06](../../../../docs/06-plan-de-realisation-et-tests.md#lot-3--conversations-et-messages) : F06, F07, F08, F19.

## Outcome

Les agents relation client répondent depuis l'application et savent toujours si leur réponse est partie, sans jamais confondre réponse et note interne.

## Invariants

Invariants de l'initiative qui s'appliquent : INV-1, INV-2, INV-3, INV-4, INV-5, INV-6 (voir [initiative-sav-v1.md](../../initiative-sav-v1.md#invariants)).

## Done when

- Une réponse reste `pending` jusqu'à la réponse de Telegram, puis passe à envoyée ou en échec (INV-3).
- Une note interne n'atteint jamais la file Telegram (INV-2), vérifié par test.
- Les événements temps réel ne vont qu'aux utilisateurs autorisés ; un compte désactivé perd ses canaux (R30).
- Les tests « Telegram sortant », « Conversations » et « Fichiers » de docs/06 §2 passent.

## Boundaries

- Non-goal: tickets et sélection de messages pour un ticket (epic-tickets-et-clients).
- Touch point: réception des messages ; owner : epic-reception-telegram.

## References

- parent — _bmad-output/initiative-sav-v1/initiative-sav-v1.md, section Capabilities
- spec — docs/01-besoins-et-acceptation.md, section 3 Fonctionnalités indispensables
- design — _bmad-output/initiative-sav-v1/ux-system-sav/EXPERIENCE.md
