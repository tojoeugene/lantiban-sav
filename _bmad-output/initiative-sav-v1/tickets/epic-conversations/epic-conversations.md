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
  - _bmad-output/initiative-sav-v1/arch-spine-sav/arch-spine-sav.md
after:
  - epic-reception-telegram
refined: true
risk: high
status: done
---

# Les agents répondent aux clients avec un envoi confirmé et des notes internes séparées

## Description

Boîte de conversations, détail, réponses envoyées par la file Redis et confirmées par Telegram, notes internes, statut et priorité des conversations, pièces jointes privées et mises à jour en direct par Reverb. Lot 3 de [docs/06](../../../../docs/06-plan-de-realisation-et-tests.md#lot-3--conversations-et-messages) : F06, F07, F08, F19, avec R09, R10, R12, R14, R17 (lignes conversations), R19, R25, R27 (remise à zéro), R29 et R30 (canaux temps réel).

## Outcome

Les agents relation client répondent depuis l'application et savent toujours si leur réponse est partie, sans jamais confondre réponse et note interne.

## Invariants

- **INV-1 — Droits côté serveur :** Le serveur shall vérifier une permission et le périmètre R17 à chaque lecture et modification, jamais un nom de rôle.
- **INV-2 — Note jamais envoyée :** IF un contenu est une note interne, THEN l'application shall ne jamais le placer dans la file Telegram.
- **INV-3 — Envoi confirmé :** L'application shall garder un message sortant `pending` jusqu'à la réponse de Telegram, puis le marquer envoyé ou en échec.
- **INV-4 — Secrets protégés :** L'application shall ne jamais écrire un token de bot, un secret webhook ou une pièce jointe dans le code, les journaux ou une réponse HTTP.
- **INV-5 — Dates en UTC :** L'application shall enregistrer les dates en UTC et les afficher dans `APP_DISPLAY_TIMEZONE`.
- **INV-6 — Tests sur PostgreSQL :** La suite de tests shall s'exécuter sur PostgreSQL, comme la vérification automatique, jamais sur SQLite.

## Requirements

- **E03-REQ-01 — Boîte unifiée :** L'application shall présenter dans une seule liste les conversations privées et de groupe du périmètre de l'utilisateur.
- **E03-REQ-02 — Ligne de conversation :** WHEN la liste s'affiche, l'application shall montrer pour chaque conversation nom, type, dernier message et date, équipe, agent, statut, priorité et non-lus.
- **E03-REQ-03 — Filtres :** L'application shall filtrer la liste par type, équipe, agent responsable et conversations non affectées.
- **E03-REQ-04 — Tri et pages :** L'application shall trier la liste par date du dernier message, non-lus d'abord à date égale, par pages de 50 lignes (Q43).
- **E03-REQ-05 — Nom de repli :** IF un participant ou un groupe n'a pas de nom, THEN l'application shall afficher le nom de repli fixé par Q43.
- **E03-REQ-06 — Fil chronologique :** WHEN un utilisateur ouvre une conversation, l'application shall afficher ses 50 derniers messages du plus ancien au plus récent, avec auteur et date.
- **E03-REQ-07 — Messages précédents :** WHEN l'utilisateur demande les messages précédents, l'application shall afficher les 50 messages d'avant (Q43).
- **E03-REQ-08 — Trois sortes de messages :** L'application shall distinguer par un libellé, pas seulement par la couleur, message entrant, réponse et note interne (R09).
- **E03-REQ-09 — Sujet :** WHILE une conversation est un sujet, l'application shall afficher son nom, ou « Sujet n° » suivi de son identifiant (Q36, Q43).
- **E03-REQ-10 — Message cité :** WHEN un message répond à un message enregistré, l'application shall afficher un rappel du message d'origine (R14).
- **E03-REQ-11 — Contenu sans texte :** IF un message n'a ni texte ni fichier, THEN l'application shall afficher son type avec « À consulter dans Telegram » (Q42).
- **E03-REQ-12 — Non-lus à l'ouverture :** WHEN un utilisateur qui peut voir une conversation l'ouvre, l'application shall remettre ses non-lus à zéro (R27, Q43).
- **E03-REQ-13 — Panneau de contexte :** L'application shall afficher le participant d'une discussion privée, ou les membres d'un groupe, dans le panneau de contexte.
- **E03-REQ-14 — Compteur de navigation :** L'application shall afficher dans la navigation le nombre de conversations ouvertes du périmètre de l'utilisateur (Q43).
- **E03-REQ-15 — Hors périmètre :** IF une conversation est hors du périmètre de l'utilisateur, THEN l'application shall répondre 404 sans rien en montrer.
- **E03-REQ-16 — Sans accès aux conversations :** IF un utilisateur sans permission de voir les conversations demande la liste ou un détail, THEN l'application shall répondre 403.
- **E03-REQ-17 — Lecture seule :** WHILE l'utilisateur ne peut ni répondre ni ajouter de note, l'application shall masquer le composeur et afficher « Lecture seule ».
- **E03-REQ-18 — Réponse en attente :** WHEN un utilisateur autorisé envoie une réponse, l'application shall l'enregistrer `pending` avec son auteur interne avant tout appel à Telegram.
- **E03-REQ-19 — Droit de répondre :** IF l'utilisateur n'a pas le droit de répondre dans cette conversation, THEN l'application shall refuser la réponse sans rien enregistrer.
- **E03-REQ-20 — Texte refusé :** IF la réponse est vide ou dépasse 4 096 caractères, THEN l'application shall la refuser avec un message sous le champ (Q41).
- **E03-REQ-21 — Envoi confirmé :** WHEN Telegram accepte l'envoi, l'application shall marquer la réponse envoyée avec l'identifiant du message Telegram.
- **E03-REQ-22 — Refus de Telegram :** IF Telegram refuse l'envoi, THEN l'application shall marquer la réponse en échec avec une indication en français (Q41).
- **E03-REQ-23 — Limitation :** IF Telegram répond 429, THEN l'application shall attendre le délai `retry_after` avant de réessayer, sans perdre la réponse.
- **E03-REQ-24 — Erreur temporaire :** IF une erreur temporaire persiste après 3 nouvelles tentatives, THEN l'application shall marquer la réponse en échec avec son erreur.
- **E03-REQ-25 — Au plus une fois :** IF un envoi repris a déjà été tenté, THEN l'application shall marquer la réponse « Envoi incertain » sans rappeler Telegram (Q27).
- **E03-REQ-26 — Ordre :** WHEN deux réponses sont enregistrées dans un même chat, l'application shall les envoyer dans leur ordre d'enregistrement.
- **E03-REQ-27 — Réessayer :** WHEN un utilisateur autorisé relance une réponse en échec, l'application shall renvoyer le même message (Q41).
- **E03-REQ-28 — Statut d'envoi visible :** L'application shall afficher sous chaque réponse « Envoi en cours… », « Envoyé » ou « Échec de l'envoi · Réessayer ».
- **E03-REQ-29 — Répondre à un message :** WHEN l'agent répond à un message précis, l'application shall transmettre la citation à Telegram et conserver le lien (R14).
- **E03-REQ-30 — Message cité disparu :** IF Telegram ne trouve plus le message cité, THEN l'application shall envoyer la réponse sans citation (Q41).
- **E03-REQ-31 — Réponse dans un sujet :** WHEN la conversation est un sujet, l'application shall envoyer la réponse dans ce sujet.
- **E03-REQ-32 — Effets d'une réponse :** WHEN une réponse est enregistrée, l'application shall remettre les non-lus à zéro et mettre à jour la date du dernier message (R27, Q41).
- **E03-REQ-33 — Historique de l'envoi :** WHEN une réponse est enregistrée ou relancée, l'application shall inscrire l'action, son auteur et sa date à l'historique (F18).
- **E03-REQ-34 — Note interne :** WHEN un utilisateur autorisé ajoute une note, l'application shall l'enregistrer comme note interne avec son auteur et l'afficher dans le fil.
- **E03-REQ-35 — Note jamais envoyée :** IF un message est une note interne, THEN l'application shall ne jamais appeler Telegram pour ce message (R09).
- **E03-REQ-36 — Droit de note :** IF l'utilisateur n'a pas le droit d'ajouter une note dans cette conversation, THEN l'application shall refuser la note sans rien enregistrer.
- **E03-REQ-37 — Note sans effet :** WHEN une note est ajoutée, l'application shall laisser inchangés les non-lus, la date du dernier message et le statut (Q41).
- **E03-REQ-38 — Fermer et rouvrir :** WHEN un utilisateur autorisé ferme ou rouvre une conversation, l'application shall enregistrer le nouveau statut (R25).
- **E03-REQ-39 — Priorité :** WHEN un utilisateur autorisé change la priorité d'une conversation, l'application shall enregistrer la nouvelle priorité (R25).
- **E03-REQ-40 — Droit de statut :** IF l'utilisateur n'a pas le droit de changer statut ou priorité, THEN l'application shall refuser sans rien modifier.
- **E03-REQ-41 — Fermée reste fermée :** WHEN une réponse ou une note est ajoutée à une conversation fermée, l'application shall la laisser fermée (Q41).
- **E03-REQ-42 — Historique des notes et statuts :** WHEN une note est ajoutée ou le statut ou la priorité change, l'application shall l'inscrire à l'historique (F18).
- **E03-REQ-43 — Récupération en arrière-plan :** WHEN une pièce jointe reçue est en attente, l'application shall la télécharger en arrière-plan et la stocker sur le disque privé.
- **E03-REQ-44 — Fichier trop volumineux :** IF un fichier reçu dépasse 20 Mo, THEN l'application shall le marquer trop volumineux sans le télécharger (R29).
- **E03-REQ-45 — Récupération en échec :** IF la récupération d'un fichier échoue 3 fois, THEN l'application shall marquer la pièce jointe en échec (Q42).
- **E03-REQ-46 — Affichage des pièces jointes :** L'application shall afficher chaque pièce jointe selon son statut : aperçu ou carte, récupération en cours, trop volumineux, échec (Q42).
- **E03-REQ-47 — Téléchargement contrôlé :** WHEN un utilisateur qui voit le message demande son fichier, l'application shall le servir après vérification de ses droits (R19).
- **E03-REQ-48 — Fichier refusé :** IF l'utilisateur ne voit pas le message, THEN l'application shall refuser le fichier sans révéler son existence.
- **E03-REQ-49 — Conversation non bloquée :** IF un fichier n'est pas récupéré, THEN l'application shall garder la conversation lisible et utilisable.
- **E03-REQ-50 — Joindre un fichier :** WHEN un agent envoie une réponse avec un fichier, l'application shall envoyer le fichier à Telegram avec le texte comme légende (Q42).
- **E03-REQ-51 — Taille refusée :** IF le fichier joint dépasse 20 Mo, THEN l'application shall le refuser avant l'envoi avec « Le fichier dépasse 20 Mo. » (R29).
- **E03-REQ-52 — Type refusé :** IF le type du fichier joint n'est pas autorisé, THEN l'application shall le refuser avec « Ce type de fichier n'est pas accepté. » (Q42).
- **E03-REQ-53 — Un fichier, une légende :** IF une réponse porte plusieurs fichiers ou une légende de plus de 1 024 caractères, THEN l'application shall la refuser (Q42).
- **E03-REQ-54 — Fichier envoyé conservé :** WHEN une réponse avec fichier est enregistrée, l'application shall stocker le fichier sur le disque privé, téléchargeable sous les mêmes droits (Q42).
- **E03-REQ-55 — Photo ou document :** L'application shall envoyer comme photo les images JPEG, PNG et WebP de 10 Mo au plus, et tout autre fichier comme document (Q42).
- **E03-REQ-56 — Note sans fichier :** IF une note interne porte un fichier, THEN l'application shall refuser la note (Q42).
- **E03-REQ-57 — Nouveaux messages en direct :** WHEN un message entrant est enregistré, l'application shall mettre à jour la liste et le fil ouverts des utilisateurs autorisés sans rechargement manuel.
- **E03-REQ-58 — Statut d'envoi en direct :** WHEN une réponse change de statut d'envoi, l'application shall mettre à jour le statut affiché sans rechargement manuel.
- **E03-REQ-59 — Actions des collègues en direct :** WHEN une note, un statut, une priorité ou une pièce jointe change, l'application shall mettre à jour les écrans ouverts concernés.
- **E03-REQ-60 — Événements minces :** L'application shall diffuser seulement le type de l'événement et des identifiants, jamais de contenu (AD-5).
- **E03-REQ-61 — Canal refusé :** IF un utilisateur demande un canal hors de son périmètre ou sans la permission requise, THEN l'application shall refuser l'abonnement.
- **E03-REQ-62 — Compte désactivé :** WHEN un compte est désactivé, l'application shall déconnecter ses écrans ouverts du temps réel (R30).
- **E03-REQ-63 — Secours :** WHILE la connexion temps réel est perdue, l'application shall afficher le bandeau prévu et recharger les données toutes les 30 secondes.
- **E03-REQ-64 — Nouveaux messages hors vue :** WHILE l'utilisateur est remonté dans le fil, l'application shall signaler les nouveaux messages par « Nouveaux messages ↓ ».

## Story Coverage Matrix

| Story | Chunky Vertical Slice | Requirements Covered | Binding Invariants | OKRs Moved |
| --- | --- | --- | --- | --- |
| **S1** | L'agent retrouve ses conversations privées et de groupe et lit chaque fil dans l'ordre (liste, filtres, détail, non-lus remis à zéro, périmètre) | E03-REQ-01 à E03-REQ-17 | INV-1, INV-5, INV-6 | — |
| **S2** | La réponse de l'agent part par Telegram et son statut dit si elle est arrivée (file d'envoi, statuts, relance, citation, historique) | E03-REQ-18 à E03-REQ-33 | INV-1, INV-2, INV-3, INV-4, INV-5, INV-6 | — |
| **S3** | L'agent ajoute des notes internes jamais envoyées et ferme, rouvre ou priorise la conversation | E03-REQ-34 à E03-REQ-42 | INV-1, INV-2, INV-5, INV-6 | — |
| **S4** | Les fichiers reçus s'affichent dans le fil et se téléchargent seulement par les utilisateurs autorisés | E03-REQ-43 à E03-REQ-49 | INV-1, INV-4, INV-6 | — |
| **S5** | L'agent joint un fichier à sa réponse, dans les limites de taille et de type | E03-REQ-50 à E03-REQ-56 | INV-1, INV-2, INV-3, INV-4, INV-6 | — |
| **S6** | Les nouveaux messages et les statuts d'envoi apparaissent en direct, seulement chez les utilisateurs autorisés | E03-REQ-57 à E03-REQ-64 | INV-1, INV-4, INV-6 | — |

## Done when

- Un agent autorisé passe d'une conversation privée à une conversation de groupe et lit chaque fil du plus ancien au plus récent (F06).
- Une réponse reste `pending` jusqu'à la réponse de Telegram, puis passe à envoyée ou en échec avec une indication exploitable ; l'auteur interne est conservé (F07, INV-3).
- Une note interne n'atteint jamais la file Telegram, vérifié par test (F08, INV-2).
- Un fichier reçu se consulte par un utilisateur autorisé et jamais par un autre ; un fichier trop volumineux ou non pris en charge ne bloque pas la conversation (F19).
- Les événements temps réel ne vont qu'aux utilisateurs autorisés, ne contiennent que des identifiants, et un compte désactivé perd ses canaux (R30).
- Les tests « Telegram sortant », « Conversations » (hors affectation, Lot 5) et « Fichiers » de [docs/06 §2](../../../../docs/06-plan-de-realisation-et-tests.md#2-tests-fonctionnels-obligatoires), et les lignes R17 « voir conversations et notes », « répondre », « ajouter une note » et « changer statut ou priorité », passent sur PostgreSQL (INV-6), sans requête réelle vers Telegram.
- La vérification automatique est verte sur la pull request de chaque story.
- Recette manuelle du Lot 3 avec le bot et le groupe à sujets de test (Q07) : lire, répondre, ajouter une note ; la note n'est jamais envoyée à Telegram.

## Boundaries

- Non-goal: création de tickets, mode sélection de messages, pastilles de ticket, client lié et « Tickets de cette conversation » dans le panneau de contexte (epic-tickets-et-clients).
- Non-goal: affectation et transfert, tags, réponses prédéfinies, mentions, notifications, affichage de l'historique (epic-organisation-du-travail, F11, F13 à F18).
- Non-goal: Reverb, workers et HTTPS en production (epic-exploitation-production) ; ce lot les ajoute au Docker Compose de développement.
- Non-goal: modification ou suppression d'une réponse déjà envoyée (R24) ; fichier joint à une note interne (Q42).
- Touch point: réception des messages, des modifications et des pièces jointes `pending` ; owner : epic-reception-telegram.
- Touch point: désactivation d'un compte et fermeture de ses sessions (R30) ; owner : epic-acces-et-comptes ; ce lot ajoute la coupure du temps réel.
- Touch point: écran de détail de conversation, étendu ensuite par la sélection de messages et les pastilles de ticket ; owner : epic-conversations (écran), epic-tickets-et-clients (sélection).

## References

- parent — _bmad-output/initiative-sav-v1/initiative-sav-v1.md, section Capabilities
- spec — docs/01-besoins-et-acceptation.md, sections F06, F07, F08 et F19
- spec — docs/02-regles-metier.md, sections R09, R10, R12, R14, R17, R19, R25, R27, R29 et R30
- spec — docs/03-ecrans-et-parcours.md, section 3 Conversations, parcours P01 et P02
- spec — docs/04-donnees-et-relations.md, section Conversations et messages
- spec — docs/05-architecture-et-deploiement.md, sections 5 Traitement des messages sortants, 6 Temps réel et 10 Sécurité
- spec — docs/06-plan-de-realisation-et-tests.md, Lot 3 et sections Telegram sortant, Conversations et Fichiers
- spec — docs/07-questions-ouvertes.md, Q01, Q10, Q12, Q17, Q27, Q28, Q36, Q41, Q42, Q43
- architecture — _bmad-output/initiative-sav-v1/arch-spine-sav/arch-spine-sav.md (AD-2, AD-4, AD-5, AD-6, AD-7, AD-8, AD-11, AD-12, AD-13)
- design — _bmad-output/initiative-sav-v1/ux-system-sav/DESIGN.md
- design — _bmad-output/initiative-sav-v1/ux-system-sav/EXPERIENCE.md#component-patterns
- design — _bmad-output/initiative-sav-v1/ux-system-sav/EXPERIENCE.md#state-patterns
- design — _bmad-output/initiative-sav-v1/ux-system-sav/mockups/prototype/index.html (écran #/conversations)

## Notes

- Decision: 2026-12-18 — pas de PRD d'epic ; docs/01 à 07 et le socle d'architecture tranchent le comportement, sauf trois points inscrits dans docs/07 (Q41 à Q43, « À confirmer »).
- Decision: 2026-12-18 — pas de `ux-epic` ; le contrat UX couvre l'écran des conversations (EXPERIENCE.md, Component Patterns, State Patterns, Flux 1 ; maquette `#/conversations`).
- Decision: 2026-12-18 — pas d'`arch-epic` ; AD-2, AD-4, AD-5, AD-8, AD-12 et AD-13 fixent les contrats ; colonnes, index, pagination et méthodes Telegram d'envoi sont fixés au plan de chaque story (socle, « Explicitly deferred decisions »).
- Decision: 2026-12-18 — six stories en un seul couloir (S1 → S2 → S3 → S4 → S5 → S6) : toutes touchent l'écran de détail, le composeur ou le rendu des messages. S1 vient d'abord, car toutes les autres s'affichent dans son écran et s'appuient sur ses scopes `visibleTo` (AD-2) ; S2 suit, car c'est le chemin le plus risqué (INV-3).
- Decision: 2026-12-18 — S1, S2 et S6 ont un `plan_checkpoint` : elles posent le périmètre des conversations, la file d'envoi et le temps réel (canaux, service Reverb).
- Decision: 2026-12-18 — le temps réel vient en dernier ; S2 à S5 publient leurs événements de domaine après validation (AD-4), sans listener, comme `MessageReceived` au Lot 2 ; S6 ajoute la diffusion. Avant S6, un écran se met à jour par rechargement.
- Decision: 2026-12-18 — S2 crée le module Activity et `ActivityLogger` (AD-12), premier besoin d'historique (F18, envoi de réponse) ; l'affichage de l'historique reste au Lot 5 (F18 dans CAP-5).
- Decision: 2026-12-18 — pièces jointes en deux stories : réception (S4) et envoi (S5) sont deux parcours et deux domaines d'échec indépendants.
- Source conflict: epic-tickets-et-clients (Boundaries) nomme epic-conversations propriétaire de la « sélection de messages dans le détail de conversation » ; ce fichier la classe en non-goal, avec epic-tickets-et-clients.
- Decision: 2026-12-18 — docs/06 fait foi (AGENTS.md) : le Lot 3 ne liste pas la sélection et le Lot 4 « associe plusieurs messages à un ticket » ; le mode sélection, utile seulement aux tickets, va à epic-tickets-et-clients, qui étend l'écran de détail livré ici.
- Source conflict: la maquette montre un aperçu des images dans le fil ; AD-13 servait toujours le fichier en téléchargement (`Content-Disposition: attachment`).
- Decision: 2026-12-18 — réglé par Q42 (à confirmer) : aperçu en ligne des seules images JPEG, PNG, WebP et GIF par la même route contrôlée ; AD-13 porte le renvoi (Q42).
- Assumption: Q41 (docs/07, à confirmer) — « Réessayer » renvoie le même message ; refus de Telegram traduit en français ; réponse limitée à 4 096 caractères ; citation disparue envoyée sans citation ; réponse ou note sans réouverture. S2 et S3 suivent la recommandation.
- Assumption: Q42 (docs/07, à confirmer) — aperçu des images, 3 tentatives de récupération, liste fermée des types envoyables, un fichier par réponse avec légende, aucune pièce jointe sur une note, affichage des messages sans texte ni fichier. S1, S4 et S5 suivent la recommandation.
- Assumption: Q43 (docs/07, à confirmer) — dernier message sans les notes, tri et pages de 50, historique par tranches de 50, compteur de navigation des conversations ouvertes, noms de repli, non-lus remis à zéro par tout utilisateur qui voit la conversation. S1 suit la recommandation.
- Assumption: les tests « Affectation à une équipe », « Affectation à un agent de l'équipe », « Refus d'une affectation incohérente » et « Historique d'affectation » de docs/06 §2 Conversations relèvent de epic-organisation-du-travail (Lot 5, service d'affectation, INV-7) ; ce lot affiche seulement l'équipe et l'agent.
- Assumption: les changements de statut et de priorité d'une conversation sont inscrits à l'historique (F18, « changement de statut »), comme les notes et les réponses.
- Assumption: INV-4 se lit avec R19 : seule la route de téléchargement contrôlée (AD-13) renvoie le contenu d'une pièce jointe, à un utilisateur autorisé ; aucune autre réponse HTTP, aucune prop Inertia ni aucun journal ne le contient.
- Assumption: les services `queue-default` (S4) et `reverb` (S6) de docs/05 §7 sont ajoutés au Docker Compose de développement ; ce n'est pas une infrastructure nouvelle.
