---
title: "Système UX — Helpdesk Telegram SAV"
template: ux-system
label: "System UX Design"
version: 1.0.0
category: ux-product
status: final
created: "2026-12-17"
updated: "2026-12-17"
sources: [docs/01-besoins-et-acceptation.md, docs/02-regles-metier.md, docs/03-ecrans-et-parcours.md, docs/04-donnees-et-relations.md, docs/07-questions-ouvertes.md, imports/logo-1.avif]
---


# Système UX — Helpdesk Telegram SAV

Contrat UX à valider avant le Lot 1. Les deux contrats font foi : [DESIGN.md](DESIGN.md) (visuel) et [EXPERIENCE.md](EXPERIENCE.md) (comportement). La [maquette cliquable](mockups/prototype/index.html) les illustre.

## Table of Contents

- [Design brief and foundation](#design-brief-and-foundation) — support, posture shadcn-vue, rôles
- [Visual identity and tokens](#visual-identity-and-tokens) — direction A + B, couleurs, typographie
- [Information architecture](#information-architecture) — écrans, routes, rôles
- [Component and state patterns](#component-and-state-patterns) — sélection, tickets, états
- [Interaction and accessibility](#interaction-and-accessibility) — clavier, lisibilité
- [Key system flows](#key-system-flows) — P01 à P04, groupes actifs, intervenant, charge
- [Artifacts and handoffs](#artifacts-and-handoffs) — fichiers produits
- [Open questions](#open-questions) — aucune ; décisions Q18 à Q25 confirmées

## Design brief and foundation

- **Support :** application web de bureau (agents sur ordinateur). Moins de 1024 px : utilisable sans optimisation.
- **Posture :** delta de marque sur shadcn-vue (starter kit Laravel Vue), pas de design system maison.
- **Sources :** [docs/01](../../../docs/01-besoins-et-acceptation.md), [docs/02](../../../docs/02-regles-metier.md), [docs/03](../../../docs/03-ecrans-et-parcours.md), [docs/07](../../../docs/07-questions-ouvertes.md), logo fourni ([imports/logo-1.avif](imports/logo-1.avif)).
- **Rôles :** Administrateur, Superviseur (« manager »), Agent relation client, Intervenant (tickets seulement, Q21), Observateur.
- **Accessibilité :** pas de norme formelle ; bonne lisibilité pour tous sur de longues journées (décision utilisateur).

## Visual identity and tokens

- **Direction retenue :** A « Posé » (clair, calme) + panneau de contexte et raccourcis clavier de B « Opérations ». Comparaison : [.working/directions-1.html](.working/directions-1.html).
- **Thème :** clair par défaut, réglage clair / sombre / système dans le menu utilisateur.
- **Couleurs :** bleu acier `{colors.primary}` (#2F6CA3, dérivé du logo) pour l'action ; cyan du logo `{colors.signal}` réservé aux non-lus ; jaune `{colors.note}` réservé aux notes et commentaires internes. Tous les textes ≥ 4,5:1 dans les deux thèmes.
- **Typographie :** pile système, chiffres tabulaires, mono pour numéros de ticket et ID Telegram.
- **Contrainte « sans AI slop » :** pas de dégradé, verre dépoli, violet, emoji-icône ni ombre décorative ([DESIGN.md § Do's and Don'ts](DESIGN.md)).
- **Logo :** le fichier fourni a un fond noir opaque ; le mégaphone a été extrait et le nom recomposé en texte. Un SVG ou PNG transparent est à fournir.

## Information architecture

Voir [EXPERIENCE.md § Information Architecture](EXPERIENCE.md#information-architecture) : 15 surfaces, routes, rôles autorisés. Ajouts par rapport à docs/03 : **Charge de l'équipe** (Q22), **Nouveau ticket sans conversation** (Q20), vues **Mes tickets / Mes demandes / Mon équipe / Non affectés** dans les tickets (Q25), page **Accès refusé**.

## Component and state patterns

Voir [EXPERIENCE.md § Component Patterns](EXPERIENCE.md#component-patterns) et [§ State Patterns](EXPERIENCE.md#state-patterns). Points clés : mode sélection de messages avec barre « Créer un ticket / Ajouter à un ticket existant » (F09, Q18) ; pastilles de ticket sur les messages, plusieurs par message (Q19) ; composeur à deux onglets réponse / note interne ; état d'envoi pending → envoyé / échec + réessayer (R10) ; mot de passe affiché une seule fois (Q05) ; token jamais réaffiché.

## Interaction and accessibility

Souris d'abord, raccourcis pour aller vite (`J/K`, `R`, `N`, `S`, `T`, `A`, `]`, `?`) ; un seul niveau de dialogue ; pas de défilement infini ; statut et priorité jamais codés par la seule couleur ; focus visible. Détails : [EXPERIENCE.md § Interaction Primitives](EXPERIENCE.md#interaction-primitives), [§ Accessibility Floor](EXPERIENCE.md#accessibility-floor), [§ Voice and Tone](EXPERIENCE.md#voice-and-tone).

## Key system flows

Cinq flux nommés dans [EXPERIENCE.md § Key Flows](EXPERIENCE.md#key-flows) : P01 message privé (Hery), groupe actif avec plusieurs tickets (Fanja, P02/P03/Q18/Q19), ticket de suivi confié au manager (Hery, Q20/Q25), mission d'un intervenant (Tiana, Q21/Q24), répartition de la charge (Mamy, P04/Q22).

## Artifacts and handoffs

| Fichier | Rôle |
|---|---|
| [DESIGN.md](DESIGN.md) | Jetons et composants visuels (fait foi) |
| [EXPERIENCE.md](EXPERIENCE.md) | Écrans, comportements, états, ton, flux (fait foi) |
| [mockups/prototype/index.html](mockups/prototype/index.html) | Maquette cliquable de tous les écrans de docs/03 ; barre noire : rôle, état (normal, vide, chargement, temps réel coupé), thème. URL partageable : `?role=intervenant&theme=dark#/tickets/t124` |
| [.working/directions-1.html](.working/directions-1.html) | Les 3 directions visuelles comparées (A, B, C) |
| [imports/](imports/) | Logo fourni et mégaphone extrait |

En cas d'écart, DESIGN.md et EXPERIENCE.md l'emportent sur la maquette.

## Open questions

Aucune question bloquante. Les décisions prises pendant la conception sont confirmées et reportées dans docs/01 à 06 :

| # | Sujet | Décision |
|---|---|---|
| Q18 | Ajouter des messages à un ticket existant | Oui, tickets de la même conversation (R31) |
| Q19 | Un message dans plusieurs tickets | Oui, une pastille par ticket (R31) |
| Q20 | Ticket sans conversation | « Nouveau ticket » pour tout rôle qui crée des tickets |
| Q21 | Rôle Intervenant | Tickets de son périmètre, messages liés seulement, statut et commentaires, pas de création |
| Q22 | Charge de l'équipe | Écran superviseur (ses équipes) et admin (toutes) |
| Q23 | Échéance | Date facultative ; « en retard » calculé |
| Q24 | Commentaires de ticket | Fil interne, jamais envoyé (R32) |
| Q25 | Ticket confié à une autre équipe | Toutes les équipes à la création ; le demandeur garde le ticket dans son périmètre |

Des ajustements de la maquette sont prévus plus tard par le responsable du projet ; toute décision nouvelle passe par docs/07.
