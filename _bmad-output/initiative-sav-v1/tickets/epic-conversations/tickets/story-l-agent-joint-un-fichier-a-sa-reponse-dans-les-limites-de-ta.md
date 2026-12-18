---
id: 5
type: story
title: "L'agent joint un fichier à sa réponse, dans les limites de taille et de type"
parent: epic-conversations
covers: [E03-REQ-50, E03-REQ-51, E03-REQ-52, E03-REQ-53, E03-REQ-54, E03-REQ-55, E03-REQ-56]
invariants: [INV-1, INV-2, INV-3, INV-4, INV-6]
context: [_bmad-output/initiative-sav-v1/ux-system-sav/DESIGN.md, _bmad-output/initiative-sav-v1/ux-system-sav/EXPERIENCE.md, _bmad-output/initiative-sav-v1/ux-system-sav/mockups/prototype/index.html, _bmad-output/initiative-sav-v1/arch-spine-sav/arch-spine-sav.md]
after: [4]
refined: true
hitl: false
risk: medium
---

# L'agent joint un fichier à sa réponse, dans les limites de taille et de type

## Description

Le bouton « Joindre » ajoute un fichier à la réponse, refusé sur-le-champ au-delà de 20 Mo ou hors des types autorisés ; le fichier part par la même file d'envoi que la story 2, avec le texte comme légende, et reste conservé sur le disque privé de la story 4.

## Requirements

- **E03-REQ-50 — Joindre :** WHILE l'onglet « Répondre sur Telegram » est actif, le composeur shall proposer « Joindre », avec la mention de la limite de 20 Mo.
- **E03-REQ-50 — Envoi du fichier :** WHEN un agent autorisé envoie une réponse avec un fichier, l'application shall enregistrer une réponse `pending` portant ce fichier et l'envoyer par la file `telegram-outbound`.
- **E03-REQ-50 — Légende :** WHEN la réponse porte un fichier et un texte, l'application shall envoyer le texte comme légende du fichier (Q42).
- **E03-REQ-50 — Fichier seul :** WHEN la réponse porte un fichier sans texte, l'application shall envoyer le fichier sans légende.
- **E03-REQ-50 — Mêmes statuts :** L'application shall appliquer à une réponse avec fichier les statuts, l'ordre, les nouvelles tentatives et la relance d'une réponse texte.
- **E03-REQ-51 — Taille refusée :** IF le fichier dépasse 20 Mo, THEN le composeur shall le refuser dès sa sélection avec « Le fichier dépasse 20 Mo. » (R29).
- **E03-REQ-51 — Taille vérifiée par le serveur :** IF le serveur reçoit un fichier de plus de 20 Mo, THEN l'application shall refuser la réponse sans rien enregistrer.
- **E03-REQ-52 — Type refusé :** IF le type du fichier est hors de la liste de Q42, THEN l'application shall afficher « Ce type de fichier n'est pas accepté. »
- **E03-REQ-52 — Rien d'enregistré :** IF le type du fichier est refusé, THEN l'application shall n'enregistrer ni réponse ni fichier.
- **E03-REQ-52 — Type vérifié sur le contenu :** L'application shall déterminer le type d'un fichier joint par son contenu, pas par son extension ni par le type annoncé par le navigateur.
- **E03-REQ-53 — Un seul fichier :** IF une réponse porte plus d'un fichier, THEN l'application shall la refuser sans rien enregistrer (Q42).
- **E03-REQ-53 — Légende trop longue :** IF le texte d'une réponse avec fichier dépasse 1 024 caractères, THEN l'application shall refuser la réponse (Q42).
- **E03-REQ-54 — Fichier conservé :** WHEN une réponse avec fichier est enregistrée, l'application shall stocker le fichier sur le disque privé, avec une pièce jointe `stored`.
- **E03-REQ-54 — Affichage :** WHEN une réponse porte un fichier, le fil shall l'afficher en aperçu ou en carte, comme un fichier reçu, sous les mêmes droits.
- **E03-REQ-54 — Identifiant Telegram :** WHEN Telegram accepte l'envoi, l'application shall enregistrer l'identifiant de fichier renvoyé par Telegram sur la pièce jointe.
- **E03-REQ-55 — Photo :** WHEN le fichier est une image JPEG, PNG ou WebP de 10 Mo au plus, l'application shall l'envoyer comme photo (Q42).
- **E03-REQ-55 — Document :** WHEN le fichier n'est pas une telle image, l'application shall l'envoyer comme document, avec son nom d'origine (Q42).
- **E03-REQ-56 — Note sans fichier :** WHILE l'onglet « Note interne » est actif, le composeur shall masquer « Joindre » (Q42).
- **E03-REQ-56 — Note refusée :** IF le serveur reçoit une note avec un fichier, THEN l'application shall refuser la note sans rien enregistrer ni appeler Telegram.

## Invariants & Boundaries

- Binding invariants: `INV-1` (permission de répondre et périmètre, comme une réponse texte), `INV-2` (une note ne porte pas de fichier et n'atteint jamais la file), `INV-3` (`pending` jusqu'à la réponse de Telegram), `INV-4` (fichier servi seulement par la route contrôlée ; jamais de contenu de fichier ni d'URL de la Bot API dans les journaux), `INV-6` (tests sur PostgreSQL).
- Must not change: la file d'envoi, l'ordre par chat et l'envoi incertain de la story 2 ; la route de téléchargement et `Attachment::visibleTo` de la story 4.
- Hors story: plusieurs fichiers par réponse, fichier joint à une note, envoi comme vidéo, audio ou message vocal (Q42) ; mise à jour sans rechargement (story 6).

## Verification

| Case / ID | Input / Condition | Expected Observable Output | Check Method |
| --- | --- | --- | --- |
| E03-REQ-50 | Agent envoie un PDF avec « Voici la facture » | Réponse `pending` avec pièce jointe ; `sendDocument` avec la légende ; puis `sent` | Test Pest (`Storage::fake`, `Http::fake`) |
| E03-REQ-50 | Faux Telegram en erreur 500 quatre fois sur un fichier | 3 nouvelles tentatives puis `failed` ; « Réessayer » renvoie le même fichier | Test Pest |
| E03-REQ-51 | Fichier de 21 Mo | Refus côté composeur ; refus serveur sans message ni fichier stocké | Test JS + test Pest (négatif) |
| E03-REQ-52 | Exécutable renommé `facture.pdf` | « Ce type de fichier n'est pas accepté. », rien enregistré | Test Pest (négatif) |
| E03-REQ-53 | Deux fichiers ; PDF avec légende de 1 025 caractères | Refus, rien enregistré | Test Pest (négatif) |
| E03-REQ-54 | Réponse avec PDF envoyée | Fichier sur le disque `attachments`, pièce jointe `stored` avec identifiant Telegram ; carte « Télécharger » pour un agent de l'équipe, 404 pour une autre équipe | Test Pest |
| E03-REQ-55 | JPEG de 3 Mo ; PNG de 12 Mo ; fichier Word | `sendPhoto` ; `sendDocument` ; `sendDocument` | Test Pest (`Http::assertSent`) |
| E03-REQ-56 | Note envoyée avec un fichier | Refus, aucun message, aucun appel Telegram | Test Pest (négatif) |
| E03-REQ-56 | Onglet « Note interne » actif | « Joindre » absent | Test JS |

Verify: le test joint un PDF et une image JPEG avec le faux Telegram : l'image part comme photo, le PDF comme document, chacun « Envoyé » et téléchargeable par un agent de l'équipe ; un fichier de 21 Mo affiche « Le fichier dépasse 20 Mo. » et un exécutable « Ce type de fichier n'est pas accepté. », sans rien enregistrer. En développement, un PDF envoyé au compte de test arrive dans Telegram avec sa légende.

## References

- parent — _bmad-output/initiative-sav-v1/tickets/epic-conversations/epic-conversations.md, section Requirements
- spec — docs/01-besoins-et-acceptation.md, sections F07, F08 et F19
- spec — docs/02-regles-metier.md, sections R09, R10, R19 et R29
- spec — docs/04-donnees-et-relations.md, section Conversations et messages (`attachments`)
- spec — docs/05-architecture-et-deploiement.md, sections 5 Traitement des messages sortants et 10 Sécurité
- spec — docs/06-plan-de-realisation-et-tests.md, sections Telegram sortant et Fichiers
- spec — docs/07-questions-ouvertes.md, Q10, Q27, Q42
- design — _bmad-output/initiative-sav-v1/ux-system-sav/DESIGN.md
- design — _bmad-output/initiative-sav-v1/ux-system-sav/EXPERIENCE.md#component-patterns
- design — _bmad-output/initiative-sav-v1/ux-system-sav/EXPERIENCE.md#voice-and-tone
- design — _bmad-output/initiative-sav-v1/ux-system-sav/mockups/prototype/index.html (écran #/conversations, bouton « Joindre »)
- architecture — _bmad-output/initiative-sav-v1/arch-spine-sav/arch-spine-sav.md (AD-6, AD-8, AD-13 ; « Explicitly deferred decisions », méthodes Telegram des fichiers envoyés)

## Notes

- Assumption: le client Telegram ajoute `sendPhoto` et `sendDocument` (AD-6) ; le fichier est lu depuis le disque privé au moment de l'envoi, jamais depuis une URL publique.
- Assumption: la limite de 20 Mo est celle de `ATTACHMENT_MAX_SIZE_MB` ; la limite de 10 Mo des photos est une limite de Telegram, fixée dans le code.
- Assumption: un fichier refusé par Telegram laisse la réponse `failed` et son fichier stocké, pour que « Réessayer » le renvoie sans nouvelle sélection.
