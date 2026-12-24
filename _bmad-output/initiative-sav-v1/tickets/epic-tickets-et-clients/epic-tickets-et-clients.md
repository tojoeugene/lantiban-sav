---
type: epic
title: "Les demandes des clients deviennent des tickets suivis, liés à des fiches clients"
parent: initiative-sav-v1
covers:
  - CAP-4
okrs: []
invariants:
  - INV-1
  - INV-2
  - INV-5
  - INV-6
  - INV-7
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
  - epic-conversations
refined: true
risk: high
status: done
---

# Les demandes des clients deviennent des tickets suivis, liés à des fiches clients

## Description

Fiches clients reliées aux identités Telegram ; tickets numérotés créés depuis des messages choisis d'une conversation ou sans conversation, pour n'importe quelle équipe ; ajout de relances, message lié à plusieurs tickets ; statut, priorité, échéance et état « en retard » ; commentaires internes ; listes et détail des tickets, vue de l'intervenant limitée aux messages liés ; historique. Lot 4 de [docs/06](../../../../docs/06-plan-de-realisation-et-tests.md#lot-4--tickets-et-clients) : F09, F10, F12, avec R08, R15, R16 (création), R17 (lignes tickets et clients), R28, R31 et R32.

## Outcome

Chaque demande d'un client, même noyée dans un groupe actif, devient un ticket que son demandeur et l'équipe concernée peuvent suivre.

## Invariants

- **INV-1 — Droits côté serveur :** Le serveur shall vérifier une permission et le périmètre R17 à chaque lecture et modification, jamais un nom de rôle.
- **INV-2 — Note jamais envoyée :** IF un contenu est une note interne ou un commentaire de ticket, THEN l'application shall ne jamais le placer dans la file Telegram.
- **INV-5 — Dates en UTC :** L'application shall enregistrer les dates en UTC et les afficher dans `APP_DISPLAY_TIMEZONE`.
- **INV-6 — Tests sur PostgreSQL :** La suite de tests shall s'exécuter sur PostgreSQL, comme la vérification automatique, jamais sur SQLite.
- **INV-7 — Affectation centralisée :** L'application shall écrire toute affectation de conversation ou de ticket via le service `app/Domain/Assignments`.

## Requirements

- **E04-REQ-01 — Fiche client :** WHEN un utilisateur autorisé enregistre une fiche client, l'application shall conserver le nom, l'e-mail, le téléphone et les notes saisis (F12, Q50).
- **E04-REQ-02 — Fiche refusée :** IF le nom manque ou un champ dépasse sa limite, THEN l'application shall refuser la fiche avec un message sous le champ (Q50).
- **E04-REQ-03 — Liste des clients :** L'application shall lister les fiches clients par nom, 50 par page, avec un filtre sur une partie du nom (Q50).
- **E04-REQ-04 — Lier une identité :** WHEN un utilisateur autorisé lie un participant à une fiche, l'application shall enregistrer le lien sans créer de nouveau participant (F12).
- **E04-REQ-05 — Plusieurs identités :** L'application shall accepter plusieurs identités sur une fiche et refuser un lien déjà existant (F12, Q50).
- **E04-REQ-06 — Délier :** WHEN un utilisateur autorisé délie une identité, l'application shall supprimer le lien en gardant la fiche et le participant (Q50).
- **E04-REQ-07 — Visibles par tous :** L'application shall montrer les fiches clients et participants à tout utilisateur connecté (Q04).
- **E04-REQ-08 — Droit de gérer :** IF l'utilisateur n'a pas le droit de créer un client ou de lier une identité, THEN l'application shall refuser sans rien modifier.
- **E04-REQ-09 — Fiche participant :** L'application shall afficher pour un participant son identifiant Telegram, ses noms, ses fiches clients, ses groupes connus et ses conversations (docs/03 §5.2).
- **E04-REQ-10 — Liés filtrés :** L'application shall limiter les conversations et tickets affichés sur une fiche au périmètre de l'utilisateur (Q04).
- **E04-REQ-11 — Identité stable :** WHEN un participant change de nom d'utilisateur ou écrit dans un autre groupe, l'application shall garder la même identité (F12, R08).
- **E04-REQ-12 — Client dans le panneau :** L'application shall afficher dans le panneau de contexte d'une conversation privée le client lié, sinon « Lier à un client ».
- **E04-REQ-13 — Historique client :** WHEN une fiche est créée ou modifiée, ou une identité liée ou déliée, l'application shall l'inscrire à l'historique (Q50).
- **E04-REQ-14 — Ticket sans conversation :** WHEN un utilisateur autorisé valide « Nouveau ticket », l'application shall créer un ticket sans conversation avec les champs saisis (Q20).
- **E04-REQ-15 — Champs refusés :** IF le titre ou l'équipe manque, ou un champ dépasse sa limite ou sort de son enum, THEN l'application shall refuser le ticket (Q51).
- **E04-REQ-16 — Numéro :** WHEN un ticket est créé, l'application shall lui attribuer un numéro `<préfixe>-<6 chiffres>` unique, même lors de créations simultanées (R28).
- **E04-REQ-17 — Toute équipe :** L'application shall proposer et accepter toutes les équipes à la création d'un ticket (Q25).
- **E04-REQ-18 — Responsable de l'équipe :** IF le responsable choisi n'est pas un membre actif de l'équipe choisie, THEN l'application shall refuser le ticket avec une explication (R16).
- **E04-REQ-19 — Affectation centralisée :** WHEN un ticket est créé, l'application shall enregistrer son équipe et son responsable par le service d'affectation (INV-7, Q51).
- **E04-REQ-20 — Demandeur :** WHEN un ticket est créé, l'application shall enregistrer son créateur comme demandeur, qui garde le ticket dans son périmètre (Q25).
- **E04-REQ-21 — Droit de créer :** IF l'utilisateur n'a pas le droit de créer un ticket, THEN l'application shall refuser sans rien créer (R17).
- **E04-REQ-22 — Détail du ticket :** WHEN un utilisateur qui voit un ticket l'ouvre, l'application shall afficher ses informations, son demandeur et ses responsables (docs/03 §4.3).
- **E04-REQ-23 — Ticket hors périmètre :** IF un ticket est hors du périmètre de l'utilisateur, THEN l'application shall répondre 404 sans rien en montrer (F10).
- **E04-REQ-24 — Liste de base :** L'application shall lister les tickets du périmètre de l'utilisateur, les plus récents d'abord, par pages de 50 (Q53).
- **E04-REQ-25 — Historique de création :** WHEN un ticket est créé, l'application shall inscrire sa création et son affectation à l'historique (F18, Q51).
- **E04-REQ-26 — Événements publiés :** WHEN une action de ticket est validée, l'application shall publier son événement de domaine sans le diffuser en temps réel (AD-4, Q53).
- **E04-REQ-27 — Mode sélection :** WHILE l'utilisateur peut créer un ticket depuis la conversation, l'application shall proposer de sélectionner des messages entrants et des réponses (Q51).
- **E04-REQ-28 — Note non sélectionnable :** IF un message choisi est une note interne, THEN l'application shall refuser l'action sans rien enregistrer (R17, Q51).
- **E04-REQ-29 — Ticket depuis des messages :** WHEN l'utilisateur crée un ticket depuis des messages sélectionnés, l'application shall lier le ticket à la conversation et à ces messages (F09, R31).
- **E04-REQ-30 — Pré-remplissage :** WHEN le dialogue s'ouvre depuis une sélection, l'application shall proposer l'équipe de la conversation et le client fixé par Q50.
- **E04-REQ-31 — Droit depuis une conversation :** IF l'utilisateur ne voit pas la conversation, THEN l'application shall refuser la création sans rien enregistrer (R17).
- **E04-REQ-32 — Même conversation :** IF un message n'appartient pas à la conversation du ticket, THEN l'application shall refuser l'action sans rien enregistrer (R31).
- **E04-REQ-33 — Ajouter à un ticket existant :** WHEN l'utilisateur ajoute des messages à un ticket de la même conversation, l'application shall les lier à ce ticket (Q18).
- **E04-REQ-34 — Ticket d'une autre conversation :** IF le ticket choisi n'est pas lié à la conversation des messages, THEN l'application shall refuser l'ajout (Q18).
- **E04-REQ-35 — Déjà liés :** IF tous les messages choisis sont déjà liés au ticket, THEN l'application shall refuser avec « Ces messages sont déjà liés à ce ticket. » (Q51).
- **E04-REQ-36 — Un message, plusieurs tickets :** L'application shall permettre de lier un même message à plusieurs tickets (Q19).
- **E04-REQ-37 — Droit d'ajouter :** IF l'utilisateur n'a pas le droit d'ajouter des messages à ce ticket, THEN l'application shall refuser sans rien lier (R17).
- **E04-REQ-38 — Limite de sélection :** IF une action porte plus de 50 messages, THEN l'application shall la refuser sans rien enregistrer (Q51).
- **E04-REQ-39 — Pastilles :** L'application shall afficher sous chaque message lié une pastille par ticket visible par l'utilisateur, avec numéro et statut (Q19, Q51).
- **E04-REQ-40 — Tickets de cette conversation :** L'application shall lister dans le panneau de contexte les tickets de la conversation visibles par l'utilisateur (Q51).
- **E04-REQ-41 — Messages liés dans le ticket :** L'application shall afficher dans le détail du ticket ses messages liés visibles, du plus ancien au plus récent (F10).
- **E04-REQ-42 — Historique d'ajout :** WHEN des messages sont ajoutés à un ticket, l'application shall inscrire l'ajout à l'historique (F18, Q51).
- **E04-REQ-43 — Modifier un ticket :** WHEN un utilisateur autorisé modifie titre, description, priorité, échéance ou client, l'application shall enregistrer les nouvelles valeurs (R17, Q52).
- **E04-REQ-44 — Droit de modifier :** IF l'utilisateur n'a pas le droit de modifier le ticket, THEN l'application shall refuser sans rien modifier (R17).
- **E04-REQ-45 — Changer le statut :** WHEN un utilisateur autorisé choisit un des cinq statuts, l'application shall l'enregistrer (R15, Q52).
- **E04-REQ-46 — Droit de statut :** IF l'utilisateur n'a pas le droit de changer le statut, THEN l'application shall refuser sans rien modifier (R17).
- **E04-REQ-47 — Dates de résolution :** WHEN le statut change, l'application shall renseigner ou effacer les dates de résolution et de fermeture selon Q52.
- **E04-REQ-48 — Sans changement :** IF la valeur demandée est déjà celle du ticket, THEN l'application shall ne rien modifier ni inscrire à l'historique (Q52).
- **E04-REQ-49 — En retard :** WHILE l'échéance est passée et que le statut n'est ni résolu ni fermé, l'application shall afficher le ticket « En retard » (Q23, Q29).
- **E04-REQ-50 — Historique des modifications :** WHEN un champ ou le statut change, l'application shall inscrire l'ancienne et la nouvelle valeur à l'historique (F18, Q52).
- **E04-REQ-51 — Historique affiché :** L'application shall afficher dans le détail du ticket son historique, avec auteur, action et date (F10, Q52).
- **E04-REQ-52 — Ajouter un commentaire :** WHEN un utilisateur autorisé ajoute un commentaire, l'application shall l'enregistrer avec son auteur et l'afficher dans le fil du ticket (R32, Q24).
- **E04-REQ-53 — Commentaire jamais envoyé :** IF un contenu est un commentaire de ticket, THEN l'application shall ne jamais appeler Telegram pour lui (INV-2, R32).
- **E04-REQ-54 — Commentaire refusé :** IF le commentaire est vide ou dépasse 4 096 caractères, THEN l'application shall le refuser avec un message sous le champ (Q52).
- **E04-REQ-55 — Droit de commenter :** IF l'utilisateur n'a pas le droit de commenter ce ticket, THEN l'application shall refuser sans rien enregistrer (R17).
- **E04-REQ-56 — Commentaire sans effet :** WHEN un commentaire est ajouté, l'application shall laisser inchangés statut, échéance et affectation du ticket (Q52).
- **E04-REQ-57 — Historique du commentaire :** WHEN un commentaire est ajouté, l'application shall l'inscrire à l'historique sans son texte (F18, Q52).
- **E04-REQ-58 — Vues de la liste :** L'application shall proposer les vues « Mes tickets », « Mes demandes », « Mon équipe », « Non affectés », et « Tous » pour l'accès global (F10, Q53).
- **E04-REQ-59 — Filtres :** L'application shall filtrer la liste par statut, priorité, équipe, agent responsable et « En retard », en combinaison avec la vue (F10, Q23).
- **E04-REQ-60 — Périmètre des vues :** L'application shall limiter chaque vue et chaque filtre au périmètre de l'utilisateur (AD-2).
- **E04-REQ-61 — Ligne de ticket :** L'application shall afficher pour chaque ticket numéro, titre, client, statut, priorité, équipe, responsable, échéance, date de création et demandeur (docs/03 §4.1).
- **E04-REQ-62 — Compteur de navigation :** L'application shall afficher dans la navigation le nombre de tickets ouverts dont l'utilisateur est responsable (Q53).
- **E04-REQ-63 — Messages liés sans conversation :** WHEN un utilisateur qui voit un ticket ne voit pas sa conversation, l'application shall lui montrer les messages liés en lecture seule (Q21, Q53).
- **E04-REQ-64 — Reste de la conversation caché :** IF un message n'est lié à aucun ticket visible ni dans une conversation visible, THEN l'application shall ne jamais le montrer (Q21, Q53).
- **E04-REQ-65 — Pièce jointe d'un message lié :** WHEN un utilisateur qui voit un message lié demande son fichier, l'application shall le servir après vérification de ses droits (R19, AD-13).
- **E04-REQ-66 — Conversation refusée :** IF un intervenant demande la liste ou le détail d'une conversation, THEN l'application shall répondre 403 (Q21).

## Story Coverage Matrix

| Story | Chunky Vertical Slice | Requirements Covered | Binding Invariants | OKRs Moved |
| --- | --- | --- | --- | --- |
| **S1** | Les fiches clients relient une ou plusieurs identités Telegram et sont visibles par tous | E04-REQ-01 à E04-REQ-13 | INV-1, INV-5, INV-6 | — |
| **S2** | Un utilisateur crée un ticket numéroté sans conversation, pour n'importe quelle équipe, et le retrouve | E04-REQ-14 à E04-REQ-26 | INV-1, INV-5, INV-6, INV-7 | — |
| **S3** | L'agent crée un ticket depuis des messages choisis, y ajoute une relance et lie un message à deux tickets | E04-REQ-27 à E04-REQ-42 | INV-1, INV-6, INV-7 | — |
| **S4** | Statut, priorité, échéance et « en retard » se modifient et s'inscrivent à l'historique du ticket | E04-REQ-43 à E04-REQ-51 | INV-1, INV-5, INV-6 | — |
| **S5** | Les commentaires internes du ticket sont partagés avec l'équipe et ne partent jamais vers Telegram | E04-REQ-52 à E04-REQ-57 | INV-1, INV-2, INV-5, INV-6 | — |
| **S6** | La liste des tickets offre les vues Mes tickets, Mes demandes, Mon équipe, Non affectés et le filtre En retard | E04-REQ-58 à E04-REQ-62 | INV-1, INV-5, INV-6 | — |
| **S7** | L'intervenant suit ses tickets et lit seulement leurs messages liés, jamais la conversation | E04-REQ-63 à E04-REQ-66 | INV-1, INV-6 | — |

## Done when

- Un agent sélectionne plusieurs messages d'une conversation, crée un ticket, y ajoute une relance et lie un message à deux tickets ; les pastilles le montrent (F09, Q18, Q19).
- Un superviseur crée un ticket sans conversation et l'affecte à un agent ; un agent confie un ticket à l'équipe Direction et le retrouve dans « Mes demandes » (Q20, Q25).
- Statut, priorité, échéance, responsable, liens et commentaires sont conservés après rechargement ; « En retard » suit Q23 et Q29.
- Un intervenant voit ses tickets et seulement les messages qui leur sont liés, jamais une conversation (Q21).
- Les commentaires de ticket n'atteignent jamais Telegram (INV-2), vérifié par test.
- Les tests « Tickets » (hors réaffectation, notification du demandeur et charge de l'équipe, Lot 5) et « Clients et participants » de [docs/06 §2](../../../../docs/06-plan-de-realisation-et-tests.md#2-tests-fonctionnels-obligatoires), et les lignes R17 des tickets et des clients, passent sur PostgreSQL (INV-6), sans requête réelle vers Telegram.
- La vérification automatique est verte sur la pull request de chaque story.
- Recette manuelle du Lot 4 avec le bot et le groupe de test (Q07) : créer un ticket depuis plusieurs messages, y ajouter une relance, créer un ticket sans conversation pour l'équipe Direction, vérifier les liens, l'échéance et les commentaires après rechargement.

## Boundaries

- Non-goal: réaffectation et « M'affecter », tags, mentions, notifications (dont celle du demandeur), tableau de bord, charge de l'équipe (epic-organisation-du-travail, F11, F13 à F17).
- Non-goal: diffusion en direct des événements de ticket, canal `team.{id}.tickets` (epic-organisation-du-travail, Q53) ; ce lot publie les événements sans les diffuser.
- Non-goal: retrait d'un message lié, suppression d'une fiche client, modification ou suppression d'un commentaire (Q50, Q51, Q52).
- Touch point: écran de détail de conversation (fil, panneau de contexte) ; owner : epic-conversations (écran livré) ; ce lot y ajoute le mode sélection, les pastilles, le client lié et « Tickets de cette conversation ».
- Touch point: service d'affectation `app/Domain/Assignments` ; owner : ce lot pour la première affectation à la création (INV-7, Q51) ; epic-organisation-du-travail pour la réaffectation.
- Touch point: participants et membres des chats enregistrés à la réception ; owner : epic-reception-telegram.

## References

- parent — _bmad-output/initiative-sav-v1/initiative-sav-v1.md, section Capabilities
- spec — docs/01-besoins-et-acceptation.md, sections F09, F10 et F12
- spec — docs/02-regles-metier.md, sections R08, R15, R16, R17, R28, R31 et R32
- spec — docs/03-ecrans-et-parcours.md, sections 3.2 Détail, 4 Tickets et 5 Clients et participants, parcours P03, P05, P06 et P07
- spec — docs/04-donnees-et-relations.md, sections Clients, Tickets et Tags, mentions et suivi (`activity_logs`)
- spec — docs/05-architecture-et-deploiement.md, sections 3 Organisation du code et 6 Temps réel
- spec — docs/06-plan-de-realisation-et-tests.md, Lot 4 et sections Tickets et Clients et participants
- spec — docs/07-questions-ouvertes.md, Q04, Q13, Q18 à Q25, Q29, Q50 à Q53
- architecture — _bmad-output/initiative-sav-v1/arch-spine-sav/arch-spine-sav.md (AD-1, AD-2, AD-3, AD-4, AD-10, AD-11, AD-12, AD-13, AD-14, AD-15)
- design — _bmad-output/initiative-sav-v1/ux-system-sav/DESIGN.md
- design — _bmad-output/initiative-sav-v1/ux-system-sav/EXPERIENCE.md#component-patterns
- design — _bmad-output/initiative-sav-v1/ux-system-sav/EXPERIENCE.md#key-flows
- design — _bmad-output/initiative-sav-v1/ux-system-sav/mockups/prototype/index.html (écrans #/tickets, #/clients, #/participants, #/conversations)

## Notes

- Decision: 2026-12-19 — pas de PRD d'epic ; docs/01 à 07 et le socle d'architecture tranchent le comportement, sauf quatre points inscrits dans docs/07 (Q50 à Q53, « À confirmer »).
- Decision: 2026-12-19 — pas de `ux-epic` ; le contrat UX couvre les écrans (EXPERIENCE.md : Information Architecture, Component Patterns « Mode sélection », « Pastille de ticket », « Dialogue Nouveau ticket », « Commentaires de ticket », Flux 2 à 4 ; maquette `#/tickets`, `#/clients`).
- Decision: 2026-12-19 — pas d'`arch-epic` ; AD-2, AD-4, AD-10, AD-12, AD-13 et AD-15 fixent les contrats ; colonnes, index, séquence du numéro et noms d'événements sont fixés au plan de chaque story (socle, « Explicitly deferred decisions »).
- Decision: 2026-12-19 — le mode sélection de messages, les pastilles et « Tickets de cette conversation » appartiennent à cette epic : docs/06 place « associer plusieurs messages à un ticket » au Lot 4, et epic-conversations les classe déjà en non-goal (sa note « Source conflict » du 2026-12-18). La ligne Touch point de ce fichier, qui nommait epic-conversations propriétaire de la sélection, est corrigée ; le socle d'architecture ne mentionne pas la sélection.
- Decision: 2026-12-19 — sept stories en un seul couloir (S1 → S7) : toutes touchent le module Tickets, le détail du ticket ou le détail de conversation. S1 vient d'abord car la création d'un ticket propose un client ; S2 pose le chemin le plus risqué (numéro par séquence, `Ticket::visibleTo`, service d'affectation) ; S3 étend l'écran de conversation ; S4 et S5 enrichissent le détail ; S6 a besoin de « en retard » (S4) ; S7 élargit `Message::visibleTo`, ce qui demande des messages liés (S3).
- Decision: 2026-12-19 — S2, S3 et S7 ont un `plan_checkpoint` : elles posent le périmètre des tickets et la séquence des numéros, la liaison des messages à l'écran de conversation, et l'élargissement de la visibilité des messages.
- Decision: 2026-12-19 — le service d'affectation naît en S2 pour la seule affectation initiale (INV-7, socle : « E04 création initiale ») ; la réaffectation et ses tests restent au Lot 5.
- Decision: 2026-12-19 — l'historique d'un ticket s'affiche dans son détail dès S4 (F10 le demande) ; l'affichage de l'historique des autres éléments reste au Lot 5 (F18).
- Assumption: Q50 (docs/07, à confirmer) — champs et limites de la fiche client, liaison et retrait, plusieurs fiches par identité, client proposé, liste et fiches, historique des fiches. S1 et S3 suivent la recommandation.
- Assumption: Q51 (docs/07, à confirmer) — champs et valeurs par défaut du ticket, trous dans les numéros, affectation initiale par le service, ticket depuis au moins un message, notes non liables, 50 messages au plus, messages déjà liés, aucun retrait de lien, pastilles limitées aux tickets visibles. S2 et S3 suivent la recommandation.
- Assumption: Q52 (docs/07, à confirmer) — transitions libres, dates de résolution et de fermeture, commentaires immuables de 4 096 caractères au plus, noms d'action et phrases de l'historique. S4 et S5 suivent la recommandation.
- Assumption: Q53 (docs/07, à confirmer) — définitions des vues, tri et pages, compteur de navigation, messages liés visibles à tout utilisateur qui voit le ticket, temps réel des tickets au Lot 5. S6 et S7 suivent la recommandation.
- Assumption: les tests « Réaffectation », « Le demandeur reçoit une notification au changement de statut » et « Charge de l'équipe » de docs/06 §2 Tickets relèvent de epic-organisation-du-travail (Lot 5) ; le champ Tags du dialogue « Nouveau ticket » vient avec F13 au Lot 5.
- Assumption: les lignes R17 couvertes ici, chacune pour les cinq rôles : « Voir tickets, messages liés, commentaires, pièces jointes et historique », « Voir clients et participants Telegram », « Créer un ticket », « Modifier un ticket », « Changer le statut d'un ticket », « Commenter un ticket », « Ajouter des messages à un ticket existant », « Créer un client ou lier une identité Telegram ».
