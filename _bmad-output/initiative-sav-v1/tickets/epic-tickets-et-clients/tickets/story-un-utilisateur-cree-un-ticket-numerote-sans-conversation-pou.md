---
id: 2
type: story
title: "Un utilisateur crée un ticket numéroté sans conversation, pour n'importe quelle équipe, et le retrouve"
parent: epic-tickets-et-clients
covers: [E04-REQ-14, E04-REQ-15, E04-REQ-16, E04-REQ-17, E04-REQ-18, E04-REQ-19, E04-REQ-20, E04-REQ-21, E04-REQ-22, E04-REQ-23, E04-REQ-24, E04-REQ-25, E04-REQ-26]
invariants: [INV-1, INV-5, INV-6, INV-7]
context: [_bmad-output/initiative-sav-v1/ux-system-sav/DESIGN.md, _bmad-output/initiative-sav-v1/ux-system-sav/EXPERIENCE.md, _bmad-output/initiative-sav-v1/ux-system-sav/mockups/prototype/index.html, _bmad-output/initiative-sav-v1/arch-spine-sav/arch-spine-sav.md, docs/04-donnees-et-relations.md, docs/05-architecture-et-deploiement.md]
after: [1]
refined: true
hitl: false
risk: high
---

# Un utilisateur crée un ticket numéroté sans conversation, pour n'importe quelle équipe, et le retrouve

## Description

Depuis la liste des tickets, « Nouveau ticket » crée un ticket sans conversation avec titre, équipe au choix, responsable de cette équipe, échéance et client ; il reçoit un numéro `SAV-000123` unique et reste dans le périmètre de son demandeur. Le module Tickets, `Ticket::visibleTo`, la séquence des numéros et le service d'affectation (première affectation) naissent ici ; la liste reste simple, ses vues et filtres viennent en story 6.

## Requirements

- **E04-REQ-14 — Nouveau ticket :** WHILE l'utilisateur peut créer un ticket, la liste des tickets shall afficher le bouton « Nouveau ticket », qui ouvre le dialogue de création.
- **E04-REQ-14 — Champs :** Le dialogue shall proposer Titre, Description, Client, Statut, Priorité, Équipe, Agent et Échéance, avec « Nouveau » et « Normale » par défaut (Q51).
- **E04-REQ-14 — Enregistrement :** WHEN un utilisateur autorisé valide « Créer le ticket », l'application shall enregistrer un ticket sans conversation avec les valeurs saisies (Q20).
- **E04-REQ-14 — Confirmation :** WHEN le ticket est créé, l'application shall ouvrir son détail et afficher « Ticket {numéro} créé. ».
- **E04-REQ-14 — Créé résolu ou fermé :** WHEN un ticket est créé au statut « Résolu » ou « Fermé », l'application shall renseigner sa date de résolution ou de fermeture (Q51).
- **E04-REQ-15 — Titre :** IF le titre est vide ou dépasse 200 caractères, THEN l'application shall refuser le ticket avec un message sous le champ, « Saisissez un titre. » s'il est vide.
- **E04-REQ-15 — Équipe :** IF aucune équipe n'est choisie, THEN l'application shall refuser le ticket avec « Choisissez une équipe. ».
- **E04-REQ-15 — Valeurs refusées :** IF le statut ou la priorité n'est pas une valeur de son enum, ou l'échéance n'est pas une date valide, THEN l'application shall refuser le ticket sans rien enregistrer.
- **E04-REQ-15 — Description :** IF la description dépasse 10 000 caractères, THEN l'application shall refuser le ticket avec un message sous le champ.
- **E04-REQ-16 — Format :** WHEN un ticket est créé, l'application shall lui attribuer le numéro `TICKET_NUMBER_PREFIX`, un tiret et un nombre sur 6 chiffres, par exemple `SAV-000001` (R28).
- **E04-REQ-16 — Séquence :** L'application shall tirer le nombre d'une séquence PostgreSQL dans la transaction de création, sans jamais le réutiliser (Q51).
- **E04-REQ-16 — Unicité :** WHEN deux tickets sont créés en même temps, l'application shall leur attribuer deux numéros différents.
- **E04-REQ-17 — Toutes les équipes :** Le menu « Équipe » shall proposer toutes les équipes, y compris celles dont l'utilisateur n'est pas membre (Q25).
- **E04-REQ-17 — Agents de l'équipe :** WHEN une équipe est choisie, le menu « Agent » shall proposer seulement les membres actifs de cette équipe (R16).
- **E04-REQ-18 — Responsable hors équipe :** IF le responsable n'est pas un membre actif de l'équipe choisie, THEN l'application shall refuser avec « Cet agent n'appartient pas à l'équipe choisie. ».
- **E04-REQ-19 — Service d'affectation :** WHEN un ticket est créé, l'application shall écrire son équipe et son responsable par le service `app/Domain/Assignments`, jamais directement (INV-7).
- **E04-REQ-19 — Ligne d'affectation :** WHEN un ticket est créé, le service shall enregistrer une ligne `ticket_assignments` avec l'équipe, le responsable éventuel et le créateur comme auteur.
- **E04-REQ-20 — Demandeur :** WHEN un ticket est créé, l'application shall enregistrer son créateur comme demandeur (`created_by`).
- **E04-REQ-20 — Périmètre du demandeur :** WHILE un utilisateur est le demandeur d'un ticket, l'application shall le laisser voir ce ticket, même hors de ses équipes (Q25, AD-2).
- **E04-REQ-21 — Droit de créer :** IF l'utilisateur n'a pas la permission de créer un ticket, THEN l'application shall répondre 403 sans rien créer.
- **E04-REQ-21 — Bouton masqué :** WHILE l'utilisateur n'a pas la permission de créer un ticket, la liste shall masquer « Nouveau ticket ».
- **E04-REQ-22 — Détail :** WHEN un utilisateur qui voit le ticket ouvre `/tickets/{id}`, l'application shall afficher numéro, titre, description, statut, priorité, échéance, équipe, responsable, client, demandeur et date de création.
- **E04-REQ-22 — Sans conversation :** WHILE un ticket n'a pas de conversation, le détail shall afficher « Ticket sans conversation ».
- **E04-REQ-22 — Libellés :** Le détail et la liste shall afficher statut et priorité par les libellés des enums exportées, jamais recopiés en TypeScript (AD-11).
- **E04-REQ-22 — Client :** WHEN un ticket a un client, le détail shall afficher son nom avec un lien vers sa fiche.
- **E04-REQ-22 — Tickets du client :** La fiche client shall lister les tickets dont elle est le client, limités au périmètre de l'utilisateur (Q50).
- **E04-REQ-23 — Hors périmètre :** IF un ticket n'est ni dans les équipes de l'utilisateur, ni affecté à lui, ni demandé par lui, et qu'il n'a pas l'accès global, THEN l'application shall répondre 404.
- **E04-REQ-23 — Ticket inexistant :** IF le ticket demandé n'existe pas, THEN l'application shall répondre 404 comme pour un ticket hors périmètre.
- **E04-REQ-24 — Liste :** La page `/tickets` shall lister les tickets visibles par l'utilisateur, les plus récents d'abord, 50 par page, avec numéro, titre, statut, priorité, équipe, responsable et échéance.
- **E04-REQ-24 — Navigation :** La navigation shall afficher l'entrée « Tickets » à tout utilisateur qui peut voir les tickets.
- **E04-REQ-25 — Historique :** WHEN un ticket est créé, l'application shall inscrire `ticket.created` et `ticket.assigned` dans la transaction de création (AD-12, Q51).
- **E04-REQ-26 — Événement :** WHEN la transaction de création est validée, l'application shall publier l'événement `TicketCreated`, sans diffusion temps réel (AD-4, Q53).

## Invariants & Boundaries

- Binding invariants: `INV-1` (permission « créer un ticket » et `Ticket::visibleTo` vérifiés côté serveur), `INV-5` (dates en UTC ; l'échéance est une date sans heure), `INV-6` (tests sur PostgreSQL, séquence comprise), `INV-7` (équipe et responsable écrits par le service d'affectation).
- Must not change: les conversations, leur périmètre et leur détail (Lot 3) ; la table des permissions, qui contient déjà les permissions des tickets.
- Hors story: création depuis des messages (story 3) ; modification, statut et historique affiché (story 4) ; commentaires (story 5) ; vues et filtres de la liste (story 6) ; tags, réaffectation et notification du responsable (epic-organisation-du-travail).

## Verification

| Case / ID | Input / Condition | Expected Observable Output | Check Method |
| --- | --- | --- | --- |
| E04-REQ-14 | Superviseur crée « Livrer 5 comptes pub » pour Support, responsable Hery, échéance vendredi | Ticket sans conversation ; détail affiché avec « Ticket SAV-000001 créé. » ; valeurs conservées après rechargement | Test Pest + test JS |
| E04-REQ-14 | Ticket créé « Résolu » | Date de résolution renseignée | Test Pest |
| E04-REQ-15 | Titre vide ; titre de 201 caractères ; sans équipe ; priorité `critique` ; échéance `2026-02-30` | Refus, messages sous le champ, aucun ticket ni numéro visible | Test Pest (négatif) |
| E04-REQ-16 | Deux créations concurrentes (deux connexions PostgreSQL) ; `TICKET_NUMBER_PREFIX=TST` | Deux numéros distincts au format `SAV-000001` ; `TST-000003` avec le préfixe changé | Test Pest |
| E04-REQ-17, E04-REQ-20 | Agent Support confie un ticket à Direction | Ticket créé ; l'agent le rouvre par son URL | Test Pest |
| E04-REQ-18 | Responsable membre de Support pour un ticket Direction ; membre désactivé | « Cet agent n'appartient pas à l'équipe choisie. » ; aucun ticket | Test Pest (négatif) |
| E04-REQ-19 | Création avec équipe et responsable | Une ligne `ticket_assignments` (auteur : le créateur) ; aucune écriture hors du service | Test Pest |
| E04-REQ-21 | Intervenant et observateur postent un ticket | 403 ; bouton absent | Test Pest (négatif, dataset R17) + test JS |
| E04-REQ-22 | Ticket avec client | Nom du client et lien ; ticket listé sur la fiche client ; « Ticket sans conversation » | Test Pest |
| E04-REQ-23 | Agent d'une autre équipe ; identifiant inexistant | 404 ; 404 | Test Pest (périmètre) |
| E04-REQ-24 | 55 tickets visibles et 3 hors périmètre | 50 puis 5 lignes, plus récents d'abord ; aucun ticket hors périmètre | Test Pest |
| E04-REQ-25, E04-REQ-26 | Création ; création annulée par une erreur | `ticket.created` et `ticket.assigned` ; `TicketCreated` publié après validation, aucun événement pour l'annulée | Test Pest (`Event::fake`) |

Verify: le test crée en parallèle deux tickets qui reçoivent des numéros distincts au format `SAV-000001` ; un agent Support confie un ticket à l'équipe Direction et l'ouvre encore ; un responsable hors de l'équipe est refusé ; un agent d'une autre équipe reçoit 404 sur l'URL ; un intervenant reçoit 403 à la création ; `ticket_assignments` et l'historique portent la création. En développement, un superviseur crée un ticket sans conversation et l'affecte à un agent.

## References

- parent — _bmad-output/initiative-sav-v1/tickets/epic-tickets-et-clients/epic-tickets-et-clients.md, section Requirements
- spec — docs/01-besoins-et-acceptation.md, sections F09 et F10
- spec — docs/02-regles-metier.md, sections R15, R16, R17 et R28
- spec — docs/03-ecrans-et-parcours.md, sections 4.1 Liste, 4.2 Création et 4.3 Détail, parcours P06
- spec — docs/04-donnees-et-relations.md, sections Tickets et Points d'attention pour les migrations
- spec — docs/05-architecture-et-deploiement.md, section 3 Organisation du code
- spec — docs/06-plan-de-realisation-et-tests.md, section Tickets
- spec — docs/07-questions-ouvertes.md, Q13, Q20, Q25 et Q51
- design — _bmad-output/initiative-sav-v1/ux-system-sav/DESIGN.md
- design — _bmad-output/initiative-sav-v1/ux-system-sav/EXPERIENCE.md#component-patterns
- design — _bmad-output/initiative-sav-v1/ux-system-sav/EXPERIENCE.md#key-flows
- design — _bmad-output/initiative-sav-v1/ux-system-sav/mockups/prototype/index.html (écran #/tickets, dialogue « Nouveau ticket »)
- architecture — _bmad-output/initiative-sav-v1/arch-spine-sav/arch-spine-sav.md (AD-2, AD-4, AD-10, AD-11, AD-12)

## Notes

- Assumption: R17 « Créer un ticket, avec ou sans conversation, pour n'importe quelle équipe » et la lecture de « Voir tickets » (périmètre équipe, affecté, demandeur) sont testés ici pour les cinq rôles.
- Assumption: le service d'affectation n'expose ici que l'affectation initiale d'un ticket ; la réaffectation, ses droits et les notifications viennent au Lot 5 sans changer cette signature.
- Risque élevé (numéro en double ou ticket visible hors périmètre) : en plus des critères, un test vérifie que `tickets.ticket_number` porte une contrainte unique en base et que chaque requête de liste et de détail passe par `Ticket::visibleTo`.
