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
  - epic-acces-et-comptes
refined: true
risk: medium
status: done
---

# Les messages Telegram reçus par les bots arrivent une seule fois dans l'application

## Description

L'administrateur enregistre les bots (token chiffré, jamais réaffiché) avec leur équipe par défaut ; le webhook reçoit les messages privés et de groupe, crée conversations et participants, sans doublon. Lot 2 de [docs/06](../../../../docs/06-plan-de-realisation-et-tests.md#lot-2--connexion-telegram) : F03, F04, F05, avec R04, R07, R08, R11, R13, R14, R22, R23, R25 (réouverture), R26 et R27 (incrément).

## Outcome

Les agents trouvent dans l'application, une seule fois et avec auteur et date, chaque message privé ou de groupe envoyé aux bots de l'entreprise.

## Invariants

- **INV-1 — Droits côté serveur :** Le serveur shall vérifier une permission et le périmètre R17 à chaque lecture et modification, jamais un nom de rôle.
- **INV-4 — Secrets protégés :** L'application shall ne jamais écrire un token de bot, un secret webhook ou une pièce jointe dans le code, les journaux ou une réponse HTTP.
- **INV-5 — Dates en UTC :** L'application shall enregistrer les dates en UTC et les afficher dans `APP_DISPLAY_TIMEZONE`.
- **INV-6 — Tests sur PostgreSQL :** La suite de tests shall s'exécuter sur PostgreSQL, comme la vérification automatique, jamais sur SQLite.

## Requirements

- **E02-REQ-01 — Enregistrer un bot :** WHEN un administrateur ajoute un bot avec nom, token et équipe par défaut, l'application shall l'enregistrer avec l'identifiant et le nom d'utilisateur Telegram.
- **E02-REQ-02 — Token refusé :** IF Telegram refuse le token saisi, THEN l'application shall refuser l'enregistrement avec « Token refusé par Telegram » sous le champ.
- **E02-REQ-03 — Token protégé :** L'application shall chiffrer le token en base et ne jamais le réafficher, le journaliser ni le renvoyer dans une réponse HTTP.
- **E02-REQ-04 — Modifier un bot :** WHEN un administrateur modifie le nom d'affichage, l'équipe par défaut ou remplace le token, l'application shall enregistrer ce changement.
- **E02-REQ-05 — Un bot, un enregistrement :** IF le token saisi appartient à un bot déjà enregistré ou, lors d'un remplacement, à un autre bot, THEN l'application shall refuser l'enregistrement.
- **E02-REQ-06 — Webhook déclaré :** WHEN un bot est enregistré ou son token remplacé, l'application shall déclarer à Telegram l'adresse webhook propre au bot avec un secret aléatoire.
- **E02-REQ-07 — Vérifier la connexion :** WHEN un administrateur demande « Vérifier la connexion », l'application shall afficher l'état du bot donné par Telegram.
- **E02-REQ-08 — Gestion réservée :** IF un utilisateur sans la permission de gérer les bots demande l'écran ou une action des bots, THEN l'application shall répondre 403 sans rien modifier.
- **E02-REQ-09 — Secret vérifié :** IF une requête webhook ne porte pas le secret du bot visé, THEN l'application shall la refuser sans rien enregistrer.
- **E02-REQ-10 — Update brut conservé :** WHEN un update valide arrive, l'application shall enregistrer son contenu brut, rattaché au bot, avant tout traitement.
- **E02-REQ-11 — Pas de doublon :** IF un update déjà reçu pour ce bot arrive de nouveau, THEN l'application shall l'ignorer sans relancer son traitement.
- **E02-REQ-12 — Réponse rapide :** WHEN le webhook a enregistré un update, l'application shall répondre 200 à Telegram sans attendre son traitement.
- **E02-REQ-13 — Update mal formé :** IF le contenu reçu n'a pas d'identifiant d'update entier, THEN l'application shall refuser la requête sans rien enregistrer.
- **E02-REQ-14 — Échec conservé :** IF le traitement d'un update échoue 3 fois, THEN l'application shall le marquer en échec avec son erreur et le garder en base.
- **E02-REQ-15 — Types hors V1 :** IF un update est une publication de canal ou d'un type non traité, THEN l'application shall le marquer `ignored` sans créer de conversation.
- **E02-REQ-16 — Réception en développement :** WHEN un développeur lance `telegram:poll`, l'application shall faire passer les updates de `getUpdates` par le même enregistrement que le webhook.
- **E02-REQ-17 — Jamais en production :** IF `telegram:poll` est lancé avec `APP_ENV=production`, THEN la commande shall refuser de s'exécuter.
- **E02-REQ-18 — Tests sans Telegram :** La suite de tests shall utiliser les updates JSON de `tests/Fixtures/telegram/` et un faux client HTTP, sans aucune requête réelle.
- **E02-REQ-19 — Message privé :** WHEN un utilisateur envoie un message privé au bot, l'application shall l'enregistrer une seule fois comme message entrant, avec son auteur et sa date Telegram.
- **E02-REQ-20 — Une conversation par discussion :** L'application shall rattacher les messages d'une même discussion Telegram d'un même bot à une seule conversation.
- **E02-REQ-21 — Équipe par défaut :** WHEN un message crée une conversation, l'application shall la rattacher à l'équipe par défaut du bot, sans agent, ouverte et de priorité normale.
- **E02-REQ-22 — Réouverture :** WHEN un message entrant arrive dans une conversation fermée, l'application shall rouvrir la conversation.
- **E02-REQ-23 — Non lus :** WHEN un message entrant est enregistré, l'application shall augmenter de 1 le compteur de non-lus de sa conversation.
- **E02-REQ-24 — Dernier message :** WHEN un message entrant est enregistré, l'application shall mettre la date du dernier message de la conversation à sa date Telegram.
- **E02-REQ-25 — Réponse à un message :** WHEN un message répond à un message déjà enregistré, l'application shall conserver le lien vers ce message.
- **E02-REQ-26 — Message de groupe :** WHEN le bot reçoit un message accessible dans un groupe, l'application shall l'enregistrer une seule fois dans la conversation du groupe, avec son auteur.
- **E02-REQ-27 — Sujets :** WHEN un message arrive dans un sujet d'un groupe à sujets, l'application shall le rattacher à la conversation propre à ce sujet.
- **E02-REQ-28 — Nom du sujet :** WHEN Telegram fournit le nom d'un sujet, l'application shall le conserver avec la conversation de ce sujet (Q36).
- **E02-REQ-29 — Participant unique :** L'application shall identifier chaque participant par son identifiant numérique Telegram, quel que soit le nombre de chats où il écrit.
- **E02-REQ-30 — Nom actualisé :** WHEN un participant connu arrive avec un autre nom ou nom d'utilisateur, l'application shall actualiser sa fiche sans créer de nouvelle identité.
- **E02-REQ-31 — Membres du chat :** WHEN un participant écrit dans un groupe, l'application shall l'enregistrer comme membre de ce chat.
- **E02-REQ-32 — Bot retiré :** WHEN Telegram signale que le bot a quitté ou rejoint un chat, l'application shall enregistrer ce statut sans modifier la conversation (Q34).
- **E02-REQ-33 — Messages de service :** WHEN un message de service signale une arrivée ou un départ de membre, l'application shall mettre à jour les membres sans créer de message (Q34).
- **E02-REQ-34 — Message modifié :** WHEN Telegram signale la modification d'un message enregistré, l'application shall mettre à jour son contenu et sa date de modification sans créer de message.
- **E02-REQ-35 — Original inconnu :** IF le message modifié n'est pas enregistré, THEN l'application shall l'enregistrer comme message entrant avec sa date de modification (Q35).
- **E02-REQ-36 — Fichier reçu :** WHEN un message porte un fichier, l'application shall enregistrer sa légende et la référence du fichier, en attente de récupération.
- **E02-REQ-37 — Contenu non pris en charge :** IF un message n'a ni texte ni fichier, THEN l'application shall l'enregistrer avec son seul type de message, sans contenu.

## Story Coverage Matrix

| Story | Chunky Vertical Slice | Requirements Covered | Binding Invariants | OKRs Moved |
| --- | --- | --- | --- | --- |
| **S1** | L'administrateur enregistre un bot Telegram et voit s'il est opérationnel (écran `/admin/bots`, client Telegram, fixtures) | E02-REQ-01 à E02-REQ-08, E02-REQ-18 | INV-1, INV-4, INV-6 | — |
| **S2** | Un message privé envoyé au bot arrive une seule fois dans l'équipe par défaut (webhook, secret, dédoublonnage, `telegram:poll`) | E02-REQ-09 à E02-REQ-25 | INV-4, INV-5, INV-6 | — |
| **S3** | Les messages de groupe et de sujet arrivent dans la bonne conversation avec leur auteur (participants, membres, bot retiré) | E02-REQ-26 à E02-REQ-33 | INV-4, INV-5, INV-6 | — |
| **S4** | Les messages modifiés et les fichiers reçus restent rattachés au bon message, sans doublon | E02-REQ-34 à E02-REQ-37 | INV-4, INV-5, INV-6 | — |

## Done when

- Un token valide rend le bot opérationnel ; un token invalide produit une erreur compréhensible ; le token n'est jamais réaffiché (INV-4).
- Un message privé et un message de groupe reçus par webhook apparaissent une seule fois, même si Telegram renvoie l'update.
- Les tests « Telegram entrant » de [docs/06 §2](../../../../docs/06-plan-de-realisation-et-tests.md#telegram-entrant) passent sur PostgreSQL (INV-6), sauf « Message avec pièce jointe » limité ici à l'enregistrement de la référence du fichier.
- Les tests utilisent les updates JSON de `tests/Fixtures/telegram/` et le faux client HTTP, jamais l'API Telegram réelle.
- La vérification automatique est verte sur la pull request de chaque story.
- Recette manuelle du Lot 2 avec le bot et le groupe à sujets de test fournis par le responsable du projet (Q07) : un message privé, un message de groupe, un renvoi sans doublon.

## Boundaries

- Non-goal: envoi de réponses, notes internes, liste et détail des conversations, remise à zéro des non-lus (epic-conversations).
- Non-goal: téléchargement, stockage privé et affichage des pièces jointes, limite de 20 Mo (epic-conversations, Lot 3, R29).
- Non-goal: diffusion temps réel des nouveaux messages (epic-conversations, avec Reverb).
- Non-goal: canaux Telegram (`channel`), ignorés (Q11) ; suppression d'un bot (absente de docs/03 §7).
- Touch point: équipes et permission `bots.manage` ; owner : epic-acces-et-comptes.
- Touch point: historique des affectations de conversation ; owner : epic-organisation-du-travail (service `app/Domain/Assignments`).

## References

- parent — _bmad-output/initiative-sav-v1/initiative-sav-v1.md, section Capabilities
- spec — docs/01-besoins-et-acceptation.md, sections F03, F04 et F05
- spec — docs/02-regles-metier.md, sections R04, R07, R08, R11, R13, R14, R22, R23, R25, R26 et R27
- spec — docs/03-ecrans-et-parcours.md, section 7 Configuration Telegram
- spec — docs/04-donnees-et-relations.md, section Bots et données Telegram
- spec — docs/05-architecture-et-deploiement.md, section 4 Traitement des messages entrants
- spec — docs/06-plan-de-realisation-et-tests.md, Lot 2 et section Telegram entrant
- spec — docs/07-questions-ouvertes.md, Q02, Q07, Q11, Q34, Q35, Q36
- architecture — _bmad-output/initiative-sav-v1/arch-spine-sav/arch-spine-sav.md (AD-1, AD-4, AD-6, AD-7, AD-9, AD-10, AD-11)
- design — _bmad-output/initiative-sav-v1/ux-system-sav/DESIGN.md
- design — _bmad-output/initiative-sav-v1/ux-system-sav/EXPERIENCE.md#component-patterns
- design — _bmad-output/initiative-sav-v1/ux-system-sav/mockups/prototype/index.html (écran #/admin/bots)

## Notes

- Decision: 2026-12-18 — pas de PRD d'epic ; docs/01 à 07 et le socle d'architecture tranchent le comportement, sauf trois points inscrits dans docs/07 (Q34 à Q36, « À confirmer »).
- Decision: 2026-12-18 — pas de `ux-epic` ; la maquette système couvre l'écran `#/admin/bots` (EXPERIENCE.md « Token de bot »). Les autres stories n'ont pas d'écran.
- Decision: 2026-12-18 — pas d'`arch-epic` ; AD-6 (client Telegram) et AD-9 (réception) fixent déjà les contrats ; colonnes et index sont différés au plan de chaque story (socle, « Explicitly deferred decisions »).
- Decision: 2026-12-18 — quatre stories en un seul couloir (S1 → S2 → S3 → S4) : toutes touchent le module Telegram et le même traitement d'update. S1 et S2 ont un `plan_checkpoint`, car elles posent le client Telegram, les tables et la réception.
- Decision: 2026-12-18 — pas de story de mise en place : fixtures et faux client naissent avec S1 et chaque story ajoute les siennes (Q07).
- Decision: 2026-12-18 — R25 (réouverture) et R27 (incrément des non-lus) sont livrés ici, car docs/05 §4 et les tests « Telegram entrant » les placent à la réception ; la remise à zéro reste au Lot 3.
- Source conflict: le socle d'architecture (Capability map) range AD-13 « téléchargement » sous E02 ; docs/06 Lot 3 et CAP-3 placent les pièces jointes au Lot 3.
- Decision: 2026-12-18 — docs/ fait foi (AGENTS.md) : E02 enregistre seulement la référence du fichier en attente (E02-REQ-36) ; le téléchargement, R29 et l'affichage restent à epic-conversations.
- Assumption: Q34 (docs/07, à confirmer) — un changement de statut du bot dans un chat et les arrivées ou départs de membres mettent à jour les membres du chat ; la conversation et son historique ne changent pas. S3 suit la recommandation.
- Assumption: Q35 (docs/07, à confirmer) — un message modifié dont l'original est inconnu est enregistré comme message entrant avec sa date de modification ; une modification ne change ni les non-lus ni le statut. S4 suit la recommandation.
- Assumption: Q36 (docs/07, à confirmer) — le nom d'un sujet est conservé dans une colonne nullable de `conversations` quand Telegram le fournit. S3 suit la recommandation.
- Assumption: le rattachement d'une nouvelle conversation à l'équipe par défaut (R26) renseigne `conversations.team_id` à la création, sans ligne dans `conversation_assignments` ni appel au service d'affectation, qui n'existe qu'au Lot 4 ; à revoir par epic-organisation-du-travail (INV-7).
- Assumption: le service `queue-telegram` de docs/05 §7 est ajouté au Docker Compose de développement dès S2, pour que `telegram:poll` et le webhook soient traités ; ce n'est pas une infrastructure nouvelle.
