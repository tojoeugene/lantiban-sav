---
id: 6
type: story
title: "Les nouveaux messages et les statuts d'envoi apparaissent en direct, seulement chez les utilisateurs autorisés"
parent: epic-conversations
covers: [E03-REQ-57, E03-REQ-58, E03-REQ-59, E03-REQ-60, E03-REQ-61, E03-REQ-62, E03-REQ-63, E03-REQ-64]
invariants: [INV-1, INV-4, INV-6]
context: [_bmad-output/initiative-sav-v1/ux-system-sav/DESIGN.md, _bmad-output/initiative-sav-v1/ux-system-sav/EXPERIENCE.md, _bmad-output/initiative-sav-v1/arch-spine-sav/arch-spine-sav.md, docs/05-architecture-et-deploiement.md]
after: [5]
refined: true
hitl: false
risk: medium
---

# Les nouveaux messages et les statuts d'envoi apparaissent en direct, seulement chez les utilisateurs autorisés

## Description

Reverb diffuse des événements minces sur des canaux privés autorisés par le périmètre : la liste et le fil ouverts se rechargent seuls à l'arrivée d'un message, d'une note, d'un statut d'envoi ou d'un fichier ; sans connexion, l'interface se recharge toutes les 30 secondes, et un compte désactivé est déconnecté. La story ajoute des listeners de diffusion aux événements de domaine des stories 2 à 5 et du Lot 2 (AD-4), sans modifier leurs actions.

## Requirements

- **E03-REQ-57 — Nouveau message dans le fil :** WHEN un message entrant est enregistré, l'application shall diffuser un événement sur le canal privé de sa conversation.
- **E03-REQ-57 — Nouveau message dans la liste :** WHEN un message entrant est enregistré ou une conversation créée, l'application shall diffuser un événement sur le canal des conversations de son équipe.
- **E03-REQ-57 — Rechargement :** WHEN l'interface reçoit un événement, elle shall recharger par Inertia seulement les données concernées, sous contrôle des droits (AD-5).
- **E03-REQ-57 — Annonce :** WHEN un nouveau message s'ajoute au fil ouvert, le fil shall l'annoncer aux lecteurs d'écran (`aria-live="polite"`).
- **E03-REQ-58 — Statut d'envoi :** WHEN une réponse passe `sent` ou `failed`, l'application shall diffuser un événement sur le canal de sa conversation.
- **E03-REQ-59 — Actions des collègues :** WHEN une note est ajoutée ou le statut ou la priorité change, l'application shall diffuser un événement aux canaux de la conversation et de l'équipe.
- **E03-REQ-59 — Pièce jointe :** WHEN une pièce jointe passe `stored`, `too_large` ou `failed`, l'application shall diffuser un événement sur le canal de sa conversation.
- **E03-REQ-60 — Événements minces :** L'application shall diffuser seulement le type de l'événement, l'identifiant de l'élément et celui de sa conversation (AD-5).
- **E03-REQ-60 — Jamais de contenu :** L'application shall ne jamais diffuser de texte de message, de nom de participant, de nom de fichier ni de contenu de pièce jointe.
- **E03-REQ-60 — Après validation :** L'application shall diffuser un événement seulement après la validation de la transaction qui l'a produit (AD-4).
- **E03-REQ-61 — Canal de conversation :** IF un utilisateur demande le canal d'une conversation hors de son périmètre, THEN l'application shall refuser l'abonnement.
- **E03-REQ-61 — Canal d'équipe :** IF un utilisateur demande le canal des conversations d'une équipe dont il n'est pas membre, sans accès global, THEN l'application shall refuser l'abonnement.
- **E03-REQ-61 — Intervenant :** IF un utilisateur sans permission de voir les conversations demande un canal de conversation, THEN l'application shall refuser l'abonnement (Q21).
- **E03-REQ-61 — Canal personnel :** IF un utilisateur demande le canal personnel d'un autre utilisateur, THEN l'application shall refuser l'abonnement.
- **E03-REQ-62 — Désactivation :** WHEN un administrateur désactive un compte, l'application shall diffuser `SessionTerminated` sur le canal personnel de ce compte (R30).
- **E03-REQ-62 — Déconnexion :** WHEN l'interface reçoit `SessionTerminated`, elle shall quitter les canaux et afficher la connexion avec « Votre compte a été désactivé. ».
- **E03-REQ-62 — Compte inactif :** IF un compte désactivé demande un abonnement, THEN l'application shall le refuser.
- **E03-REQ-63 — Bandeau :** WHILE la connexion temps réel n'est pas établie, l'application shall afficher « Connexion temps réel perdue. Reconnexion… » sous l'en-tête, sans bloquer les actions.
- **E03-REQ-63 — Rechargement de secours :** WHILE la connexion temps réel n'est pas établie, l'application shall recharger la liste et le fil ouverts toutes les 30 secondes.
- **E03-REQ-63 — Retour :** WHEN la connexion temps réel revient, l'application shall masquer le bandeau et arrêter le rechargement de secours.
- **E03-REQ-64 — Hors vue :** WHILE l'utilisateur est remonté dans le fil, l'application shall afficher « Nouveaux messages ↓ » à l'arrivée d'un message, sans déplacer le fil.
- **E03-REQ-64 — Retour en bas :** WHEN l'utilisateur clique « Nouveaux messages ↓ », l'application shall faire défiler le fil jusqu'au message le plus récent.

## Invariants & Boundaries

- Binding invariants: `INV-1` (autorisation des canaux par le même scope `visibleTo` que les pages ; permission, jamais un nom de rôle), `INV-4` (aucun contenu, token ni secret dans un événement diffusé ou dans les journaux de Reverb), `INV-6` (tests sur PostgreSQL).
- Must not change: les actions et événements de domaine des stories 1 à 5 et du Lot 2, sauf pour leur ajouter un listener de diffusion ; la fermeture des sessions à la désactivation (Lot 1).
- Hors story: canaux `team.{id}.tickets` et notifications (epic-tickets-et-clients, epic-organisation-du-travail), Reverb en production derrière HTTPS (epic-exploitation-production).

## Verification

| Case / ID | Input / Condition | Expected Observable Output | Check Method |
| --- | --- | --- | --- |
| E03-REQ-57 | Fixture de message entrant traitée | Événement sur `conversation.{id}` et `team.{id}.conversations` | Test Pest (`Event::fake` / diffusion simulée) |
| E03-REQ-57 | Fil ouvert, événement reçu | Rechargement partiel de la liste et du fil, sans autre requête | Test JS (Vitest) + test Pest |
| E03-REQ-58 | Réponse passe `sent` puis une autre `failed` | Deux événements sur le canal de la conversation | Test Pest |
| E03-REQ-59 | Note ajoutée ; priorité changée ; pièce jointe `stored` | Un événement par action, sur les canaux prévus | Test Pest |
| E03-REQ-60 | Charge utile de chaque événement diffusé | Seulement type et identifiants, aucun texte ni nom | Test Pest (dataset des événements) |
| E03-REQ-60 | Action annulée par une erreur dans sa transaction | Aucun événement diffusé | Test Pest (négatif) |
| E03-REQ-61 | Abonnements : agent d'une autre équipe, intervenant, autre utilisateur sur `user.{id}`, administrateur | Refus, refus, refus, accepté | Test Pest (`/broadcasting/auth`, dataset R17) |
| E03-REQ-62 | Administrateur désactive Hery | `SessionTerminated` sur `user.{id}` de Hery ; abonnement suivant refusé | Test Pest |
| E03-REQ-62 | Interface reçoit `SessionTerminated` | Page de connexion avec « Votre compte a été désactivé. » | Test JS |
| E03-REQ-63 | Connexion Echo coupée puis rétablie | Bandeau affiché, rechargement toutes les 30 s ; bandeau masqué au retour | Test JS (horloge simulée) |
| E03-REQ-64 | Fil remonté, nouveau message | « Nouveaux messages ↓ » ; clic → défilement en bas | Test JS |

Verify: deux navigateurs, un agent Support et un agent d'une autre équipe : un message envoyé au bot de test apparaît sans rechargement chez le premier seulement ; le test refuse l'abonnement de l'intervenant et de l'autre équipe, vérifie qu'aucun événement ne contient de texte, et qu'une désactivation diffuse `SessionTerminated`. En arrêtant le service `reverb`, le bandeau apparaît et le fil se met à jour en 30 secondes au plus.

## References

- parent — _bmad-output/initiative-sav-v1/tickets/epic-conversations/epic-conversations.md, section Requirements
- spec — docs/01-besoins-et-acceptation.md, sections F01 et F06
- spec — docs/02-regles-metier.md, sections R17, R27 et R30
- spec — docs/05-architecture-et-deploiement.md, sections 6 Temps réel, 7 Déploiement Docker Compose et 9 Variables de configuration
- spec — docs/06-plan-de-realisation-et-tests.md, section 3 Tests techniques obligatoires
- spec — docs/07-questions-ouvertes.md, Q17, Q21, Q28
- design — _bmad-output/initiative-sav-v1/ux-system-sav/DESIGN.md
- design — _bmad-output/initiative-sav-v1/ux-system-sav/EXPERIENCE.md#component-patterns
- design — _bmad-output/initiative-sav-v1/ux-system-sav/EXPERIENCE.md#state-patterns
- design — _bmad-output/initiative-sav-v1/ux-system-sav/EXPERIENCE.md#accessibility-floor
- architecture — _bmad-output/initiative-sav-v1/arch-spine-sav/arch-spine-sav.md (AD-2, AD-4, AD-5 ; Stack, Laravel Reverb ; « Explicitly deferred decisions », fermeture côté serveur d'une connexion Reverb)

## Notes

- Assumption: Reverb et `laravel-echo` s'installent par `php artisan install:broadcasting` (socle, Stack) ; le service `reverb` de docs/05 §7 est ajouté au Docker Compose de développement (décision de l'epic) ; les paramètres Reverb vont dans `.env.example`, sans secret réel.
- Assumption: un administrateur, qui voit toutes les équipes, s'abonne au canal des conversations de chaque équipe ; une conversation affectée à un utilisateur hors de ses équipes lui parvient par son canal personnel.
- Assumption: la fermeture côté serveur d'une connexion Reverb déjà ouverte est vérifiée au plan de la story (socle, décision différée) ; à défaut, `SessionTerminated` et les événements minces suffisent (AD-5).
- Assumption: un rechargement en direct du fil ouvert n'est pas une ouverture : les non-lus d'un message arrivé pendant la lecture restent comptés jusqu'à la prochaine ouverture ou réponse (lecture littérale de R27).
- Assumption: le retrait d'un agent d'une équipe ne coupe pas un abonnement déjà accordé ; les événements minces et le rechargement autorisé l'empêchent de voir du contenu (AD-5).
