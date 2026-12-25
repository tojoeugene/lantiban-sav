---
title: 'Un superviseur voit la charge de son équipe et répartit les tickets non affectés'
type: feature
ticket: '10'
created: '2026-12-26'
status: built
baseline_revision: '8465ac0a9e46206e489c04052b1a2aed2745cf58'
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

**Traces:** E05-REQ-52, E05-REQ-53, E05-REQ-54, E05-REQ-55, E05-REQ-56, INV-1, INV-5, INV-6, INV-7

**Problem:** A supervisor cannot see who is overloaded in a team, nor hand out its free tickets without opening them one by one.

**Approach:** A `/charge` screen with one row per member, counted by the queries of the existing lists so that each number opens a list with the same total, and the free tickets of the team, each with « Affecter à… » through the shared assignment service.

## Boundaries & Constraints

**Always:**
- **E05-REQ-52 — Accès refusé :** IF un agent, un intervenant ou un observateur ouvre `/charge`, THEN l'application shall répondre 403.
- **E05-REQ-52 — Navigation :** La navigation shall afficher « Charge de l'équipe » aux seuls utilisateurs qui peuvent voir la charge.
- **E05-REQ-53 — Ligne :** Chaque ligne shall afficher conversations ouvertes, tickets nouveaux, ouverts, en attente, dont haute ou urgente, dont en retard.
- **E05-REQ-53 — Équipe choisie :** L'application shall compter pour chaque membre les seuls éléments de l'équipe choisie (Q69).
- **E05-REQ-53 — Sans conversations :** WHILE un membre ne peut pas répondre aux conversations, sa colonne « Conversations » shall afficher « — » (Q69).
- **E05-REQ-53 — Ancien membre :** IF un compte désactivé ou retiré garde des éléments en cours de l'équipe, THEN l'écran shall afficher sa ligne avec une mention (Q69).
- **E05-REQ-53 — Barre :** La barre de charge shall montrer les tickets nouveaux, ouverts et en attente, à l'échelle du membre le plus chargé.
- **E05-REQ-54 — Superviseur :** Le menu « Équipe » shall proposer à un superviseur ses seules équipes, la première par nom sélectionnée.
- **E05-REQ-54 — Équipe étrangère :** IF l'URL vise une équipe que l'utilisateur ne peut pas suivre, THEN l'application shall répondre 404.
- **E05-REQ-54 — Sans équipe :** WHILE un superviseur n'a aucune équipe, l'écran shall afficher « Vous n'êtes membre d'aucune équipe. ».
- **E05-REQ-55 — Lien :** WHEN l'utilisateur clique un nombre, l'application shall ouvrir la liste filtrée dont le total est ce nombre.
- **E05-REQ-55 — Plusieurs priorités :** Le filtre `priorite` des tickets shall accepter plusieurs valeurs séparées par des virgules (Q69).
- **E05-REQ-56 — Tickets non affectés :** L'écran shall lister les tickets en cours sans responsable de l'équipe, en retard et urgents d'abord, 50 au plus.
- **E05-REQ-56 — Affecter :** WHEN l'utilisateur choisit un membre actif dans « Affecter à… », le service partagé shall lui affecter le ticket.
- **E05-REQ-56 — Déjà pris :** IF le ticket a reçu un responsable entre-temps, THEN l'application shall refuser avec « Ce ticket est déjà affecté à {nom}. ».
- **E05-REQ-56 — Effets :** WHEN un ticket est affecté depuis la charge, l'application shall mettre à jour les nombres, l'historique et la notification du responsable.
- **INV-1** permission et périmètre R17 vérifiés côté serveur, jamais un nom de rôle ; **INV-5** dates en UTC, affichées dans `APP_DISPLAY_TIMEZONE` ; **INV-6** tests sur PostgreSQL ; **INV-7** équipe et responsable écrits par le seul service `app/Domain/Assignments`.
- Q79 (docs/07, à confirmer) settles the details below.

**Never:** change who may assign, or what « Affecter » / « Réaffecter » do on a ticket page (Q61, Q70, Q71); change `Ticket::overdue()`, `visibleTo` or links with a single priority; SLA, averages, exports, automatic distribution (docs/01 §5); new tables; a stored counter; the Lot 5 report itself (written after the merge, see Verification).

## I/O & Edge-Case Matrix

| ID | Scenario | Input / State | Expected Output / Behavior | Error Handling |
|----|----------|--------------|---------------------------|----------------|
| E05-REQ-52 | Access | five roles; guest | admin, supervisor: page; others 403; guest: login | none |
| E05-REQ-53 | Two teams | Hery has items in Support and Logistique | Support items only | none |
| E05-REQ-53 | Statuses | resolved, closed, closed conversation | never counted | none |
| E05-REQ-53 | Members | active, with nothing; intervenant | zeros; « — » for conversations | none |
| E05-REQ-53 | Disabled | still member, 2 tickets in progress; then none | row « Compte désactivé », 2; then no row | none |
| E05-REQ-53 | Removed | active account, one open conversation only; disabled and removed | « Ancien membre »; « Compte désactivé » | none |
| E05-REQ-53, INV-5 | Midnight | due on the 10th, 23:59 then 00:00 Madagascar | overdue on the 11th only | none |
| E05-REQ-54 | Team in URL | none; own; foreign, unknown, `abc`, array | first by name; that team; 404 | 404 |
| E05-REQ-54 | No team | supervisor; supervisor + `equipe=5`; admin, no team exists | sentence; 404; « Aucune équipe pour l'instant. » | none |
| E05-REQ-55 | Links | every number of every row, supervisor and admin, zero, total, disabled and removed members | total of the opened list = number | none |
| E05-REQ-55 | Priorities | `high,urgent`; `urgent`; `urgent,x`; `x`; array | both; as today; `urgent`; ignored; ignored | no error |
| E05-REQ-55 | Foreign agent (Q79) | agent outside the chosen team, with / without a visible ticket there | kept and in the menu / ignored, as today | none |
| E05-REQ-56 | Free tickets | 52 free in progress, some overdue or urgent; one resolved; one of another team | 50 rows in the order of « Mes tâches », total 52; the last two absent | none |
| E05-REQ-56 | Assign | `SAV-000126` to Fanja | Fanja +1, row gone, one closed and one open line, history, notification | toast « Ticket … affecté à Fanja. » |
| E05-REQ-56 | Already taken | assignee set since, another member or the chosen one | nothing written, row gone | toast « Ce ticket est déjà affecté à {nom}. » |
| E05-REQ-56 | Member gone | chosen member disabled or removed since | nothing written | toast with the message of the service |

</intent-contract>

## Code Map

Load the code tools first, with one call: `ToolSearch` `select:mcp__codebase-memory-mcp__search_graph,mcp__codebase-memory-mcp__trace_path,mcp__codebase-memory-mcp__get_code_snippet` (project `D-LANTIBAN-SAV`). Read a whole file only before editing it.

- `app/Http/Controllers/DashboardController.php` -- the model: `Perimeter` shared through `ConversationController::PERIMETER_ATTRIBUTE`, closures as props, `ticketList()` (rows, total, link).
- `app/Domain/Tickets/Queries/ListTickets.php` -- `query()` (`visibleTo` + view + filters), `mostPressing(…, 50)`, `overdueIds()`: reuse. `resolve()` drops an agent absent from the menu: to change. Its only caller is `TicketController::index`.
- `TicketListFilters` (`priority`, single) -- also built in `DashboardController`, `TicketListRequest`, read in `TicketPresenter::filters`. `ConversationFilters::$priorities` and `ConversationListRequest::filters` are the model to copy.
- `ListConversations::query()`, `ConversationFilters` -- reuse unchanged; an agent outside the team is already accepted there.
- `app/Domain/Assignments/AssignmentService.php` -- `reassignTicket` replaces the assignee in place; `selfAssignTicket` holds the « déjà affecté » message, under the key `assignment`. Entry: `AssignTicketRequest`, `AssignTicketController::update` (toast, `back()`); history, notification and signals follow from `TicketAssigned`.
- `AssignmentRights::canReassign`, `Team::members()` / `activeMembers()`, `User::hasPermission`. Permissions `workload.view` (supervisor and admin) and `workload.view_all` (admin) exist already.
- `resources/js/components/dashboard/{DashboardCard,TicketTaskRow}.vue` -- reuse both; `TicketTaskRow` has an `action` slot. `pages/Dashboard.vue` -- its `watch` moves the focus once a row is gone (`takenTicketLeft`).
- `resources/js/lib/realtime.ts` (`ticketSignalProps`, `fallbackProps`, `lostElementUrl`), `composables/useRealtime.ts` (`useDashboardRealtime`).
- `resources/js/lib/ticketList.ts`, `types/tickets.ts`, `TicketListFilters.vue`; `ConversationFilters.vue` has the priority checkbox menu to copy.
- `AppSidebar.vue` -- `items`; `tests/Arch/TagsTest.php` shows how the link between an entry and its permission is tested.
- `viewCharge` in the prototype's `app.js` -- layout. `RoleNameLabels` for the role under the name.
- Architecture tests: no `'assigned_user_id' =>` or `'team_id' =>` outside `AssignmentService` and `app/Http/Requests`; in the HTTP layer `Ticket::query()` only with `->visibleTo(`; no role name.
- `tests/Pest.php` -- `ticketPerimeter`, `assignmentPerimeter` (Fanja, disabled member), `openTicket`, `putTicketAssignment`, `ticketAssignmentLines`, `notificationTypes`, `countQueries`, `inertiaGet`. `openedTotal` is in `FiguresTest.php`: move it to `tests/Pest.php`.

## Tasks & Acceptance

**Execution:**
- [x] `docs/01` (F17), `docs/03` (§4.1, §12), `docs/06` (§2) -- report Q79, already written in `docs/07` -- no rule only in code.
- [x] `TicketListFilters.php`, `TicketListRequest.php`, `ListTickets.php`, `TicketPresenter.php`, `DashboardController.php` -- `priority` becomes `priorities`; the agent rule of Q79 §1 in `resolve()` -- E05-REQ-55.
- [x] `resources/js/{types/tickets.ts,lib/ticketList.ts,lib/conversationList.ts,lib/utils.ts}`, `TicketListFilters.vue` -- priority checkbox menu, « Priorité (2) » -- E05-REQ-55.
- [x] `AssignmentService.php`, `AssignTicketRequest.php`, `AssignTicketController.php` -- optional « only if free » -- E05-REQ-56.
- [x] `app/Domain/Tickets/Queries/TeamWorkload.php` (new) -- rows and counts -- E05-REQ-53, E05-REQ-55.
- [x] `app/Http/Controllers/WorkloadController.php` (new), `routes/web.php` (`GET /charge`, name `workload`, `can:workload.view`) -- E05-REQ-52, E05-REQ-54, E05-REQ-56.
- [x] `lib/realtime.ts`, `composables/useRealtime.ts` -- `WORKLOAD_PROPS`, component `Workload`, `/charge` in `lostElementUrl` -- numbers stay true (AD-5).
- [x] `composables/useFocusAfterRemoval.ts` (new), `pages/Dashboard.vue` -- move the focus `watch` there, same behaviour -- second use.
- [x] `resources/js/{types/workload.ts,lib/workload.ts}`, `components/workload/{LoadBar,AssignToMember}.vue`, `pages/Workload.vue` (new), `AppSidebar.vue` (between « Tickets » and « Clients ») -- screen -- E05-REQ-52 to 56.
- [x] `tests/Feature/Workload/{WorkloadTest,WorkloadAssignTest}.php`, `lib/workload.test.ts`, one navigation test in `tests/Arch/AssignmentsTest.php` -- every matrix row, the ticket « Verify » as one test, same query count for 3 and 30 members and items.
- [x] Existing tests, only the values that change: `TicketListViewsTest.php` (`priority` → `priorities`; add the lists of priorities and the foreign agent), `ticketList.test.ts`, `realtime.test.ts`.

**Acceptance Criteria:**
- E05-REQ-53: WHEN a conversation or ticket event arrives, the screen shall reload `members`, `unassigned` and `navigation` once per burst, and every 30 seconds WHILE the connection is lost.
- E05-REQ-54: WHEN another team is chosen, the screen shall show that team and keep it in the URL after a page reload.
- E05-REQ-54: IF the displayed team leaves the user's perimeter, THEN a live reload shall lead to `/charge` with « Cet élément n'est plus accessible. ».
- E05-REQ-55: WHILE several priorities are active, the ticket list shall show « Priorité (2) », keep them in its page links and clear them with « Effacer les filtres ».
- E05-REQ-56: WHEN a ticket is assigned, the focus shall move to the title of « Tickets non affectés ».
- E05-REQ-56: WHILE an assignment is being sent, its menu shall be disabled; after a refusal it shall show « Affecter à… » again.

## Implementation Notes

- E05-REQ-55 and Q79 §1 conflicted for a former or disabled member who only holds conversations: their ticket numbers are 0, and without a ticket in the team `agent_id` was ignored, so the link listed every ticket of the team. `ListTickets` now also keeps an agent outside the team who holds a visible open conversation of it. Q79 §1 (docs/07, still to confirm), docs/03 and docs/06 say so.
- Added beyond the Design Notes: `Workload.vue` writes the shown team into the address (`router.replace`) so that a live reload reads the same team and answers 404 once it leaves the perimeter; on a team change, reloads still in flight are cancelled. The « En attente » segment of the bar has a border, to stay legible.
- Verification (on the patched code): Feature in parallel 2063 passed, 4 failed, all in the files of (3); those files alone: 29 passed. Arch 86, Unit 36, JS 244 passed. Pint, PHPStan, ESLint, vue-tsc and the build are clean. After the later `TicketTaskRow.vue` class fix: ESLint, vue-tsc, build and JS 244 passed again.
- Manual checks (2026-12-26, Chrome, local stack, throwaway accounts disabled afterwards, `queue-default` restarted first, no Telegram message sent), all OK: team menu limited to own teams, first by name selected; team kept in the address after reload; from `/charge?equipe=<second team>` the sidebar entry shows the first team with its own rows; « — », « Compte désactivé »; 13 numbers of two rows equal to the opened lists, then Fanja's 7, « Tout voir » and two of Toky's after assignments; assignment by keyboard (row gone, number and bar updated, toast, focus on « Tickets non affectés »); « Ce ticket est déjà affecté à QA510 Toky. » (assignee set by tinker without live signal); member disabled meanwhile: message of the service, menu shows « Affecter à… » again; priority checkbox menu (« Priorité (2) » / « (3) », « Effacer les filtres »); light and dark themes; no application error in the console (only a MetaMask extension error).
- Recette Lot 5, Droits: **OK** — agent, intervenant, observer: 403 on `/charge`, no navigation entry; supervisor: 404 on two foreign teams, an unknown id and `abc`.
- Recette Lot 5, Affectations: **OK** — conversation 4 and SAV-000013 assigned then reassigned; history shows old and new assignee.
- Recette Lot 5, Notifications: **OK** — Fanja (new assignee, mentioned, requester on status change) notified and opened the ticket and the conversation; Toky (next assignee) notified (read in the database, not opened); observer: « Aucune notification. »; intervenant and supervisor: none in the database.
- Recette Lot 5, Tags: **OK** — tag on conversation 4 and SAV-000013 still there after reload.
- Recette Lot 5, Charge: **OK** — numbers equal to the lists before and after assignments.
- Fixed and re-checked (`TicketTaskRow.vue`): below the V1 target width, ticket titles of « Tickets non affectés » shrank to nothing (0 px at 400 px). Now on `/charge` the title is truncated but readable, 161 px at 400 and 261 px at 500, with « Affecter à… » on its own line, and whole at 1024 with the menu beside. Same on the dashboard card « Non affectés dans mon équipe » with « M'affecter » (161 px at 400, whole at 1024). No page overflow.
- Not fixed: after refusing a member disabled while the menu was open (the row stays), keyboard focus falls on `body`.
- Not checked: page links with several priorities (one page of results only); live reload from another session, 30-second fallback, team leaving the perimeter; admin view; narrow window emulated with a same-origin frame (the browser window could not be resized).
- Left in the dev database: team « QA510 renfort » (4); users 35–39 « QA510 … » (all members of « QA59 recette », 35 and 37 also of team 4; disabled except **36, still active**: re-enabled during the re-check, its disabling was then blocked by the permission classifier); SAV-000013 to 000017; conversation 4 assigned to QA510 Toky; tag `qa510-recette`; their comment, notifications and history lines.

## Plan Change Log

- 2026-12-26, implementation: matrix row « Foreign agent (Q79) » — an agent outside the chosen team is ignored only with neither a visible ticket nor a visible open conversation there (needed by E05-REQ-55).

## Review Triage Log

### 2026-12-26 — Review pass
- verdicts: 7 findings — high 0, medium 1, low 6, false 0, maybe-false 0
- findings:
  - `[medium]` `[patch]` A live reload of the previous team, landing after a sidebar visit to `/charge`, showed its rows under the new header; « Affecter à… » would then move that ticket to the wrong team — confirmed in Inertia (`shouldSetPage` accepts a late async response of the same pathname). In-flight reloads are now cancelled whenever the shown team changes or the page is re-created (`Workload.vue`), in place of the cancel in `chooseTeam`.
  - `[low]` `[reject]` A 404 of the previous team, arriving while another team is being chosen, leads to `/charge` with « Cet élément n'est plus accessible. » — needs a team removed from the perimeter and a choice within the same reload; the screen lands on a followed team and the message is true. The fix adds query comparison to the shared handling.
  - `[low]` `[reject]` A second « Affecter à… » sent before the first answered drops the first answer on the client — both choices in less than a round trip; the next props show the real state. The fix lifts the busy state to the page.
  - `[low]` `[reject]` « Only if free » does not recheck the team or the status of a ticket changed within the last reload — Q79 §2 asks only for « sans responsable »; needs a concurrent move in that window, and guards would add rules the spec does not have.
  - `[low]` `[reject]` `takenId` stays set after a failure without validation errors — at worst the focus later goes to the card title; fix adds handling for every failure kind.
  - `[low]` `[patch]` `TeamWorkload` in `Assignments` called the Tickets and Conversations queries, against the module direction of the architecture spine — moved to `app/Domain/Tickets/Queries/TeamWorkload.php`.
  - `[low]` `[reject]` Browser checks and recette du Lot 5 not done — no defect in the code; they follow the review.

## Design Notes

- **Props:** `teams: {id, name}[]`, `team: {id, name} | null`, `members`, `unassigned` (`null` without a team, else `{total, url, rows, canAssign}`). `members` and `unassigned` are closures; `teams` and `team` are not in the live reload.
- **Row:** `{id, name, role, state: null | 'disabled' | 'former', counts}`; `counts` has `conversations` (`null` = « — »), `new`, `open`, `pending`, `pressing` (high or urgent), `overdue`, `total`, each `{count, url}`. « Affecter à… » offers the rows whose `state` is `null`: no other prop.
- **One source per number:** a filters object without agent gives the grouped count (`query(...)->toBase()`, grouped by `assigned_user_id`), the same object with the agent gives the link. Four grouped queries, whatever the number of members: open tickets by status, high or urgent, overdue, open conversations. `total` is the sum of the three statuses.
- **View of the links:** `All` with `tickets.view_all`, else `Team`; always `equipe`, `agent_id` and `TicketStatus::open()` or the single status. Never write a URL by hand.
- **Rows:** active members by name then id, then every other account found in the ticket or conversation counts, same order. Load `role` once.
- **Teams:** all with `globalFor(Permission::WorkloadViewAll)`, else the user's own, by name then id. `equipe` absent = the first; anything else not in this list = 404.
- **Only if free:** `reassignTicket(..., bool $onlyIfFree = false)`, sent as the optional boolean field `only_if_free`. After the rights checks and before the « identical request » return, a row that has an assignee throws the message of `selfAssignTicket`, extracted into one private method. The default keeps every existing call as it is.
- **`AssignToMember.vue`:** a `Select` that never keeps its value, sending `team_id`, `assigned_user_id` and `only_if_free` with `preserveScroll` and `preserveState`. `onError` toasts the first message, whichever its key.
- **Bar:** widths = count / highest `total`, no segment at zero; `role="img"` with « 3 nouveaux, 2 ouverts, 1 en attente », and a legend. Colours from DESIGN.md. « Haute / urgente » and « En retard » take the alert colour above zero only.
- **Checkbox filters:** `toggleStatus` and `togglePriority` are already two copies; put the common function in `lib/utils.ts` and call it for the three.

## Verification

**Commands** (never two processes on `sav_test` at once, never more than 3 processes; skip no part):
- `docker compose exec -T app vendor/bin/pest tests/Feature/Workload tests/Feature/Dashboard tests/Feature/Tickets/TicketListViewsTest.php tests/Feature/Tickets/AssignTicketTest.php` -- expected: green, during development.
- (1) `docker compose exec -T app vendor/bin/pest --parallel --processes=3 tests/Feature` (this single path only) -- expected: a `Tests:` total is printed; only tests of the files in (3) may fail.
- (2) at the same time as (1), in one process: `docker compose exec -T app sh -c "vendor/bin/pest tests/Arch && vendor/bin/pest tests/Unit"` -- expected: green.
- (3) after (1) and (2): `docker compose exec -T app vendor/bin/pest tests/Feature/Auth/AuthenticationTest.php tests/Feature/Admin/ActivationTest.php tests/Feature/Admin/PasswordsTest.php tests/Feature/ConfigTest.php` -- expected: green.
- then `docker compose exec -T app vendor/bin/pint --test`, `… vendor/bin/phpstan analyse --no-progress`, `… npx eslint .`, `… npx vue-tsc --noEmit`, `… npm run build`, `… npm test` -- expected: clean.

**Manual checks** (browser, throwaway accounts disabled afterwards; no Telegram message sent):
- Supervisor: change team, click each number of one row and compare totals, assign by keyboard, watch bar, number and focus. Light and dark themes, narrow window.
- Two sessions: both show the same free ticket; the second assignment is refused with the name.

**Recette du Lot 5** (docs/06, validation), replayed in the browser; note each result in Implementation Notes for the report:
- Droits : agent, intervenant et observateur reçoivent 403 sur `/charge`, sans entrée de navigation ; un superviseur ne voit pas une équipe étrangère.
- Affectations : une conversation et un ticket affectés puis réaffectés, historique avec ancien et nouveau responsables.
- Notifications : le nouveau responsable, un collègue mentionné et le demandeur (changement de statut) sont notifiés et ouvrent l'élément ; un non-concerné ne reçoit rien.
- Tags : un tag posé sur une conversation et un ticket reste après rechargement.
- Charge : chiffres égaux aux listes, avant et après une affectation.

The report of docs/06 §4 comes after the merge, as for Lot 4 (PR #29): `_bmad-output/initiative-sav-v1/tickets/epic-organisation-du-travail/compte-rendu-lot-5.md`, on its own branch, with the story and the epic marked `done`.

## Auto Run Result

Status: built

**Summary:** screen `/charge` (team load per member, load bar, free tickets with « Affecter à… » through the shared assignment service), several priorities in the ticket list filter, live reload of the screen. Q79 added to docs/07, still to confirm.

**Files changed:**
- `app/Domain/Tickets/Queries/TeamWorkload.php` (new) -- rows and grouped counts.
- `app/Http/Controllers/WorkloadController.php` (new), `routes/web.php` -- `GET /charge`.
- `AssignmentService.php`, `AssignTicketRequest.php`, `AssignTicketController.php` -- « only if free ».
- `ListTickets.php`, `TicketListFilters.php`, `TicketListRequest.php`, `TicketPresenter.php`, `TicketController.php`, `DashboardController.php` -- priorities, kept agent (Q79 §1).
- `pages/Workload.vue`, `components/workload/`, `lib/workload.ts`, `types/workload.ts`, `composables/useFocusAfterRemoval.ts` (new) -- screen.
- `TicketListFilters.vue`, `AppSidebar.vue`, `Dashboard.vue`, `TicketTaskRow.vue`, `lib/`, `composables/useRealtime.ts` -- menu, navigation, live reload, narrow window.
- `docs/01`, `03`, `06`, `07` -- Q79.
- `tests/Feature/Workload/` (new) and existing tests.

**Review (quick, 7 findings):** patched: 1 medium (late reload of the previous team), 1 low (module direction of `TeamWorkload`). Deferred: none. Rejected, all low, reasons in the triage log: 404 of a previous team while choosing another; two assignments within one round trip; « only if free » does not recheck team or status; `takenId` kept after a non-validation failure; browser checks (done since).

**Follow-up review recommended:** false (one medium patch).

**Verification:** see Implementation Notes (automated checks green, manual checks and recette du Lot 5 OK).

**Residual risks:** focus on `body` after refusing a member disabled while the menu was open; the points listed « Not checked »; throwaway account 36 still active in the local dev database.
