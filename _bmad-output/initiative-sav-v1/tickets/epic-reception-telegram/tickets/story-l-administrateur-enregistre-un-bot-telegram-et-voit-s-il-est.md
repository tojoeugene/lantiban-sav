---
id: 1
type: story
title: "L'administrateur enregistre un bot Telegram et voit s'il est opérationnel"
parent: epic-reception-telegram
covers: [E02-REQ-01, E02-REQ-02, E02-REQ-03, E02-REQ-04, E02-REQ-05, E02-REQ-06, E02-REQ-07, E02-REQ-08, E02-REQ-18]
invariants: [INV-1, INV-4, INV-6]
context: [_bmad-output/initiative-sav-v1/ux-system-sav/DESIGN.md, _bmad-output/initiative-sav-v1/ux-system-sav/EXPERIENCE.md, _bmad-output/initiative-sav-v1/ux-system-sav/mockups/prototype/index.html, _bmad-output/initiative-sav-v1/arch-spine-sav/arch-spine-sav.md]
after: ['1.2']
refined: true
hitl: false
risk: high
---

# L'administrateur enregistre un bot Telegram et voit s'il est opérationnel

## Description

L'administrateur ajoute un bot avec son token et son équipe par défaut, le renomme, remplace son token et vérifie sa connexion ; le token est chiffré et jamais réaffiché. Le client Telegram unique (AD-6), le faux client HTTP et les premières fixtures JSON naissent ici et servent aux stories suivantes.

## Requirements

- **E02-REQ-01 — Ajouter un bot :** WHEN un administrateur ajoute un bot avec nom d'affichage, token et équipe par défaut, l'application shall vérifier le token auprès de Telegram (`getMe`).
- **E02-REQ-01 — Identité Telegram :** WHEN Telegram accepte le token, l'application shall enregistrer le bot avec l'identifiant numérique et le nom d'utilisateur renvoyés par Telegram.
- **E02-REQ-01 — Équipe obligatoire :** IF le nom d'affichage, le token ou l'équipe par défaut manque, THEN l'application shall refuser l'enregistrement avec un message sous le champ.
- **E02-REQ-01 — Plusieurs bots :** L'application shall permettre d'enregistrer plusieurs bots, chacun avec sa propre équipe par défaut (R23, R26).
- **E02-REQ-02 — Token refusé :** IF Telegram refuse le token saisi, THEN l'application shall refuser l'enregistrement avec « Token refusé par Telegram » sous le champ du token.
- **E02-REQ-03 — Token chiffré :** L'application shall enregistrer le token et le secret webhook chiffrés en base.
- **E02-REQ-03 — Jamais réaffiché :** L'application shall ne jamais envoyer le token ni le secret webhook à l'interface, même masqués.
- **E02-REQ-03 — Date d'enregistrement :** WHILE un token est enregistré, l'écran des bots shall afficher « Token enregistré le {date}. Il n'est jamais réaffiché. »
- **E02-REQ-03 — Jamais journalisé :** IF un appel à Telegram échoue, THEN le client Telegram shall lever une erreur sans l'URL de la Bot API ni le token.
- **E02-REQ-04 — Renommer :** WHEN un administrateur modifie le nom d'affichage d'un bot, l'application shall enregistrer le nouveau nom.
- **E02-REQ-04 — Équipe par défaut :** WHEN un administrateur change l'équipe par défaut d'un bot, l'application shall enregistrer la nouvelle équipe pour les conversations créées ensuite.
- **E02-REQ-04 — Remplacer le token :** WHEN un administrateur remplace le token par un token accepté par Telegram, l'application shall remplacer immédiatement l'ancien token.
- **E02-REQ-04 — Remplacement refusé :** IF Telegram refuse le nouveau token, THEN l'application shall garder l'ancien token et afficher « Token refusé par Telegram ».
- **E02-REQ-05 — Bot déjà enregistré :** IF le token ajouté appartient à un bot déjà enregistré, THEN l'application shall refuser l'ajout avec un message sous le champ du token.
- **E02-REQ-05 — Autre bot :** IF le token de remplacement appartient à un autre bot Telegram, THEN l'application shall refuser le remplacement avec un message sous le champ du token.
- **E02-REQ-06 — Webhook déclaré :** WHEN un bot est ajouté ou son token remplacé, l'application shall déclarer à Telegram (`setWebhook`) l'adresse webhook propre à ce bot.
- **E02-REQ-06 — Secret aléatoire :** WHEN l'application déclare un webhook, elle shall générer un nouveau secret aléatoire et le transmettre à Telegram comme `secret_token`.
- **E02-REQ-07 — Opérationnel :** WHEN la vérification trouve le token accepté et le webhook sans erreur, l'écran shall afficher « Connecté · webhook actif ».
- **E02-REQ-07 — Webhook en erreur :** IF Telegram signale une erreur de livraison au webhook, THEN l'écran shall afficher « Webhook non joignable depuis Telegram » avec l'heure du dernier essai.
- **E02-REQ-07 — Token révoqué :** IF Telegram refuse le token lors d'une vérification, THEN l'écran shall afficher « Token refusé par Telegram ».
- **E02-REQ-07 — État conservé :** WHEN une vérification se termine, l'application shall enregistrer son résultat comme état du bot, affiché à la prochaine ouverture de l'écran.
- **E02-REQ-08 — Permission :** L'écran et les actions des bots shall exiger la permission `bots.manage`, jamais un nom de rôle.
- **E02-REQ-08 — Accès refusé :** IF un utilisateur sans `bots.manage` demande l'écran ou une action des bots, THEN l'application shall répondre 403 sans rien modifier.
- **E02-REQ-08 — Navigation :** L'application shall afficher l'entrée « Bots Telegram » du groupe Administration seulement aux utilisateurs qui ont `bots.manage`.
- **E02-REQ-18 — Fixtures :** Les réponses Telegram simulées (`getMe` accepté et refusé, `setWebhook`, `getWebhookInfo`) shall être des fichiers JSON dans `tests/Fixtures/telegram/`.
- **E02-REQ-18 — Aucune requête réelle :** IF un test émet une requête HTTP non simulée, THEN la suite de tests shall échouer (`Http::preventStrayRequests()`).

## Invariants & Boundaries

- Binding invariants: `INV-1` (permission `bots.manage`, jamais un nom de rôle), `INV-4` (token et secret jamais affichés, journalisés ni renvoyés), `INV-6` (tests sur PostgreSQL).
- Must not change: la table rôle → permissions de la story 1.2 ; seule l'entrée de navigation s'ajoute.
- Hors story: réception des updates et route webhook (story 2) ; suppression d'un bot (absente de docs/03 §7).

## Verification

| Case / ID | Input / Condition | Expected Observable Output | Check Method |
| --- | --- | --- | --- |
| E02-REQ-01 | Admin ajoute « Lantiban SAV », token accepté (fixture `getMe`), équipe Support | Bot enregistré avec identifiant et @nom Telegram, équipe Support | Test Pest (feature) |
| E02-REQ-01 | Admin ajoute un second bot avec l'équipe Logistique | Deux bots, chacun son équipe par défaut | Test Pest (feature) |
| E02-REQ-01 | Équipe par défaut absente | Refus, message sous le champ, aucun appel Telegram | Test Pest (négatif) |
| E02-REQ-02 | Token refusé (fixture `getMe` 401) | Refus, « Token refusé par Telegram » sous le champ, aucun bot créé | Test Pest (négatif) |
| E02-REQ-03 | Lecture brute de la ligne en base après ajout | La colonne ne contient pas le token en clair | Test Pest (base) |
| E02-REQ-03 | Props Inertia et HTML de `/admin/bots` | Ni token ni secret ; « Token enregistré le … » présent | Test Pest (props) + contrôle visuel |
| E02-REQ-03 | Erreur réseau ou 500 simulée pendant un appel Telegram | Erreur levée et journal sans URL de la Bot API ni token | Test Pest (journal simulé) |
| E02-REQ-04 | Renommage, changement d'équipe, remplacement de token accepté | Changements enregistrés ; ancien token remplacé | Test Pest (feature) |
| E02-REQ-04 | Remplacement par un token refusé | Ancien token conservé, message « Token refusé par Telegram » | Test Pest (négatif) |
| E02-REQ-05 | Ajout du même bot deux fois ; remplacement par le token d'un autre bot | Refus avec message sous le champ, rien ne change | Test Pest (négatif) |
| E02-REQ-06 | Ajout puis remplacement du token | `setWebhook` appelé avec l'adresse du bot et un secret différent à chaque fois | Test Pest (`Http::assertSent`) |
| E02-REQ-07 | Vérification : `getWebhookInfo` sans erreur ; avec `last_error_date` ; `getMe` 401 | Les trois états affichés et enregistrés | Test Pest (dataset) |
| E02-REQ-08 | Superviseur, agent, intervenant, observateur appellent chaque route des bots en GET et POST/PUT | 403, aucune donnée modifiée | Test Pest (négatif, dataset) |
| E02-REQ-08 | Connexion en agent puis en admin | « Bots Telegram » visible seulement pour l'admin | Test Pest des props Inertia |
| E02-REQ-18 | Requête HTTP non simulée dans un test | Le test échoue | Test Pest (garde-fou) |

Verify: sur `/admin/bots`, l'administrateur ajoute un bot avec un token accepté par le faux Telegram et l'équipe Support : le bot apparaît « Connecté · webhook actif » et le token n'est visible ni dans la page ni dans les journaux ; un token refusé affiche « Token refusé par Telegram » ; un agent reçoit 403.

## References

- parent — _bmad-output/initiative-sav-v1/tickets/epic-reception-telegram/epic-reception-telegram.md, section Requirements
- spec — docs/01-besoins-et-acceptation.md, section F03
- spec — docs/02-regles-metier.md, sections R17, R23 et R26
- spec — docs/03-ecrans-et-parcours.md, section 7 Configuration Telegram
- spec — docs/04-donnees-et-relations.md, section Bots et données Telegram (`telegram_bots`)
- spec — docs/05-architecture-et-deploiement.md, sections 9 Variables de configuration et 10 Sécurité
- spec — docs/07-questions-ouvertes.md, Q02, Q07
- architecture — _bmad-output/initiative-sav-v1/arch-spine-sav/arch-spine-sav.md (AD-6, AD-10, AD-11 ; conventions Secrets en base et Journaux)
- design — _bmad-output/initiative-sav-v1/ux-system-sav/DESIGN.md
- design — _bmad-output/initiative-sav-v1/ux-system-sav/EXPERIENCE.md#information-architecture
- design — _bmad-output/initiative-sav-v1/ux-system-sav/EXPERIENCE.md#component-patterns
- design — _bmad-output/initiative-sav-v1/ux-system-sav/EXPERIENCE.md#state-patterns
- design — _bmad-output/initiative-sav-v1/ux-system-sav/mockups/prototype/index.html (écran #/admin/bots)

## Notes

- Assumption: docs/05 §9 prévoit « URL et secret webhook Telegram » en configuration ; le secret est propre à chaque bot (`telegram_bots.webhook_secret`, docs/04), et la configuration ne porte que l'adresse publique de base du webhook. À confirmer au plan.
- Assumption: en développement, l'adresse n'est pas en HTTPS et Telegram refuse `setWebhook` ; le bot est quand même enregistré et l'écran affiche « Webhook non configuré », la réception passant par `telegram:poll` (story 2). À confirmer au plan.
- Assumption: le client Telegram ajoute `getWebhookInfo` à la liste d'AD-6, car « Vérifier la connexion » et la maquette affichent l'état du webhook.
- Assumption: l'état du bot (`telegram_bots.status`, docs/04) est une enum PHP exportée en TypeScript (AD-11), avec les états de la maquette plus « Webhook non configuré ».
- Assumption: docs/04 n'a pas de date d'enregistrement du token ; une colonne nullable de `telegram_bots` la porte, pour « Token enregistré le {date} ». À confirmer au plan.
- Assumption: retirer la mention « (TODO Lot 2) » des fixtures dans AGENTS.md une fois `tests/Fixtures/telegram/` créé.
- Risque élevé (INV-4) : en plus des critères, relire le diff pour toute écriture de `$bot->token`, de l'URL `api.telegram.org/bot…` ou d'un payload dans un `Log::`, une exception ou une prop Inertia.
