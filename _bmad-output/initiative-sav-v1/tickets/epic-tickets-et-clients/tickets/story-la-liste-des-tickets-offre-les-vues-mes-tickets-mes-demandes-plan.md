---
title: "La liste des tickets offre les vues Mes tickets, Mes demandes, Mon équipe, Non affectés et le filtre En retard"
type: feature
ticket: '6'
created: '2026-12-19'
status: built
baseline_revision: '2e5a73c1f7b32edea12ed444b8c4be4db82aecec'
route: full
route_source: auto
risk: medium
review: quick
review_source: pinned
lenses_ran: [quick]
review_loop_iteration: 1
followup_review_recommended: false
context:
  - _bmad-output/initiative-sav-v1/tickets/epic-tickets-et-clients/tickets/story-la-liste-des-tickets-offre-les-vues-mes-tickets-mes-demandes.md
  - _bmad-output/initiative-sav-v1/ux-system-sav/EXPERIENCE.md
  - _bmad-output/initiative-sav-v1/ux-system-sav/mockups/prototype/app.js
  - _bmad-output/initiative-sav-v1/arch-spine-sav/arch-spine-sav.md
  - docs/03-ecrans-et-parcours.md
  - docs/07-questions-ouvertes.md
  - AGENTS.md
warnings: [oversized]
deferred: []
---

<intent-contract>

## Intent

**Traces:** E04-REQ-58, E04-REQ-59, E04-REQ-60, E04-REQ-61, E04-REQ-62, INV-1, INV-5, INV-6

**Problem:** `/tickets` lists every perimeter ticket with no view, filter, URL state, overdue mark, client/requester/creation columns or nav counter. Q53 left URL keys, view statuses, menu contents, "unknown" values, « Effacer les filtres » scope, empty-state text and row format open: written as **Q59** (« À confirmer », docs/07) and carried with (Q59) into docs/01 F10, 02 R17, 03 §4.1, 06 §2 during planning — keep in the PR.

**Approach:** Mirror the conversation list (story 3.1): a no-error `TicketListRequest` parses the URL into a `TicketListFilters` DTO (keys defined once), a `TicketListView` PHP enum (exported, AD-11), and `ListTickets` builds every view/filter **on top of** `Ticket::query()->visibleTo()`; the same builder feeds the page and the nav counter. Overdue per row = one extra `visibleTo()->whereKey(ids)->overdue()` query. Front: filter bar component, richer `TicketRows`, pure helpers in `lib/ticketList.ts`.

## Boundaries & Constraints

**Always:**
- **INV-1 / AD-2:** every view, filter, page, the overdue-id query and the counter start from `Ticket::query()->visibleTo($user, $perimeter)` (arch test `TicketsTest` regex must stay green). « Tous » and « Non affectés » scope use `$perimeter->globalFor(Permission::TicketsViewAll)`; never `RoleName`. Route stays `can:tickets.view`.
- **INV-5:** overdue only via `Ticket::overdue()` (untouched); `createdAt` ISO Zulu; `dueAt` `Y-m-d`.
- **INV-6:** Pest on PostgreSQL `sav_test`.
- Q59 verbatim: URL keys `vue|statut|priorite|equipe|agent_id|en_retard|page`; default view omitted from URL; views never filter statuses; unknown/forbidden values ignored without error or redirect; « Effacer les filtres » keeps the view; texts « Aucun ticket pour l'instant. », « Aucun ticket ne correspond à ces filtres. », « Effacer les filtres », « Non affecté », « En retard », « — ».
- Status/priority/view labels from `enums.generated.ts`; no copied strings in TS.
- No N+1: query count independent of row count.

**Never:** change `Ticket::visibleTo`, `Ticket::overdue`, conversation list/counter, `TicketPresenter::row()` (customer page and detail use it), `CustomerTickets`; dashboard « Mes tâches » / « Mes demandes » / charge (F17); tag filter (F13); realtime or polling of tickets (Q53 §6); a migration (indexes `created_at,id`, `assigned_user_id,status`, `team_id,status`, `created_by`, `due_at` exist); a JSON endpoint; validation errors on the list URL.

## I/O & Edge-Case Matrix

Fixture `ticketListFixture()` (in the new test file) = `ticketPerimeter()` + **Lina** (supervisor, Logistique). Tickets (created_at increasing in this order): **S1** Support, assigned agent, by admin, open, high, due yesterday (overdue), customer « Rakoto »; **S2** Support, unassigned, by supervisor, new; **S3** Support, assigned supervisor, resolved, due last week (not overdue); **S4** Support, assigned agent, closed; **D1** Direction, assigned mamy, by agent, open; **D2** Direction, unassigned, by mamy; **L1** Logistique, unassigned, by admin, high, overdue; **L2** Logistique, assigned agent (assignment perimeter); **S5** Support, unassigned, by Lina. Unstated creator = factory user, unstated status `new`, priority `normal`; `travelTo` a fixed instant so « yesterday » is stable (INV-5). Expected ids newest first.

| ID | Scenario | Input / State | Expected Output / Behavior | Error Handling |
|----|----------|--------------|---------------------------|----------------|
| E04-REQ-58 | Agent views | `/tickets`, `vue=mes-demandes`, `vue=mon-equipe`, `vue=non-affectes` | [L2,S4,S1]; [D1]; [S5,S4,S3,S2,S1]; [S5,S2]; `filters.view` echoes | — |
| E04-REQ-58 | Admin (global, no team) | default, `mes-demandes`, `mon-equipe`, `non-affectes`, `tous` | []; [L1,S1]; []; [S5,L1,D2,S2]; all 9 | — |
| E04-REQ-58 | Supervisor / intervenant / observer | each view | supervisor Mes tickets [S3], Mes demandes [S2]; intervenant & observer Mon équipe = Support set, Mes tickets []; none gets `tous` in `filterOptions.views` | — |
| E04-REQ-60 | Forbidden / unknown view | agent `vue=tous`; `vue=xyz`; `vue[]=a` | 200, default view rows, `filters.view = 'mes-tickets'` | ignored |
| E04-REQ-59 | Combined | agent `vue=mon-equipe&en_retard=1&priorite=high` | [S1] (S3 past due but resolved) | — |
| E04-REQ-59 | Status multi | `vue=mon-equipe&statut=new,open`; `statut=new,inconnu`; `statut=inconnu` | [S5,S2,S1]; [S5,S2] with `statuses=['new']`; unfiltered, `statuses=[]` | partial keep |
| E04-REQ-59 | Unknown values | `priorite=x`, `equipe=abc`, `equipe=999999`, `agent_id=-1`, `en_retard=oui` | 200; each normalized to null/false in `filters` | ignored |
| E04-REQ-59 | Menus | agent, no team; `equipe={Direction}`; `equipe={Direction}&agent_id={hery}` | teams = Direction, Logistique, Support; agents = all members by name incl. « Ancien Agent »; Direction → [Ancien Agent, Mamy]; agent ignored (`agentId null`) | ignored |
| E04-REQ-60 | Filter outside perimeter | Lina `vue=mon-equipe&equipe={Support}`; Lina `vue=mes-demandes&equipe={Support}`; Lina `vue=mon-equipe` | []; [S5]; [L2,L1] — no S1–S4 anywhere | — |
| E04-REQ-61 | Row | agent default view | S1 row = `TicketPresenter::row` fields + `customer {id, name: 'Rakoto'}`, `requester {id: admin, name: 'Admin Test'}`, `createdAt` ISO Z, `overdue: true` (exact array); S4 `overdue false`, `customer null` | — |
| E04-REQ-61 | Pages | 55 Support tickets assigned to agent; `vue=mon-equipe&en_retard=1&page=9` with 55 overdue | 50 + 5, newest first; `nextUrl` keeps `vue` & `en_retard`; page 9 → redirect `?vue=mon-equipe&en_retard=1&page=2` | redirect |
| E04-REQ-62 | Counter | fresh `ticketPerimeter()`; agent assigned: new, open, pending, resolved, closed + 1 unassigned Support ticket | `navigation.openTickets` = 3 on dashboard; guest null; intervenant 0 | — |
| AD-14 | No N+1 | admin `vue=tous`, 3 vs 30 tickets with customer/assignee/requester | same query count | — |

</intent-contract>

## Code Map

- `app/Domain/Tickets/Queries/ListTickets.php` -- rewrite: views, filters, options, counter.
- `app/Domain/Conversations/Queries/{ListConversations,ConversationFilters}.php`, `app/Http/Requests/Conversations/ConversationListRequest.php`, `app/Http/Controllers/ConversationController.php::listProps` -- pattern (DTO keys, `queryId`, last-page redirect keeping filters, lazy props, `PERIMETER_ATTRIBUTE`).
- `app/Domain/Tickets/Models/Ticket.php` -- `visibleTo`, `overdue` (read-only).
- `app/Http/Controllers/TicketController.php::index`, `app/Http/Presenters/Tickets/TicketPresenter.php`, `app/Http/Middleware/HandleInertiaRequests.php::share` (navigation), `app/Console/Commands/ExportEnumsCommand.php::ENUMS`.
- Front: `pages/tickets/Index.vue`, `components/tickets/TicketRows.vue` (shared with `pages/customers/Show.vue`), `components/conversations/{ConversationFilters,ConversationListPagination}.vue`, `pages/conversations/Index.vue:49-117` (URL handling), `components/AppSidebar.vue`, `types/{tickets,global.d}.ts`, `lib/dates.ts` (`formatRelative`, `formatFull`, `formatDueDate`), `components/ui/dropdown-menu` (checkbox items); mockup `app.js:428-449`.
- Tests: `tests/Feature/Tickets/TicketListTest.php`, `TicketCreateTest.php:110`, `tests/Feature/NavigationPropsTest.php`, `tests/Feature/Conversations/ConversationAccessTest.php:169` (`countQueries`), `tests/Arch/TicketsTest.php`.

## Tasks & Acceptance

**Execution:**
- [x] docs/07 Q59 + (Q59) in docs/01 F10, 02 R17, 03 §4.1, 06 §2 -- written during planning; keep in the PR.
- [x] `app/Domain/Tickets/Enums/TicketListView.php` -- cases `Mine='mes-tickets'`, `Requested='mes-demandes'`, `Team='mon-equipe'`, `Unassigned='non-affectes'`, `All='tous'`, `label()` French; add to `ExportEnumsCommand::ENUMS`; `TicketStatus::open(): list<self>` (New, Open, Pending) -- E04-REQ-58/62.
- [x] `app/Domain/Tickets/Queries/TicketListFilters.php` -- per « Filters » -- E04-REQ-59.
- [x] `app/Http/Requests/Tickets/TicketListRequest.php` -- per « Request » -- E04-REQ-59/60.
- [x] `ListTickets` -- per « Query » -- E04-REQ-58..62.
- [x] `TicketPresenter::listPage()/listRow()/filters()` -- per « Presenter »; `row()` untouched -- E04-REQ-61.
- [x] `TicketController@index` -- per « Controller » -- E04-REQ-59..61.
- [x] `HandleInertiaRequests` `navigation.openTickets`; `global.d.ts` -- E04-REQ-62.
- [x] Front per « Client »; `php artisan enums:export`; `wayfinder:generate --with-form` if routes types change -- E04-REQ-58/59/61/62.
- [x] Tests: new `tests/Feature/Tickets/TicketListViewsTest.php` (one test per matrix row + the story « Verify » as one dataset test over agent/supervisor/admin); update `TicketListTest` (explicit `vue=mon-equipe`, redirect URL, exact row shape → `listRow`), `TicketCreateTest:110` (`vue=mes-demandes`), `NavigationPropsTest` (`openTickets` 0 for every role, null for guest); move `countQueries()` to `tests/Pest.php`; `resources/js/lib/ticketList.test.ts`.

**Acceptance Criteria:**
- INV-1: WHEN `tests/Arch` runs, every `Ticket::query()` in `app/Http` and `Domain/Tickets/Queries` shall be followed by `->visibleTo(`, and `ListTickets.php`, `TicketListRequest.php`, `TicketListFilters.php` shall not contain `RoleName` (extend `TicketsTest`).
- AD-11: `TicketListView` shall be in `enums.generated.ts` with labels; `git diff --exit-code` after `enums:export` is clean.
- E04-REQ-58: WHILE `filterOptions.views` lacks `tous`, the bar shall not render « Tous »; views render as pressed tabs in enum order, « Mes tickets » first.
- E04-REQ-59: WHEN a view or filter changes, the page shall `router.get(index.url(), ticketListQuery(next), { preserveState: true, preserveScroll: true, replace: true })`; changing team clears `agentId`; « Effacer les filtres » keeps the view.
- E04-REQ-61: rows show client (« — »), « Non affecté », due date with red « En retard » when `overdue`, `createdAt` via `formatRelative` with `formatFull` title, requester; empty states per Q59 §4.
- E04-REQ-62: WHILE `navigation.openTickets` is a number, the « Tickets » entry shall show it (0 included).
- INV-6: WHEN `vendor/bin/pest` runs, the whole suite shall pass on PostgreSQL.

## Implementation Notes

## Plan Change Log

## Review Triage Log

| id | sev | finding | decision |
|---|---|---|---|
| 1 | minor | two quick filter changes lost the first one | fixed (local pending filters; checked in the browser) |
| 2 | minor | valid `agent_id` rows and perimeter untested | fixed |
| 3 | minor | arch test for no `RoleName` in list classes missing | fixed |
| 4 | minor | `perimeterOf()` rebuilt per call | fixed (stored in the request attribute) |
| 5 | minor | `tablist` roles without `tabpanel` / arrow keys | deferred (same pattern elsewhere) |
| 6 | minor | unused `TicketListFilters::hasFilter()` | fixed (removed) |
## Design Notes

**Filters:** `final readonly class TicketListFilters` with `KEY_VIEW='vue'`, `KEY_STATUS='statut'`, `KEY_PRIORITY='priorite'`, `KEY_TEAM='equipe'`, `KEY_AGENT='agent_id'`, `KEY_OVERDUE='en_retard'`; fields `TicketListView $view = Mine`, `list<TicketStatus> $statuses = []` (deduped, enum order), `?TicketPriority $priority`, `?int $teamId`, `?int $agentId`, `bool $overdue`. `hasFilter()` ignores the view. `toQuery()`: only active values, view omitted when `Mine`, `statut` imploded with `,`. `with(...)` returns a copy (for normalization).

**Request:** like `ConversationListRequest` (no rules, `authorize` true, non-string values = absent, ids `/^[1-9]\d{0,17}$/`). `filters(bool $global)`: `TicketListView::tryFrom`, `All` without `$global` → `Mine`; `statut` split on `,`, `TicketStatus::tryFrom` each, unknown dropped; `en_retard === '1'`.

**Query (`ListTickets`):**
```php
public function query(User $user, Perimeter $p, TicketListFilters $f): Builder
{
    $q = Ticket::query()->visibleTo($user, $p);
    match ($f->view) {
        TicketListView::Mine => $q->where('tickets.assigned_user_id', $user->id),
        TicketListView::Requested => $q->where('tickets.created_by', $user->id),
        TicketListView::Team => $q->whereIn('tickets.team_id', $p->teamIds()),
        TicketListView::Unassigned => $q->whereNull('tickets.assigned_user_id')
            ->when(! $p->globalFor(Permission::TicketsViewAll), fn ($q) => $q->whereIn('tickets.team_id', $p->teamIds())),
        TicketListView::All => null,
    };
    // then statuses (whereIn), priority, teamId, agentId (assigned_user_id), overdue → ->overdue()
}
```
`handle()` = `query()` + `with(['team:id,name','assignee:id,name','customer:id,name','requester:id,name'])`, order `created_at DESC, id DESC`, `paginate(50)->appends($f->toQuery())`. `overdueIds(User, Perimeter, list<int>)` = `Ticket::query()->visibleTo(...)->whereKey($ids)->overdue()->pluck('tickets.id')` (skip when empty). `filterOptions(?int $teamId)`: all teams by name, id; agents = users `whereHas('teams', …team filter when set)` by name, id, inactive included. `normalize(TicketListFilters, options)`: team not in teams → null; agent not in agents → null. `openCount(User, Perimeter)` = `query(..., new TicketListFilters(view: Mine, statuses: TicketStatus::open()))->count()`.

**Controller:** `index(TicketListRequest)`: perimeter once, shared via `ConversationController::PERIMETER_ATTRIBUTE`; full visits only (keep the `X-Inertia-Partial-Data` guard for `customerOptions`): options → normalized filters → page; page past last → redirect `url?` + `http_build_query(toQuery() + page)` (page only when > 1). Props: `tickets` (`listPage` with overdue ids), `filters`, `filterOptions` `{views: list<value>, teams, agents}`, `can`, `teamOptions`, `customerOptions` unchanged.

**Presenter:** `listRow(Ticket, bool $overdue)` = `row()` + `customer`, `requester`, `createdAt`, `overdue`; `filters()` → `{view, statuses, priority, teamId, agentId, overdue}`.

**Client:** `lib/ticketList.ts`: `ticketListQuery(filters)` (mirror of `toQuery`, keys commented « TicketListFilters::KEY_* »), `hasTicketFilter`, `clearedFilters(filters)` (keeps view), `toggleStatus`, `TICKET_LIST_COPY {empty, noMatch, clear, unassigned: 'Non affecté', overdue: 'En retard', none: '—', allTeams: 'Toutes les équipes', allAgents: 'Tous les agents'}`. `components/tickets/TicketListFilters.vue`: view tabs (`role="tablist"`, `aria-selected`), « Statut » `DropdownMenu` + `DropdownMenuCheckboxItem` per `TicketStatus`, « Priorité », « Équipe », « Agent » `Select`s with « all » item, « En retard » chip (`aria-pressed`), « Effacer les filtres » link when `hasTicketFilter`. `TicketRows.vue`: prop `detailed?: boolean` adds Client, Créé le, Demandeur columns and the overdue mark (`text-destructive`); customer page unchanged. Types `TicketListView` from enums, `TicketListRow`, `TicketListFilters`, `TicketListFilterOptions`, `navigation.openTickets: number | null`.

**Risks:** (1) Perimeter leak through a view/filter (esp. « Non affectés » global branch, Équipe filter) — every path starts from `visibleTo`, Lina test, arch test. (2) « Tous » by URL — resolved in the request from the permission; test per role. (3) Breaking existing list tests silently by loosening — update them to explicit views, keep exact asserts. (4) Counter drift from the list — same `query()` builder. (5) N+1 on new columns/overdue — eager loads + one overdue query, query-count test. (6) Shared `TicketRows` regressions on the customer page — `detailed` opt-in. (7) Q59 unconfirmed (status scope of views, URL keys) — isolated in the DTO/enum, easy to change.

## Verification

**Commands:**
- `docker compose exec app php artisan enums:export && git diff --exit-code resources/js/types/enums.generated.ts` -- expected: only the new `TicketListView` block on first run, then no diff.
- `docker compose exec app vendor/bin/pest tests/Feature/Tickets tests/Feature/NavigationPropsTest.php tests/Feature/Customers tests/Arch` -- expected: green.
- `docker compose exec app vendor/bin/pest` -- expected: whole suite green on PostgreSQL.
- `docker compose exec app vendor/bin/pint --test`, `… vendor/bin/phpstan analyse --no-progress`, `… npx eslint .`, `… npx vue-tsc --noEmit`, `… npm test`, `… npm run build` -- expected: all clean.

**Manual checks (if no CLI):**
- Dev stack, throwaway agent in Support (never in tests/commits): default « Mes tickets » with nav counter; switch to « Mon équipe » + « En retard » + two statuses → URL shows `vue=mon-equipe&statut=…&en_retard=1`, reload restores; « Effacer les filtres » keeps « Mon équipe »; `?vue=tous` shows « Mes tickets »; customer page ticket table unchanged.

## Auto Run Result

Status: built. Full Pest 1484 passed (7635 assertions), Vitest 100, Pint, phpstan 0, eslint, vue-tsc, build, enums export clean, no secrets. Real stack check (throwaway admin, deactivated afterwards): « Tous » view, two statuses ticked in a row both kept, « En retard » filter, « Effacer les filtres » keeps the view, nav counter 0 for a user with no ticket. New decision: Q59 (À confirmer). Deferred: tablist semantics.
