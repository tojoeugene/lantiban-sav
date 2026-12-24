---
id: 8
type: story
title: "Un agent insère une réponse prédéfinie, l'ajuste puis l'envoie"
parent: epic-organisation-du-travail
covers: [E05-REQ-42, E05-REQ-43, E05-REQ-44, E05-REQ-45]
invariants: [INV-1, INV-3, INV-6]
context: [_bmad-output/initiative-sav-v1/ux-system-sav/DESIGN.md, _bmad-output/initiative-sav-v1/ux-system-sav/EXPERIENCE.md, _bmad-output/initiative-sav-v1/ux-system-sav/mockups/prototype/index.html, _bmad-output/initiative-sav-v1/arch-spine-sav/arch-spine-sav.md, docs/03-ecrans-et-parcours.md, docs/04-donnees-et-relations.md]
after: [7]
refined: true
hitl: false
risk: low
---

# Un agent insère une réponse prédéfinie, l'ajuste puis l'envoie

## Description

Administrateurs et superviseurs gèrent dans `/admin/reponses` des textes partagés par toute l'entreprise ; dans le composeur, l'agent en choisit un, le modifie et l'envoie lui-même.

## Requirements

- **E05-REQ-42 — Écran :** WHILE l'utilisateur peut gérer les réponses prédéfinies, l'application shall proposer `/admin/reponses`, avec titres et textes triés par titre.
- **E05-REQ-42 — Créer et modifier :** WHEN une réponse valide est enregistrée, l'application shall conserver titre, texte et dernier auteur.
- **E05-REQ-42 — Supprimer :** WHEN la suppression est confirmée, l'application shall supprimer la réponse prédéfinie sans toucher aux messages déjà envoyés.
- **E05-REQ-43 — Titre :** IF le titre est vide ou dépasse 100 caractères, THEN l'application shall refuser l'enregistrement avec un message sous le champ (Q67).
- **E05-REQ-43 — Texte :** IF le texte est vide ou dépasse 4 096 caractères, THEN l'application shall refuser l'enregistrement avec un message sous le champ (Q67).
- **E05-REQ-44 — Sans droit :** IF l'utilisateur n'a pas la permission de gérer les réponses, THEN l'application shall répondre 403 sans rien modifier.
- **E05-REQ-45 — Choisir :** WHILE l'utilisateur peut répondre, l'onglet « Répondre sur Telegram » shall proposer « Réponses prédéfinies », filtrables par titre et texte.
- **E05-REQ-45 — Insérer :** WHEN une réponse est choisie, le composeur shall insérer son texte à l'endroit du curseur, sans effacer la saisie (Q67).
- **E05-REQ-45 — Aucun envoi :** WHEN une réponse est choisie, l'application shall n'enregistrer aucun message et ne lancer aucun envoi.
- **E05-REQ-45 — Aucune réponse :** WHILE aucune réponse ne correspond, le menu shall afficher « Aucune réponse prédéfinie. ».
- **E05-REQ-45 — Pas dans une note :** L'onglet « Note interne » shall ne pas proposer les réponses prédéfinies (Q67).

## Invariants & Boundaries

- Binding invariants: `INV-1` (permission et périmètre R17 vérifiés côté serveur, jamais un nom de rôle), `INV-3` (réponse `pending` jusqu'à la réponse de Telegram), `INV-6` (tests sur PostgreSQL).
- Must not change: l'envoi d'une réponse, ses limites et ses statuts (Q41, Q45, Q48) ; le brouillon propre à chaque onglet (Q46) ; les mentions déjà saisies (story 6).
- Hors story: variables ou champs automatiques dans un texte, réponses personnelles, catégories (hors F16).

## Verification

| Case / ID | Input / Condition | Expected Observable Output | Check Method |
| --- | --- | --- | --- |
| E05-REQ-42, E05-REQ-43 | Superviseur crée, modifie puis supprime ; titre vide ; texte de 4 097 caractères | Enregistré avec son auteur, puis supprimé ; refus sous le champ | Test Pest |
| E05-REQ-44 | Agent, intervenant et observateur sur `/admin/reponses` | 403 ; entrée de navigation absente | Test Pest (dataset R17) |
| E05-REQ-45 | Saisie « Bonjour, » puis choix d'une réponse | Texte ajouté au curseur, saisie gardée, champ actif, aucun message ni job | Test JS + test Pest |
| E05-REQ-45 | Texte inséré puis modifié et envoyé | La réponse envoyée porte le texte modifié | Test Pest |
| E05-REQ-45 | Filtre sans résultat ; onglet « Note interne » ; observateur | « Aucune réponse prédéfinie. » ; bouton absent ; composeur absent | Test JS |

Verify: le test choisit une réponse prédéfinie : le texte arrive dans le champ sans créer de message ; l'agent le modifie et l'envoie ; un agent reçoit 403 sur l'écran de gestion.

## References

- parent — _bmad-output/initiative-sav-v1/tickets/epic-organisation-du-travail/epic-organisation-du-travail.md, section Requirements
- spec — docs/01-besoins-et-acceptation.md, F07 et F16
- spec — docs/02-regles-metier.md, R10 et R17
- spec — docs/03-ecrans-et-parcours.md, sections 3.2 Détail et 9 Réponses prédéfinies, parcours P01
- spec — docs/06-plan-de-realisation-et-tests.md, Lot 5 et section 2 Tests fonctionnels obligatoires
- spec — docs/07-questions-ouvertes.md, Q14, Q46, Q67
- design — _bmad-output/initiative-sav-v1/ux-system-sav/DESIGN.md
- design — _bmad-output/initiative-sav-v1/ux-system-sav/EXPERIENCE.md#component-patterns
- design — _bmad-output/initiative-sav-v1/ux-system-sav/EXPERIENCE.md#key-flows
- design — _bmad-output/initiative-sav-v1/ux-system-sav/mockups/prototype/index.html (écran #/admin/reponses et menu du composeur)
- architecture — _bmad-output/initiative-sav-v1/arch-spine-sav/arch-spine-sav.md (AD-1, AD-3, AD-8)

## Notes

- Assumption: Q67 (docs/07, à confirmer) — limites, tri, insertion au curseur, onglet concerné.
