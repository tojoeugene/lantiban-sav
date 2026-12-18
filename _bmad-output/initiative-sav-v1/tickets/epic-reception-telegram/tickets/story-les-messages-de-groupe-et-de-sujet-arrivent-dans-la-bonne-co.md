---
id: 3
type: story
title: "Les messages de groupe et de sujet arrivent dans la bonne conversation avec leur auteur"
parent: epic-reception-telegram
covers: [E02-REQ-26, E02-REQ-27, E02-REQ-28, E02-REQ-29, E02-REQ-30, E02-REQ-31, E02-REQ-32, E02-REQ-33]
invariants: [INV-4, INV-5, INV-6]
context: [_bmad-output/initiative-sav-v1/arch-spine-sav/arch-spine-sav.md, docs/04-donnees-et-relations.md]
after: [2]
refined: true
hitl: false
risk: medium
---

# Les messages de groupe et de sujet arrivent dans la bonne conversation avec leur auteur

## Description

Un message de groupe arrive dans la conversation du groupe, ou de son sujet, avec son auteur ; un même participant reste une seule identité d'un groupe à l'autre, et les membres du chat et la présence du bot sont tenus à jour. La story étend le traitement d'update de la story 2 sans changer son enregistrement ni son dédoublonnage.

## Requirements

- **E02-REQ-26 — Message de groupe :** WHEN le bot reçoit un message texte dans un groupe ou un supergroupe, l'application shall l'enregistrer comme message entrant dans la conversation de ce groupe.
- **E02-REQ-26 — Auteur :** WHEN un message de groupe est enregistré, l'application shall le relier au participant de son auteur.
- **E02-REQ-26 — Chat du groupe :** WHEN un update de groupe arrive, l'application shall retrouver ou créer le chat avec son type, et actualiser son titre et son nom d'utilisateur.
- **E02-REQ-26 — Règles communes :** WHEN un message de groupe est enregistré, l'application shall appliquer les règles de conversation de la story 2 (E02-REQ-21 à E02-REQ-24).
- **E02-REQ-27 — Sujet :** WHEN un message d'un groupe à sujets porte un identifiant de sujet, l'application shall le rattacher à la conversation de ce sujet.
- **E02-REQ-27 — Sujet général :** WHEN un message d'un groupe à sujets n'appartient à aucun sujet, l'application shall le rattacher à la conversation du groupe sans sujet.
- **E02-REQ-27 — Sujets séparés :** L'application shall ne jamais placer dans une même conversation les messages de deux sujets différents.
- **E02-REQ-27 — Unicité :** La base shall refuser deux conversations pour le même chat et le même sujet, y compris pour l'absence de sujet.
- **E02-REQ-28 — Nom du sujet :** WHEN un update fournit le nom d'un sujet, à sa création ou à sa modification, l'application shall l'enregistrer sur la conversation de ce sujet (Q36).
- **E02-REQ-29 — Participant unique :** WHEN un même utilisateur Telegram écrit dans deux groupes, l'application shall relier ses messages au même participant.
- **E02-REQ-29 — Unicité :** La base shall refuser deux participants avec le même identifiant numérique Telegram.
- **E02-REQ-30 — Nom actualisé :** WHEN un participant connu arrive avec un autre prénom, nom ou nom d'utilisateur, l'application shall actualiser sa fiche et sa date d'actualisation.
- **E02-REQ-30 — Pas de nouvelle identité :** IF le nom d'utilisateur d'un participant change, THEN l'application shall garder le même participant.
- **E02-REQ-31 — Membre du chat :** WHEN un participant écrit dans un groupe, l'application shall l'enregistrer une seule fois comme membre de ce chat.
- **E02-REQ-32 — Bot retiré :** WHEN Telegram signale que le bot a quitté un chat ou en est exclu, l'application shall enregistrer ce statut et la date (Q34).
- **E02-REQ-32 — Bot revenu :** WHEN Telegram signale que le bot est de nouveau membre d'un chat, l'application shall enregistrer ce statut et effacer sa date de départ (Q34).
- **E02-REQ-32 — Conversation intacte :** WHEN le statut du bot change dans un chat, l'application shall laisser la conversation, son statut et ses messages inchangés.
- **E02-REQ-33 — Arrivée :** WHEN un message de service annonce l'arrivée de membres, l'application shall les enregistrer comme membres avec leur date d'arrivée (Q34).
- **E02-REQ-33 — Départ :** WHEN un message de service annonce le départ d'un membre, l'application shall enregistrer son statut et sa date de départ (Q34).
- **E02-REQ-33 — Pas de message :** WHEN un message de service est traité, l'application shall ne créer aucun message, sans toucher aux non-lus ni au statut (Q34).

## Invariants & Boundaries

- Binding invariants: `INV-4` (aucun payload ni texte de message dans les journaux), `INV-5` (dates de départ et d'arrivée en UTC), `INV-6` (tests sur PostgreSQL : unicité avec sujet nul).
- Must not change: webhook, secret, dédoublonnage, statuts d'update et `telegram:poll` de la story 2.
- Hors story: affichage du sujet, des membres et du statut du bot (epic-conversations) ; messages modifiés et fichiers (story 4) ; rapprochement d'un groupe migré en supergroupe (Q34).

## Verification

| Case / ID | Input / Condition | Expected Observable Output | Check Method |
| --- | --- | --- | --- |
| E02-REQ-26 | Fixture de message texte dans le groupe « Revendeurs Tana » | Chat `supergroup` avec titre ; conversation dans l'équipe par défaut ; message entrant avec auteur | Test Pest |
| E02-REQ-26 | Même fixture envoyée deux fois | Un seul message | Test Pest |
| E02-REQ-26 | Titre du groupe changé dans un update suivant | Titre du chat actualisé, aucune nouvelle conversation | Test Pest |
| E02-REQ-27 | Groupe à sujets : un message dans « Livraisons », un dans « Factures », un hors sujet | Trois conversations distinctes pour le même chat | Test Pest |
| E02-REQ-27 | Insertion directe d'une seconde conversation sans sujet pour le même chat | Refusée par la base | Test Pest (base) |
| E02-REQ-28 | Fixture de création du sujet « Livraisons », puis renommage | Nom du sujet enregistré puis actualisé sur sa conversation | Test Pest |
| E02-REQ-29 | Le même utilisateur écrit dans deux groupes | Un participant, deux chats, membre des deux | Test Pest |
| E02-REQ-30 | Le participant revient avec un autre nom d'utilisateur | Même participant, nom d'utilisateur et date d'actualisation à jour | Test Pest |
| E02-REQ-31 | Deux messages du même auteur dans un groupe | Une seule ligne de membre | Test Pest |
| E02-REQ-32 | Fixture `my_chat_member` : bot exclu, puis ré-ajouté | Statut et date de départ enregistrés, puis effacés ; conversation et messages inchangés ; update `processed` | Test Pest |
| E02-REQ-33 | Messages de service d'arrivée et de départ d'un membre | Membres mis à jour ; aucun message ; non-lus et statut inchangés | Test Pest |

Verify: le test rejoue les fixtures d'un groupe, d'un groupe à sujets et d'un même participant dans deux groupes : une conversation par groupe et par sujet, un seul participant actualisé après changement de nom d'utilisateur, et le retrait du bot ne touche pas la conversation. En recette manuelle (Q07), un message envoyé dans un sujet du groupe de test arrive dans la conversation de ce sujet.

## References

- parent — _bmad-output/initiative-sav-v1/tickets/epic-reception-telegram/epic-reception-telegram.md, section Requirements
- spec — docs/01-besoins-et-acceptation.md, sections F05 et F12 (critère d'acceptation)
- spec — docs/02-regles-metier.md, sections R04, R07, R08 et R23
- spec — docs/04-donnees-et-relations.md, sections Bots et données Telegram et Conversations et messages ; section 4 Points d'attention
- spec — docs/06-plan-de-realisation-et-tests.md, sections Telegram entrant et Clients et participants
- spec — docs/07-questions-ouvertes.md, Q07, Q34, Q36
- architecture — _bmad-output/initiative-sav-v1/arch-spine-sav/arch-spine-sav.md (AD-9, AD-10 ; Explicitly deferred decisions, sujets)

## Notes

- Assumption: Q34 et Q36 sont « À confirmer » dans docs/07 ; la story suit leurs recommandations (statut du bot et membres tenus à jour, nom du sujet dans une colonne nullable de `conversations`).
- Assumption: un message appartient à un sujet seulement si le chat est un forum et que Telegram marque le message comme message de sujet (`is_topic_message`) ; sinon l'identifiant de fil est ignoré.
- Assumption: le bot est un participant (`is_bot`) ; son statut dans un chat est porté par sa ligne de `telegram_chat_members`.
- Assumption: un groupe migré en supergroupe reçoit un nouvel identifiant Telegram ; il donne un nouveau chat et une nouvelle conversation, sans rapprochement (Q34).
- Assumption: les autres messages de service (épinglage, création de sujet, changement de titre) ne créent pas de message ; ils actualisent seulement le chat ou le nom du sujet (Q34).
