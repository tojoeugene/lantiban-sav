---
type: epic
title: "Chaque membre de l'équipe se connecte et ne fait que ce que son rôle permet"
parent: initiative-sav-v1
covers:
  - CAP-1
okrs: []
invariants:
  - INV-1
  - INV-4
  - INV-5
  - INV-6
sources:
  - _bmad-output/initiative-sav-v1/initiative-sav-v1.md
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
refined: true
risk: high
status: done
---

# Chaque membre de l'équipe se connecte et ne fait que ce que son rôle permet

## Description

Lot 1 de [docs/06](../../../../docs/06-plan-de-realisation-et-tests.md#lot-1--projet-et-accès) : le projet Laravel est créé et vérifié de bout en bout, les membres de l'équipe se connectent par e-mail, et l'administrateur gère comptes, rôles et équipes. La table de permissions R17 est complète dès ce lot : les epics suivants s'appuient dessus. Couvre F01, F02, R17, R20 et R30 (sessions ; la coupure du temps réel arrive avec Reverb dans epic-conversations).

## Outcome

Chaque membre de l'équipe se connecte avec son compte personnel, et l'administrateur contrôle qui accède à quoi sans toucher au code.

## Invariants

- **INV-1 — Droits côté serveur :** Le serveur shall vérifier une permission et le périmètre R17 à chaque lecture et modification, jamais un nom de rôle.
- **INV-4 — Secrets protégés :** L'application shall ne jamais écrire un secret ou un mot de passe en clair dans le code, les journaux ou une réponse HTTP.
- **INV-5 — Dates en UTC :** L'application shall enregistrer les dates en UTC et les afficher dans `APP_DISPLAY_TIMEZONE`.
- **INV-6 — Tests sur PostgreSQL :** La suite de tests shall s'exécuter sur PostgreSQL, comme la vérification automatique, jamais sur SQLite.

## Requirements

- **E01-REQ-01 — Kit sans inscription :** Le projet shall partir du kit officiel Laravel Vue et n'exposer aucune route d'inscription, de vérification d'e-mail ou de réinitialisation de mot de passe.
- **E01-REQ-02 — Vérification automatique :** WHEN une pull request est ouverte, la vérification automatique shall exécuter Pest sur PostgreSQL, Pint, Larastan, ESLint, `vue-tsc` et la compilation Vite.
- **E01-REQ-03 — Environnement de développement :** WHEN un développeur lance Docker Compose, l'environnement shall démarrer l'application avec PostgreSQL et Redis.
- **E01-REQ-04 — Premier administrateur :** WHEN l'exploitant lance la commande de création d'administrateur, l'application shall créer un compte administrateur actif avec le mot de passe saisi.
- **E01-REQ-05 — Connexion par e-mail :** WHEN un utilisateur actif saisit son e-mail et son mot de passe corrects, l'application shall ouvrir sa session et afficher le tableau de bord.
- **E01-REQ-06 — Identifiants refusés :** IF l'e-mail ou le mot de passe est faux, THEN l'application shall refuser la connexion sans indiquer lequel des deux est faux.
- **E01-REQ-07 — Limite de tentatives :** IF plus de 5 tentatives de connexion arrivent en une minute, THEN l'application shall bloquer les essais suivants et afficher « Trop de tentatives ».
- **E01-REQ-08 — Déconnexion :** WHEN l'utilisateur se déconnecte, l'application shall fermer sa session et afficher l'écran de connexion.
- **E01-REQ-09 — Pages privées :** IF un visiteur non connecté demande une page privée, THEN l'application shall le rediriger vers l'écran de connexion.
- **E01-REQ-10 — Fuseau d'affichage :** L'application shall afficher chaque date dans le fuseau `APP_DISPLAY_TIMEZONE`, réglé sur `Indian/Antananarivo`.
- **E01-REQ-11 — Contrat visuel :** L'écran de connexion et la coquille de l'application shall appliquer les jetons de DESIGN.md, en thème clair et sombre.
- **E01-REQ-12 — Table de permissions :** L'application shall définir une liste unique de permissions et une table rôle → permissions pour les cinq rôles de R17.
- **E01-REQ-13 — Contrôle par permission :** Les policies et contrôles d'accès shall vérifier une permission de cette table, jamais un nom de rôle.
- **E01-REQ-14 — Matrice vérifiée :** La suite de tests shall vérifier, pour chaque rôle, chaque ligne de la matrice R17 dans la table de permissions.
- **E01-REQ-15 — Gérer les comptes :** WHEN un administrateur crée ou modifie un compte, l'application shall enregistrer nom, e-mail, rôle et équipes du compte.
- **E01-REQ-16 — E-mail déjà pris :** IF l'e-mail saisi appartient déjà à un compte, THEN l'application shall refuser l'enregistrement avec un message sous le champ.
- **E01-REQ-17 — Gérer les équipes :** WHEN un administrateur crée ou modifie une équipe, l'application shall enregistrer son nom, sa description et ses membres.
- **E01-REQ-18 — Mot de passe généré :** WHEN un administrateur génère un nouveau mot de passe, l'application shall l'afficher une seule fois et refuser ensuite l'ancien.
- **E01-REQ-19 — Désactivation :** WHEN un administrateur désactive un compte, l'application shall fermer immédiatement ses sessions ouvertes et refuser ses connexions suivantes.
- **E01-REQ-20 — Accès refusé :** IF un utilisateur sans la permission de gestion demande une page ou une action d'administration, THEN l'application shall répondre « accès refusé » sans rien modifier.
- **E01-REQ-21 — Navigation filtrée :** L'application shall n'afficher dans la navigation que les entrées autorisées par les permissions de l'utilisateur.

## Story Coverage Matrix

| Story | Chunky Vertical Slice | Requirements Covered | Binding Invariants | OKRs Moved |
| --- | --- | --- | --- | --- |
| **S1** | Un administrateur se connecte à une application vérifiée de bout en bout (projet, CI, Docker, connexion, fuseau, jetons) | E01-REQ-01 à E01-REQ-11 | INV-4, INV-5, INV-6 | — |
| **S2** | L'administrateur gère comptes, rôles et équipes, et chaque rôle ne voit que ce que R17 permet | E01-REQ-12 à E01-REQ-21 | INV-1, INV-4, INV-5, INV-6 | — |

## Done when

- Les validations du Lot 1 passent : connexion, déconnexion, création d'un utilisateur, génération de mot de passe et contrôle des accès.
- Les tests « Comptes et droits » de [docs/06 §2](../../../../docs/06-plan-de-realisation-et-tests.md#comptes-et-droits) qui ne dépendent pas d'un lot suivant passent sur PostgreSQL (INV-6).
- Chaque ligne de R17 est vérifiée dans la table de permissions pour les cinq rôles (INV-1).
- La vérification automatique est verte sur la pull request de chaque story.

## Boundaries

- Non-goal: inscription publique, vérification d'e-mail, « mot de passe oublié » en libre-service (Q05, Q06).
- Non-goal: écran de modification des droits par rôle ; la matrice reste dans le code (Q03).
- Non-goal: gestion des bots dans l'écran d'administration (epic-reception-telegram).
- Touch point: coupure des canaux temps réel d'un compte désactivé (R30) ; owner : epic-conversations, quand Reverb arrive.
- Touch point: tests d'accès aux conversations, tickets et charge de l'équipe pour chaque rôle ; owner : l'epic qui livre chaque écran.

## References

- parent — _bmad-output/initiative-sav-v1/initiative-sav-v1.md, section Capabilities
- spec — docs/01-besoins-et-acceptation.md, sections F01 et F02
- spec — docs/02-regles-metier.md, sections R17, R20 et R30
- spec — docs/03-ecrans-et-parcours.md, sections 1 Connexion et 6 Équipes et utilisateurs
- spec — docs/04-donnees-et-relations.md, section Utilisateurs et équipes
- spec — docs/07-questions-ouvertes.md, Q03, Q05, Q06, Q16, Q17, Q21
- design — _bmad-output/initiative-sav-v1/ux-system-sav/DESIGN.md
- design — _bmad-output/initiative-sav-v1/ux-system-sav/EXPERIENCE.md#information-architecture

## Notes

- Decision: 2026-12-17 — pas de PRD d'epic ; docs/01, 02, 03, 04 et 07 tranchent déjà le comportement, les règles et les cas d'échec.
- Decision: 2026-12-17 — pas de `ux-epic` ; la maquette système couvre déjà la connexion et l'administration des utilisateurs.
- Decision: 2026-12-17 — deux stories en un seul couloir (S2 après S1), toutes deux avec `plan_checkpoint` car elles posent les fondations.
- Assumption: le premier administrateur est créé par une commande artisan interactive (E01-REQ-04) ; aucun compte ni mot de passe par défaut dans le code. À confirmer au plan de S1.
- Open question: un administrateur peut-il désactiver son propre compte ou le dernier administrateur actif ? docs/ ne le dit pas ; à trancher au plan de S2 (owner : responsable du projet).
