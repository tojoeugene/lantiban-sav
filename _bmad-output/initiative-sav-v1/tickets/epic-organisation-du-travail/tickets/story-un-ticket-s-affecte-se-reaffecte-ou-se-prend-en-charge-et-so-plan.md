---
title: "Un ticket s'affecte, se réaffecte ou se prend en charge, et son ancien responsable reste dans l'historique"
type: feature
ticket: '2'
created: '2026-12-25'
status: built
baseline_revision: ''
route: full
route_source: auto
risk: high
review: quick
review_source: pinned
lenses_ran: [quick]
review_loop_iteration: 1
followup_review_recommended: false
context:
  - _bmad-output/initiative-sav-v1/tickets/epic-organisation-du-travail/tickets/story-un-ticket-s-affecte-se-reaffecte-ou-se-prend-en-charge-et-so.md
  - _bmad-output/initiative-sav-v1/ux-system-sav/DESIGN.md
  - _bmad-output/initiative-sav-v1/ux-system-sav/EXPERIENCE.md
  - _bmad-output/initiative-sav-v1/ux-system-sav/mockups/prototype/app.js
  - _bmad-output/initiative-sav-v1/arch-spine-sav/arch-spine-sav.md
  - docs/03-ecrans-et-parcours.md
  - docs/04-donnees-et-relations.md
  - docs/07-questions-ouvertes.md
  - AGENTS.md
warnings: [oversized]
deferred: []
---

<intent-contract>

## Intent

**Traces:** E05-REQ-07, E05-REQ-08, E05-REQ-09, E05-REQ-10, E05-REQ-11, E05-REQ-12, INV-1, INV-5, INV-6, INV-7

**Problem:** A ticket only receives its team and assignee at creation: nobody can reassign or take it, and `A` and `?` do not exist. Q61/Q70 left ticket texts, access after reassignment, the creation event and the shortcut scope open: written as **Q71** (« À confirmer », docs/07) and carried with (Q71) into docs/01-06 during planning; keep in the PR.

**Approach:** Mirror story 5.1 in the shared `AssignmentService` with `reassignTicket` and `selfAssignTicket`: lock the row inside the actor's perimeter, re-check rights, close the open line, open a new one, log, publish an after-commit event. Two routes, two policy abilities, the same dialog made generic, and one small keyboard module for `A` and `?`.

## Boundaries & Constraints

**Always:**
- **INV-1:** permission, then `Ticket::visibleTo` perimeter, then rights on current and target team; checked by the request and again under the lock. Never a role name.
- **INV-5:** `assigned_at` / `unassigned_at` in UTC; displayed in `APP_DISPLAY_TIMEZONE`.
- **INV-6:** Pest on PostgreSQL `sav_test`.
- **INV-7:** only `AssignmentService` writes `ticket_assignments` and a ticket's team/assignee.
- Row, lines and `activity_logs` succeed or fail together (AD-12); `TicketAssigned` is `ShouldDispatchAfterCommit` (AD-4).
- Ticket assignee = any active member of the chosen team, observer included; no `MessagesReply` check (Q61 §4).
- UI texts exactly as Q61/Q70/Q71.

**Never:** changing ticket creation, `assignTicket` behaviour or its two history rows (Q55); `Ticket::visibleTo`, `RolePermissions`, `Permission`; the « Modifier le ticket » dialog; publishing `TicketAssigned` at creation (Q71 §7); notifications (5.3); any broadcast (5.4); assigning from the workload or dashboard (5.9, 5.10); `J`/`K` on tickets; a « Raccourcis » section in the context panel; a JSON endpoint; clearing the team; a new npm dependency.

## I/O & Edge-Case Matrix

Fixture `assignmentTickets()` (in `tests/Pest.php`) = `assignmentPerimeter()` plus tickets created by the admin, each with its open line: **T** (Support, Hery), **F** (Support, free); and **D** (Logistique, free, requested by Sophie). Members: Support = Sophie (supervisor), Hery and Fanja (agents), Olivia (observer), Ivan (intervenant), Ancien (inactive), Lina (supervisor); Logistique = Lova (agent), Lina. The admin has no team. PUT = `tickets.assignment.update` `{team_id, assigned_user_id}`; SELF = `tickets.assignment.self`.

| ID | Scenario | Input / State | Expected Output / Behavior | Error Handling |
|----|----------|--------------|---------------------------|----------------|
| E05-REQ-07/11 | Reassign | Sophie PUT T → Support, Fanja | 302; kept after reload; old line `unassigned_at` = new `assigned_at`; one open line; log `{team_id, user_id, from:{Support, Hery}}`; toast « Ticket {number} affecté à Fanja. » | none |
| E05-REQ-07 | Team only | Lina PUT T → Logistique, null | team Logistique, no assignee; toast names the team | none |
| E05-REQ-07 | No side effect | status Resolved, due date, linked messages, priority high, conversation assigned to Hery; Lina reassigns | status, priority, due date, `resolved_at`, `closed_at`, requester, linked messages and conversation row unchanged | none |
| E05-REQ-07 | Options | Sophie, Lina, admin, agent open the detail | `assignmentTeams`: [Support]; [Logistique, Support]; all; []. Members: all active, by name, observer and intervenant included, Ancien excluded | none |
| E05-REQ-07 | Observer assignee | Sophie PUT T → Support, Olivia | accepted; Olivia still gets 403 on status and comment | none |
| E05-REQ-08 | Take | Hery, Ivan, Sophie each SELF on F | assigned, team kept, line closed and opened, log, event, toast | none |
| E05-REQ-08 | Already taken | Ivan SELF on F after Hery | nothing written; reload shows Hery | error `assignment` « Ce ticket est déjà affecté à Hery R. » |
| E05-REQ-08 | Not a member | Sophie (requester) SELF on D; admin SELF on F | `can.selfAssign` false; nothing written | 403; admin added to Support: 302 |
| E05-REQ-09 | Wrong assignee | → Support with Lova, Ancien, unknown id, `abc`, `[]` | nothing written | `assigned_user_id`: « Cet agent n'appartient pas à l'équipe choisie. » |
| E05-REQ-10 | R17 dataset | five roles × (PUT, SELF) × (F, T) | PUT: admin, supervisor 302; others 403. SELF on F: supervisor, agent, intervenant 302; admin (no membership), observer 403. SELF on T: refused or no-op, never a change | 403 cases write nothing, even with an invalid body |
| E05-REQ-10 | Foreign current team | Sophie PUT D → Support; same when she is its assignee | visible, `can.assign` false | 403 |
| E05-REQ-10 | Foreign target | Sophie PUT T → Logistique | nothing written | `team_id`: « Choisissez une de vos équipes. » |
| E05-REQ-10 | Bad team | missing, `abc`, unknown | nothing written | « Choisissez une équipe. » |
| E05-REQ-10 | Outside perimeter | Lova SELF on F; Sophie PUT on a Logistique ticket that is not hers; unknown id; agent PUT and observer SELF on an invisible ticket | 404; 404; 404; 403; 403 (permission first) | 404 / 403 |
| E05-REQ-10 | Access lost | `intervenantTicket()`: Ivan reads T and the file of m2; admin reassigns T → Direction | Ivan: 404 on detail, status, comment, file and preview of m2; ticket absent from his list and counter | 404 |
| E05-REQ-10 | Access kept | same, Ivan requester of T, or member of Direction; T moved to another Support member | detail and file still served | none |
| E05-REQ-10 | Access gained | T → Direction, Mamy | before: 404; after: detail with history and comments, linked file 200, conversation still 404, `conversationId` null | none |
| E05-REQ-11 | No change | same team and assignee; same with the assignee deactivated or removed; SELF on own ticket | 0 line, 0 log, 0 event, `updated_at` same, no toast | none |
| E05-REQ-11 | Stale model | service called twice with one instance: → Fanja, then → Lova by Lina | second `from` = Fanja; chained lines, one open | none |
| E05-REQ-11 | Changed meanwhile | stale T moved to Logistique before the lock; Sophie reassigns: not hers; she is its requester or assignee | nothing written | 404; 403 |
| E05-REQ-11 | Taken meanwhile | stale F, taken by Fanja before the lock; Hery self-assigns | nothing written | « Ce ticket est déjà affecté à Fanja. » |
| E05-REQ-11 | Two connections | second connection locks T, reassigns, commits | service waits (55P03 under `lock_timeout`); then `from` = committed value, one open line | see Design Notes |
| E05-REQ-11 | Status race | status changed with a stale model right after a reassignment, and the reverse | both changes kept | none |
| E05-REQ-11 | Database guard | second open line for a ticket | unique violation 23505 | database |
| E05-REQ-11 | Rollback | `ActivityLogger` throws; outer transaction rolled back | row and lines unchanged, `TicketAssigned` not dispatched | none |
| E05-REQ-11 | Creation | ticket created with an assignee | one line, two history rows, `TicketCreated` only | none |
| E05-REQ-11 | Sentences | T → Support·Fanja; T → Support, null; F → Hery | « a réaffecté le ticket de Support · Hery R. à Support · Fanja »; « a réaffecté le ticket de Support · Hery R. à Support »; « a affecté le ticket à Support · Hery R. » | none |
| E05-REQ-12 | `A` | outside a field with `can.assign`; without it (observer, agent who sees « M'affecter ») ; in a field, menu or open dialog; with Ctrl, Alt or Meta | dialog opens; nothing in every other case | none |
| E05-REQ-12 | `?` | any page of the shell; in a field or open dialog | « Raccourcis clavier » opens; nothing | none |
| E05-REQ-12 | Help content | conversation as agent, as observer; ticket as supervisor, as observer; dashboard | only the keys that act there for that user | none |

</intent-contract>

## Code Map

- `app/Domain/Assignments/AssignmentService.php` -- `assignConversation` / `selfAssignConversation` / `writeConversation` are the pattern. `assignTicket` serves `CreateTicket` only and needs the caller's transaction: keep it, reword its « Lot 5 » message and the class docblock.
- `app/Domain/Assignments/{AssignmentRights,Events/ConversationAssigned,Queries/AssignableConversationTeams}.php` -- rights, event and options to extend or mirror.
- `app/Domain/Identity/RolePermissions.php` -- admin and supervisor hold `TicketsSelfAssign`; agent and intervenant hold `TicketsSelfAssignTeam`. Both must be accepted.
- `app/Policies/TicketPolicy.php`; `app/Http/Requests/Tickets/Concerns/ResolvesVisibleTicket.php`; `app/Http/Controllers/AssignConversationController.php`; `app/Http/Requests/Conversations/AssignConversationRequest.php` -- HTTP pattern.
- `app/Http/Controllers/TicketController.php::show` -- `can` array and props; `TicketPresenter::teamOptions`.
- `app/Http/Presenters/Tickets/TicketHistoryPresenter.php::assigned`; `ConversationHistoryPresenter::assigned` -- sentence rule to mirror; the trait `NamesAssignments` already reads `from`.
- `database/migrations/2026_12_26_000000_create_conversation_assignments_table.php` -- partial unique index to mirror.
- Front: `components/conversations/{AssignConversationDialog,ConversationAssignment,ConversationThread}.vue`, `pages/tickets/Show.vue`, `pages/conversations/Index.vue:142-209` (`isTyping`, `onKeydown`), `layouts/app/AppSidebarLayout.vue`, `lib/assignments.ts`, `types/tickets.ts` (`TicketDetailCan`).
- Tests: `tests/Feature/Conversations/{AssignConversationTest,SelfAssignConversationTest}.php`, `tests/Feature/Assignments/ConversationAssignmentConcurrencyTest.php`, `tests/Feature/Tickets/{IntervenantAccessTest,TicketAssignmentTest,TicketHistoryTest}.php`, exact `can` array in `TicketDetailTest.php:119`, `tests/Arch/{AssignmentsTest,TicketsTest}.php`.
- Arch traps: outside `app/Http/Requests`, no `'team_id' =>` in `app/Http`; no name containing `TicketAssignment` outside Assignments (use `AssignTicketController`, `AssignTicketRequest`); every `Ticket::query()` in `app/Http` is followed by `->visibleTo(`.
- Vitest runs in Node without a DOM: keyboard logic must be pure functions.

## Tasks & Acceptance

**Execution:**
- [x] docs/07 Q71 and (Q71) in docs/01-06 -- written during planning; keep in the PR.
- [x] `database/migrations/2026_12_27_000000_add_open_unique_index_to_ticket_assignments.php` -- `ticket_assignments_open_unique` on `(ticket_id) WHERE unassigned_at IS NULL`; `down` drops it -- E05-REQ-11.
- [x] `AssignmentRights` -- `canSelfAssignTicket`, `canSelfAssignSomeTicket` -- E05-REQ-08/10.
- [x] `app/Domain/Assignments/Events/TicketAssigned.php` -- mirror of `ConversationAssigned` -- E05-REQ-11.
- [x] `AssignmentService` -- `reassignTicket`, `selfAssignTicket` per « Service » -- E05-REQ-07..11.
- [x] `app/Domain/Assignments/Queries/AssignableTeams.php` (teams from the rights, all active members, by name), reused by `AssignableConversationTeams`, which keeps its reply filter -- E05-REQ-07.
- [x] `TicketPolicy::assign`, `::selfAssign`; `app/Http/Requests/Tickets/AssignTicketRequest.php`; `app/Http/Controllers/AssignTicketController.php` (`update`, `self`); `routes/web.php` -- per « HTTP » -- E05-REQ-07..10.
- [x] `TicketController::show` -- `can.assign`, `can.selfAssign`, lazy `assignmentTeams` ([] without the right) -- E05-REQ-07/08/10.
- [x] `TicketHistoryPresenter::assigned` -- sentence with `from` -- E05-REQ-11.
- [x] Front per « Client »; `php artisan wayfinder:generate --with-form` -- E05-REQ-07/08/12.
- [x] Tests: `tests/Feature/Tickets/{AssignTicketTest,SelfAssignTicketTest,TicketReassignmentAccessTest}.php`, `tests/Feature/Assignments/TicketAssignmentConcurrencyTest.php`, `TicketHistoryTest`, `TicketDetailTest`, `TicketAssignmentTest`, `tests/Arch/AssignmentsTest.php`, `resources/js/lib/{assignments,shortcuts}.test.ts` -- one test per matrix row plus the story « Verify » as one test.

**Acceptance Criteria:**
- INV-7: the existing arch tests on writers and table names shall pass with their allow-lists unchanged.
- AD-4: `TicketAssigned` shall implement `ShouldDispatchAfterCommit`, take only int or null parameters, and be absent from `BroadcastRealtimeEvents::subscribe()`.
- INV-1: `AssignTicketRequest`, `AssignTicketController`, `AssignableTeams` and `TicketPolicy` shall not contain `RoleName`.
- E05-REQ-10: WHILE `can.assign` is false, « Affecter » and « Réaffecter » shall not render; WHILE `can.selfAssign` is false, « M'affecter » shall not render; neither depends on `can.update`.
- E05-REQ-07: WHEN the ticket has an assignee, button and title shall read « Réaffecter » and « Réaffecter le ticket », otherwise « Affecter » and « Affecter le ticket »; IF the assignee is no longer proposed, THEN the dialog shall show « {nom} ne peut plus recevoir ce ticket. ».
- E05-REQ-07: WHEN a ticket is assigned, an unsent comment draft shall remain.
- E05-REQ-12: `J`, `K`, `R`, `N`, `S`, `T`, `]` and `Échap` shall behave as before on the conversations page.
- Story 5.1: the conversation dialog's texts and behaviour shall not change; its tests shall pass unedited, apart from the concurrency test calling the extracted helper.
- INV-6: WHEN `vendor/bin/pest` runs, the whole suite shall pass on PostgreSQL.

## Implementation Notes

## Plan Change Log

## Review Triage Log

| id | sev | finding | decision |
|---|---|---|---|
| R1 | minor | focus lost when « M'affecter » disappears after a refusal | fixed |
| R2 | minor | `A` permission guard untested | fixed (pure function + tests) |
| R3 | minor | self-assign under-lock 404/403 untested | fixed |
## Design Notes

**Rights:** `canSelfAssignTicket(User, ?int $teamId, ?Perimeter = null)` = (`TicketsSelfAssign` or `TicketsSelfAssignTeam`) and `$teamId` in the user's teams. `canSelfAssignSomeTicket(User)` = holds either permission. `canReassign` and `canReassignSomewhere` are reused as they are.

**Service** (each method opens `DB::transaction` and returns true when something changed):
```php
$row = Ticket::query()->visibleTo($by)->whereKey($ticket->id)->lockForUpdate()->firstOrFail();
```
- `reassignTicket(User $by, Ticket $ticket, Team $team, ?int $assigneeId)`, in this order: (1) current team not reassignable → `AuthorizationException`; (2) target team not reassignable → `team_id` error; (3) identical → false; (4) assignee not in `$team->activeMembers()` → `assigned_user_id` error; (5) write.
- `selfAssignTicket(User $by, Ticket $ticket)`: (1) `canSelfAssignTicket` false → `AuthorizationException`; (2) already mine → false; (3) held by someone else → `assignment` error with the name (`Str::finish`, as in 5.1); (4) same membership check, then write.
- Private write as `writeConversation`: one `$now`, `forceFill` + `save` on the locked row, close open lines, create the new one, `record(TicketAssigned)` with `from` unless both old values are null, dispatch `TicketAssigned($ticketId, $byUserId, $fromTeamId, $fromUserId, $toTeamId, $toUserId)`. Share the line/log code between both subjects only if it stays readable.
- Only the ticket row is locked. `ChangeTicketStatus` and `UpdateTicket` lock the same row and save only their dirty columns, so neither side overwrites the other.
- `TicketAssigned` stays out of creation: story 5.3 notifies the first assignee from `TicketCreated`; two events would notify twice.

**HTTP** (inside `can:tickets.view`, id pattern `[0-9]{1,18}`):
- `PUT /tickets/{ticket}/affectation` → `tickets.assignment.update`; rules and messages as `AssignConversationRequest`.
- `POST /tickets/{ticket}/affectation/moi` → `tickets.assignment.self`. No route middleware can say « either permission »: the controller does `abort_unless(canSelfAssignSomeTicket, 403)`, then `visibleTo` (404), then policy `selfAssign` (403).
- Policy: `assign` = visible and `canReassign(current team)`; `selfAssign` = visible and `canSelfAssignTicket`. It ignores the assignee, so the second taker gets the message, not 403; `show` adds `assigned_user_id === null` for `can.selfAssign`.
- Whoever reassigns is a member of both teams or has global access, so `back()` never lands on a 404.

**Client:**
- Move `AssignConversationDialog.vue` to `components/assignments/AssignDialog.vue`, generic: `title`, `current` (`team`, `assignee`), `teams`, `url`, `reloadOnly` (props re-read on opening), `unavailableText`. The conversation passes its present values; the ticket passes `['assignmentTeams', 'ticket', 'can']`. Keep the reload-then-preselect logic and the `opening` guard untouched.
- `components/tickets/TicketAssignment.vue` in the header of `Show.vue`, before « Modifier », in one wrapper: « M'affecter » and « Affecter » / « Réaffecter ». `preserveState` and `preserveScroll`; error `assignment` → `toast.error`. After « M'affecter » disappears, focus moves to the ticket `h1` (`tabindex="-1"`).
- `lib/shortcuts.ts`, pure and structural (no `instanceof`):
  - `isTypingTarget(target)`, moved from `Index.vue`, with the same selectors plus `[role="alertdialog"]`;
  - `shortcutKey(event, dialogOpen): string | null` → lower-case key, or null when prevented, modified, typing or a dialog is open;
  - `availableShortcuts(component, props)` → `{keys, label}[]`.
- `composables/useShortcuts.ts`: one `window` listener, added on mount and removed on unmount, `dialogOpen` read from the DOM. Used by `conversations/Index.vue`, `tickets/Show.vue` and the shell.
- `A`: `ConversationThread` and `TicketAssignment` expose `openAssignment()`, which does nothing without `can.assign`. Button title « Affecter ( A ) », like « ( S ) ».
- `ShortcutsHelp.vue` in `AppSidebarLayout.vue`, labels from the prototype. Everywhere: `?`, `Échap`. Conversations: `J` `K`; when one is open, `]`, and by right `R` (reply), `N` (addNote), `S` (createTicket or attachMessages), `T` (createTicket), `A` (assign), `Ctrl`+`Entrée` (reply or addNote). Ticket detail: `A` (assign), `Ctrl`+`Entrée` (comment).

**Two-connection test:** extract the setup and cleanup of `ConversationAssignmentConcurrencyTest` into one helper in `tests/Pest.php` (`withCommittedFixtures(array $tables, Closure $test)`), so the strict cleanup order exists once. Tables for a ticket: `ticket_assignments`, `tickets`, `team_members`, `users`, `teams`. Never delete `roles`; check that no row remains.

**Risks:**
1. Access to linked messages follows the ticket: a wrong reassignment exposes or hides client data. Rights on both teams, rechecked under lock; lost, kept and gained tests go through the real route, not `forceFill`.
2. A former assignee's status or comment request already authorised before the reassignment commits may still be written after it. Existing behaviour of those actions, limited to a request in flight and logged with its author; not changed here.
3. The two self-assign permissions: forgetting one locks out agents and intervenants, or supervisors. Five-role dataset.
4. Generic dialog breaking story 5.1: unchanged logic, existing tests, manual check on both screens.
5. Keyboard refactor breaking `J K R N S T ]`: pure functions tested key by key; manual pass.
6. The unique index fails to build if a database already holds two open lines. Only creation wrote lines so far, one per ticket; a failure must stop the migration, not be worked around.
7. Until story 5.4 a colleague's open ticket page is stale; the next action gives 404 or 403. Expected.
8. Q61, Q70 and Q71 are unconfirmed: rights live in `AssignmentRights`, sentences in the presenter, texts in `TicketAssignment.vue`, so a change stays local.

## Verification

**Commands:**
- `docker compose exec app vendor/bin/pest tests/Feature/Tickets tests/Feature/Assignments tests/Feature/Conversations tests/Feature/Activity tests/Arch` -- expected: green, `IntervenantAccessTest` (story 4.7) unedited.
- `docker compose exec app vendor/bin/pest` -- expected: whole suite green on PostgreSQL, twice in a row (no leaked fixture).
- `docker compose exec app php artisan migrate`, then `migrate:rollback --step=1`, then `migrate` -- expected: all succeed on the dev database.
- `docker compose exec app vendor/bin/pint --test`, `… vendor/bin/phpstan analyse --no-progress`, `… npx eslint .`, `… npx vue-tsc --noEmit`, `… npm test`, `… npm run build` -- expected: all clean.

**Manual checks (if no CLI):**
- Dev stack with throwaway accounts: a supervisor reassigns a ticket with `A`, reloads, reads the history; a comment draft survives; an intervenant takes a free ticket while a second browser takes it too and reads the refusal; the ticket then moves to another team and the intervenant gets 404.
- `?` on the dashboard, a conversation and a ticket; `?` and `A` typed in the composer and in the comment field only write text; the conversation dialog behaves as in story 5.1.

## Auto Run Result

Status: built. Full Pest 1647 passed (8587 assertions), Vitest 153, Pint, phpstan 0, eslint, vue-tsc, build clean, no secrets. Real stack check (throwaway admin, deactivated afterwards): `?` help, `A` opens the dialog, ticket SAV-000004 moved to « Support test » with toast and history line. New decision: Q71 (À confirmer). Not browser-tested: « M'affecter », focus after refusal.
