---
id: 4
type: story
title: "Les messages modifiés et les fichiers reçus restent rattachés au bon message, sans doublon"
parent: epic-reception-telegram
covers: [E02-REQ-34, E02-REQ-35, E02-REQ-36, E02-REQ-37]
invariants: [INV-4, INV-5, INV-6]
context: [_bmad-output/initiative-sav-v1/arch-spine-sav/arch-spine-sav.md, docs/04-donnees-et-relations.md]
after: [3]
refined: true
hitl: false
risk: medium
---

# Les messages modifiés et les fichiers reçus restent rattachés au bon message, sans doublon

## Description

Une modification Telegram met à jour le message existant au lieu d'en créer un autre, et un message portant un fichier garde sa légende et la référence du fichier, en attente de récupération par le Lot 3. Avec cette story, tous les tests « Telegram entrant » de docs/06 passent.

## Requirements

- **E02-REQ-34 — Message modifié :** WHEN un `edited_message` vise un message enregistré du même chat, l'application shall remplacer son contenu par le nouveau texte ou la nouvelle légende.
- **E02-REQ-34 — Date de modification :** WHEN l'application applique une modification, elle shall enregistrer la date de modification Telegram en UTC.
- **E02-REQ-34 — Date d'origine :** WHEN l'application applique une modification, elle shall garder la date Telegram d'origine du message.
- **E02-REQ-34 — Pas de nouveau message :** WHEN une modification vise un message enregistré, l'application shall ne créer aucun nouveau message.
- **E02-REQ-34 — Conversation inchangée :** WHEN une modification vise un message enregistré, l'application shall laisser les non-lus et le statut de la conversation inchangés (Q35).
- **E02-REQ-35 — Original inconnu :** IF un `edited_message` vise un message non enregistré, THEN l'application shall l'enregistrer comme message entrant avec sa date d'origine et sa date de modification (Q35).
- **E02-REQ-35 — Effets d'un entrant :** WHEN l'application enregistre un message modifié inconnu, elle shall appliquer la réouverture et les non-lus de la story 2 (Q35).
- **E02-REQ-36 — Légende :** WHEN un message porte un fichier, l'application shall enregistrer le message avec son type et sa légende comme contenu.
- **E02-REQ-36 — Référence du fichier :** WHEN un message porte un fichier, l'application shall enregistrer une pièce jointe avec l'identifiant Telegram, le nom, le type MIME et la taille connus.
- **E02-REQ-36 — En attente :** WHEN l'application enregistre une pièce jointe reçue, elle shall lui donner le statut `pending`.
- **E02-REQ-36 — Aucun téléchargement :** WHILE un message reçu est traité, l'application shall n'appeler ni `getFile` ni le téléchargement de fichier.
- **E02-REQ-37 — Sans contenu :** IF un message n'a ni texte, ni légende, ni fichier, THEN l'application shall l'enregistrer avec son seul type de message, sans contenu.
- **E02-REQ-37 — Toujours un entrant :** WHEN un message sans contenu est enregistré, l'application shall appliquer la réouverture et les non-lus de la story 2.

## Invariants & Boundaries

- Binding invariants: `INV-4` (identifiant de fichier et contenu jamais journalisés ; aucun fichier téléchargé ni exposé), `INV-5` (dates d'origine et de modification en UTC), `INV-6` (tests sur PostgreSQL).
- Must not change: dédoublonnage par update (story 2) et rattachement aux conversations de groupe et de sujet (story 3).
- Hors story: téléchargement en file `default`, stockage privé, limite de 20 Mo, statut `too_large` et affichage des pièces jointes (epic-conversations, R29, AD-13) ; publications de canal modifiées, déjà `ignored` (story 2).

## Verification

| Case / ID | Input / Condition | Expected Observable Output | Check Method |
| --- | --- | --- | --- |
| E02-REQ-34 | Fixture d'un message privé, puis sa fixture `edited_message` | Un seul message ; nouveau texte ; date de modification en UTC ; date d'origine inchangée | Test Pest |
| E02-REQ-34 | Modification d'un message dans un sujet de groupe | Le message du sujet est mis à jour, aucune autre conversation touchée | Test Pest |
| E02-REQ-34 | Non-lus à 0 et conversation fermée, puis modification d'un message connu | Non-lus à 0, conversation toujours fermée | Test Pest |
| E02-REQ-34 | Même update de modification reçu deux fois | Une seule application, update dédoublonné | Test Pest |
| E02-REQ-35 | `edited_message` dont l'original n'est pas en base | Message entrant créé avec dates d'origine et de modification ; non-lus +1 ; conversation rouverte | Test Pest |
| E02-REQ-36 | Fixture de photo avec légende « Routeur abîmé » | Message de type photo, contenu = légende ; une pièce jointe `pending` avec identifiant de fichier | Test Pest |
| E02-REQ-36 | Fixture de document PDF sans légende | Message de type document sans contenu ; pièce jointe `pending` avec nom, type MIME et taille | Test Pest |
| E02-REQ-36 | Traitement de ces fixtures | Aucune requête HTTP envoyée | Test Pest (`Http::assertNothingSent`) |
| E02-REQ-37 | Fixture de position ou de contact | Message de son type, sans contenu ; non-lus +1 | Test Pest |

Verify: le test rejoue un message puis sa modification : un seul message, contenu et date de modification à jour ; une photo avec légende crée un message et une pièce jointe en attente, sans aucun appel à Telegram.

## References

- parent — _bmad-output/initiative-sav-v1/tickets/epic-reception-telegram/epic-reception-telegram.md, section Requirements
- spec — docs/01-besoins-et-acceptation.md, sections F04, F05 et F19
- spec — docs/02-regles-metier.md, sections R13, R20, R24 et R29
- spec — docs/04-donnees-et-relations.md, section Conversations et messages (`messages`, `attachments`)
- spec — docs/06-plan-de-realisation-et-tests.md, sections Lot 3 et Telegram entrant
- spec — docs/07-questions-ouvertes.md, Q10, Q35
- architecture — _bmad-output/initiative-sav-v1/arch-spine-sav/arch-spine-sav.md (AD-9 ; AD-13 pour la suite au Lot 3 ; Open questions, message modifié inconnu)

## Notes

- Assumption: Q35 est « À confirmer » dans docs/07 ; la story suit sa recommandation.
- Assumption: une photo arrive en plusieurs tailles ; seule la plus grande devient la pièce jointe.
- Assumption: le type de message est une enum PHP exportée par `enums:export` (AD-11), pour que le Lot 3 affiche « fichier non pris en charge » sans recopier les chaînes.
- Decision: 2026-12-18 — téléchargement et affichage des fichiers au Lot 3 (voir la Source conflict et la Decision de l'epic).
