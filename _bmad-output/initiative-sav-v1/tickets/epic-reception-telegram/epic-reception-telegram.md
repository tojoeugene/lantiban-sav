---
type: epic
title: "Les messages Telegram reçus par les bots arrivent une seule fois dans l'application"
parent: initiative-sav-v1
covers:
  - CAP-2
okrs: []
invariants:
  - INV-1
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
  - epic-acces-et-comptes
refined: false
risk: medium
---

# Les messages Telegram reçus par les bots arrivent une seule fois dans l'application

## Description

L'administrateur enregistre les bots (token chiffré, jamais réaffiché) avec leur équipe par défaut ; le webhook reçoit les messages privés et de groupe, crée conversations et participants, sans doublon. Lot 2 de [docs/06](../../../../docs/06-plan-de-realisation-et-tests.md#lot-2--connexion-telegram) : F03, F04, F05.

## Outcome

Les agents trouvent dans l'application, une seule fois et avec auteur et date, chaque message privé ou de groupe envoyé aux bots de l'entreprise.

## Invariants

Invariants de l'initiative qui s'appliquent : INV-1, INV-4, INV-5, INV-6 (voir [initiative-sav-v1.md](../../initiative-sav-v1.md#invariants)).

## Done when

- Un token valide rend le bot opérationnel ; un token invalide produit une erreur compréhensible ; le token n'est jamais réaffiché (INV-4).
- Un message privé et un message de groupe reçus par webhook apparaissent une seule fois, même si Telegram renvoie l'update (tests « Telegram entrant » de docs/06 §2).
- Les tests utilisent les updates JSON de `tests/Fixtures/telegram/` et le faux client HTTP, jamais l'API Telegram réelle.

## Boundaries

- Non-goal: envoi de réponses, notes internes et affichage détaillé (epic-conversations).
- Non-goal: canaux Telegram (`channel`), ignorés (Q11).
- Touch point: équipes et permissions ; owner : epic-acces-et-comptes.

## References

- parent — _bmad-output/initiative-sav-v1/initiative-sav-v1.md, section Capabilities
- spec — docs/01-besoins-et-acceptation.md, section 3 Fonctionnalités indispensables
- design — _bmad-output/initiative-sav-v1/ux-system-sav/EXPERIENCE.md
