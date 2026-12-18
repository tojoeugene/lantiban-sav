---
id: 1
type: story
title: "L'agent retrouve ses conversations privées et de groupe et lit chaque fil dans l'ordre"
parent: epic-conversations
covers: [E03-REQ-01, E03-REQ-02, E03-REQ-03, E03-REQ-04, E03-REQ-05, E03-REQ-06, E03-REQ-07, E03-REQ-08, E03-REQ-09, E03-REQ-10, E03-REQ-11, E03-REQ-12, E03-REQ-13, E03-REQ-14, E03-REQ-15, E03-REQ-16, E03-REQ-17]
invariants: [INV-1, INV-5, INV-6]
context: [_bmad-output/initiative-sav-v1/ux-system-sav/DESIGN.md, _bmad-output/initiative-sav-v1/ux-system-sav/EXPERIENCE.md, _bmad-output/initiative-sav-v1/ux-system-sav/mockups/prototype/index.html, _bmad-output/initiative-sav-v1/arch-spine-sav/arch-spine-sav.md, docs/03-ecrans-et-parcours.md]
after: ["2.4"]
refined: true
hitl: false
risk: high
---

# L'agent retrouve ses conversations privées et de groupe et lit chaque fil dans l'ordre

## Description

L'agent voit dans une seule liste filtrable les conversations privées et de groupe de son périmètre, en ouvre une et lit ses messages du plus ancien au plus récent ; l'ouverture remet les non-lus à zéro. Cette story pose l'écran `/conversations/{id?}` et les scopes `visibleTo` des conversations et des messages (AD-2) que les stories 2 à 6 réutilisent.

## Requirements

- **E03-REQ-01 — Une seule liste :** L'application shall afficher sur `/conversations` les conversations privées et de groupe dans une même liste.
- **E03-REQ-01 — Périmètre :** La liste shall contenir seulement les conversations dont l'équipe est une équipe de l'utilisateur ou qui lui sont affectées.
- **E03-REQ-01 — Accès global :** WHEN l'utilisateur détient la permission de voir toutes les conversations, la liste shall contenir les conversations de toutes les équipes.
- **E03-REQ-02 — Ligne :** La liste shall montrer pour chaque conversation son nom, « Privé » ou « Groupe », le début du dernier message et sa date courte (R20).
- **E03-REQ-02 — Responsables et état :** La liste shall montrer pour chaque conversation son équipe, son agent ou « Non affectée », son statut et sa priorité.
- **E03-REQ-02 — Non-lus :** WHEN une conversation a des non-lus, sa ligne shall afficher leur nombre.
- **E03-REQ-02 — Dernier message :** La liste shall prendre comme dernier message le dernier message entrant ou la dernière réponse, jamais une note (Q43).
- **E03-REQ-03 — Filtre de type :** WHEN l'utilisateur choisit « Privées » ou « Groupes », la liste shall montrer seulement ce type de conversation.
- **E03-REQ-03 — Filtres équipe et agent :** WHEN l'utilisateur choisit une équipe ou un agent, la liste shall montrer seulement les conversations de cette équipe ou de cet agent.
- **E03-REQ-03 — Non affectées :** WHEN l'utilisateur active « Non affectées », la liste shall montrer seulement les conversations ouvertes sans agent.
- **E03-REQ-03 — Filtres dans l'URL :** L'application shall garder les filtres actifs dans l'URL et proposer « Effacer les filtres » quand au moins un filtre est actif.
- **E03-REQ-04 — Tri :** La liste shall trier les conversations par date du dernier message décroissante, celles avec non-lus d'abord à date égale (Q43).
- **E03-REQ-04 — Pages :** La liste shall afficher 50 conversations par page, avec une pagination et sans défilement infini (Q43).
- **E03-REQ-05 — Nom d'une discussion privée :** IF le participant n'a ni prénom ni nom, THEN l'application shall afficher son `@nom d'utilisateur`, sinon « Participant » et son identifiant Telegram (Q43).
- **E03-REQ-05 — Nom d'un groupe :** IF le groupe n'a pas de titre, THEN l'application shall afficher « Groupe » suivi de son identifiant Telegram (Q43).
- **E03-REQ-06 — Ouvrir :** WHEN l'utilisateur clique une ligne ou appuie sur `Entrée`, l'application shall ouvrir le fil à droite de la liste, sans quitter la liste.
- **E03-REQ-06 — Ordre :** Le fil shall afficher les 50 derniers messages de la conversation, du plus ancien au plus récent, avec des séparateurs de jour.
- **E03-REQ-06 — Auteur et date :** Le fil shall afficher sur chaque message le nom de son auteur et son heure dans `APP_DISPLAY_TIMEZONE`, la date complète au survol (R20).
- **E03-REQ-06 — Défilement :** WHEN le fil s'ouvre, l'application shall le faire défiler jusqu'au message le plus récent.
- **E03-REQ-07 — Messages précédents :** WHEN la conversation a plus de messages qu'affichés, le fil shall proposer « Afficher les messages précédents », qui ajoute les 50 messages d'avant (Q43).
- **E03-REQ-08 — Sorte de message :** Le fil shall distinguer message entrant, réponse et note interne par leur position, leur fond et un libellé ou une icône (R09).
- **E03-REQ-08 — Libellé de note :** Le fil shall marquer chaque note interne « Note interne · jamais envoyée au client ».
- **E03-REQ-09 — Sujet nommé :** WHILE la conversation est un sujet d'un groupe à sujets, l'en-tête et la ligne de liste shall afficher « # » suivi du nom du sujet.
- **E03-REQ-09 — Sujet sans nom :** IF le nom du sujet est inconnu, THEN l'application shall afficher « Sujet n° » suivi de l'identifiant du sujet (Q36, Q43).
- **E03-REQ-10 — Message cité :** WHEN un message répond à un message enregistré, le fil shall afficher au-dessus de lui l'auteur et le début du message d'origine.
- **E03-REQ-11 — Contenu sans texte :** IF un message n'a ni texte ni fichier, THEN le fil shall afficher son type en toutes lettres suivi de « À consulter dans Telegram » (Q42).
- **E03-REQ-11 — Contenu non pris en charge :** IF un message est de type `unsupported`, THEN le fil shall afficher « Contenu non pris en charge. À consulter dans Telegram. » (Q42).
- **E03-REQ-11 — Fichier en attente :** WHILE un message porte une pièce jointe non encore récupérée, le fil shall afficher sa carte « Récupération du fichier… » sans bloquer la lecture.
- **E03-REQ-12 — Non-lus à l'ouverture :** WHEN un utilisateur qui peut voir une conversation l'ouvre, l'application shall remettre son compteur de non-lus à zéro (R27, Q43).
- **E03-REQ-12 — Compteur commun :** WHEN un utilisateur remet les non-lus à zéro, l'application shall afficher zéro aux autres utilisateurs au prochain chargement de la liste (R27).
- **E03-REQ-13 — Participant :** WHILE la conversation est privée, le panneau de contexte shall afficher le nom, le `@nom d'utilisateur` et l'identifiant Telegram du participant.
- **E03-REQ-13 — Membres :** WHILE la conversation est un groupe, le panneau de contexte shall afficher le bot, le sujet éventuel et les membres présents du chat.
- **E03-REQ-13 — Replier :** WHEN l'utilisateur appuie sur `]` ou sur le bouton du panneau, l'application shall replier ou déplier le panneau de contexte.
- **E03-REQ-14 — Navigation :** WHILE l'utilisateur peut voir les conversations, la navigation shall afficher l'entrée « Conversations » avec le nombre de conversations ouvertes de son périmètre (Q43).
- **E03-REQ-15 — Hors périmètre :** IF l'utilisateur ouvre l'URL d'une conversation hors de son périmètre ou inexistante, THEN l'application shall répondre 404.
- **E03-REQ-15 — Non-lus intacts :** IF la conversation demandée est hors du périmètre, THEN l'application shall laisser son compteur de non-lus inchangé.
- **E03-REQ-16 — Intervenant :** IF un utilisateur sans permission de voir les conversations demande la liste ou un détail, THEN l'application shall répondre 403 avec la page d'accès refusé.
- **E03-REQ-16 — Entrée masquée :** WHILE l'utilisateur n'a pas la permission de voir les conversations, la navigation shall ne pas afficher l'entrée « Conversations ».
- **E03-REQ-17 — Lecture seule :** WHILE l'utilisateur ne peut ni répondre ni ajouter de note dans la conversation, l'application shall masquer le composeur et les actions et afficher « Lecture seule ».
- **E03-REQ-17 — États vides :** WHEN la liste est vide, l'application shall afficher le texte d'EXPERIENCE.md pour une liste sans données ou sans résultat de filtre.

## Invariants & Boundaries

- Binding invariants: `INV-1` (scopes `visibleTo` uniques pour liste, compteur, détail et messages ; permissions, jamais un nom de rôle), `INV-5` (dates reçues en UTC, affichées dans le fuseau d'affichage), `INV-6` (tests sur PostgreSQL).
- Must not change: la réception du Lot 2 (`IngestUpdate`, `ProcessUpdate`, incrément des non-lus), sauf pour lire ses tables.
- Hors story: composeur et envoi (story 2), notes, fermeture et priorité (story 3), téléchargement et aperçu des fichiers (story 4), temps réel (story 6), sélection de messages et tickets (epic-tickets-et-clients), affectation, tags et historique affiché (epic-organisation-du-travail).

## Verification

| Case / ID | Input / Condition | Expected Observable Output | Check Method |
| --- | --- | --- | --- |
| E03-REQ-01 | Agent membre de Support ; conversations Support, Logistique et une conversation Logistique affectée à l'agent | Liste : conversations Support et la conversation affectée, pas les autres | Test Pest (dataset par rôle) |
| E03-REQ-01 | Administrateur | Conversations de toutes les équipes | Test Pest |
| E03-REQ-02 | Groupe avec un message entrant puis une note plus récente | Ligne : « Groupe », dernier message = message entrant, non-lus affichés | Test Pest (props Inertia) |
| E03-REQ-03 | Filtres « Groupes », équipe, agent, « Non affectées » dans l'URL | Seules les conversations correspondantes ; filtres présents dans l'URL | Test Pest |
| E03-REQ-04 | 51 conversations ; deux de même date, une avec non-lus | Page 1 de 50, celle avec non-lus avant l'autre ; page 2 d'une ligne | Test Pest |
| E03-REQ-05 | Participant sans nom avec `@andry` ; participant sans nom ni @ ; groupe sans titre | « @andry », « Participant 123456 », « Groupe -1001234 » | Test Pest |
| E03-REQ-06, E03-REQ-07 | Conversation de 60 messages | 50 derniers du plus ancien au plus récent ; « Afficher les messages précédents » ajoute les 10 restants | Test Pest |
| E03-REQ-08 | Message entrant, réponse et note créés par factory | Trois rendus distincts, note marquée « Note interne · jamais envoyée au client » | Test JS (Vitest) ou Pest (props) |
| E03-REQ-09 | Sujet nommé « Livraisons » ; sujet sans nom, identifiant 12 | « # Livraisons » ; « Sujet n° 12 » | Test Pest |
| E03-REQ-10 | Réponse à un message connu ; réponse dont l'original n'est pas enregistré | Rappel du message d'origine ; aucun rappel | Test Pest (props) |
| E03-REQ-11 | Message `location` ; message `unsupported` ; photo en attente | « Position · À consulter dans Telegram » ; texte de contenu non pris en charge ; carte « Récupération du fichier… » | Test Pest (props) |
| E03-REQ-12 | Conversation à 3 non-lus ouverte par un observateur de l'équipe | Non-lus = 0 en base | Test Pest |
| E03-REQ-13 | Discussion privée ; groupe avec un membre parti | Participant affiché ; membres présents seulement | Test Pest (props) |
| E03-REQ-14 | Agent avec 2 conversations ouvertes et 1 fermée dans son périmètre | Compteur de navigation = 2 | Test Pest (props partagées) |
| E03-REQ-15 | Agent Support ouvre une conversation Logistique non affectée | 404, non-lus inchangés | Test Pest (négatif) |
| E03-REQ-16 | Intervenant ouvre `/conversations` et `/conversations/{id}` | 403 ; entrée de navigation absente | Test Pest (négatif) |
| E03-REQ-17 | Observateur ouvre une conversation de son équipe | Composeur absent, « Lecture seule » affiché | Test Pest (permissions partagées) + test JS |

Verify: avec des conversations de deux équipes, un agent de l'équipe Support voit seulement les siennes, filtre les groupes, ouvre un groupe à sujets et lit les messages dans l'ordre avec auteur et date ; les non-lus passent à zéro ; l'URL d'une conversation d'une autre équipe répond 404 et un intervenant reçoit 403. En développement, un message envoyé au bot de test et lu par `telegram:poll` apparaît dans la liste après rechargement.

## References

- parent — _bmad-output/initiative-sav-v1/tickets/epic-conversations/epic-conversations.md, section Requirements
- spec — docs/01-besoins-et-acceptation.md, section F06
- spec — docs/02-regles-metier.md, sections R09, R14, R17, R20, R25 et R27
- spec — docs/03-ecrans-et-parcours.md, sections 3.1 Liste et 3.2 Détail
- spec — docs/04-donnees-et-relations.md, section Conversations et messages
- spec — docs/06-plan-de-realisation-et-tests.md, sections Comptes et droits et Conversations
- spec — docs/07-questions-ouvertes.md, Q02, Q03, Q12, Q21, Q36, Q42, Q43
- design — _bmad-output/initiative-sav-v1/ux-system-sav/DESIGN.md
- design — _bmad-output/initiative-sav-v1/ux-system-sav/EXPERIENCE.md#information-architecture
- design — _bmad-output/initiative-sav-v1/ux-system-sav/EXPERIENCE.md#component-patterns
- design — _bmad-output/initiative-sav-v1/ux-system-sav/EXPERIENCE.md#state-patterns
- design — _bmad-output/initiative-sav-v1/ux-system-sav/EXPERIENCE.md#responsive-et-plateformes
- design — _bmad-output/initiative-sav-v1/ux-system-sav/mockups/prototype/index.html (écran #/conversations)
- architecture — _bmad-output/initiative-sav-v1/arch-spine-sav/arch-spine-sav.md (AD-2, AD-10, AD-11 ; conventions URL, Dates, Pages Vue, Validation et erreurs)

## Notes

- Assumption: R17 « Voir conversations et notes internes » est testé ici pour les cinq rôles : administrateur tout, superviseur, agent et observateur leur périmètre, intervenant refusé.
- Assumption: `Conversation::visibleTo` = équipe dans les équipes de l'utilisateur, ou agent affecté = utilisateur, ou permission `conversations.view_all` ; `Message::visibleTo` suit sa conversation, l'accès par ticket (intervenant) arrivant avec epic-tickets-et-clients (AD-2).
- Assumption: l'ouverture d'une conversation est le chargement de son détail ; la remise à zéro des non-lus s'y fait dans une requête SQL, sans historique.
- Assumption: les menus « Équipe » et « Agent » proposent les équipes du périmètre et leurs membres ; l'administrateur voit toutes les équipes.
- Assumption: les touches `J` et `K` passent à la conversation suivante ou précédente ; les autres raccourcis arrivent avec les actions qu'ils déclenchent.
- Risque élevé (fuite de conversation entre équipes) : en plus des critères, vérifier que la liste, le compteur de navigation et le détail donnent le même résultat pour chaque rôle, par un même dataset de tests.
