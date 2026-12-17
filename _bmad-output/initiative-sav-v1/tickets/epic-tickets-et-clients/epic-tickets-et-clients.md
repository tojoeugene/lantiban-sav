---
type: epic
title: "Les demandes des clients deviennent des tickets suivis, liés à des fiches clients"
parent: initiative-sav-v1
covers:
  - CAP-4
okrs: []
invariants:
  - INV-1
  - INV-2
  - INV-5
  - INV-6
  - INV-7
sources:
  - _bmad-output/initiative-sav-v1/initiative-sav-v1.md
  - docs/06-plan-de-realisation-et-tests.md
companions:
  - _bmad-output/initiative-sav-v1/ux-system-sav/DESIGN.md
  - _bmad-output/initiative-sav-v1/ux-system-sav/EXPERIENCE.md
after:
  - epic-conversations
refined: false
risk: high
---

# Les demandes des clients deviennent des tickets suivis, liés à des fiches clients

## Description

Tickets créés depuis un ou plusieurs messages choisis d'une conversation, ou sans conversation pour n'importe quelle équipe, avec demandeur, échéance et commentaires ; listes de tickets ; fiches clients communes. Lot 4 de [docs/06](../../../../docs/06-plan-de-realisation-et-tests.md#lot-4--tickets-et-clients) : F09, F10, F12, R31, R32.

## Outcome

Chaque demande d'un client, même noyée dans un groupe actif, devient un ticket que son demandeur et l'équipe concernée peuvent suivre.

## Invariants

Invariants de l'initiative qui s'appliquent : INV-1, INV-2, INV-5, INV-6, INV-7 (voir [initiative-sav-v1.md](../../initiative-sav-v1.md#invariants)).

## Done when

- Un ticket se crée depuis des messages choisis ou sans conversation ; un message peut appartenir à plusieurs tickets (Q18, Q19, Q20).
- Un intervenant voit ses tickets et seulement les messages qui leur sont liés, jamais une conversation (Q21).
- Les commentaires de ticket n'atteignent jamais Telegram (INV-2).
- Les tests « Tickets » et « Clients et participants » de docs/06 §2 passent.

## Boundaries

- Non-goal: affectation avancée, tags, notifications, charge de l'équipe (epic-organisation-du-travail).
- Touch point: sélection de messages dans le détail de conversation ; owner : epic-conversations.

## References

- parent — _bmad-output/initiative-sav-v1/initiative-sav-v1.md, section Capabilities
- spec — docs/01-besoins-et-acceptation.md, section 3 Fonctionnalités indispensables
- design — _bmad-output/initiative-sav-v1/ux-system-sav/EXPERIENCE.md
