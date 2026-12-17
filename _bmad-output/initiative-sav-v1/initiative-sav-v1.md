---
type: initiative
title: "Les agents traitent les messages Telegram des clients et les tickets SAV depuis un seul tableau de bord"
okrs: []
sources:
  - docs/README.md
  - docs/01-besoins-et-acceptation.md
  - docs/02-regles-metier.md
  - docs/03-ecrans-et-parcours.md
  - docs/04-donnees-et-relations.md
  - docs/05-architecture-et-deploiement.md
  - docs/06-plan-de-realisation-et-tests.md
  - docs/07-questions-ouvertes.md
companions:
  - _bmad-output/initiative-sav-v1/ux-system-sav/DESIGN.md
  - _bmad-output/initiative-sav-v1/ux-system-sav/EXPERIENCE.md
risk: high
---

# Les agents traitent les messages Telegram des clients et les tickets SAV depuis un seul tableau de bord

## Description

La V1 du helpdesk SAV interne : les messages privés et de groupe reçus par les bots Telegram de l'entreprise arrivent dans un tableau de bord web. Les agents y répondent, transforment les demandes en tickets, les répartissent et les suivent, chacun selon les droits de son rôle. La spécification fait foi ([docs/README.md](../../docs/README.md)). Le contrat UX est dans [ux-system-sav](ux-system-sav/ux-system-sav.md).

## Outcome

Les agents relation client, les intervenants et leurs superviseurs traitent toutes les demandes Telegram des clients sans quitter l'application, et aucune demande n'est perdue ni envoyée par erreur.

## OKRs

Aucune mesure chiffrée n'a été donnée (voir Notes). En attendant, les conditions de livraison V1 servent de critère de fin (`Done when`).

## Capabilities

| ID | Capability / Workstream | Owning Children | OKRs Moved |
| --- | --- | --- | --- |
| CAP-1 | **Accès et comptes** : connexion par e-mail, utilisateurs, rôles, équipes, permissions R17, fuseau d'affichage (Lot 1 : F01, F02, R17, R20, R30) | epic-acces-et-comptes | — |
| CAP-2 | **Réception Telegram** : bots, webhook, messages privés et de groupe, participants (Lot 2 : F03, F04, F05) | epic-reception-telegram | — |
| CAP-3 | **Conversations** : boîte, détail, réponses confirmées, notes internes, pièces jointes, temps réel (Lot 3 : F06, F07, F08, F19) | epic-conversations | — |
| CAP-4 | **Tickets et clients** : tickets depuis des messages ou sans conversation, listes, fiches clients (Lot 4 : F09, F10, F12) | epic-tickets-et-clients | — |
| CAP-5 | **Organisation du travail** : affectation, tags, réponses prédéfinies, notifications, tableau de bord, charge de l'équipe, historique (Lot 5 : F11, F13–F18) | epic-organisation-du-travail | — |
| CAP-6 | **Exploitation en production** : HTTPS, conteneurs, workers, Reverb, sauvegardes et restauration testée (Lot 6) | epic-exploitation-production | — |

## Invariants

- **INV-1 — Droits côté serveur :** Le serveur shall vérifier une permission et le périmètre R17 à chaque lecture et modification, jamais un nom de rôle.
- **INV-2 — Note jamais envoyée :** IF un contenu est une note interne ou un commentaire de ticket, THEN l'application shall ne jamais le placer dans la file Telegram.
- **INV-3 — Envoi confirmé :** L'application shall garder un message sortant `pending` jusqu'à la réponse de Telegram, puis le marquer envoyé ou en échec.
- **INV-4 — Secrets protégés :** L'application shall ne jamais écrire un token de bot, un secret webhook ou une pièce jointe dans le code, les journaux ou une réponse HTTP.
- **INV-5 — Dates en UTC :** L'application shall enregistrer les dates en UTC et les afficher dans `APP_DISPLAY_TIMEZONE`.
- **INV-6 — Tests sur PostgreSQL :** La suite de tests shall s'exécuter sur PostgreSQL, comme la vérification automatique, jamais sur SQLite.
- **INV-7 — Affectation centralisée :** L'application shall écrire toute affectation de conversation ou de ticket via le service `app/Domain/Assignments`.

## Done when

- Les fonctionnalités F01 à F19 sont réalisées et leurs critères d'acceptation vérifiés.
- Les tests fonctionnels et techniques de [docs/06 §2–3](../../docs/06-plan-de-realisation-et-tests.md#2-tests-fonctionnels-obligatoires) passent dans la vérification automatique.
- Chaque ligne de la matrice R17 est couverte par un test serveur (INV-1).
- Les messages et les notes internes ne sont jamais confondus, et les envois Telegram sont confirmés ou signalés en échec (INV-2, INV-3).
- Les sauvegardes fonctionnent, une restauration a été testée, et le déploiement et la mise à jour sont documentés.

## Boundaries

- Non-goal: tout ce que liste [docs/01 §5 « Hors périmètre »](../../docs/01-besoins-et-acceptation.md#5-hors-périmètre-de-la-première-version) (Telegram Business, autres canaux, application mobile, portail client, IA, SLA, types de ticket, inscription publique, multilingue…).
- Non-goal: toute infrastructure absente de la stack décidée (microservices, GraphQL, moteur de recherche, file autre que Redis) sans décision écrite dans docs/07.
- Touch point: Bot API Telegram ; réception par webhook, envoi par file Redis ; owner : epic-reception-telegram (réception), epic-conversations (envoi).
- Touch point: matrice R17 (liste de permissions et table rôle → permissions dans `app/Domain/Identity`) ; owner : epic-acces-et-comptes ; chaque epic suivant teste les lignes que ses fonctionnalités rendent possibles.

## References

- spec — docs/README.md
- spec — docs/01-besoins-et-acceptation.md, section 3 Fonctionnalités indispensables
- spec — docs/02-regles-metier.md, section R17 Droits d'accès
- spec — docs/06-plan-de-realisation-et-tests.md, section 1 Ordre de réalisation
- companion — _bmad-output/initiative-sav-v1/ux-system-sav/DESIGN.md
- companion — _bmad-output/initiative-sav-v1/ux-system-sav/EXPERIENCE.md
- design — _bmad-output/initiative-sav-v1/ux-system-sav/mockups/prototype/index.html

## Notes

- Open question: quelle mesure de succès pour la V1 (ex. délai de première réponse, demandes sans ticket, adoption par les agents) ? Non fournie le 2026-12-17 ; owner : responsable du projet. Les conditions de livraison de docs/06 §5 servent de `Done when` en attendant.
- Decision: 2026-12-17 — une epic par lot de docs/06 (Lots 1 à 6) ; le Lot 0 est déjà livré (CI, AGENTS.md, dépôt).
- Decision: 2026-12-17 — le Lot 6 reste une epic à part entière, car docs/06 le demande explicitement et il porte la sauvegarde et la restauration testée.
- Decision: 2026-12-17 — le dossier UX `ux-system-sav` est déplacé dans l'initiative ; les liens de docs/03, docs/06, docs/07 et du README sont mis à jour.
- Decision: 2026-12-17 — chaque ligne de R17 est testée avec la fonctionnalité qui la rend possible ; l'epic 1 livre la table complète et la teste unitairement.
- Decision: 2026-12-17 — pas de spine d'architecture écrite pour l'instant ; Winston (`arch-spine`) est recommandé dans une nouvelle conversation avant la story 1 de l'epic 1.
