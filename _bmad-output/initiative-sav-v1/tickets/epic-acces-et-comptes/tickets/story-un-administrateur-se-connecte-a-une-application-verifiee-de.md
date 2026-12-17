---
id: 1
type: story
title: "Un administrateur se connecte à une application vérifiée de bout en bout"
parent: epic-acces-et-comptes
covers: [E01-REQ-01, E01-REQ-02, E01-REQ-03, E01-REQ-04, E01-REQ-05, E01-REQ-06, E01-REQ-07, E01-REQ-08, E01-REQ-09, E01-REQ-10, E01-REQ-11]
invariants: [INV-4, INV-5, INV-6]
context: [_bmad-output/initiative-sav-v1/ux-system-sav/DESIGN.md, _bmad-output/initiative-sav-v1/ux-system-sav/EXPERIENCE.md, _bmad-output/initiative-sav-v1/ux-system-sav/mockups/prototype/index.html]
after: []
refined: true
hitl: false
risk: high
---

# Un administrateur se connecte à une application vérifiée de bout en bout

## Description

Le projet Laravel Vue est créé sans inscription ni réinitialisation, tourne sous Docker Compose avec PostgreSQL et Redis, passe la vérification automatique, et un administrateur se connecte puis se déconnecte par e-mail. Cette story pose le socle (outillage, jetons visuels, fuseau) sur lequel toutes les autres s'appuient.

## Requirements

- **E01-REQ-01 — Kit sans inscription :** Le projet shall partir du kit officiel Laravel Vue (Vue 3, TypeScript, Inertia, Tailwind, shadcn-vue) sur Laravel 13.
- **E01-REQ-01 — Routes retirées :** IF un visiteur demande une page d'inscription, de vérification d'e-mail ou de réinitialisation de mot de passe, THEN l'application shall répondre 404.
- **E01-REQ-02 — Vérification automatique :** WHEN une pull request est ouverte, le workflow `.github/workflows/ci.yml` shall exécuter Pest sur PostgreSQL et Redis, Pint, Larastan, ESLint, `vue-tsc` et la compilation Vite.
- **E01-REQ-02 — Commandes locales :** Le bloc « Lancer et vérifier » d'`AGENTS.md` shall remplacer son TODO Lot 1 par les commandes locales de test et de lint vérifiées.
- **E01-REQ-03 — Environnement de développement :** WHEN un développeur lance Docker Compose, l'environnement shall démarrer l'application, PostgreSQL 18 et Redis.
- **E01-REQ-04 — Premier administrateur :** WHEN l'exploitant lance la commande artisan de création d'administrateur, l'application shall demander nom, e-mail et mot de passe, puis créer un compte administrateur actif.
- **E01-REQ-05 — Connexion par e-mail :** WHEN un utilisateur actif saisit son e-mail et son mot de passe corrects, l'application shall ouvrir sa session et afficher le tableau de bord.
- **E01-REQ-05 — Compte inactif :** IF un compte avec `is_active = false` tente de se connecter, THEN l'application shall refuser la connexion.
- **E01-REQ-06 — Identifiants refusés :** IF l'e-mail ou le mot de passe est faux, THEN l'application shall refuser la connexion sans indiquer lequel des deux est faux.
- **E01-REQ-07 — Limite de tentatives :** IF une sixième tentative de connexion arrive dans la même minute, THEN l'application shall la bloquer et afficher « Trop de tentatives. Réessayez dans 60 secondes. »
- **E01-REQ-08 — Déconnexion :** WHEN l'utilisateur se déconnecte, l'application shall invalider sa session et afficher l'écran de connexion.
- **E01-REQ-09 — Pages privées :** IF un visiteur non connecté demande une page privée, THEN l'application shall le rediriger vers l'écran de connexion.
- **E01-REQ-10 — Fuseau d'affichage :** L'application shall stocker les dates en UTC (`APP_TIMEZONE=UTC`) et les afficher dans `APP_DISPLAY_TIMEZONE=Indian/Antananarivo`.
- **E01-REQ-10 — Formatage unique :** Le frontend shall formater les dates par un seul utilitaire qui lit le fuseau d'affichage fourni par le serveur.
- **E01-REQ-11 — Contrat visuel :** L'écran de connexion et la coquille (en-tête, navigation, tableau de bord vide) shall appliquer les jetons de couleur, typographie et rayons de DESIGN.md.
- **E01-REQ-11 — Thème sombre :** WHEN l'utilisateur bascule le thème, l'application shall appliquer les jetons sombres de DESIGN.md et conserver ce choix au prochain chargement.
- **E01-REQ-11 — Interface en français :** L'application shall afficher tous les textes visibles en français, selon EXPERIENCE.md « Voice and Tone ».

## Invariants & Boundaries

- Binding invariants: `INV-4` (secrets protégés : aucun mot de passe ni compte par défaut dans le code, les seeders ou les journaux), `INV-5` (dates en UTC), `INV-6` (tests sur PostgreSQL).
- Must not change: le workflow CI garde son nom de check « Tests et qualité », exigé par la règle de branche de `main`.
- Hors story: rôles, équipes, permissions et écran d'administration (story 2) ; seul le rôle `admin` est nécessaire ici pour créer le premier compte.

## Verification

| Case / ID | Input / Condition | Expected Observable Output | Check Method |
| --- | --- | --- | --- |
| E01-REQ-01 | GET `/register`, `/forgot-password`, `/reset-password/x`, `/verify-email` | 404 pour chacune | Test Pest (feature) |
| E01-REQ-02 | Pull request de la story | Check « Tests et qualité » vert, avec Pest sur PostgreSQL | GitHub Actions |
| E01-REQ-03 | `docker compose up` sur un poste neuf | Application joignable, migrations passées sur PostgreSQL, Redis joignable | Manuel, commande décrite dans AGENTS.md |
| E01-REQ-04 | Commande de création d'administrateur avec nom, e-mail, mot de passe | Compte admin actif créé ; le mot de passe n'apparaît ni dans la sortie ni dans les journaux | Test Pest (commande artisan) |
| E01-REQ-05 | Bon e-mail et bon mot de passe, compte actif | Redirection vers le tableau de bord, session ouverte | Test Pest (feature) |
| E01-REQ-05 | Bons identifiants, compte inactif | Connexion refusée | Test Pest (négatif) |
| E01-REQ-06 | E-mail inconnu ; puis mot de passe faux | Même message d'erreur dans les deux cas | Test Pest (négatif) |
| E01-REQ-07 | 6 tentatives fausses en moins d'une minute | 6e bloquée, message « Trop de tentatives » | Test Pest (négatif) |
| E01-REQ-08 | Déconnexion | Session invalidée ; retour à `/login` ; page privée ensuite refusée | Test Pest (feature) |
| E01-REQ-09 | GET du tableau de bord sans session | Redirection vers `/login` | Test Pest (négatif) |
| E01-REQ-10 | Date UTC `2026-01-01 10:00` | Heure affichée `13:00` (UTC+3), formats relatifs selon EXPERIENCE.md « Foundation » | Test unitaire de l'utilitaire + test serveur sur la config |
| E01-REQ-11 | Écran de connexion et coquille, thème clair puis sombre | Couleurs conformes aux jetons de DESIGN.md ; choix conservé après rechargement | Comparaison visuelle avec la maquette `#/login` |

Verify: sur une installation neuve, l'exploitant crée l'administrateur par la commande prévue, se connecte par e-mail, voit le tableau de bord avec l'heure de Madagascar, puis se déconnecte ; `/register` et `/forgot-password` répondent 404.

## References

- parent — _bmad-output/initiative-sav-v1/tickets/epic-acces-et-comptes/epic-acces-et-comptes.md, section Requirements
- spec — docs/01-besoins-et-acceptation.md, section F01
- spec — docs/03-ecrans-et-parcours.md, section 1 Connexion
- spec — docs/05-architecture-et-deploiement.md, sections 7 Déploiement Docker Compose et 13 Dépôt et intégration continue
- spec — docs/07-questions-ouvertes.md, Q05, Q06, Q16
- design — _bmad-output/initiative-sav-v1/ux-system-sav/DESIGN.md
- design — _bmad-output/initiative-sav-v1/ux-system-sav/EXPERIENCE.md#state-patterns
- design — _bmad-output/initiative-sav-v1/ux-system-sav/EXPERIENCE.md#voice-and-tone
- design — _bmad-output/initiative-sav-v1/ux-system-sav/EXPERIENCE.md#foundation
- design — _bmad-output/initiative-sav-v1/ux-system-sav/mockups/prototype/index.html (écran #/login)

## Notes

- Assumption: le premier administrateur est créé par une commande artisan interactive ; aucun compte ni mot de passe par défaut dans le code. À confirmer au plan (plan_checkpoint).
