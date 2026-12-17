---
type: epic
title: "Superviseurs et agents répartissent et suivent le travail de l'équipe"
parent: initiative-sav-v1
covers:
  - CAP-5
okrs: []
invariants:
  - INV-1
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
  - epic-tickets-et-clients
refined: false
risk: medium
---

# Superviseurs et agents répartissent et suivent le travail de l'équipe

## Description

Affectation et auto-affectation, tags, réponses prédéfinies, notifications internes, tableau de bord, écran Charge de l'équipe et historique. Lot 5 de [docs/06](../../../../docs/06-plan-de-realisation-et-tests.md#lot-5--équipes-et-organisation) : F11, F13 à F18, Q22, Q23.

## Outcome

Les superviseurs voient la charge de chaque membre et répartissent le travail ; chacun voit ce qui l'attend et ce qui est en retard.

## Invariants

Invariants de l'initiative qui s'appliquent : INV-1, INV-5, INV-6, INV-7 (voir [initiative-sav-v1.md](../../initiative-sav-v1.md#invariants)).

## Done when

- Toute affectation passe par le service `app/Domain/Assignments` et respecte R16 (INV-7).
- Les nombres du tableau de bord et de la charge correspondent à la base, dans le périmètre de l'utilisateur (F17).
- Un agent n'accède pas à l'écran Charge de l'équipe (Q22).

## Boundaries

- Non-goal: SLA, escalade automatique, règles d'automatisation (docs/01 §5).
- Touch point: tickets et conversations ; owner : epic-tickets-et-clients.

## References

- parent — _bmad-output/initiative-sav-v1/initiative-sav-v1.md, section Capabilities
- spec — docs/01-besoins-et-acceptation.md, section 3 Fonctionnalités indispensables
- design — _bmad-output/initiative-sav-v1/ux-system-sav/EXPERIENCE.md
