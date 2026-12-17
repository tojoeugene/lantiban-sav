---
id: 2
type: story
title: "L'administrateur gère comptes, rôles et équipes, et chaque rôle ne voit que ce que R17 permet"
parent: epic-acces-et-comptes
covers: [E01-REQ-12, E01-REQ-13, E01-REQ-14, E01-REQ-15, E01-REQ-16, E01-REQ-17, E01-REQ-18, E01-REQ-19, E01-REQ-20, E01-REQ-21]
invariants: [INV-1, INV-4, INV-5, INV-6]
context: [_bmad-output/initiative-sav-v1/ux-system-sav/DESIGN.md, _bmad-output/initiative-sav-v1/ux-system-sav/EXPERIENCE.md, _bmad-output/initiative-sav-v1/ux-system-sav/mockups/prototype/index.html]
after: [1]
refined: true
hitl: false
risk: high
---

# L'administrateur gère comptes, rôles et équipes, et chaque rôle ne voit que ce que R17 permet

## Description

La table rôle → permissions de R17 est en place et testée ; l'administrateur crée et désactive des comptes, gère les équipes et génère un mot de passe affiché une seule fois. Les epics suivants n'ajoutent plus de rôle ni de droit : ils branchent leurs écrans sur cette table.

## Requirements

- **E01-REQ-12 — Rôles :** L'application shall connaître exactement cinq rôles : `admin`, `supervisor`, `agent` (affiché « Agent relation client »), `intervenant` et `observer`.
- **E01-REQ-12 — Table de permissions :** `app/Domain/Identity` shall contenir la liste unique des permissions et la seule table rôle → permissions, couvrant chaque ligne de la matrice R17.
- **E01-REQ-12 — Pas de droits en base :** L'application shall ne stocker en base que le rôle de chaque utilisateur, jamais ses permissions.
- **E01-REQ-13 — Contrôle par permission :** Les policies, gates et middlewares shall vérifier une permission de la table, jamais un nom de rôle.
- **E01-REQ-14 — Matrice vérifiée :** La suite de tests shall vérifier, pour chacun des cinq rôles, chaque ligne de la matrice R17 dans la table de permissions.
- **E01-REQ-15 — Créer un compte :** WHEN un administrateur crée un compte avec nom, e-mail, rôle et équipes, l'application shall l'enregistrer actif.
- **E01-REQ-15 — Modifier un compte :** WHEN un administrateur modifie le nom, l'e-mail, le rôle ou les équipes d'un compte, l'application shall enregistrer ces changements.
- **E01-REQ-16 — E-mail déjà pris :** IF l'e-mail saisi appartient déjà à un autre compte, THEN l'application shall refuser l'enregistrement avec un message sous le champ.
- **E01-REQ-17 — Gérer les équipes :** WHEN un administrateur crée ou modifie une équipe, l'application shall enregistrer son nom, sa description et ses membres.
- **E01-REQ-17 — Plusieurs équipes :** L'application shall permettre qu'un utilisateur appartienne à plusieurs équipes (`team_members`).
- **E01-REQ-18 — Mot de passe généré :** WHEN un administrateur génère un nouveau mot de passe, l'application shall l'afficher une seule fois dans une fenêtre avec « Copier ».
- **E01-REQ-18 — Ancien refusé :** WHEN un nouveau mot de passe est généré, l'application shall refuser ensuite l'ancien mot de passe à la connexion.
- **E01-REQ-18 — Jamais réaffiché :** IF la fenêtre du mot de passe généré est fermée, THEN l'application shall ne plus jamais l'afficher ni l'écrire dans les journaux.
- **E01-REQ-19 — Désactivation :** WHEN un administrateur désactive un compte, l'application shall supprimer immédiatement toutes ses sessions ouvertes.
- **E01-REQ-19 — Session coupée :** IF un compte désactivé envoie une requête avec une session encore ouverte, THEN l'application shall le déconnecter et afficher « Votre compte a été désactivé. »
- **E01-REQ-19 — Réactivation :** WHEN un administrateur réactive un compte, l'application shall l'autoriser de nouveau à se connecter.
- **E01-REQ-20 — Accès refusé :** IF un utilisateur sans la permission de gestion des utilisateurs demande une page ou une action d'administration, THEN l'application shall répondre 403 sans rien modifier.
- **E01-REQ-20 — Page 403 :** WHEN l'application refuse une page, elle shall afficher « Vous n'avez pas accès à cette page. » et « Retour au tableau de bord ».
- **E01-REQ-21 — Navigation filtrée :** L'application shall n'afficher dans la navigation que les entrées autorisées par les permissions de l'utilisateur, transmises par le serveur.

## Invariants & Boundaries

- Binding invariants: `INV-1` (droits côté serveur, par permission), `INV-4` (mots de passe jamais en clair dans les journaux ni réaffichés), `INV-5` (dates en UTC), `INV-6` (tests sur PostgreSQL).
- Must not change: la connexion, la limite de tentatives et la déconnexion livrées par la story 1.
- Hors story: coupure des canaux temps réel d'un compte désactivé (epic-conversations, avec Reverb) ; écran des bots (epic-reception-telegram) ; tests d'accès par rôle aux conversations, tickets et charge (epics qui livrent ces écrans).
- Hors story: écran de modification des droits par rôle (Q03).

## Verification

| Case / ID | Input / Condition | Expected Observable Output | Check Method |
| --- | --- | --- | --- |
| E01-REQ-12, E01-REQ-14 | Chaque rôle × chaque ligne de R17 | La table donne exactement le droit de la matrice | Test Pest à jeu de données (dataset) |
| E01-REQ-13 | Recherche d'un nom de rôle dans `app/Policies` et les middlewares | Aucun contrôle sur un nom de rôle | Test d'architecture Pest |
| E01-REQ-15 | Admin crée « Hery », agent, équipes Support et Logistique | Compte actif, deux équipes | Test Pest (feature) |
| E01-REQ-16 | Création avec un e-mail existant | Refus, message sous le champ e-mail | Test Pest (négatif) |
| E01-REQ-17 | Admin crée l'équipe Support et y ajoute Hery | Hery membre de Support | Test Pest (feature) |
| E01-REQ-18 | Admin génère un mot de passe pour Hery | Affiché une fois ; ancien refusé, nouveau accepté | Test Pest (feature + négatif) |
| E01-REQ-19 | Hery connecté, puis désactivé par l'admin | Requête suivante de Hery : déconnexion et message « Votre compte a été désactivé. » ; nouvelle connexion refusée | Test Pest (feature) |
| E01-REQ-20 | Agent, superviseur, intervenant, observateur appellent chaque route d'administration en GET et POST | 403, aucune donnée modifiée | Test Pest (négatif, dataset) |
| E01-REQ-21 | Connexion en agent puis en admin | L'entrée « Administration » n'apparaît que pour l'admin | Test Pest des props Inertia + contrôle visuel |

Verify: l'administrateur crée l'équipe Support, y ajoute un agent relation client et génère son mot de passe ; l'agent se connecte, ne voit pas l'administration et reçoit « accès refusé » par l'URL ; après désactivation, sa session ouverte est fermée.

## References

- parent — _bmad-output/initiative-sav-v1/tickets/epic-acces-et-comptes/epic-acces-et-comptes.md, section Requirements
- spec — docs/01-besoins-et-acceptation.md, sections F01 et F02
- spec — docs/02-regles-metier.md, sections R17 et R30
- spec — docs/03-ecrans-et-parcours.md, section 6 Équipes et utilisateurs
- spec — docs/04-donnees-et-relations.md, section Utilisateurs et équipes
- spec — docs/07-questions-ouvertes.md, Q03, Q05, Q17, Q21
- design — _bmad-output/initiative-sav-v1/ux-system-sav/DESIGN.md
- design — _bmad-output/initiative-sav-v1/ux-system-sav/EXPERIENCE.md#information-architecture
- design — _bmad-output/initiative-sav-v1/ux-system-sav/EXPERIENCE.md#component-patterns
- design — _bmad-output/initiative-sav-v1/ux-system-sav/EXPERIENCE.md#state-patterns
- design — _bmad-output/initiative-sav-v1/ux-system-sav/mockups/prototype/index.html (écran #/admin/utilisateurs)

## Notes

- Open question: un administrateur peut-il désactiver son propre compte, ou le dernier administrateur actif ? docs/ ne le dit pas ; à trancher au plan (plan_checkpoint), puis à écrire dans docs/07.
