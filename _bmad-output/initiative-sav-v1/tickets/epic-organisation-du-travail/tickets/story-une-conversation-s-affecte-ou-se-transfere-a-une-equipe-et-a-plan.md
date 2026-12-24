---
title: "Une conversation s'affecte ou se transfère à une équipe et à un agent, avec son historique"
type: feature
ticket: '1'
created: '2026-12-24'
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
  - _bmad-output/initiative-sav-v1/tickets/epic-organisation-du-travail/tickets/story-une-conversation-s-affecte-ou-se-transfere-a-une-equipe-et-a.md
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

**Traces:** E05-REQ-01, E05-REQ-02, E05-REQ-03, E05-REQ-04, E05-REQ-05, E05-REQ-06, INV-1, INV-5, INV-6, INV-7

**Problem:** A conversation only ever carries the default team set at reception (R26): nobody can assign, transfer or take it, `conversation_assignments` does not exist, and its history is shown nowhere. Q61 left write-time rights, an assignee who became unavailable, dialog texts and history sentences open: written as **Q70** (« À confirmer », docs/07) and carried with (Q70) into docs/01-06 during planning; keep in the PR.

**Approach:** Extend the shared `AssignmentService` with `assignConversation` and `selfAssignConversation`: lock the row inside the actor's perimeter, re-check rights on the locked state, close the open line, open a new one, log, publish an after-commit event. Two routes, two policy abilities, one dialog and one button in the thread header, and a « Historique » section in the context panel with sentences built by the server.

## Boundaries & Constraints

**Always:**
- **INV-1:** permission, then `Conversation::visibleTo` perimeter, then rights on current and target team; checked by the request and again under the lock. Never a role name.
- **INV-5:** `assigned_at` / `unassigned_at` in UTC; history dates sent as ISO Zulu, displayed in `APP_DISPLAY_TIMEZONE`.
- **INV-6:** Pest on PostgreSQL `sav_test`.
- **INV-7:** only `AssignmentService` writes `conversation_assignments` and the team/assignee of a conversation; sole exception `FindOrCreateConversation` (R26, unchanged).
- Row, assignment lines and `activity_logs` succeed or fail together (AD-12); `ConversationAssigned` is `ShouldDispatchAfterCommit` (AD-4).
- Agent eligibility = active member of the chosen team AND `Permission::MessagesReply` (Q61 §4).
- UI texts exactly as Q61/Q70.

**Never:** ticket reassignment, `assignTicket` behaviour, `A` and `?` shortcuts (story 5.2); notifications (5.3); any broadcast or `BroadcastRealtimeEvents` entry (5.4); changing `visibleTo`, `RolePermissions`, `Permission`, status, priority, unread count or linked tickets; a line for the default team or a data backfill; a JSON endpoint; clearing the team.

## I/O & Edge-Case Matrix

Fixture `assignmentPerimeter()` (in `tests/Pest.php`) = `conversationPerimeter()` + **Lova** (agent, Logistique), **Fanja** (agent, Support), **Ancien Agent** (inactive agent, Support), **Lina** (supervisor, Support and Logistique). **C** = Support, assigned to Hery; **F** = `S-open` (Support, free); **N** = `N-none` (no team). PUT = `conversations.assignment.update` `{team_id, assigned_user_id}`; SELF = `conversations.assignment.self`.

| ID | Scenario | Input / State | Expected Output / Behavior | Error Handling |
|----|----------|--------------|---------------------------|----------------|
| E05-REQ-01/05 | Transfer | Lina PUT C → Logistique, Lova | 302; kept after reload; old line has `unassigned_at` = new `assigned_at`; one open line; log `{team_id, user_id, from:{Support, Hery}}`; toast « Conversation affectée à Lova. » | none |
| E05-REQ-01 | Team only | Sophie PUT C → Support, null | assignee null, team kept; toast « Conversation affectée à Support. » | none |
| E05-REQ-01 | No side effect | closed, unread 3, priority high, one linked ticket; Lina assigns | those values, `last_message_at` and the ticket row unchanged | none |
| E05-REQ-01 | First assignment | F → Fanja; admin assigns N → Support | F: one line, `from` = `{Support, null}`; N: one line, no `from` key | none |
| E05-REQ-01 | Options | Sophie, Lina, admin, agent open the detail | `assignmentTeams`: [Support]; [Logistique, Support]; all teams by name; []. Members: active and able to reply, by name (no observer, intervenant, inactive) | none |
| E05-REQ-02 | Take | Hery SELF on F | assigned to Hery, team kept, one line, log and event | none |
| E05-REQ-02 | Already taken | Fanja SELF on F after Hery | nothing written; reload shows Hery | error `assignment` « Cette conversation est déjà affectée à Hery R. » |
| E05-REQ-02 | Self rights | SELF on F: Sophie and Hery 302, admin (no membership), observer, intervenant 403; admin member of Support 302; admin on N 403 | per dataset; `can.selfAssign` agrees with each | 403 |
| E05-REQ-03 | Wrong agent | → Support with Lova; Ancien Agent; unknown id | nothing written | `assigned_user_id`: « Cet agent n'appartient pas à l'équipe choisie. » |
| E05-REQ-03 | Cannot reply | → Support with observer; intervenant | nothing written | `assigned_user_id`: « Cet agent ne peut pas traiter les conversations. » |
| E05-REQ-04 | Role matrix | PUT on F: admin, supervisor 302; agent, observer, intervenant 403 | 403 cases write nothing, even with an invalid body | 403 |
| E05-REQ-04 | Foreign target | Sophie PUT C → Logistique | nothing written | `team_id`: « Choisissez une de vos équipes. » |
| E05-REQ-04 | Foreign current team | Sophie is assignee of a Logistique conversation; PUT → Support | visible, `can.assign` false | 403 (Q70 §1) |
| E05-REQ-04 | Outside perimeter | Sophie PUT, Hery SELF on `L-free`; unknown id; agent PUT on `L-free` | 404; 404; 404; 403 (permission first) | 404 / 403 |
| E05-REQ-04 | Bad input | `team_id` missing, `abc`, unknown; `assigned_user_id` = `abc`, `[]` | nothing written | « Choisissez une équipe. »; « Cet agent n'appartient pas à l'équipe choisie. » |
| E05-REQ-05 | No change | same team and agent; same with the agent since deactivated or removed; SELF on own conversation | 0 line, 0 log, 0 event, `updated_at` same, no toast | no error (Q70 §3) |
| E05-REQ-05 | Stale model | service called twice with the same instance loaded at the start: → Fanja, then → Lova by Lina | second `from` = Fanja; two chained lines, one open | none |
| E05-REQ-05 | Changed meanwhile | service called with a stale C, transferred to Logistique before the lock: by Sophie; by Sophie also set as its assignee | nothing written | 404; 403 (Q70 §2) |
| E05-REQ-05 | Two connections | second connection holds the row lock, reassigns, commits | service waits (`lock_timeout` → SQLSTATE 55P03); once released, `from` = committed value, one open line | see Design Notes |
| E05-REQ-05 | Database guard | insert a second open line for a conversation | unique violation 23505 | database |
| E05-REQ-05 | Rollback | `ActivityLogger` throws; outer transaction rolled back | row and lines unchanged, `ConversationAssigned` not dispatched | none |
| E05-REQ-06 | History | F assigned, closed, reopened; then C transferred; then priority changed | newest first with author and ISO date: « a rouvert la conversation », « a fermé la conversation », « a affecté la conversation à Support · Hery R. »; « a réaffecté la conversation de Support · Hery R. à Logistique · Lova »; « a changé la priorité de Normale à Haute » | none |
| E05-REQ-06 | Scope and cap | 55 logs; a ticket log with the same subject id; an unknown action | 50 newest; ticket log excluded; unknown action skipped | none |

</intent-contract>

## Code Map

- `app/Domain/Assignments/AssignmentService.php`, `Models/TicketAssignment.php` -- service to extend, model to mirror. `assignTicket` requires the caller's transaction; leave it as is.
- `app/Domain/Conversations/Actions/ChangeConversationStatus.php` -- precedent: lock, re-read, no-op, log, event.
- `app/Domain/Conversations/Models/Conversation.php` -- `visibleTo`; `team_id` is fillable only for `FindOrCreateConversation`; leave it.
- `app/Domain/Identity/Perimeter.php` -- `globalFor`, `teamIds` (cached per instance: build a fresh one in the service). `User::hasPermission` reads `role`: eager load it.
- `app/Domain/Teams/Models/Team.php::activeMembers`; `app/Domain/Tickets/Queries/TicketTeamOptions.php`; `TicketPresenter::teamOptions(Collection, mineIds)` -- reuse the presenter method and the TS type `TicketTeamOption`.
- `app/Policies/ConversationPolicy.php`; `app/Http/Requests/Conversations/Concerns/ResolvesVisibleConversation.php`; `ConversationStateController.php` -- HTTP pattern (flash toast, `back()`).
- `app/Http/Controllers/ConversationController.php::show`, `ConversationPresenter::detail` (`can`).
- `app/Domain/Tickets/Queries/TicketHistory.php`, `app/Http/Presenters/Tickets/TicketHistoryPresenter.php` (`names`, `assigned`) -- history pattern.
- `database/migrations/2026_12_23_000000_create_tickets_tables.php:47` -- table to mirror.
- Front: `components/conversations/{ConversationThread.vue:397-421,ConversationActions.vue,ContextPanel.vue}`, `components/tickets/{NewTicketDialog,TicketHistory}.vue`, `lib/tickets.ts` (`agentChoices`, `NO_AGENT`, `agentAfterTeamChange`), `lib/realtime.ts` (`THREAD_PROPS`), `pages/conversations/Index.vue`.
- Tests: `tests/Pest.php:257` (`conversationPerimeter`), `tests/Feature/Tickets/TicketNumberTest.php:46` (`pgsql_concurrent`), `tests/Feature/Activity/ActivityLogTest.php:76` (closed action list), `tests/Arch/TicketsTest.php`.
- Arch traps: outside `app/Http/Requests`, no `'team_id' =>` in `app/Http`; no class outside Assignments may be named `ConversationAssignment*`.

## Tasks & Acceptance

**Execution:**
- [x] docs/07 Q70 and (Q70) in docs/01-06 -- written during planning; keep in the PR.
- [ ] `database/migrations/2026_12_26_000000_create_conversation_assignments_table.php` -- mirror of `ticket_assignments` (restrict FKs, index `(conversation_id, assigned_at)`) plus partial unique index `(conversation_id) WHERE unassigned_at IS NULL` -- E05-REQ-05.
- [ ] `app/Domain/Assignments/Models/ConversationAssignment.php`; `ActivityAction::ConversationAssigned = 'conversation.assigned'` after the priority case -- E05-REQ-05.
- [ ] `app/Domain/Assignments/AssignmentRights.php` -- rights on teams, shared with 5.2 and 5.10 -- E05-REQ-04.
- [ ] `app/Domain/Assignments/Events/ConversationAssigned.php` -- ids and author only -- E05-REQ-05.
- [ ] `AssignmentService` -- two methods per « Service » -- E05-REQ-01..05.
- [ ] `app/Domain/Assignments/Queries/AssignableConversationTeams.php` -- teams from the rights, `activeMembers` filtered on `MessagesReply`, by name -- E05-REQ-01.
- [ ] `ConversationPolicy::assign`, `::selfAssign`; `app/Http/Requests/Conversations/AssignConversationRequest.php`; `app/Http/Controllers/AssignConversationController.php` (`update`, `self`); `routes/web.php` -- per « HTTP » -- E05-REQ-01..04.
- [ ] `app/Domain/Conversations/Queries/ConversationHistory.php` (limit 50); `app/Http/Presenters/Conversations/ConversationHistoryPresenter.php`; trait `app/Http/Presenters/Concerns/NamesAssignments.php` extracted from `TicketHistoryPresenter` (ticket output unchanged) -- E05-REQ-06.
- [ ] `ConversationPresenter::detail` `can.assign`, `can.selfAssign`; `ConversationController::show` lazy props `assignmentTeams` ([] without the right) and `conversationHistory` -- E05-REQ-01/04/06.
- [ ] Front per « Client »; `php artisan wayfinder:generate --with-form` -- E05-REQ-01/02/04/06.
- [ ] Tests: `tests/Feature/Conversations/{AssignConversationTest,SelfAssignConversationTest,ConversationHistoryTest}.php`, `tests/Feature/Assignments/ConversationAssignmentConcurrencyTest.php`, `tests/Arch/AssignmentsTest.php`, `ActivityLogTest`, exact `can` arrays in existing tests, `resources/js/lib/assignments.test.ts` -- one test per matrix row plus the story « Verify » as one test.

**Acceptance Criteria:**
- INV-7: WHEN `tests/Arch` runs, `conversation_assignments`, `ConversationAssignment` and `TicketAssignment` (whole words) shall appear in `app/` only under `app/Domain/Assignments/`.
- INV-7: WHEN `tests/Arch` runs, no file of `app/` outside `app/Http/Requests/` shall write `team_id` or `assigned_user_id` (array key `'x' =>` or property assignment `->x =`) except `AssignmentService.php` and `FindOrCreateConversation.php`, and `assigned_user_id` shall stay non-fillable on `Conversation`. The test shall first prove its patterns catch a sample offender.
- AD-4: `ConversationAssigned` shall implement `ShouldDispatchAfterCommit`, take only int or null parameters, and be absent from `BroadcastRealtimeEvents::subscribe()`.
- INV-1: `AssignmentRights`, `AssignmentService`, `AssignableConversationTeams` and `AssignConversationRequest` shall not contain `RoleName`.
- E05-REQ-04: WHILE `can.assign` is false, « Affecter » shall not render; WHILE `can.selfAssign` is false, « M'affecter » shall not render; neither depends on `can.update`.
- E05-REQ-01: WHEN the dialog opens, it shall preselect the current team and agent; WHEN the team changes, it shall select « Personne en particulier »; IF the current assignee is not proposed, THEN it shall show « {nom} ne peut plus recevoir cette conversation. » (Vitest).
- E05-REQ-06: the panel shall show each entry with author, sentence and `<time>` (`formatRelative`, title `formatFull`), or « Aucune action enregistrée. ».
- INV-6: WHEN `vendor/bin/pest` runs, the whole suite shall pass on PostgreSQL.

## Implementation Notes

## Plan Change Log

## Review Triage Log

| id | sev | finding | decision |
|---|---|---|---|
| M1 | minor | dialog could open on stale options and silently unassign | fixed (reload on open, controls disabled meanwhile) |
| M2 | minor | self-assign re-check under lock untested | fixed |
| M3 | minor | `can.selfAssign` on assigned conversation untested | fixed |
| M4 | minor | concurrency cleanup could leak fixtures | fixed (nested try/finally) |
| M5 | minor | warning not linked to the field; focus lost after « M'affecter » | fixed |
## Design Notes

**Rights** (`AssignmentRights`, final, stateless):
- `canReassign(User, ?int $teamId, ?Perimeter = null): bool` = `AssignmentsReassignAll`, or `AssignmentsReassignTeam` and `$teamId` in the user's teams. A null team therefore needs the global right.
- `canReassignSomewhere(User): bool` = holds either permission.

**Service** (each method opens `DB::transaction`, returns true when something changed):
```php
$row = Conversation::query()->visibleTo($by)->whereKey($conversation->id)->lockForUpdate()->firstOrFail();
```
PostgreSQL re-evaluates the perimeter on the row version it finally locks, so a conversation that left the perimeter gives 404.
- `assignConversation(User $by, Conversation $conversation, Team $team, ?int $assigneeId)`, in this order: (1) current team not reassignable → `AuthorizationException`; (2) target team not reassignable → `team_id` error; (3) identical → false; (4) `$team->activeMembers()->with('role')->find($assigneeId)` missing, then without `MessagesReply` → `assigned_user_id` errors; (5) write.
- `selfAssignConversation(User $by, Conversation $conversation)`: (1) no `ConversationsSelfAssign`, no team, or not a member of the locked team → `AuthorizationException`; (2) already mine → false; (3) assigned to someone else → `assignment` error with the name; (4) same eligibility check, then write.
- Private write: one `$now`; `forceFill` + `save`; update open lines with `unassigned_at = $now`; create the new line; `record(...)` with `from` unless both old values are null; dispatch `ConversationAssigned($conversationId, $byUserId, $fromTeamId, $fromUserId, $toTeamId, $toUserId)`. Stories 5.3 and 5.4 need the old values.
- A membership removed or an account deactivated just after step 4 is the same outcome as doing so after the assignment (Q61 §6): no extra lock. Only the conversation row is locked, so there is no lock order to respect.

**HTTP** (inside `can:conversations.view`, id pattern `[0-9]{1,18}`):
- `PUT /conversations/{conversation}/affectation` → `conversations.assignment.update`. No route middleware can say « either permission »: the request's `authorize()` does `abort_unless(canReassignSomewhere, 403)`, then `conversation()` (404), then policy `assign`. Rules: `team_id` required, integer, exists; `assigned_user_id` nullable, integer. Eligibility stays in the service only.
- `POST /conversations/{conversation}/affectation/moi` → `conversations.assignment.self`, middleware `can:conversations.self_assign`, then 404, then policy `selfAssign`.
- Policy: `assign` = visible and `canReassign(current team)`; `selfAssign` = permission, visible and member of the current team. `selfAssign` ignores the assignee, otherwise the second taker would get 403 instead of the message; the presenter adds `assignee === null` for `can.selfAssign`.
- Toast only when the service returns true: agent name, else team name.

**Client:**
- `lib/assignments.ts`: `initialAssignment(conversation, teams)` → `{teamId, agentId, unavailable: string | null}` (team null if not proposed); agent menu through `agentChoices`.
- `AssignConversationDialog.vue`: `useForm`, errors under each field, focus and layout as `NewTicketDialog`. State is set on opening only, so a realtime reload does not erase a choice.
- `ConversationAssignment.vue` in the header holds « M'affecter » and « Affecter »; `preserveState` and `preserveScroll` keep composer drafts; error `assignment` → `toast.error`. Move `ml-auto` to a wrapper shared with `ConversationActions`.
- `ContextPanel.vue`: « Historique » after the tickets. Add `conversationHistory` to `THREAD_PROPS` so a close or a priority change refreshes it live; do not add `assignmentTeams`.

**Two-connection test:** `RefreshDatabase` hides default-connection fixtures from a second connection. Create and commit them with `pgsql_concurrent` as temporary default connection, then restore the default. The second connection locks the row; the service on the default connection runs under `SET LOCAL lock_timeout = '200ms'` and must fail with 55P03; the second connection reassigns (row and lines) and commits; the service, given the stale model, must then record the committed value in `from`. In `finally`: restore the default connection, roll both back **before** deleting the committed rows (children first, never `roles`), then purge `pgsql_concurrent`. Check that no row remains.

**Risks:**
1. Lost or widened access: a transfer changes who reads the thread. Rights on both teams, rechecked under lock; role matrix, foreign team and stale-model tests.
2. Inconsistent row and history: one transaction, partial unique index, rollback test.
3. A future direct write bypassing the service: arch test over all of `app/`, with a sample offender.
4. Committed fixtures leaking into other tests: isolated file, strict cleanup order, final emptiness check.
5. Ticket history regression through the extracted trait: existing `TicketHistoryTest` must pass unedited.
6. Until story 5.4, colleagues see a transfer only on reload; the former agent then gets 404. Expected, not a defect.
7. Q61 and Q70 are unconfirmed: rights live in `AssignmentRights`, sentences in the presenter, so a change stays local.

## Verification

**Commands:**
- `docker compose exec app vendor/bin/pest tests/Feature/Conversations tests/Feature/Assignments tests/Feature/Tickets tests/Feature/Activity tests/Arch` -- expected: green.
- `docker compose exec app vendor/bin/pest` -- expected: whole suite green on PostgreSQL, twice in a row (no leaked fixture).
- `docker compose exec app php artisan migrate:rollback --step=1 && docker compose exec app php artisan migrate` -- expected: both succeed on the dev database.
- `docker compose exec app vendor/bin/pint --test`, `… vendor/bin/phpstan analyse --no-progress`, `… npx eslint .`, `… npx vue-tsc --noEmit`, `… npm test`, `… npm run build` -- expected: all clean.

**Manual checks (if no CLI):**
- Dev stack with throwaway accounts: a supervisor of two teams transfers a conversation, reloads, reads the history; an agent uses « M'affecter » while a second browser does the same and reads the refusal; an observer sees neither button; a reply draft survives an assignment.

## Auto Run Result

Status: built. Full Pest: 1573 passed and 1 obsolete assertion (the assignments table did not exist yet), updated and its file rerun (15/15); CI runs the whole suite. Vitest 108, Pint, phpstan 0, eslint, vue-tsc, build clean, no secrets. Real stack check (throwaway admin, deactivated afterwards): conversation transferred to « Direction », toast, header and history updated. New decision: Q70 (À confirmer). Not browser-tested: « M'affecter », dialog focus.
