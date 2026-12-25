---
type: epic
title: "Superviseurs et agents répartissent et suivent le travail de l'équipe"
parent: initiative-sav-v1
covers:
  - CAP-5
okrs: []
invariants:
  - INV-1
  - INV-2
  - INV-3
  - INV-4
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
  - epic-tickets-et-clients
refined: true
risk: high
status: done
---

# Superviseurs et agents répartissent et suivent le travail de l'équipe

## Description

Affectation et transfert des conversations et des tickets par un seul service, avec historique des deux côtés ; notifications internes ; tickets et affectations en direct ; mentions internes et Telegram ; tags ; réponses prédéfinies ; tableau de bord ; écran Charge de l'équipe. Lot 5 de [docs/06](../../../../docs/06-plan-de-realisation-et-tests.md#lot-5--équipes-et-organisation) : F11, F13 à F18, avec R16, R17 (lignes d'affectation, tags, réponses prédéfinies et charge), R18, R21, Q22, Q25 et Q53.

## Outcome

Les superviseurs voient la charge de chaque membre et répartissent le travail ; chacun voit ce qui l'attend et ce qui est en retard.

## Invariants

- **INV-1 — Droits côté serveur :** Le serveur shall vérifier une permission et le périmètre R17 à chaque lecture et modification, jamais un nom de rôle.
- **INV-2 — Note jamais envoyée :** IF un contenu est une note interne ou un commentaire de ticket, THEN l'application shall ne jamais le placer dans la file Telegram.
- **INV-3 — Envoi confirmé :** L'application shall garder un message sortant `pending` jusqu'à la réponse de Telegram, puis le marquer envoyé ou en échec.
- **INV-4 — Secrets protégés :** L'application shall ne jamais écrire un token de bot, un secret webhook ou une pièce jointe dans le code, les journaux ou une réponse HTTP.
- **INV-5 — Dates en UTC :** L'application shall enregistrer les dates en UTC et les afficher dans `APP_DISPLAY_TIMEZONE`.
- **INV-6 — Tests sur PostgreSQL :** La suite de tests shall s'exécuter sur PostgreSQL, comme la vérification automatique, jamais sur SQLite.
- **INV-7 — Affectation centralisée :** L'application shall écrire toute affectation de conversation ou de ticket via le service `app/Domain/Assignments`.

## Requirements

- **E05-REQ-01 — Affecter une conversation :** WHEN un utilisateur autorisé choisit une équipe et un agent facultatif, l'application shall les enregistrer sur la conversation (F11).
- **E05-REQ-02 — M'affecter une conversation :** WHEN un utilisateur autorisé s'affecte une conversation non affectée de son équipe, l'application shall l'enregistrer comme responsable (F11, R17).
- **E05-REQ-03 — Affectation de conversation refusée :** IF l'agent n'est pas un membre actif de l'équipe choisie ou ne peut pas répondre, THEN l'application shall refuser l'affectation (R16, Q61).
- **E05-REQ-04 — Droit d'affecter une conversation :** IF l'utilisateur n'a pas le droit d'affecter cette conversation, THEN l'application shall refuser sans rien modifier (R17, Q61).
- **E05-REQ-05 — Historique d'affectation de conversation :** WHEN une conversation est affectée, l'application shall conserver ancien et nouveau responsables, auteur et date (F11, Q09).
- **E05-REQ-06 — Historique affiché de la conversation :** L'application shall afficher dans le panneau de contexte l'historique de la conversation (F18, docs/03 §3.2).
- **E05-REQ-07 — Affecter ou réaffecter un ticket :** WHEN un utilisateur autorisé choisit une équipe et un agent facultatif, l'application shall les enregistrer sur le ticket (F11).
- **E05-REQ-08 — M'affecter un ticket :** WHEN un utilisateur autorisé s'affecte un ticket non affecté de son équipe, l'application shall l'enregistrer comme responsable (F11, R17).
- **E05-REQ-09 — Affectation de ticket refusée :** IF l'agent n'est pas un membre actif de l'équipe choisie, THEN l'application shall refuser l'affectation avec une explication (R16).
- **E05-REQ-10 — Droit d'affecter un ticket :** IF l'utilisateur n'a pas le droit d'affecter ce ticket, THEN l'application shall refuser sans rien modifier (R17, Q61).
- **E05-REQ-11 — Historique d'affectation du ticket :** WHEN un ticket est réaffecté, l'application shall conserver ancien et nouveau responsables, auteur et date (F11, F18).
- **E05-REQ-12 — Raccourcis :** L'application shall proposer `A` pour affecter et `?` pour l'aide des raccourcis (EXPERIENCE.md).
- **E05-REQ-13 — Notifier une affectation :** WHEN une conversation ou un ticket est affecté à un utilisateur par un autre, l'application shall notifier ce responsable (F15).
- **E05-REQ-14 — Notifier l'ancien responsable :** WHEN un élément est réaffecté, l'application shall notifier l'ancien responsable s'il voit encore l'élément (F15, Q62).
- **E05-REQ-15 — Notifier le demandeur :** WHEN un autre utilisateur change le statut d'un ticket, l'application shall notifier son demandeur (F15, Q25).
- **E05-REQ-16 — Non concerné :** IF un utilisateur est l'auteur de l'action, désactivé ou hors du périmètre de l'élément, THEN l'application shall ne pas le notifier (F15, Q62).
- **E05-REQ-17 — Zone de notifications :** L'application shall afficher à chaque utilisateur ses seules notifications, dans la cloche et sur `/notifications` (docs/03 §10).
- **E05-REQ-18 — Ouvrir et lire :** WHEN l'utilisateur ouvre une notification, l'application shall la marquer comme lue et ouvrir l'élément associé (F15).
- **E05-REQ-19 — Notification en direct :** WHEN une notification est créée, l'application shall la signaler sur le canal personnel du destinataire, sans contenu (AD-5).
- **E05-REQ-20 — Canal des tickets d'équipe :** L'application shall autoriser `team.{id}.tickets` selon la permission de voir les tickets et le périmètre R17 (Q53, Q63).
- **E05-REQ-21 — Événements de ticket diffusés :** WHEN une action de ticket est validée, l'application shall diffuser un événement mince à l'équipe, au responsable et au demandeur (Q53, Q63).
- **E05-REQ-22 — Affectation diffusée :** WHEN une conversation ou un ticket change d'équipe ou de responsable, l'application shall en avertir l'ancien et le nouveau périmètre (Q63).
- **E05-REQ-23 — Écrans de ticket en direct :** WHEN un événement de ticket arrive, l'interface shall recharger les seules données touchées, sans perdre une saisie (AD-5, Q63).
- **E05-REQ-24 — Secours des tickets :** WHILE la connexion temps réel est perdue, les écrans de ticket shall se recharger toutes les 30 secondes (Q49, Q63).
- **E05-REQ-25 — Mentionner un collègue :** WHEN un utilisateur ajoute une note ou un commentaire avec `@collègue`, l'application shall enregistrer chaque collègue mentionné (F14, R18).
- **E05-REQ-26 — Collègues proposés :** L'application shall proposer à la mention les seuls comptes actifs qui voient l'élément (AD-2, Q64).
- **E05-REQ-27 — Mention refusée :** IF un compte mentionné est inconnu, désactivé ou ne voit pas l'élément, THEN l'application shall refuser l'ajout (Q64).
- **E05-REQ-28 — Notifier une mention :** WHEN un collègue est mentionné, l'application shall lui créer une notification qui ouvre l'élément (F14, F15).
- **E05-REQ-29 — Mention jamais envoyée :** IF une mention est interne, THEN l'application shall ne jamais la transmettre à Telegram (INV-2, R18).
- **E05-REQ-30 — Saisie des notes fiabilisée :** L'application shall refuser proprement une note illisible et relier chaque champ à son erreur (compte rendu du Lot 4).
- **E05-REQ-31 — Mentionner un participant :** WHEN un agent choisit un participant du groupe dans sa réponse, l'application shall enregistrer et envoyer la mention (F14, Q65).
- **E05-REQ-32 — Entités Telegram :** L'application shall calculer positions et longueurs d'entité en unités UTF-16, sur le texte réellement envoyé (R18).
- **E05-REQ-33 — Aucun nom fabriqué :** IF un participant n'a pas de nom d'utilisateur, THEN l'application shall le mentionner par son identifiant Telegram, sans fabriquer de nom (F14).
- **E05-REQ-34 — Mention Telegram refusée :** IF le participant n'est pas un membre présent du groupe, THEN l'application shall refuser la réponse sans rien envoyer (Q65).
- **E05-REQ-35 — Relance avec mentions :** WHEN une réponse en échec est relancée, l'application shall renvoyer le même texte avec les mêmes mentions (R10).
- **E05-REQ-36 — Gérer les tags :** WHEN un utilisateur autorisé crée, renomme ou supprime un tag, l'application shall l'enregistrer pour toute l'entreprise (F13, Q15).
- **E05-REQ-37 — Nom de tag refusé :** IF le nom d'un tag est vide, trop long ou déjà pris, THEN l'application shall le refuser avec un message (Q66).
- **E05-REQ-38 — Appliquer et retirer un tag :** WHEN un utilisateur autorisé ajoute ou retire un tag, l'application shall l'enregistrer sur le client, participant, conversation ou ticket (F13).
- **E05-REQ-39 — Droit sur les tags :** IF l'utilisateur n'a pas la permission ou ne voit pas l'élément, THEN l'application shall refuser sans rien modifier (R17).
- **E05-REQ-40 — Tags affichés :** L'application shall afficher les tags de chaque élément après rechargement, sans jamais les envoyer à Telegram (F13).
- **E05-REQ-41 — Historique des clients et participants :** L'application shall afficher l'historique d'une fiche client ou participant, tags compris (F18, Q66).
- **E05-REQ-42 — Gérer les réponses prédéfinies :** WHEN un utilisateur autorisé crée, modifie ou supprime une réponse prédéfinie, l'application shall l'enregistrer pour toute l'entreprise (F16, Q14).
- **E05-REQ-43 — Réponse prédéfinie refusée :** IF le titre ou le texte manque ou dépasse sa limite, THEN l'application shall refuser l'enregistrement avec un message (Q67).
- **E05-REQ-44 — Droit de gérer les réponses :** IF l'utilisateur n'a pas la permission de gérer les réponses prédéfinies, THEN l'application shall refuser sans rien modifier (R17).
- **E05-REQ-45 — Insérer une réponse :** WHEN un agent choisit une réponse prédéfinie, le composeur shall insérer son texte modifiable sans rien envoyer (F16).
- **E05-REQ-46 — Quatre chiffres :** L'application shall afficher conversations ouvertes, non affectées et urgentes, et tickets ouverts, dans le périmètre de l'utilisateur (F17).
- **E05-REQ-47 — Chiffres sans conversations :** WHILE l'utilisateur ne peut pas voir les conversations, l'application shall afficher ses quatre chiffres de tickets (F17, Q21).
- **E05-REQ-48 — Chiffre et liste identiques :** WHEN l'utilisateur ouvre un chiffre, l'application shall afficher la liste filtrée qui compte les mêmes éléments (F17, Q68).
- **E05-REQ-49 — Mes tâches :** L'application shall lister les tickets en cours affectés à l'utilisateur, en retard puis urgents d'abord (F17, Q68).
- **E05-REQ-50 — Mes conversations et mes demandes :** L'application shall lister les conversations ouvertes de l'utilisateur et ses demandes confiées à d'autres (docs/03 §2).
- **E05-REQ-51 — Non affectés de mon équipe :** WHILE l'utilisateur ne peut pas voir les conversations, le tableau de bord shall proposer « M'affecter » sur les tickets non affectés (Q21).
- **E05-REQ-52 — Accès à la charge :** IF l'utilisateur n'a pas la permission de voir la charge, THEN l'application shall répondre 403 (F17, Q22).
- **E05-REQ-53 — Charge par membre :** L'application shall afficher par membre de l'équipe choisie ses conversations ouvertes et ses tickets en cours (F17, Q22).
- **E05-REQ-54 — Équipes proposées :** L'application shall proposer les équipes du superviseur, et toutes les équipes avec l'accès global (Q22).
- **E05-REQ-55 — Nombre et liste identiques :** WHEN l'utilisateur ouvre un nombre de la charge, l'application shall afficher la liste filtrée qui compte les mêmes éléments (Q22, Q69).
- **E05-REQ-56 — Affecter depuis la charge :** WHEN l'utilisateur choisit un membre pour un ticket non affecté, l'application shall l'affecter par le service d'affectation (Q22, INV-7).

## Story Coverage Matrix

| Story | Chunky Vertical Slice | Requirements Covered | Binding Invariants | OKRs Moved |
| --- | --- | --- | --- | --- |
| **S1** | Une conversation s'affecte ou se transfère à une équipe et à un agent, avec son historique | E05-REQ-01 à E05-REQ-06 | INV-1, INV-5, INV-6, INV-7 | — |
| **S2** | Un ticket s'affecte, se réaffecte ou se prend en charge, et son ancien responsable reste dans l'historique | E05-REQ-07 à E05-REQ-12 | INV-1, INV-5, INV-6, INV-7 | — |
| **S3** | Chacun est notifié de ce qu'on lui confie, et le demandeur de chaque changement de statut de son ticket | E05-REQ-13 à E05-REQ-19 | INV-1, INV-4, INV-5, INV-6 | — |
| **S4** | Les tickets et les affectations se mettent à jour en direct chez ceux qui les voient | E05-REQ-20 à E05-REQ-24 | INV-1, INV-4, INV-6 | — |
| **S5** | Un collègue mentionné dans une note ou un commentaire est notifié et ouvre l'élément | E05-REQ-25 à E05-REQ-30 | INV-1, INV-2, INV-4, INV-6 | — |
| **S6** | Un agent mentionne un participant du groupe dans sa réponse Telegram, avec la bonne entité | E05-REQ-31 à E05-REQ-35 | INV-1, INV-2, INV-3, INV-4, INV-6 | — |
| **S7** | Les tags internes classent conversations, tickets, clients et participants | E05-REQ-36 à E05-REQ-41 | INV-1, INV-5, INV-6 | — |
| **S8** | Un agent insère une réponse prédéfinie, l'ajuste puis l'envoie | E05-REQ-42 à E05-REQ-45 | INV-1, INV-3, INV-6 | — |
| **S9** | Le tableau de bord montre à chacun ses chiffres, ses tâches, ses conversations et ses demandes | E05-REQ-46 à E05-REQ-51 | INV-1, INV-5, INV-6, INV-7 | — |
| **S10** | Un superviseur voit la charge de son équipe et répartit les tickets non affectés | E05-REQ-52 à E05-REQ-56 | INV-1, INV-5, INV-6, INV-7 | — |

## Done when

- Toute affectation passe par le service `app/Domain/Assignments`, respecte R16 et garde ancien et nouveau responsables, auteur et date, pour les conversations comme pour les tickets (INV-7, F11).
- Un responsable, un collègue mentionné et un demandeur sont notifiés et ouvrent l'élément ; un non-concerné ne reçoit rien (F15, Q25).
- Les écrans de ticket et les affectations se mettent à jour en direct chez les seuls utilisateurs autorisés (Q53).
- Une mention interne n'atteint jamais Telegram ; une mention Telegram porte une entité exacte (INV-2, R18).
- Un tag reste après rechargement ; une réponse prédéfinie remplit le champ sans envoyer (F13, F16).
- Les nombres du tableau de bord et de la charge correspondent à la base et aux listes, dans le périmètre de l'utilisateur (F17).
- Un agent n'accède pas à l'écran Charge de l'équipe (Q22).
- Les tests de [docs/06 §2](../../../../docs/06-plan-de-realisation-et-tests.md#2-tests-fonctionnels-obligatoires) laissés au Lot 5 (affectation, réaffectation, notification du demandeur, charge) et toutes les lignes R17 restantes passent sur PostgreSQL (INV-6), sans requête réelle vers Telegram.
- La vérification automatique est verte sur la pull request de chaque story.
- Recette manuelle du Lot 5 et compte rendu de docs/06 §4, faits avec la dernière story.

## Boundaries

- Non-goal: SLA, escalade automatique, règles d'automatisation, rapports avancés (docs/01 §5).
- Non-goal: notifications par e-mail ou par le navigateur, filtre par tag, réponses personnelles, mention d'une équipe entière (hors F13 à F16).
- Touch point: tickets, listes et événements de domaine ; owner : epic-tickets-et-clients (livré) ; ce lot y ajoute affectation, écouteurs, tags et la vue « Tout mon périmètre ».
- Touch point: conversations, composeur, envoi Telegram et canaux temps réel ; owner : epic-conversations (livré) ; ce lot y ajoute affectation, mentions, réponses prédéfinies et deux filtres.
- Touch point: équipe par défaut posée à la réception (R26) ; owner : epic-reception-telegram ; inchangée (Q61).
- Touch point: Reverb et workers en production ; owner : epic-exploitation-production.

## References

- parent — _bmad-output/initiative-sav-v1/initiative-sav-v1.md, section Capabilities
- spec — docs/01-besoins-et-acceptation.md, sections F11 et F13 à F18
- spec — docs/02-regles-metier.md, sections R16, R17, R18, R21 et R26
- spec — docs/03-ecrans-et-parcours.md, sections 2, 3, 4, 8, 9, 10, 11 et 12, parcours P04, P06, P07 et P08
- spec — docs/04-donnees-et-relations.md, sections Tickets et Tags, mentions et suivi
- spec — docs/05-architecture-et-deploiement.md, sections 3 Organisation du code et 6 Temps réel
- spec — docs/06-plan-de-realisation-et-tests.md, Lot 5 et section 2
- spec — docs/07-questions-ouvertes.md, Q09, Q14, Q15, Q21 à Q25, Q28, Q49, Q53, Q60 et Q61 à Q69
- compte rendu — _bmad-output/initiative-sav-v1/tickets/epic-tickets-et-clients/compte-rendu-lot-4.md, section Points restant à traiter
- architecture — _bmad-output/initiative-sav-v1/arch-spine-sav/arch-spine-sav.md (AD-1 à AD-8, AD-12, AD-14, AD-15)
- design — _bmad-output/initiative-sav-v1/ux-system-sav/DESIGN.md
- design — _bmad-output/initiative-sav-v1/ux-system-sav/EXPERIENCE.md#component-patterns
- design — _bmad-output/initiative-sav-v1/ux-system-sav/EXPERIENCE.md#key-flows
- design — _bmad-output/initiative-sav-v1/ux-system-sav/mockups/prototype/index.html (écrans #/, #/conversations, #/tickets, #/charge, #/notifications, #/admin/tags, #/admin/reponses)

## Notes

- Decision: 2026-12-24 — pas de PRD d'epic, d'`ux-epic` ni d'`arch-epic` ; docs/01 à 07, le contrat UX et le socle (AD-4, AD-5, AD-8, AD-12, AD-14) tranchent le comportement, sauf neuf points inscrits dans docs/07 (Q61 à Q69, « À confirmer »). Colonnes et index sont fixés au plan de chaque story.
- Decision: 2026-12-24 — dix stories en un seul couloir (S1 → S10), une pull request chacune, de la taille de celles du Lot 4. S1 et S2 ouvrent le chemin le plus risqué, le service partagé ; S3 et S4 écoutent leurs événements ; S5 a besoin des notifications ; S6 reprend la saisie de mention de S5 ; S7 et S8 enrichissent les écrans ; S9 et S10 comptent et réutilisent l'affectation.
- Decision: 2026-12-24 — mentions internes (S5) et Telegram (S6) sont séparées : la seconde touche l'envoi au client, un autre domaine de panne.
- Decision: 2026-12-24 — S1, S3 et S6 ont un `plan_checkpoint` : service d'affectation et historique, ciblage des notifications, entités Telegram.
- Decision: 2026-12-24 — F18 est complété ici : historique de la conversation (S1), réaffectations du ticket (S2), fiches client et participant (S7).
- Decision: 2026-12-24 — reports du Lot 4 : onglets `tablist`, `aria-describedby` et octet nul d'une note vont en S5 ; l'absence du statut d'envoi d'une réponse liée est la règle de Q60, sans travail prévu.
- Decision: 2026-12-24 — risque de l'epic relevé de moyen à élevé : affectation et notifications décident de qui voit quoi, et S6 modifie l'envoi Telegram.
- Assumption: Q61 (docs/07, à confirmer) — affectation des conversations et des tickets. S1, S2 et S10 suivent la recommandation.
- Assumption: Q62 (docs/07, à confirmer) — notifications internes. S3 suit la recommandation.
- Assumption: Q63 (docs/07, à confirmer) — temps réel des tickets et des affectations. S4 suit la recommandation.
- Assumption: Q64 (docs/07, à confirmer) — mentions internes. S5 suit la recommandation.
- Assumption: Q65 (docs/07, à confirmer) — mentions Telegram. S6 suit la recommandation.
- Assumption: Q66 (docs/07, à confirmer) — tags et historique des fiches. S7 suit la recommandation.
- Assumption: Q67 (docs/07, à confirmer) — réponses prédéfinies. S8 suit la recommandation.
- Assumption: Q68 (docs/07, à confirmer) — tableau de bord. S9 suit la recommandation.
- Assumption: Q69 (docs/07, à confirmer) — charge de l'équipe. S10 suit la recommandation.
