---
title: "Un utilisateur crée un ticket numéroté sans conversation, pour n'importe quelle équipe, et le retrouve"
type: feature
ticket: '2'
created: '2026-12-19'
status: built
baseline_revision: 'a8413cfa2812a02c356c20abd2b23462f0bd898f'
route: full
route_source: auto
risk: high
review: quick
review_source: pinned
lenses_ran: [quick]
review_loop_iteration: 1
followup_review_recommended: false
context:
  - _bmad-output/initiative-sav-v1/tickets/epic-tickets-et-clients/tickets/story-un-utilisateur-cree-un-ticket-numerote-sans-conversation-pou.md
  - _bmad-output/initiative-sav-v1/ux-system-sav/DESIGN.md
  - _bmad-output/initiative-sav-v1/ux-system-sav/EXPERIENCE.md
  - _bmad-output/initiative-sav-v1/ux-system-sav/mockups/prototype/index.html
  - _bmad-output/initiative-sav-v1/ux-system-sav/mockups/prototype/app.js
  - _bmad-output/initiative-sav-v1/arch-spine-sav/arch-spine-sav.md
  - docs/03-ecrans-et-parcours.md
  - docs/04-donnees-et-relations.md
  - docs/05-architecture-et-deploiement.md
  - docs/07-questions-ouvertes.md
  - AGENTS.md
warnings: [oversized]
deferred: []
---

<intent-contract>

## Intent

**Traces:** E04-REQ-14, E04-REQ-15, E04-REQ-16, E04-REQ-17, E04-REQ-18, E04-REQ-19, E04-REQ-20, E04-REQ-21, E04-REQ-22, E04-REQ-23, E04-REQ-24, E04-REQ-25, E04-REQ-26, INV-1, INV-5, INV-6, INV-7

**Problem:** No Tickets or Assignments module exists: no `tickets` / `ticket_assignments` tables, number sequence, `Ticket::visibleTo`, `/tickets` pages or nav entry. Permissions `tickets.view` (5 roles), `tickets.view_all` (admin) and `tickets.create` (admin, supervisor, agent) already exist in `RolePermissions` but guard nothing. Q51 left texts, dialog details, prefix change, history details, detail/list content and customer-page tickets open: written as **Q55** (« À confirmer », docs/07) and already carried with (Q55) into docs/01 F09, 02 R28, 03 §4.1–4.3 §5.1, 04, 06 §2 during planning.

**Approach:** New `app/Domain/Tickets` (model, enums, `CreateTicket`, `TicketNumbers`, two queries, `TicketCreated`) and `app/Domain/Assignments` (`TicketAssignment` model + `AssignmentService::assignTicket`, the only writer of ticket team/assignee). Thin `TicketController` behind `can:tickets.view` / `can:tickets.create`; Inertia pages `tickets/Index` (with « Nouveau ticket » dialog) and `tickets/Show`; « Tickets liés » on the customer page; « Tickets » nav entry.

## Boundaries & Constraints

**Always:**
- **INV-1:** routes `can:tickets.view` (pages) and `can:tickets.create` (store: 403 before validation, nothing written, no number consumed). Every ticket read goes through `Ticket::visibleTo($user, $perimeter)`; unknown id and out-of-perimeter both `findOrFail` → 404. Never a role name (`tests/Arch/NoRoleChecksTest.php`).
- **INV-5:** `timestampsTz` for `created_at`/`resolved_at`/`closed_at`; `due_at` is a `date` sent as `YYYY-MM-DD` and formatted without timezone shift; other dates ISO UTC formatted in the browser via `lib/dates.ts`.
- **INV-6:** Pest on PostgreSQL `sav_test`; the sequence is real PostgreSQL (`setval` reset per test).
- **INV-7:** `tickets.team_id`, `tickets.assigned_user_id` and `ticket_assignments` are written only in `app/Domain/Assignments`; `Ticket` `#[Fillable]` excludes both columns.
- History via `ActivityLogger::record` inside the `CreateTicket` transaction: `ticket.created` (no details) then `ticket.assigned` `{"team_id","user_id"}` (Q55 §5); morph alias `ticket`.
- `TicketCreated` implements `ShouldDispatchAfterCommit`, carries only `ticketId`, has no listener and is not in `BroadcastRealtimeEvents` (Q53 §6).
- Statuses/priorities only from PHP enums exported by `enums:export`; UI texts exactly as Q51/Q55/mockup (« Nouveau ticket », « Créer le ticket », « Ticket {numéro} créé. », « Ticket sans conversation », « Personne en particulier », « Non affecté », « Aucun ticket pour l'instant. », « Aucun ticket dans votre périmètre. », « Aucune description. », all Q51 §1 / Q55 §1 errors).
- Everything through `docker compose exec app …`.

**Never:**
- Tickets from messages, `ticket_messages`, conversation pastilles (story 4.3 `story-l-agent-cree-un-ticket-depuis-des-messages-choisis-y-ajoute`); edit, status change, overdue, displayed history (4.4 `story-statut-priorite-echeance-et-en-retard-se-modifient-et-s-insc`); comments (4.5); views, filters, nav counter (4.6 `story-la-liste-des-tickets-offre-les-vues-mes-tickets-mes-demandes`); linked messages / `Message::visibleTo` (4.7); tags, reassignment, `conversation_assignments`, notifications, `TicketAssigned` event, `team.{id}.tickets` broadcast (epic-organisation-du-travail).
- A `TicketPolicy` (no caller yet: the first write on an existing ticket, story 4.4, adds it on `visibleTo`); editing `RolePermissions`/`Permission`; reusing `ConversationPriority` for tickets; a JSON endpoint; `CHECK` constraints or a second number source; touching conversations' perimeter or detail.

## I/O & Edge-Case Matrix

Setup `ticketPerimeter()`: teams Support, Direction, Logistique; admin (no team); supervisor, agent « Hery R. », observer, intervenant in Support; « Mamy » (supervisor) and an inactive user in Direction. `resetTicketNumbers()` before each Tickets test. Dataset `ticket create roles`: admin/supervisor/agent 302, observer/intervenant 403.

| ID | Scenario | Input / State | Expected Output / Behavior | Error Handling |
|----|----------|--------------|---------------------------|----------------|
| E04-REQ-14 | Create | supervisor `POST /tickets` « Livrer 5 comptes pub », team Support, assignee Hery, due next Friday | 302 → `tickets.show`, toast « Ticket SAV-000001 créé. »; row: `conversation_id` null, `created_by` supervisor, status `new`, priority `normal`; GET show returns same values | — |
| E04-REQ-14 | Created resolved / closed | status `resolved`; status `closed` | `resolved_at` set, `closed_at` null; `closed_at` set, `resolved_at` null | — |
| E04-REQ-15 | Invalid | title `''`; 201 chars; no team; team 999999; priority `critique`; status `x`; due `2026-02-30`; description 10 001; customer 999999 | 302 back, error on the field with Q51/Q55 text; 0 tickets, 0 assignments, 0 activity; next valid creation still gets `SAV-000001` | session errors |
| E04-REQ-16 | Format + prefix | two creations, then `config(['sav.ticket_number_prefix' => 'TST'])` | `SAV-000001`, `SAV-000002`, `TST-000003` | — |
| E04-REQ-16 | Concurrency (2 PG connections) | connection B begins, takes `TicketNumbers::next($b)`; meanwhile `POST /tickets`; B rolls back; `POST` again | B gets `SAV-000001`; POST not blocked, `SAV-000002`; then `SAV-000003` (1 never reused) | — |
| E04-REQ-16 | DB guarantee | `pg_indexes` on `tickets` | unique index on `ticket_number` | — |
| E04-REQ-17/20 | Any team | agent (Support) creates for Direction, assignee Mamy | created; agent GET `/tickets/{id}` 200 (requester) and sees it in `/tickets` | — |
| E04-REQ-17 | Options | agent GET `/tickets` | `teamOptions` = 3 teams by name, each with active members only, `mine` true for Support | — |
| E04-REQ-18 | Assignee outside team | Hery for Direction; inactive Direction member; unknown user id | error `assigned_user_id` « Cet agent n'appartient pas à l'équipe choisie. », nothing written | session errors |
| E04-REQ-19 | Assignment line | create with and without assignee | one `ticket_assignments` row each (`team_id`, `user_id` or null, `assigned_by` creator, `assigned_at` set, `unassigned_at` null); ticket `team_id`/`assigned_user_id` match | — |
| E04-REQ-21 | Forbidden | dataset roles POST valid payload | 403 for observer/intervenant, 0 tickets, sequence untouched; `can.create` false in index props | 403 |
| E04-REQ-22 | Detail | ticket with customer, no conversation | props: `number,title,description,status,priority,dueAt,team,assignee,customer{id,name},requester,createdAt,hasConversation:false` | — |
| E04-REQ-22 | Customer page | 2 visible + 1 invisible tickets for customer C, agent GET `/clients/{C}` | `tickets` = 2 rows, newest first | — |
| E04-REQ-23 | Out of perimeter / missing | Logistique ticket by admin, agent GET; GET `/tickets/999999` | 404; 404 | 404 |
| E04-REQ-24 | List | 55 visible (distinct `created_at`) + 3 out of perimeter | page 1: 50 newest, page 2: 5; none of the 3; `?page=9` → redirect last page; 0 tickets → `data: []` | — |
| E04-REQ-24 | Nav | each role | `auth.permissions` contains `tickets.view` for all five (sidebar entry « Tickets ») | — |
| E04-REQ-25/26 | History + event | create with `Event::fake([TicketCreated::class])` | activity rows `ticket.created` then `ticket.assigned` `{"team_id":S,"user_id":H}`, subject_type `ticket`; `TicketCreated` dispatched once with the id | rollback: logger throws on `ticket.assigned` → 0 tickets, 0 assignments, 0 activity, no event |

</intent-contract>

## Code Map

- `app/Domain/Identity/{RolePermissions.php,Perimeter.php}`, `Enums/Permission.php` -- `TicketsView`, `TicketsViewAll`, `TicketsCreate` already mapped (R17 rows in `tests/Feature/Identity/RolePermissionsTest.php:25-33`). Read only.
- `app/Domain/Conversations/Models/Conversation.php:112` (`visibleTo` with `#[Scope]`, `?Perimeter`) -- shape to copy for `Ticket::visibleTo`.
- `app/Http/Controllers/CustomerController.php` (`index` redirect beyond last page, `show`, toast via `Inertia::flash`), `ConversationController::show` (`visibleTo(...)->findOrFail($id)`, `customerOptions` optional prop with `SearchCustomers`).
- `app/Domain/Customers/Actions/CreateCustomer.php`, `app/Domain/Messages/Actions/AddInternalNote.php` -- action shape (constructor-injected `ActivityLogger`, `DB::transaction`, event dispatched inside).
- `app/Domain/Activity/Enums/ActivityAction.php` -- add `TicketCreated='ticket.created'`, `TicketAssigned='ticket.assigned'`. `app/Providers/AppServiceProvider.php::configureMorphMap` -- add `'ticket' => Ticket::class`.
- `app/Domain/Teams/Models/Team.php` -- add `activeMembers()` (`members()->where('users.is_active', true)`). `User::$is_active`.
- `app/Console/Commands/ExportEnumsCommand.php::ENUMS` -- add `TicketStatus`, `TicketPriority`; regenerate `resources/js/types/enums.generated.ts`.
- `config/sav.php`, `.env.example` -- add `ticket_number_prefix` / `TICKET_NUMBER_PREFIX=SAV`.
- `routes/web.php` -- French paths, `->where('ticket', '[0-9]{1,18}')`, `can:` groups.
- `app/Http/Presenters/Customers/CustomerPresenter.php`, `resources/js/pages/customers/Show.vue`, `components/customers/CustomerConversations.vue` -- add « Tickets liés » next to « Conversations liées » (mockup `app.js:537`).
- Front reuse: `components/AppSidebar.vue` (items with `permission`, `matchChildren`), `components/customers/LinkCustomerDialog.vue` (debounced `router.reload({ only: ['customerOptions'], data, preserveUrl: true })`), `components/admin/TeamFormDialog.vue` (dialog + `useForm`), `components/conversations/{ConversationListPagination,PriorityIndicator,StatusPill}.vue`, `lib/dates.ts`, `types/index.ts`. Mockup: `app.js:337-376` (dialog), `428-448` (list), `450-480` (detail).
- Tests to reuse: `tests/Pest.php` (`actingAsRole`, `inertiaGet`, `inertiaHeaders`, `customer manage roles` dataset style), `tests/Feature/Customers/CustomerActivityTest.php` (rollback), `tests/Feature/Activity/ActivityLogTest.php:45-90` (morph map + action list guards: update), `tests/Feature/EnumsExportTest.php` (labels), `tests/Arch/OutboundQueueTest.php` (`appSources()` source scans, after-commit check).

## Tasks & Acceptance

**Execution:**
- [x] `docs/07` Q55 + (Q55) in docs/01, 02, 03, 04, 06 -- written during planning; keep in the PR.
- [ ] `database/migrations/2026_12_23_000000_create_tickets_tables.php` -- sequence, `tickets`, `ticket_assignments` per « Schema » -- E04-REQ-16, 19, INV-7.
- [ ] `app/Domain/Tickets/{Enums/TicketStatus.php,Enums/TicketPriority.php,Models/Ticket.php,TicketNumbers.php}`, `database/factories/TicketFactory.php`, `config/sav.php`, `.env.example`, `ExportEnumsCommand`, morph map, `ActivityAction` cases -- per « Model and numbering » -- E04-REQ-16, 22, 23.
- [ ] `app/Domain/Assignments/{AssignmentService.php,Models/TicketAssignment.php}`, `Team::activeMembers()` -- per « Assignments » -- E04-REQ-18, 19, INV-7.
- [ ] `app/Domain/Tickets/{Actions/CreateTicket.php,Events/TicketCreated.php,Queries/ListTickets.php,Queries/CustomerTickets.php}` -- per « Create » -- E04-REQ-14, 20, 24, 25, 26.
- [ ] `app/Http/Requests/Tickets/StoreTicketRequest.php`, `app/Http/Controllers/TicketController.php`, `app/Http/Presenters/Tickets/TicketPresenter.php`, `routes/web.php`, `CustomerController::show` + `CustomerPresenter` -- per « HTTP » -- E04-REQ-14-24.
- [ ] `resources/js/pages/tickets/{Index,Show}.vue`, `components/tickets/{NewTicketDialog,TicketStatusBadge,TicketRows}.vue`, `components/customers/CustomerTickets.vue` (or reuse `TicketRows`), `pages/customers/Show.vue`, `AppSidebar.vue` (« Tickets », icon `Ticket`, `Permission.TicketsView`, `matchChildren`, after Conversations), `types/tickets.ts`, `types/index.ts`, `lib/tickets.ts` + `tickets.test.ts`, `lib/dates.ts` `formatDueDate` + test -- per « Client » -- E04-REQ-14, 17, 21, 22, 24.
- [ ] Tests: `tests/Feature/Tickets/{TicketCreateTest,TicketValidationTest,TicketNumberTest,TicketAssignmentTest,TicketAccessTest,TicketListTest,TicketDetailTest,TicketActivityTest}.php`, `tests/Feature/Customers/CustomerPageTest.php` (tickets), `tests/Arch/TicketsTest.php`, `tests/Pest.php` helpers/dataset, `ActivityLogTest`/`EnumsExportTest` guard updates -- one test per matrix row plus the arch checks below.

**Acceptance Criteria:**
- INV-7: WHEN the arch tests run, the strings `ticket_assignments` and `TicketAssignment` shall appear in `app/` only under `app/Domain/Assignments`, `Ticket::isFillable('team_id')` and `isFillable('assigned_user_id')` shall be false, and no file under `app/Domain/Tickets` or `app/Http` shall contain `'team_id' =>` or `'assigned_user_id' =>`.
- INV-1: WHEN the arch tests run, every `Ticket::query()` in `app/Http` and `app/Domain/Tickets/Queries` shall be followed by `->visibleTo(`, and `TicketCreated` shall implement `ShouldDispatchAfterCommit` and be absent from `BroadcastRealtimeEvents::subscribe`.
- E04-REQ-21: WHILE `can.create` is false, `tickets/Index` shall not render « Nouveau ticket » nor the dialog.
- E04-REQ-17: WHEN the team changes in the dialog, the Agent menu shall list « Personne en particulier » then that team's `members`, and reset to « Personne en particulier » (Vitest on `lib/tickets.ts`).
- E04-REQ-22: status and priority shall render through `TicketStatusLabels` / `TicketPriorityLabels` from `enums.generated.ts`; due date « 12 déc. 2026 » via `formatDueDate`, never shifted by the display timezone.
- INV-6: WHEN `vendor/bin/pest` runs, the whole suite shall pass on PostgreSQL, earlier stories included.

## Implementation Notes

## Plan Change Log

## Review Triage Log

| id | sev | finding | decision |
|---|---|---|---|
| m1 | minor | `date_format:Y-m-d` accepted year 0 (PG 500, number consumed) | fixed (`after_or_equal:0001-01-01` + dataset row) |
| m2 | minor | list query ran on every customer-search partial reload | fixed (lazy `tickets`, redirect for full visits only) |
| m3 | minor | prefix unbounded vs varchar(32) | fixed (`^[A-Z0-9]{1,16}$`, else `SAV` + test) |
| m4 | minor | customer options lost after a validation error | fixed (`loadOptions` in `onError`, both dialogs) |
| n1 | note | assignee deactivated between validation and save leaves a number gap | accepted (R28 allows gaps); noted for Q55 |


## Design Notes

**Schema** (one migration, `down()` drops in reverse):
- `DB::statement('CREATE SEQUENCE ticket_number_seq AS bigint START WITH 1 NO CYCLE')` — not owned by a column, so `TRUNCATE … RESTART IDENTITY` never resets it.
- `tickets`: `id`; `ticket_number` string 32 `unique`; `customer_id`, `conversation_id` nullable FK `restrictOnDelete`; `title` string 200; `description` text null; `status` string 16; `priority` string 16; `team_id`, `assigned_user_id` nullable FK; `created_by` FK users; `due_at` `date` null; `resolved_at`, `closed_at` `timestampTz` null; `timestampsTz`. Indexes: `(created_at, id)`, `(team_id, status)`, `(assigned_user_id, status)`, `created_by`, `due_at`, `customer_id`, `conversation_id` (docs/04 §4.3).
- `ticket_assignments`: `id`, `ticket_id` FK, `team_id`/`user_id` nullable FK, `assigned_by` FK users, `assigned_at` `timestampTz`, `unassigned_at` `timestampTz` null, index `(ticket_id, assigned_at)`; model `$timestamps = false`.

**Model and numbering:** `TicketStatus` (`new` Nouveau, `open` Ouvert, `pending` En attente, `resolved` Résolu, `closed` Fermé), `TicketPriority` (`low` Basse … `urgent` Urgente) with `label()`. Separate from `ConversationPriority` on purpose: R15 and R25 are distinct rules that may diverge; each is still defined once. `Ticket` casts enums, `due_at` → `immutable_date`, timestamps immutable; relations `team`, `assignee` (`assigned_user_id`), `customer`, `requester` (`created_by`); `#[Scope] visibleTo(Builder, User, ?Perimeter)`: return if `globalFor(TicketsViewAll)`; `whereRaw('false')` without `TicketsView`; else `team_id in teamIds() or assigned_user_id = user or created_by = user` (AD-2, Q25).
```php
final class TicketNumbers
{
    public function next(?ConnectionInterface $db = null): string
    {
        $n = (int) ($db ?? DB::connection())->selectOne("select nextval('ticket_number_seq') as n")->n;
        return sprintf('%s-%06d', config('sav.ticket_number_prefix'), $n); // SAV-1000000 past 999 999 (Q55 §4)
    }
}
```
`config/sav.php`: `'ticket_number_prefix' => trim((string) env('TICKET_NUMBER_PREFIX', '')) ?: 'SAV'`.

**Assignments:** `AssignmentService::assignTicket(User $by, Ticket $ticket, Team $team, ?User $assignee): void` — the Lot 5 signature; today it accepts only a ticket with no open assignment (`LogicException` otherwise; reassignment, its permissions and notifications come with Lot 5). Must run inside the caller's transaction (`DB::transactionLevel() > 0`, else `LogicException`). Steps: if `$assignee` and `! $team->activeMembers()->whereKey($assignee->id)->exists()` → `ValidationException::withMessages(['assigned_user_id' => 'Cet agent n'appartient pas à l'équipe choisie.'])`; `$ticket->forceFill(['team_id' => …, 'assigned_user_id' => …])->save()`; create `TicketAssignment` (`assigned_at = now()`); `record($by, TicketAssigned, $ticket, ['team_id' => …, 'user_id' => …])`.

**Create:** `CreateTicket::handle(User $requester, array $fields, Team $team, ?User $assignee, ?Customer $customer): Ticket` in `DB::transaction`: `$numbers->next()`; `Ticket::forceCreate` with `ticket_number`, title, description, status, priority, due_at, `customer_id`, `created_by`, `resolved_at = now()` iff `resolved`, `closed_at = now()` iff `closed`; `record($requester, TicketCreated, $ticket)`; `$assignments->assignTicket(...)`; `TicketCreated::dispatch($ticket->id)`. `ListTickets::handle(User, Perimeter)` → `visibleTo` + `with(['team:id,name','assignee:id,name'])` + `orderByDesc('created_at')->orderByDesc('id')->paginate(50)->withQueryString()`. `CustomerTickets::handle(User, Perimeter, Customer)` → same scope, `where customer_id`, same order, `limit(50)`.

**HTTP:**
- Routes in `auth`: `can:tickets.view` → `GET /tickets` `tickets.index`, `GET /tickets/{ticket}` `tickets.show`; nested `can:tickets.create` → `POST /tickets` `tickets.store`.
- `StoreTicketRequest`: trim title/description (empty → null); `title required|string|max:200`, `description nullable|string|max:10000`, `status nullable|Rule::enum(TicketStatus)`, `priority nullable|Rule::enum(TicketPriority)`, `due_at nullable|date_format:Y-m-d`, `team_id required|integer|exists:teams,id`, `assigned_user_id nullable|integer`, `customer_id nullable|integer|exists:customers,id`; Q51/Q55 messages per rule (`10 000` with a non-breaking space, like `NoteRequest`); `after()` hook: when `team_id` and `assigned_user_id` passed, check `Team::find()->activeMembers()` → R16 message (no number consumed). `fields()` returns enums with defaults `New` / `Normal`.
- `TicketController@index` props: `tickets` (presenter page: `id, number, title, status, priority, dueAt, team{id,name}, assignee{id,name}|null`, `pagination` like customers), `can.create`, `teamOptions` (closure, `[]` without `tickets.create`: `[{id,name,mine,members:[{id,name}]}]` by name, active members by name), `customerOptions` (`Inertia::optional`, `SearchCustomers`, `recherche_client`, `[]` without `tickets.create`). Beyond-last-page redirect as `CustomerController::index`.
- `@show(string $ticket)`: `Ticket::query()->visibleTo($user, $perimeter)->with([...])->findOrFail($ticket)` → `tickets/Show` {`ticket`: `id, number, title, description, status, priority, dueAt, team, assignee, customer{id,name}|null, requester{id,name}, createdAt, hasConversation`}.
- `@store`: resolve `Team`, `User`, `Customer` from validated ids, call action, flash `Ticket {number} créé.`, `to_route('tickets.show', $ticket)`.
- `CustomerController::show` adds `tickets` (presenter rows, same shape as list rows).

**Client:** `NewTicketDialog` (props `open`, `teamOptions`, `customerOptions`): `useForm({title, description, customer_id: null, status: TicketStatus.New, priority: TicketPriority.Normal, team_id: defaultTeamId(teamOptions), assigned_user_id: null, due_at: ''})`, `post(store().url)`; errors under each field via `InputError`; Client = search input + list as `LinkCustomerDialog` (reload only `customerOptions`, `preserveUrl`), « Aucun » clears it; status/priority `<Select>` from `Object.values(TicketStatus)` + labels; Équipe select from all `teamOptions`; Agent select `agentsForTeam(teamOptions, team_id)`; watch `team_id` → `assigned_user_id = null`; « Ticket sans conversation » hint from mockup line 345 stays. `lib/tickets.ts`: `defaultTeamId(options)` (first `mine` by name, else null) and `agentsForTeam(options, teamId)`. `lib/dates.ts`: `formatDueDate('2026-12-12')` → `12 déc. 2026` (format with `timeZone: 'UTC'` from `Date.UTC`), `''` for invalid. Reuse `PriorityIndicator` if it maps value → style only (widen its prop type to `ConversationPriority | TicketPriority`); new `TicketStatusBadge` uses DESIGN.md status tokens (`s-new`, `s-ticket-open`, `s-pending`, `s-resolved`, `s-closed`).

**Tests:** `resetTicketNumbers()` in `tests/Pest.php` = `DB::select("select setval('ticket_number_seq', 1, false)")` (non-transactional, so call it in `beforeEach` of every Tickets file). Concurrency: `config(['database.connections.pgsql_concurrent' => config('database.connections.pgsql')])`, `$b = DB::connection('pgsql_concurrent')`, `$b->beginTransaction()`, `app(TicketNumbers::class)->next($b)`, HTTP POST on the default connection, `$b->rollBack()`, `DB::purge('pgsql_concurrent')` in `finally`. Factories may set `team_id` directly (test code, outside `app/`); `TicketFactory` numbers use `fake()->unique()->numerify('FAC-######')` so they never touch the sequence.

**Risks:** (1) duplicate number — closed by the PG sequence + unique index, both tested; tests asserting `SAV-000001` are flaky unless `resetTicketNumbers()` runs (sequences ignore the test rollback). (2) Perimeter leak — every read on `visibleTo`, 404 tests per role, source-scan arch test. (3) INV-7 drift — fillable + source-scan arch tests. (4) A member deactivated between the request check and the service check consumes a number (accepted gap, Q51 §3). (5) `due_at` shown one day off if formatted through the display timezone — `formatDueDate` tested on `UTC` parsing.

## Verification

**Commands:**
- `docker compose exec app php artisan migrate` -- expected: sequence and tables created, no error; `migrate:rollback --step=1` then `migrate` clean.
- `docker compose exec app php artisan wayfinder:generate --with-form` -- expected: `@/routes/tickets` generated.
- `docker compose exec app vendor/bin/pest tests/Feature/Tickets tests/Feature/Customers tests/Feature/Activity tests/Feature/EnumsExportTest.php tests/Arch` -- expected: green.
- `docker compose exec app vendor/bin/pest` -- expected: whole suite green.
- `docker compose exec app vendor/bin/pint --test`, `… vendor/bin/phpstan analyse --no-progress`, `… npx eslint .`, `… npx vue-tsc --noEmit`, `… npm test`, `… npm run build` -- expected: all clean.
- `docker compose exec app php artisan enums:export && git diff --exit-code resources/js/types/enums.generated.ts` -- expected: no diff after committing the regenerated file.

**Manual checks (if no CLI):**
- Dev stack with a throwaway supervisor: `/tickets` → « Nouveau ticket » → team Support, agent, due date → detail shows « Ticket SAV-00000n créé. » and « Ticket sans conversation »; an observer account sees `/tickets` without the button.

## Auto Run Result

Status: built. Full Pest 1296 passed (6546 assertions), Vitest 74, Pint, phpstan 0, eslint, vue-tsc, build, enums export clean, no secrets. Real stack check (throwaway admin, deactivated afterwards): ticket SAV-000001 created from « Nouveau ticket » with team and client, detail page shows status, team, client, requester and « Ticket sans conversation ». New decision: Q55 (À confirmer).
