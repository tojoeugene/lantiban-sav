---
id: 1
type: story
title: "Les fiches clients relient une ou plusieurs identités Telegram et sont visibles par tous"
parent: epic-tickets-et-clients
covers: [E04-REQ-01, E04-REQ-02, E04-REQ-03, E04-REQ-04, E04-REQ-05, E04-REQ-06, E04-REQ-07, E04-REQ-08, E04-REQ-09, E04-REQ-10, E04-REQ-11, E04-REQ-12, E04-REQ-13]
invariants: [INV-1, INV-5, INV-6]
context: [_bmad-output/initiative-sav-v1/ux-system-sav/DESIGN.md, _bmad-output/initiative-sav-v1/ux-system-sav/EXPERIENCE.md, _bmad-output/initiative-sav-v1/ux-system-sav/mockups/prototype/index.html, _bmad-output/initiative-sav-v1/arch-spine-sav/arch-spine-sav.md, docs/03-ecrans-et-parcours.md, docs/04-donnees-et-relations.md]
after: ['3.6']
refined: true
hitl: false
risk: medium
---

# Les fiches clients relient une ou plusieurs identités Telegram et sont visibles par tous

## Description

Un agent crée ou modifie une fiche client, lui lie un ou plusieurs participants Telegram depuis une conversation privée ou la fiche participant, et peut délier ; tout utilisateur connecté consulte les fiches clients et participants, avec les seules conversations de son périmètre. Le module Customers naît ici ; la story 2 ajoute les tickets liés sur la fiche.

## Requirements

- **E04-REQ-01 — Créer une fiche :** WHEN un utilisateur autorisé valide « Nouveau client », l'application shall enregistrer une fiche avec le nom, l'e-mail, le téléphone et les notes saisis.
- **E04-REQ-01 — Modifier une fiche :** WHEN un utilisateur autorisé modifie une fiche, l'application shall enregistrer les nouvelles valeurs.
- **E04-REQ-02 — Nom obligatoire :** IF le nom est vide, THEN l'application shall refuser la fiche avec « Saisissez le nom du client. » sous le champ (Q50).
- **E04-REQ-02 — E-mail invalide :** IF l'e-mail saisi n'a pas le format d'une adresse, THEN l'application shall refuser la fiche avec « Adresse e-mail invalide. » (Q50).
- **E04-REQ-02 — Limites :** IF le nom dépasse 255 caractères, le téléphone 50 ou les notes 4 096, THEN l'application shall refuser la fiche avec « Ce champ ne doit pas dépasser {n} caractères. ».
- **E04-REQ-03 — Liste :** La page `/clients` shall afficher les fiches triées par nom, 50 par page, avec nom, e-mail, téléphone et nombre d'identités liées.
- **E04-REQ-03 — Filtre « Nom » :** WHEN l'utilisateur saisit une partie de nom, la liste shall retenir les fiches dont le nom la contient, sans tenir compte de la casse.
- **E04-REQ-04 — Lier depuis une conversation :** WHEN un utilisateur autorisé choisit une fiche dans « Lier à un client » d'une conversation privée, l'application shall lier son participant à cette fiche.
- **E04-REQ-04 — Lier depuis la fiche participant :** WHEN un utilisateur autorisé choisit une fiche depuis la fiche participant, l'application shall lier ce participant à cette fiche.
- **E04-REQ-04 — Créer et lier :** WHEN l'utilisateur crée une fiche depuis « Lier à un client », l'application shall enregistrer la fiche et le lien dans la même transaction.
- **E04-REQ-04 — Recherche :** Le dialogue « Lier à un client » shall proposer les fiches dont le nom contient le texte saisi, sans tenir compte de la casse.
- **E04-REQ-04 — Aucun participant créé :** WHEN un lien est enregistré, l'application shall réutiliser le participant existant sans créer de participant.
- **E04-REQ-05 — Plusieurs identités :** WHEN une deuxième identité est liée à une fiche, la fiche shall afficher les deux identités.
- **E04-REQ-05 — Plusieurs fiches :** WHEN une identité déjà liée à une fiche est liée à une autre fiche, l'application shall accepter le second lien (Q50).
- **E04-REQ-05 — Lien en double :** IF l'identité est déjà liée à cette fiche, THEN l'application shall refuser avec « Cette identité est déjà liée à ce client. ».
- **E04-REQ-06 — Délier :** WHEN un utilisateur autorisé clique « Délier » sur une identité de la fiche, l'application shall supprimer ce lien.
- **E04-REQ-06 — Rien d'autre :** WHEN un lien est supprimé, l'application shall garder la fiche, le participant et ses messages.
- **E04-REQ-07 — Visibles par tous :** WHEN un utilisateur connecté, quel que soit son rôle, ouvre la liste des clients, une fiche client ou une fiche participant, l'application shall l'afficher (Q04).
- **E04-REQ-07 — Lecture seule :** WHILE l'utilisateur n'a pas la permission de créer un client ou de lier une identité, l'application shall masquer « Nouveau client », « Modifier », « Lier à un client » et « Délier ».
- **E04-REQ-07 — Navigation :** La navigation shall afficher l'entrée « Clients » à tout utilisateur connecté.
- **E04-REQ-08 — Droit de gérer :** IF un utilisateur sans la permission de créer un client ou de lier une identité envoie l'une de ces actions, THEN l'application shall répondre 403 sans rien modifier.
- **E04-REQ-09 — Fiche participant :** La page `/participants/{id}` shall afficher l'identifiant Telegram numérique, le prénom et le nom, le `@nom d'utilisateur` et les fiches clients liées.
- **E04-REQ-09 — Groupes connus :** La fiche participant shall lister les chats de groupe dont il est membre, présent ou parti, avec leur titre.
- **E04-REQ-10 — Conversations d'une fiche client :** La fiche client shall lister les conversations où une identité liée a écrit un message entrant, limitées au périmètre de l'utilisateur.
- **E04-REQ-10 — Conversations d'un participant :** La fiche participant shall lister les conversations où il a écrit, limitées au périmètre de l'utilisateur.
- **E04-REQ-10 — Sans accès aux conversations :** WHILE l'utilisateur n'a pas la permission de voir les conversations, les fiches shall n'afficher aucune conversation.
- **E04-REQ-11 — Nom d'utilisateur changé :** WHEN un participant écrit avec un nouveau nom d'utilisateur, l'application shall mettre à jour son identité sans en créer une autre (R08).
- **E04-REQ-11 — Plusieurs groupes :** WHEN un participant écrit dans deux groupes, l'application shall le rattacher à une seule identité, membre des deux chats.
- **E04-REQ-12 — Client lié :** WHILE le participant d'une conversation privée est lié à une ou plusieurs fiches, le panneau de contexte shall afficher leurs noms avec un lien vers chaque fiche.
- **E04-REQ-12 — Lier à un client :** WHILE aucune fiche n'est liée et que l'utilisateur peut lier une identité, le panneau de contexte shall afficher « Lier à un client ».
- **E04-REQ-12 — Lien vers le participant :** Le panneau de contexte shall relier chaque participant ou membre affiché à sa fiche participant.
- **E04-REQ-13 — Historique :** WHEN une fiche est créée ou modifiée, ou une identité liée ou déliée, l'application shall inscrire `customer.created`, `customer.updated`, `customer.identity_linked` ou `customer.identity_unlinked` dans la même transaction (Q50).

## Invariants & Boundaries

- Binding invariants: `INV-1` (permissions « voir clients et participants » et « créer un client ou lier une identité » vérifiées côté serveur), `INV-5` (dates en UTC), `INV-6` (tests sur PostgreSQL).
- Must not change: l'enregistrement des participants et des membres des chats à la réception (Lot 2) ; le panneau de contexte existant d'une conversation (participant, membres).
- Hors story: tickets liés sur la fiche et client proposé à la création d'un ticket (stories 2 et 3) ; tags d'un client ou d'un participant (epic-organisation-du-travail) ; suppression d'une fiche (Q50).

## Verification

| Case / ID | Input / Condition | Expected Observable Output | Check Method |
| --- | --- | --- | --- |
| E04-REQ-01 | Agent crée « Boutique Analakely », e-mail et téléphone, puis modifie le téléphone | Fiche enregistrée puis mise à jour | Test Pest |
| E04-REQ-02 | Nom vide ; e-mail `abc` ; notes de 4 097 caractères | Trois refus, messages sous le champ, aucune fiche | Test Pest (négatif) |
| E04-REQ-03 | 60 fiches ; filtre « analak » | 50 lignes triées par nom, page 2 de 10 lignes ; filtre retient « Boutique Analakely » | Test Pest |
| E04-REQ-04 | Agent lie le participant d'une conversation privée à une fiche existante, puis crée et lie une nouvelle fiche | Deux liens, nombre de participants inchangé | Test Pest |
| E04-REQ-05 | Deux identités sur une fiche ; la même identité sur une seconde fiche ; lien répété | Deux identités affichées ; second lien accepté ; « Cette identité est déjà liée à ce client. » | Test Pest |
| E04-REQ-06 | « Délier » | Lien supprimé ; fiche, participant et messages présents | Test Pest |
| E04-REQ-07, E04-REQ-08 | Intervenant et observateur ouvrent fiche et participant, puis envoient création, modification, liaison | Pages affichées sans boutons ; 403 sur chaque action, rien ne change | Test Pest (négatif, dataset R17) + test JS |
| E04-REQ-09 | Participant membre de deux groupes, dont un quitté | Identifiant, noms, `@`, fiches liées, deux groupes | Test Pest |
| E04-REQ-10 | Fiche liée à un participant qui a écrit dans deux équipes ; agent Support ; intervenant | Agent : la seule conversation Support ; intervenant : aucune conversation | Test Pest (périmètre) |
| E04-REQ-11 | Fixture : même `from.id`, nouveau `username`, puis message dans un second groupe | Une seule ligne de participant, nom d'utilisateur à jour, membre des deux chats | Test Pest (fixtures `tests/Fixtures/telegram/`) |
| E04-REQ-12 | Conversation privée sans client ; puis liée | « Lier à un client » ; puis nom de la fiche avec lien | Test Pest + test JS |
| E04-REQ-13 | Création, modification, liaison, retrait | Quatre lignes d'historique, sujet : la fiche | Test Pest |

Verify: le test lie deux participants à « Boutique Analakely » ; un participant renommé et présent dans deux groupes reste une seule identité ; un intervenant et un observateur voient la fiche en lecture seule et reçoivent 403 en la modifiant ; un lien en double est refusé ; « Délier » garde le participant. En développement, le participant du bot de test se lie à une fiche depuis sa conversation privée.

## References

- parent — _bmad-output/initiative-sav-v1/tickets/epic-tickets-et-clients/epic-tickets-et-clients.md, section Requirements
- spec — docs/01-besoins-et-acceptation.md, section F12
- spec — docs/02-regles-metier.md, sections R08 et R17
- spec — docs/03-ecrans-et-parcours.md, sections 3.2 Détail et 5 Clients et participants
- spec — docs/04-donnees-et-relations.md, section Clients
- spec — docs/06-plan-de-realisation-et-tests.md, section Clients et participants
- spec — docs/07-questions-ouvertes.md, Q04 et Q50
- design — _bmad-output/initiative-sav-v1/ux-system-sav/DESIGN.md
- design — _bmad-output/initiative-sav-v1/ux-system-sav/EXPERIENCE.md#information-architecture
- design — _bmad-output/initiative-sav-v1/ux-system-sav/EXPERIENCE.md#component-patterns
- design — _bmad-output/initiative-sav-v1/ux-system-sav/mockups/prototype/index.html (écrans #/clients et #/participants)
- architecture — _bmad-output/initiative-sav-v1/arch-spine-sav/arch-spine-sav.md (AD-1, AD-2, AD-3, AD-12)

## Notes

- Assumption: R17 « Voir clients et participants Telegram » et « Créer un client ou lier une identité Telegram » sont testés ici pour les cinq rôles.
- Assumption: les routes suivent le socle : `/clients`, `/clients/{id}`, `/participants/{id}` ; noms de routes en anglais (`customers.show`, `participants.show`).
