---
id: 4
type: story
title: "Les fichiers reçus s'affichent dans le fil et se téléchargent seulement par les utilisateurs autorisés"
parent: epic-conversations
covers: [E03-REQ-43, E03-REQ-44, E03-REQ-45, E03-REQ-46, E03-REQ-47, E03-REQ-48, E03-REQ-49]
invariants: [INV-1, INV-4, INV-6]
context: [_bmad-output/initiative-sav-v1/ux-system-sav/DESIGN.md, _bmad-output/initiative-sav-v1/ux-system-sav/EXPERIENCE.md, _bmad-output/initiative-sav-v1/ux-system-sav/mockups/prototype/index.html, _bmad-output/initiative-sav-v1/arch-spine-sav/arch-spine-sav.md, docs/04-donnees-et-relations.md]
after: [3]
refined: true
hitl: false
risk: high
---

# Les fichiers reçus s'affichent dans le fil et se téléchargent seulement par les utilisateurs autorisés

## Description

Chaque pièce jointe reçue en attente est récupérée en arrière-plan sur un disque privé, puis affichée dans le fil en aperçu ou en carte ; un fichier trop volumineux ou non récupéré l'indique sans bloquer la conversation, et le téléchargement vérifie les droits. Cette story pose le disque `attachments`, la route de téléchargement contrôlée et le scope `Attachment::visibleTo` (AD-13, AD-2), que la story 5 réutilise.

## Requirements

- **E03-REQ-43 — Récupération lancée :** WHEN le traitement d'un update enregistre une pièce jointe `pending`, l'application shall placer sa récupération dans la file `default`, après validation de la transaction.
- **E03-REQ-43 — Récupération :** WHEN la récupération s'exécute, l'application shall obtenir le fichier par `getFile` puis le télécharger depuis Telegram.
- **E03-REQ-43 — Stockage privé :** WHEN un fichier est téléchargé, l'application shall le stocker sur le disque privé `attachments`, hors du dossier public, sous un nom sans le nom d'origine.
- **E03-REQ-43 — Stockée :** WHEN le fichier est stocké, l'application shall marquer la pièce jointe `stored` avec son chemin, son type MIME et sa taille.
- **E03-REQ-43 — Une seule fois :** IF une pièce jointe n'est plus `pending`, THEN la récupération shall s'arrêter sans appeler Telegram.
- **E03-REQ-44 — Annoncé trop gros :** IF la taille annoncée par Telegram dépasse 20 Mo, THEN l'application shall marquer la pièce jointe `too_large` sans appeler `getFile` (R29).
- **E03-REQ-44 — Découvert trop gros :** IF `getFile` ou le téléchargement révèle plus de 20 Mo, THEN l'application shall marquer la pièce jointe `too_large` sans stocker de fichier.
- **E03-REQ-44 — Limite réglable :** L'application shall lire la limite de 20 Mo dans la configuration `ATTACHMENT_MAX_SIZE_MB`.
- **E03-REQ-45 — Nouvelles tentatives :** IF la récupération échoue, THEN l'application shall la réessayer jusqu'à 3 tentatives au total (Q42).
- **E03-REQ-45 — Échec :** IF la troisième tentative échoue, THEN l'application shall marquer la pièce jointe `failed` et conserver l'erreur sans URL ni token.
- **E03-REQ-46 — Aperçu :** WHEN une pièce jointe stockée est une image JPEG, PNG, WebP ou GIF, le fil shall afficher son aperçu (Q42).
- **E03-REQ-46 — Carte :** WHEN une pièce jointe stockée n'est pas une image d'aperçu, le fil shall afficher une carte avec son nom, son type, sa taille et « Télécharger ».
- **E03-REQ-46 — En cours :** WHILE une pièce jointe est `pending`, le fil shall afficher sa carte « Récupération du fichier… ».
- **E03-REQ-46 — Trop volumineux :** WHEN une pièce jointe est `too_large`, le fil shall afficher une carte en pointillés avec « Fichier trop volumineux pour être récupéré (limite 20 Mo). ».
- **E03-REQ-46 — Non récupéré :** WHEN une pièce jointe est `failed`, le fil shall afficher « Le fichier n'a pas pu être récupéré. » (Q42).
- **E03-REQ-46 — Légende :** WHEN un message porte une pièce jointe et une légende, le fil shall afficher la légende sous la pièce jointe.
- **E03-REQ-47 — Téléchargement :** WHEN un utilisateur qui voit le message demande « Télécharger », l'application shall servir le fichier en téléchargement avec son nom d'origine.
- **E03-REQ-47 — Aperçu servi :** WHEN le fil demande l'aperçu d'une image JPEG, PNG, WebP ou GIF, l'application shall servir le fichier en ligne par la même route contrôlée (Q42).
- **E03-REQ-47 — Autres types en téléchargement :** IF le fichier demandé en aperçu n'est pas une image d'aperçu, THEN l'application shall le servir en téléchargement seulement.
- **E03-REQ-47 — Pas d'URL publique :** L'application shall ne servir aucune pièce jointe par une URL publique ou permanente, ni par le dossier `public` (R19).
- **E03-REQ-48 — Refus :** IF l'utilisateur ne voit pas le message de la pièce jointe, THEN l'application shall répondre 404 sans servir le fichier.
- **E03-REQ-48 — Fichier absent :** IF la pièce jointe n'est pas `stored`, THEN la route de téléchargement shall répondre 404.
- **E03-REQ-49 — Non bloquant :** IF une pièce jointe est `pending`, `too_large` ou `failed`, THEN l'application shall afficher le fil et accepter réponses et notes normalement.
- **E03-REQ-49 — Journaux :** L'application shall n'écrire dans les journaux ni le contenu d'un fichier, ni son identifiant Telegram avec l'URL de la Bot API (INV-4).

## Invariants & Boundaries

- Binding invariants: `INV-1` (téléchargement et aperçu passent par `Attachment::visibleTo`), `INV-4` (fichier servi seulement par la route contrôlée ; ni token ni URL de la Bot API dans les erreurs et journaux), `INV-6` (tests sur PostgreSQL, fichiers sur un disque simulé).
- Must not change: la création des pièces jointes `pending` du Lot 2, sauf pour lancer la récupération après validation de la transaction ; le traitement de l'update ne télécharge jamais lui-même (AD-9).
- Hors story: fichiers envoyés par les agents (story 5), mise à jour de la carte sans rechargement (story 6), relance manuelle d'une récupération en échec (absente en V1, Q42), accès de l'intervenant par ticket (epic-tickets-et-clients).

## Verification

| Case / ID | Input / Condition | Expected Observable Output | Check Method |
| --- | --- | --- | --- |
| E03-REQ-43 | Fixture photo traitée, faux `getFile` et faux téléchargement | Un job sur `default` ; fichier sur le disque `attachments` ; pièce jointe `stored` | Test Pest (`Storage::fake`, `Http::fake`) |
| E03-REQ-43 | Job relancé sur une pièce jointe déjà `stored` | Aucune requête HTTP | Test Pest |
| E03-REQ-44 | Document annoncé à 25 Mo | `too_large`, aucune requête `getFile` | Test Pest |
| E03-REQ-44 | Taille inconnue, `getFile` annonce 21 Mo | `too_large`, aucun fichier stocké | Test Pest |
| E03-REQ-45 | Faux téléchargement en erreur 3 fois | `failed`, erreur sans token ni URL | Test Pest (négatif) |
| E03-REQ-46 | Photo `stored`, PDF `stored`, fichier `pending`, `too_large`, `failed` | Aperçu ; carte « Télécharger » ; « Récupération du fichier… » ; carte en pointillés ; « Le fichier n'a pas pu être récupéré. » | Test Pest (props) + test JS |
| E03-REQ-47 | Agent de l'équipe télécharge le PDF ; demande l'aperçu de la photo | 200 en `attachment` avec le nom d'origine ; 200 en `inline` | Test Pest |
| E03-REQ-47 | Aperçu demandé pour le PDF | Servi en `attachment` | Test Pest |
| E03-REQ-48 | Agent d'une autre équipe ; intervenant ; pièce jointe `pending` | 404 ; 404 ; 404 | Test Pest (négatif) |
| E03-REQ-49 | Conversation avec un fichier `failed` | Fil affiché ; réponse et note acceptées | Test Pest |
| INV-4 | Récupération en échec avec journal simulé | Journal sans token, sans URL de la Bot API, sans contenu de fichier | Test Pest (journal simulé) |

Verify: le test traite une photo et un document en attente avec le faux Telegram : fichiers stockés hors du dossier public, aperçu de la photo, carte du document ; un fichier de 25 Mo affiche « Fichier trop volumineux pour être récupéré (limite 20 Mo). » sans appel à `getFile` ; un agent d'une autre équipe reçoit 404 sur le téléchargement. En développement, une photo envoyée au bot de test s'affiche dans le fil après rechargement.

## References

- parent — _bmad-output/initiative-sav-v1/tickets/epic-conversations/epic-conversations.md, section Requirements
- spec — docs/01-besoins-et-acceptation.md, section F19
- spec — docs/02-regles-metier.md, sections R17, R19 et R29
- spec — docs/04-donnees-et-relations.md, section Conversations et messages (`attachments`)
- spec — docs/05-architecture-et-deploiement.md, sections 7 Déploiement Docker Compose, 9 Variables de configuration et 10 Sécurité
- spec — docs/06-plan-de-realisation-et-tests.md, section Fichiers
- spec — docs/07-questions-ouvertes.md, Q10, Q40, Q42
- design — _bmad-output/initiative-sav-v1/ux-system-sav/DESIGN.md
- design — _bmad-output/initiative-sav-v1/ux-system-sav/EXPERIENCE.md#state-patterns
- design — _bmad-output/initiative-sav-v1/ux-system-sav/EXPERIENCE.md#voice-and-tone
- design — _bmad-output/initiative-sav-v1/ux-system-sav/mockups/prototype/index.html (écran #/conversations, cartes de pièces jointes)
- architecture — _bmad-output/initiative-sav-v1/arch-spine-sav/arch-spine-sav.md (AD-2, AD-6, AD-7, AD-9, AD-13 ; conventions Configuration et Journaux)

## Notes

- Assumption: le service `queue-default` de docs/05 §7 (file `default`) est ajouté au Docker Compose de développement par cette story (décision de l'epic).
- Assumption: le client Telegram ajoute `getFile` et le téléchargement de fichier (AD-6), avec la même règle : aucune URL ni token dans une erreur.
- Assumption: la récupération publie un événement de domaine après validation (`AttachmentStored`, `AttachmentFailed`), sans listener jusqu'à la story 6 (AD-4).
- Assumption: les pièces jointes `pending` déjà en base au déploiement du Lot 3 sont récupérées par une commande lancée une fois, ou restent `pending` ; à trancher au plan de la story selon les données présentes.
- Risque élevé (fichier d'un client exposé) : en plus des critères, un test parcourt les cinq rôles et les deux équipes sur la route de téléchargement et sur celle de l'aperçu, avec le même dataset que la story 1.
