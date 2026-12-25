---
title: 'Le tableau de bord montre à chacun ses chiffres, ses tâches, ses conversations et ses demandes'
type: feature
ticket: '9'
created: '2026-12-25'
status: built
baseline_revision: 'e07da01678e6cce9662f215e4b8db0d3678d2e01'
route: full
route_source: auto
risk: medium
review: quick
review_source: pinned
lenses_ran: [quick]
review_loop_iteration: 0
followup_review_recommended: false
context:
  - _bmad-output/initiative-sav-v1/ux-system-sav/DESIGN.md
  - _bmad-output/initiative-sav-v1/ux-system-sav/EXPERIENCE.md
  - _bmad-output/initiative-sav-v1/ux-system-sav/mockups/prototype/index.html
  - _bmad-output/initiative-sav-v1/arch-spine-sav/arch-spine-sav.md
  - docs/03-ecrans-et-parcours.md
  - docs/04-donnees-et-relations.md
warnings: [oversized]
deferred: []
---

<intent-contract>

## Intent

**Traces:** E05-REQ-46, E05-REQ-47, E05-REQ-48, E05-REQ-49, E05-REQ-50, E05-REQ-51, INV-1, INV-5, INV-6, INV-7

**Problem:** The home page shows only an empty « Mes tâches » card. Nobody sees what is waiting, and no list can show what a figure would count.

**Approach:** Four figures and up to three work lists, computed by the queries of the existing lists. Conversations gain two filters and tickets one view, so each figure opens a list with the same total.

## Boundaries & Constraints

**Always:**
- **E05-REQ-46 — Conversations :** Le tableau de bord shall afficher les conversations du périmètre ouvertes, ouvertes sans agent, et ouvertes de priorité urgente (F17).
- **E05-REQ-46 — Tickets :** Le tableau de bord shall afficher les tickets du périmètre aux statuts nouveau, ouvert ou en attente (F17).
- **E05-REQ-46 — Comptés par requête :** L'application shall calculer chaque chiffre avec les scopes des listes, sans valeur stockée (AD-14).
- **E05-REQ-46 — En direct :** WHEN un événement de conversation ou de ticket arrive, le tableau de bord shall recharger ses chiffres et ses listes (AD-5).
- **E05-REQ-47 — Chiffres de l'intervenant :** WHILE l'utilisateur ne peut pas voir les conversations, les chiffres shall être mes tickets ouverts, en retard, urgents, et non affectés de mon équipe.
- **E05-REQ-48 — Lien :** WHEN l'utilisateur clique un chiffre, l'application shall ouvrir la liste filtrée dont le total est ce chiffre.
- **E05-REQ-48 — Filtres de conversations :** La liste des conversations shall accepter les filtres `statut` et `priorite`, combinables et conservés dans l'URL (Q68).
- **E05-REQ-48 — Tout mon périmètre :** La liste des tickets shall proposer sans accès global la vue « Tout mon périmètre », limitée à `Ticket::visibleTo` (Q68).
- **E05-REQ-48 — Valeur inconnue :** IF une valeur de filtre est inconnue, THEN la liste shall l'ignorer sans erreur.
- **E05-REQ-49 — Contenu :** « Mes tâches » shall lister au plus 10 tickets nouveaux, ouverts ou en attente dont l'utilisateur est responsable, avec leur nombre total.
- **E05-REQ-49 — Ordre :** « Mes tâches » shall trier les tickets par retard, puis priorité décroissante, puis échéance la plus proche (Q68).
- **E05-REQ-49 — Aucune tâche :** WHILE l'utilisateur n'a aucun ticket en cours, « Mes tâches » shall afficher « Aucune tâche en cours. ».
- **E05-REQ-50 — Mes conversations :** WHILE l'utilisateur peut répondre, le tableau de bord shall lister au plus 10 conversations ouvertes qui lui sont affectées.
- **E05-REQ-50 — Mes demandes :** Le tableau de bord shall lister au plus 10 tickets en cours créés par l'utilisateur dont il n'est pas le responsable (Q68).
- **E05-REQ-50 — Observateur :** WHILE l'utilisateur est en lecture seule, le tableau de bord shall afficher les chiffres sans les trois listes de travail (Q68).
- **E05-REQ-51 — M'affecter :** WHEN l'utilisateur clique « M'affecter » sur un ticket non affecté de son équipe, l'application shall l'affecter par le service partagé (INV-7).
- **INV-1** permission et périmètre R17 vérifiés côté serveur, jamais un nom de rôle ; **INV-5** dates en UTC, affichées dans `APP_DISPLAY_TIMEZONE` ; **INV-6** tests sur PostgreSQL ; **INV-7** équipe et responsable écrits par le seul service `app/Domain/Assignments`.

**Never:** change existing views and filters (Q44, Q53, Q59), « Tous » (global access only), the navigation counters or `Ticket::overdue()`; copy the overdue rule; charts, periods, statistics; `/charge` and several values in the ticket `priorite` filter (story 10); new tables, routes or assignment code.

## I/O & Edge-Case Matrix

| ID | Scenario | Input / State | Expected Output / Behavior | Error Handling |
|----|----------|--------------|---------------------------|----------------|
| E05-REQ-46 | Figures | items of three teams, one conversation without team, five roles | each figure equals the perimeter count in the database; foreign items not counted | none |
| E05-REQ-47 | Intervenant | 4 tickets in progress, 1 overdue, 2 urgent; 1 free in the team | 4, 1, 2, 1 | none |
| E05-REQ-48 | Links | each figure of each role | total of the opened list = figure | none |
| E05-REQ-48 | Conversation filters | `statut=open&priorite=high,urgent` + team; page 2; a row opened | combined; kept in pagination and row links | none |
| E05-REQ-48 | Unknown values | `statut=inconnu`; `priorite=urgent,x`; arrays | ignored; `urgent` kept; ignored | no error |
| E05-REQ-48 | Contradiction (Q78) | `non_affectees=1&statut=closed` | empty list | none |
| E05-REQ-48 | Ticket views | agent: `vue=perimetre`, `vue=tous`; admin: `vue=perimetre` | all visible tickets; « Mes tickets »; « Tous » (Q78) | none |
| E05-REQ-49 | Order | overdue low, urgent, high, normal due soon, due late, no due date; ties | that order; ties oldest first | none |
| E05-REQ-49 | Limit | 12 tickets; `/?page=2` | 10 rows, total 12; same first rows | none |
| E05-REQ-49, INV-5 | Midnight | due on the 10th; 23:59, then 00:00 Madagascar | overdue on the 11th only | none |
| E05-REQ-50 | Requests | given to Direction; without assignee; self-assigned; resolved | first two only | none |
| E05-REQ-50 | Read only | observer, even as assignee | figures, no list | none |
| E05-REQ-51 | Take | intervenant takes the free ticket | 5 and 0; history written by the service | none |
| E05-REQ-51 | Already taken | a colleague was faster | row gone after the response, nothing written | toast « Ce ticket est déjà affecté à {nom}. » |

</intent-contract>

## Code Map

Load the code tools first, with one call: `ToolSearch` `select:mcp__codebase-memory-mcp__search_graph,mcp__codebase-memory-mcp__trace_path,mcp__codebase-memory-mcp__get_code_snippet` (project `D-LANTIBAN-SAV`). Read a whole file only before editing it.

- `app/Http/Controllers/DashboardController.php` -- sends only `now`; keep it (`DashboardTest`). Share the perimeter as `TicketController::index` does (`ConversationController::PERIMETER_ATTRIBUTE`).
- `app/Domain/Tickets/Queries/ListTickets.php` -- `query()` = view + filters on `visibleTo`, reuse it for every count; `handle()` has the relations rows need; `overdueIds()`. `TicketListFilters::toQuery()` builds the URL. `Unassigned` is already limited to the user's teams without global access.
- `app/Http/Requests/Tickets/TicketListRequest.php` -- `filters(bool $global)`: comma list parsing to copy. `TicketController::index` -- `views`: its `array_filter` removes only the last case today; with two cases it needs `array_values`.
- `app/Domain/Conversations/Queries/{ListConversations,ConversationFilters}.php`, `app/Http/Requests/Conversations/ConversationListRequest.php`, `ConversationPresenter::{row,filters}` -- same roles; `handle()` mixes query, order, `lastMessage` loading and pagination.
- `TicketPresenter::listRow`, `AssignmentRights::canSelfAssignSomeTicket`, `AssignTicketController::self` (returns `back()`) -- reuse unchanged.
- `resources/js/components/tickets/TicketAssignment.vue` -- reuse for « M'affecter » with `can: {assign: false, selfAssign: true}`, `teams: []`; it already shows the refusal and emits `taken`.
- `resources/js/lib/realtime.ts` (`ticketSignalProps`, `fallbackProps`), `composables/useRealtime.ts` (`useFollowedLists`, `useTicketRealtime` accepts a shared scheduler).
- `resources/js/pages/conversations/Index.vue` -- private `filterQuery`, `hasFilter`, `clearFilters`; `lib/ticketList.ts` and `TicketListFilters.vue` (status checkbox menu) are the models.
- `PriorityIndicator`, `TicketStatusBadge`, `formatDueDate`, `formatRelative` -- for rows. `viewDashboard` in the prototype's `app.js` -- layout.
- `tests/Pest.php` -- `conversationPerimeter`, `ticketPerimeter`, `assignmentPerimeter`, `countQueries`, `inertiaGet`, `takeTicket`. `ticketListProps` and `listProps` live in other test files: do not call them.

## Tasks & Acceptance

**Execution:**
- [x] `docs/01`, `03`, `06`, `07` -- Q78 written with this plan -- no rule only in code.
- [x] `app/Domain/Tickets/Enums/TicketListView.php`, `ListTickets.php`, `TicketListRequest.php`, `TicketController.php` -- `Perimeter = 'perimetre'` (« Tout mon périmètre ») before `All`; views offered; then `php artisan enums:export` -- E05-REQ-48.
- [x] `ConversationFilters.php`, `ConversationListRequest.php`, `ListConversations.php`, `ConversationPresenter.php` -- `status`, `priorities`; extract `query()` -- E05-REQ-48.
- [x] `resources/js/{lib/conversationList.ts,types/conversations.ts}`, `ConversationFilters.vue`, `pages/conversations/Index.vue` -- URL functions moved to the lib, two menus -- E05-REQ-48.
- [x] `ListTickets.php`, `ListConversations.php` -- first 10 rows and total, per Design Notes -- E05-REQ-49/50.
- [x] `DashboardController.php` -- props `tiles` and `lists` -- E05-REQ-46/47/50/51.
- [x] `resources/js/{lib/dashboard.ts,types/dashboard.ts}`, `components/dashboard/{MetricTile,DashboardCard,TicketTaskRow}.vue`, `pages/Dashboard.vue` -- screen -- E05-REQ-46 to 51.
- [x] `lib/realtime.ts`, `composables/useRealtime.ts` -- `DASHBOARD_PROPS`, `useDashboardRealtime()` -- E05-REQ-46.
- [x] `tests/Feature/Dashboard/{FiguresTest,WorkListsTest}.php`, `tests/Feature/Conversations/ConversationListFiltersTest.php`, `lib/{dashboard,conversationList}.test.ts` -- every matrix row, the ticket « Verify » as one test, and the same query count for 3 and 30 items.
- [x] Existing tests whose expected value changes, and only that value: `TicketListViewsTest.php` (views of the other roles), `ConversationListTest.php` (`filters` props), `ticketList.test.ts` (labels), `realtime.test.ts` (`fallbackProps('Dashboard')`).

**Acceptance Criteria:**
- E05-REQ-46: WHEN a burst of conversation and ticket events arrives, the dashboard shall make one partial reload of `tiles`, `lists` and `navigation`.
- E05-REQ-46: WHILE the connection is lost, the dashboard shall reload the same props every 30 seconds.
- E05-REQ-48: WHILE a conversation status or priority filter is active, « Effacer les filtres » shall be shown and shall clear it.
- E05-REQ-50: WHILE the user cannot reply, « Mes conversations » shall be absent.
- E05-REQ-51: WHILE the user can view conversations, « Non affectés dans mon équipe » shall be absent (Q78).
- E05-REQ-51: WHEN a ticket is taken, the focus shall move to the title of « Non affectés dans mon équipe ».

## Implementation Notes

- Focus après « M'affecter » : `TicketAssignment` émet `taken` dans `onSuccess`, après le remplacement des props ; la ligne est alors démontée et Vue ignore l'événement. `Dashboard.vue` retient donc le ticket au clic et déplace le focus quand sa ligne disparaît (`takenTicketLeft`). `TicketAssignment` est inchangé.
- Un test existant de plus que la liste des tâches : `ConversationAccessTest` (« keeps the filter URL keys of PHP and of the page in step ») lit désormais `lib/conversationList.ts`, où les clés ont été déplacées, et vérifie aussi `statut` et `priorite`.
- Contrôles manuels au navigateur faits après la relecture (comptes jetables, désactivés ensuite) : liens des chiffres, filtres, « M'affecter » au clavier avec le focus sur le titre de la carte, observateur, direct, thèmes, fenêtre étroite. Seul défaut : le numéro de ticket se coupait en deux à côté d'un long titre ; corrigé dans `TicketTaskRow.vue`.

## Plan Change Log

## Review Triage Log

### 2026-12-25 — Review pass
- verdicts: 3 findings — high 0, medium 0, low 3, false 0, maybe-false 0
- findings:
  - `[low]` `[patch]` « Effacer les filtres » laissait la copie locale des filtres intacte : une puce cliquée avant la réponse les ramenait — `ConversationFilters.vue` remet la copie à zéro avant d'annoncer l'effacement. Le bouton de la liste vide (`Index.vue`) garde la même fenêtre, noté en risque résiduel.
  - `[low]` `[reject]` `takenId` reste armé si « M'affecter » échoue sans retirer la ligne — il faut un échec réseau puis la prise du ticket par un collègue, pour un simple déplacement du focus vers le titre de la carte ; le corriger ajoute une garde sur la fin de la visite.
  - `[low]` `[reject]` Contrôles au navigateur non faits (focus, direct) — aucun défaut de code ; ils ont été faits après la relecture et passent (voir Implementation Notes).

## Design Notes

- **One source:** each tile is a filters object; its count is `query(...)->count()` and its link `route(..., $filters->toQuery())`. Never write a URL or a condition by hand.

| Tile key | Filters |
|---|---|
| `openConversations`, `unassignedConversations`, `urgentConversations` | status open; `unassigned`; status open + urgent |
| `openTickets` | `All` with `tickets.view_all`, else `Perimeter`; `TicketStatus::open()` |
| `myOpenTickets`, `myOverdueTickets`, `myUrgentTickets`, `teamUnassignedTickets` | `Mine`, `Mine` + overdue, `Mine` + urgent, `Unassigned`; all with `TicketStatus::open()` |

- **Props:** `tiles: {key, count, url}[]`; `lists: null` when read only, else `{tasks, conversations, requests, unassigned}`, each `{total, url, rows}` or `null` when absent. `unassigned` also carries `canSelfAssign`. Both props are closures.
- **Conditions:** tiles and `unassigned` depend on `conversations.view`, `conversations` on `messages.reply`; read only = neither `messages.reply` nor `tickets.change_status`.
- **Ticket order**, for the three ticket lists: overdue, priority, `due_at` ascending nulls last, `created_at`, `id`. Overdue is `tickets.id in (<subquery visibleTo + overdue()>)`, so the rule stays in the scope (AD-15). Priority rank comes from the order of `TicketPriority::cases()`.
- « Mes demandes » = view `Requested` + open statuses, and assignee null or another user. A bare `!=` would lose the nulls. Its link has the view and statuses only (Q78).
- Use `limit(10)` and a separate count, not `paginate()`, which would read `?page` from the dashboard URL.
- Tile labels, empty texts, « Tout voir » and the read-only card: Q78 §4-5, in `lib/dashboard.ts`. Overdue and urgent tiles turn red only above zero, with the label unchanged.
- Conversation menus: « Tous les statuts » (single choice), « Priorité » / « Priorité (2) » (checkboxes).

## Verification

**Commands** (never two processes on `sav_test` at once: (1) uses its own databases, (2) uses `sav_test`; skip no part):
- `docker compose exec -T app vendor/bin/pest tests/Feature/Dashboard tests/Feature/Conversations/ConversationListFiltersTest.php` -- expected: green, during development.
- (1) `docker compose exec -T app vendor/bin/pest --parallel --processes=3 tests/Feature` -- expected: a `Tests:` total is printed; only tests of the files in (3) may fail.
- (2) at the same time as (1), in one process: `docker compose exec -T app sh -c "vendor/bin/pest tests/Arch && vendor/bin/pest tests/Unit"` -- expected: green.
- (3) after (1) and (2): `docker compose exec -T app vendor/bin/pest tests/Feature/Auth/AuthenticationTest.php tests/Feature/Admin/ActivationTest.php tests/Feature/Admin/PasswordsTest.php tests/Feature/ConfigTest.php` -- expected: green.
- `docker compose exec -T app npm test` -- expected: green.
- `docker compose exec -T app vendor/bin/pint --test`, `… vendor/bin/phpstan analyse --no-progress`, `… npx eslint .`, `… npx vue-tsc --noEmit`, `… npm run build` -- expected: clean.

**Manual checks** (browser, test accounts):
- Agent: click the four figures, compare the totals; reload a filtered conversation list; clear the filters.
- Intervenant: « M'affecter » by keyboard; figures change, focus stays in the card. Observer: figures and « Lecture seule ».
- Two sessions: close a conversation in one; the other dashboard updates without reload. Check light and dark themes, and a narrow window.

## Auto Run Result

Status: built

Tableau de bord (E05-REQ-46 à 51) : quatre chiffres menant chacun à la liste qui compte les mêmes éléments, « Mes tâches », « Mes conversations », « Mes demandes », « Non affectés dans mon équipe » avec « M'affecter », mise à jour en direct.

- Fichiers : `DashboardController` (props `tiles`, `lists`) ; requêtes, filtres et requêtes HTTP des listes (filtres `statut` et `priorite` des conversations, vue `perimetre` des tickets) ; `Dashboard.vue`, `components/dashboard/`, `lib/dashboard.ts`, `lib/conversationList.ts` ; temps réel (`DASHBOARD_PROPS`) ; docs 01, 03, 06, 07 (Q78) ; tests `tests/Feature/Dashboard`, `ConversationListFiltersTest`, `dashboard.test.ts`, `conversationList.test.ts`. Aucune migration.
- Relecture : quick (Opus), 3 constats, tous bas : 1 corrigé (filtres effacés qui revenaient), 2 rejetés (voir Review Triage Log). Aucun différé.
- Relecture de suivi : non recommandée (corrigés : high 0, medium 0, low 1).
- Vérification, après les corrections : 2 021 tests Feature sur 3 processus, plus 4 qui ne passent qu'en série (29 tests des 4 fichiers verts) ; Arch 83, Unit 36, JS 230 ; pint, phpstan, eslint, vue-tsc, build propres.
- Navigateur (comptes jetables) : chiffres égaux aux listes pour l'agent, filtres rechargés puis effacés, « M'affecter » au clavier avec focus sur le titre de la carte, observateur sans listes, direct, thèmes, 800 et 400 px (iframes). Numéro de ticket coupé en deux : corrigé ensuite, non revu à l'écran.
- Non vérifié au navigateur : liens des chiffres de l'intervenant et toast « déjà affecté » (couverts par les tests).
- Risque résiduel : le bouton « Effacer les filtres » de la liste vide des conversations ne remet pas à zéro la copie locale des menus ; un clic avant la réponse du serveur ramène les anciens filtres.
- Déploiement : rien à migrer.
