---
title: "Les tickets et les affectations se mettent à jour en direct chez ceux qui les voient"
type: feature
ticket: '4'
created: '2026-12-25'
status: built
baseline_revision: ''
route: full
route_source: auto
risk: medium
review: quick
review_source: pinned
lenses_ran: [quick]
review_loop_iteration: 1
followup_review_recommended: false
context:
  - _bmad-output/initiative-sav-v1/tickets/epic-organisation-du-travail/tickets/story-les-tickets-et-les-affectations-se-mettent-a-jour-en-direct.md
  - _bmad-output/initiative-sav-v1/ux-system-sav/EXPERIENCE.md
  - _bmad-output/initiative-sav-v1/arch-spine-sav/arch-spine-sav.md
  - docs/03-ecrans-et-parcours.md
  - docs/05-architecture-et-deploiement.md
  - docs/07-questions-ouvertes.md
  - AGENTS.md
warnings: [oversized]
deferred: []
---

<intent-contract>

## Intent

**Traces:** E05-REQ-20, E05-REQ-21, E05-REQ-22, E05-REQ-23, E05-REQ-24, INV-1, INV-4, INV-6

**Problem:** Ticket and assignment events are published after commit but never broadcast, so ticket screens, badges and assignees change only on a manual reload. Q63 left the meaning of `id`, the last signal, the return to the list and the followed screens open: written as **Q73** (« À confirmer », docs/07) and carried with (Q73) into docs/01, 02, 03, 05 and 06 during planning; keep in the PR.

**Approach:** Extend the single broadcaster `BroadcastRealtimeEvents` with the seven events, add one private channel `team.{id}.tickets`, and let the ticket and conversation pages run grouped partial reloads through the existing controllers. A live reload answered 404 for the open element returns to its list.

## Boundaries & Constraints

**Always:**
- **INV-1:** channel access and personal recipients come from permission plus perimeter (`visibleTo`), never a role name.
- **INV-4:** payload is exactly `{type, id, ticketId}` or `{type, id, conversationId}`; logs hold the event name and ids, never the exception message.
- **INV-6:** Pest on PostgreSQL `sav_test`.
- `ShouldBroadcastNow`, `event()`, wrapped by `guarded()`: a dead Reverb or a failing lookup never fails the action (Q49 §3).
- No signal to a user who does not see the element, except the last signal of a reassignment (Q63 §4, Q73 §2).
- Nothing about a ticket goes to a `conversation.*`, `team.*.conversations` or `conversations.unrouted` channel.

**Never:** changing the actions or `AssignmentService`, the domain event constructors, `visibleTo`, `RolePermissions`, existing channel rules or existing conversation events; resetting unread from a live reload (R27); sending data in a payload and patching it client-side; a JSON endpoint; live dashboard or workload (5.9, 5.10); live customer sheets; broadcasting tags; a new npm or Composer dependency.

## I/O & Edge-Case Matrix

Fixture `assignmentTickets()`: Support = Sophie (supervisor), Hery and Fanja (agents), Olivia (observer), Ivan (intervenant), Lina (supervisor), Ancien (inactive); Logistique = Lova, Lina; admin without a team. **T** = Support, Hery, requested by the admin; **F** = Support, free; **D** = Logistique, requested by Sophie. **C** = conversation, Support, Hery. `t(X)` = `private-team.{X}.tickets`, `u(X)` = `private-user.{X}`.

| ID | Scenario | Input / State | Expected Output / Behavior | Error Handling |
|----|----------|--------------|---------------------------|----------------|
| E05-REQ-20 | Five roles on `team.{Support,Logistique}.tickets` | admin; Sophie, Hery, Olivia, Ivan | 200/200; 200/403 for the four others | 403 |
| E05-REQ-20 | Assignee or requester outside the team | Sophie on Logistique (requester of D) | refused; served by her personal channel | 403 |
| E05-REQ-20 | Deactivated; guest; unknown id; `abc`, `5abc`, `-1`, 20 digits | any team ticket channel | refused, no server error | 403 (web middleware may redirect a deactivated account) |
| E05-REQ-20 | Intervenant on conversation channels | Ivan: `conversation.{C}`, `team.{Support}.conversations`, unrouted | refused | 403 |
| E05-REQ-20 | Shared list | `props.realtime.tickets` | admin: every team; others: own teams by id, Ivan included; guest: `realtime` null | none |
| E05-REQ-21 | One event per action | create, update, status, attach 2 messages, comment on a Direction ticket requested by Fanja, held by Mamy | exactly one signal each, on t(Direction), u(Mamy), u(Fanja); `id` = comment id for the comment, otherwise ticket id | none |
| E05-REQ-21 | Creation with an assignee | Hery creates for Fanja | `ticket.created` only, no `ticket.assigned` | none |
| E05-REQ-21 | Same person assignee and requester; no assignee | self-owned ticket; F | each channel at most once; no null channel | none |
| E05-REQ-21 | Recipient cannot see it | assignee or requester deactivated, or without `tickets.view` | personal channel dropped, team channel kept | none |
| E05-REQ-21 | Personal check throws | `User` lookup fails | team signal still sent | `Log::warning`, ids only |
| E05-REQ-21 | Nothing changed | same status, same fields, messages already linked, same assignment | no signal | none |
| E05-REQ-21 | Linked conversation | every action on a ticket linked to C | no channel name containing `conversation` | none |
| E05-REQ-21 | Rollback; Reverb down | history write fails; failing broadcaster | no signal; action saved with its redirect and toast | one warning `{event, id, ticket_id}` |
| E05-REQ-22 | Ticket moved | T: Support · Hery → Logistique · Lova | one `ticket.assigned` on t(Logistique), t(Support), u(Lova), u(admin), u(Hery) | none |
| E05-REQ-22 | Following signal | then a status change on T | t(Logistique), u(Lova), u(admin) only | none |
| E05-REQ-22 | Former assignee | deactivated; role without the view permission of that element type | not signalled | none |
| E05-REQ-22 | Same team; self-assign | T → Fanja; Hery takes F | t(Support) once, both assignees; t(Support), u(Hery), u(admin) | none |
| E05-REQ-22 | Conversation moved | C: Support · Hery → Logistique · Lova | one `conversation.assigned` on `conversation.{C}`, both `team.*.conversations`, u(Lova), u(Hery) | none |
| E05-REQ-22 | Conversation without a team | N → Support | `conversation.{N}`, `conversations.unrouted`, Support | none |
| E05-REQ-23 | List | partial reload of `tickets`, `navigation` with view, filters, page 2 | same URL and filters; no menu query | none |
| E05-REQ-23 | Last page emptied live | 51 rows, page 2, the last row leaves | redirect to the last existing page, not an empty list | 302 |
| E05-REQ-23 | `customerOptions` alone | dialog search | list not queried, no redirect | none |
| E05-REQ-23 | Detail | colleague changes the status while a comment is typed | status, comments, linked messages, history current; draft, focus, scroll, open dialog and its values kept | none |
| E05-REQ-23 | Conversation page | ticket event, conversation open; none open | badges, « Tickets de cette conversation » and counter; counter only. Draft, selection and unread kept | none |
| E05-REQ-23 | Burst | three events within 300 ms, same event on two channels | one reload on the union of props | none |
| E05-REQ-23 | Access lost | open ticket or conversation leaves the perimeter; live reload gets 404 | list replaces the page, « Cet élément n'est plus accessible. » once; conversation list keeps filters and page | no error overlay |
| E05-REQ-23 | Already elsewhere | 404 arrives after the user opened another page | ignored | none |
| E05-REQ-23 | Permission lost | live reload gets 403 | existing « Vous n'avez pas accès à cette page. » | 403 |
| E05-REQ-24 | Connection lost, then back | `/tickets`, `/tickets/{id}`, conversation page | same props every 30 s; stops and reloads once on return | none |

</intent-contract>

## Code Map

- `app/Domain/Realtime/{BroadcastRealtimeEvents,Channels}.php`, `Enums/RealtimeEvent.php`, `Events/ConversationUpdate.php` -- subscriber table, `guarded()`, `assigneeSees()`; event class to mirror.
- `app/Domain/Tickets/Events/*.php`, `app/Domain/Assignments/Events/*.php` -- all after commit, ids only; assignments carry from/to team and user. Only their « aucune diffusion » comments change.
- `app/Broadcasting/TeamConversationsChannel.php`, `routes/channels.php` -- pattern of the new channel.
- `app/Policies/TicketPolicy.php` -- no `view` ability yet; `ConversationPolicy::view` is the model.
- `app/Http/Middleware/HandleInertiaRequests.php` -- `realtime` prop, `conversationTeamIds()`, shared `Perimeter`.
- `app/Http/Controllers/TicketController.php` -- `index` redirects an out-of-range page on full visits only; `show` props are ready for partial reloads. `ConversationController::listProps` redirects inside the `conversations` closure: do the same.
- `resources/js/composables/useRealtime.ts`, `lib/realtime.ts`, `lib/notifications.ts` -- `reloadProps` (one in flight), scheduler, fallback, `useConversationRealtime`.
- `resources/js/pages/tickets/{Index,Show}.vue`, `pages/conversations/Index.vue`, `types/global.d.ts`.
- `components/assignments/AssignDialog.vue`, `tickets/{TicketComments,EditTicketDialog}.vue` -- set their values on opening only and are keyed by ticket: a partial reload keeps them. No change expected.
- Traps:
  - `CONVERSATION_EVENTS` is « every event but two »: ticket events must be excluded, `conversation.assigned` kept. `realtime.test.ts` fixes its length.
  - Six arch tests assert the opposite of this story: `AssignmentsTest` (2), `TicketsTest` (3), `TicketCommentsTest` (1) say « does not broadcast ». Invert only that assertion; keep after-commit and parameter checks.
  - `RealtimePropsTest` fixes the keys of `realtime`. `NotificationRealtimeTest` (Reverb down) expects one warning: the assignment now logs its own; filter on `notification.created`, keep the count.
  - `TicketCommentsTest` forbids the word `TicketComment` in `app/Domain/Realtime` (`TicketCommentAdded` passes); `RealtimeTest` allows only int, array and `RealtimeEvent` in broadcast constructors, and channel names only in `Channels`; INV-7 arch tests forbid `'team_id' =>` writes.
  - Test helpers are global functions: `fakeBroadcasts` and `broadcastUpdates` already exist in `BroadcastEventsTest.php`, `captureLogs` in `Pest.php`. A new file also has to run alone.

## Tasks & Acceptance

**Execution:**
- [x] docs/07 Q73 and (Q73) in docs/01, 02, 03, 05, 06 -- written during planning; keep in the PR.
- [x] `RealtimeEvent.php` -- add the six `ticket.*` cases of Q63 §2 and `conversation.assigned`; `php artisan enums:export` -- E05-REQ-21/22.
- [x] `Channels.php`, `app/Broadcasting/TeamTicketsChannel.php`, `routes/channels.php` -- `teamTickets()`; `tickets.view_all`, or `tickets.view` and membership -- E05-REQ-20.
- [x] `TicketPolicy.php` -- `view`: `tickets.view` and `visibleTo` -- E05-REQ-21.
- [x] `app/Domain/Realtime/Events/TicketUpdate.php`, `BroadcastRealtimeEvents.php` -- per « Recipients »; update the class comment and those of the seven domain events -- E05-REQ-21/22.
- [x] `HandleInertiaRequests.php`, `types/global.d.ts` -- `realtime.tickets` -- E05-REQ-20/23.
- [x] `TicketController::index` -- move the out-of-range redirect into the `tickets` closure -- E05-REQ-23.
- [x] `lib/realtime.ts`, `composables/useRealtime.ts`, the three pages -- per « Client » -- E05-REQ-23/24.
- [x] Tests: new `tests/Feature/Realtime/TicketBroadcastTest.php` (helpers `fakeTicketBroadcasts()`, `ticketSignals()`, `assignmentSignals()`) and `tests/Feature/Tickets/TicketLiveReloadTest.php` (helper `partialReload()`); extend `ChannelAuthorizationTest`, `RealtimePropsTest`, `realtime.test.ts`; adapt the tests listed in « Traps ». `grep -rn "function name" tests` before adding any helper.

**Acceptance Criteria:**
- INV-1: `TeamTicketsChannel` and `BroadcastRealtimeEvents` shall not contain `RoleName`.
- INV-4: WHEN every ticket and assignment action runs on data seeded with distinctive title, description, comment, customer and user names, none of these texts shall appear in any payload, channel name or realtime log.
- E05-REQ-21/22: for each of the five roles, a personal channel shall be signalled if and only if the user is active and `visibleTo` returns the element, the former assignee of a reassignment excepted.
- E05-REQ-23: a partial reload of the detail shall return only the requested props and shall answer 404 as soon as the ticket leaves the perimeter.
- Q49: `ConversationChannel`, `TeamConversationsChannel`, `UnroutedConversationsChannel` and `UserChannel` shall be unedited, and `BroadcastEventsTest` shall pass unedited.
- INV-6: WHEN `vendor/bin/pest` runs, the whole suite shall pass on PostgreSQL.

## Implementation Notes

## Plan Change Log

## Review Triage Log

| id | sev | finding | decision |
|---|---|---|---|
| R1 | minor | a live 404 could cancel the user's in-flight submit | fixed (waits, then re-checks) |
| R2 | minor | add-to-ticket dialog could submit a ticket removed from the list | fixed (submit disabled) |
| R3 | minor | lost-element decision untested | fixed (pure function + tests) |
## Design Notes

**Recipients** (row re-read by id; missing row = no signal; channels de-duplicated):

| Domain event | Signal, `id` | Channels |
|---|---|---|
| `TicketCreated`, `TicketUpdated`, `TicketStatusChanged`, `TicketMessagesAdded` | `ticket.*`, ticket | current team; assignee and requester if active and `can('view')` |
| `TicketCommentAdded` | `ticket.comment_added`, comment | same |
| `TicketAssigned` | `ticket.assigned`, ticket | event's new and former teams; new assignee and requester if they see it; former assignee if active with `tickets.view` |
| `ConversationAssigned` | `conversation.assigned`, conversation | the conversation; new and former teams (`unrouted` for a null former team); new assignee if they see it; former assignee if active with `conversations.view` |

Teams and assignees of an assignment come from the event, not the row. Generalise `assigneeSees()` to one guarded check per user: its failure drops that personal channel only. Keep its log message and context for conversations (tested).

**Client:**
- `lib/realtime.ts`, pure and tested: `TICKET_EVENTS`; `TICKET_LIST_PROPS` = `tickets`, `navigation`; `TICKET_DETAIL_PROPS` = `ticket`, `linkedMessages`, `comments`, `history`, `can`, `navigation`; `CONVERSATION_TICKET_PROPS` = `conversationTickets`, `thread`, `navigation`; `fallbackProps(component, conversationOpen)`; `lostElementUrl(...)`.
- `assignmentTeams`, `teamOptions` and `customerOptions` are never reloaded live: dialogs read them on opening, and refreshing them could remove a choice being made.
- Extract the channel-following part of `useConversationRealtime` (teams joined and left, own listeners removed from the shell's personal channel) and reuse it in `useTicketRealtime(props)`. The conversation page also follows the ticket channels, with the same scheduler, so a mixed burst makes one reload.
- Any ticket signal reloads the open detail only if its `ticketId` matches; otherwise it reloads `navigation` alone. The list and the conversation page always reload: a ticket can enter them.
- `reloadProps` passes `preserveErrors: true` (a displayed error survives) and `onHttpException`. On 404, if the current path is still the requested one and `lostElementUrl` gives a URL: return `false` (no Inertia overlay), drop the queued props, visit the list with `replace: true`, then one toast. Otherwise a 404 for a page already left is silently ignored; other statuses keep today's behaviour.
- `lostElementUrl`: `/tickets/{id}` → tickets index; `/conversations/{id}` → conversations index with the current query minus `fil` and `recherche_client`; anything else → null.

Handling the 404 in the client rather than redirecting on the server: a redirect to `/conversations` keeps the same Inertia component, so a partial reload would leave the lost thread on screen.

**Risks:**
1. **Leak through a personal channel:** single visibility check, five-role dataset, exact channel lists asserted.
2. **Lost draft:** no live reload touches form state or option lists; components stay keyed by element.
3. **Extra load:** a ticket event also reloads the open thread; grouped at 300 ms, one request in flight. Accepted for the expected volume.
4. **Slow Reverb:** each action waits 2 s at most, for one broadcast (Q49 §3).
5. **« Modifier » resends the whole form (Q57):** a dialog opened before a colleague's change overwrites it, as today (Q73 §4).
6. Q63 and Q73 are unconfirmed: recipients live in the subscriber, screen behaviour in `lib/realtime.ts`.

## Verification

**Commands:**
- `docker compose exec app vendor/bin/pest tests/Feature/Realtime/TicketBroadcastTest.php` and `… tests/Feature/Tickets/TicketLiveReloadTest.php`, each alone -- expected: green, no undefined helper.
- `docker compose exec app vendor/bin/pest` -- expected: whole suite green, no « Cannot redeclare ».
- `docker compose exec app npm test` -- expected: green.
- `docker compose exec app vendor/bin/pint --test`, `… vendor/bin/phpstan analyse --no-progress`, `… npx eslint .`, `… npx vue-tsc --noEmit`, `… npm run build` -- expected: all clean.

**Manual checks (if no CLI):**
- Two browsers with throwaway accounts: a supervisor reassigns a ticket and changes its status; the colleague's list, detail and counter follow, and the comment being typed and an open dialog stay. The former assignee sees the row disappear; with the ticket open, they land on the list with the message and no error overlay. Repeat with a conversation and filters set.
- In the browser's network panel, frames contain only `type` and ids. Stop `reverb`: banner, reload every 30 s on `/tickets` and on a detail, actions still succeed; restart it: one reload, banner gone.

## Auto Run Result

Status: built. Full Pest 1804 passed (9959 assertions), Vitest 171, Pint, phpstan 0, eslint, vue-tsc, build clean, no secrets. Real stack check (throwaway accounts, deactivated afterwards): status and history update live while a comment draft is kept; moving the ticket to another team sends the former assignee back to the list, counter updated. New decision: Q73 (À confirmer). Not browser-tested: the toast (already gone in the capture), R1 and R2 scenarios.
