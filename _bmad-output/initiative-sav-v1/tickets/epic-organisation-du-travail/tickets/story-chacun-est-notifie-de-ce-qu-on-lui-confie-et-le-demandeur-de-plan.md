---
title: "Chacun est notifié de ce qu'on lui confie, et le demandeur de chaque changement de statut de son ticket"
type: feature
ticket: '3'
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
  - _bmad-output/initiative-sav-v1/tickets/epic-organisation-du-travail/tickets/story-chacun-est-notifie-de-ce-qu-on-lui-confie-et-le-demandeur-de.md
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

**Traces:** E05-REQ-13, E05-REQ-14, E05-REQ-15, E05-REQ-16, E05-REQ-17, E05-REQ-18, E05-REQ-19, INV-1, INV-4, INV-5, INV-6

**Problem:** Nobody learns that a conversation or ticket was given to or taken from them, nor does a requester learn that their ticket changed status. Q62 left triggers, duplicate detection, sentences and the lost-access click open: written as **Q72** (« À confirmer », docs/07) and carried with (Q72) into docs/01-06 during planning; keep in the PR.

**Approach:** A new `app/Domain/Notifications` module listens to `ConversationAssigned`, `TicketAssigned`, `TicketCreated` and `TicketStatusChanged`, and queues one id-only job per recipient on `default`. The job checks account and `visibleTo`, writes one row, then signals `user.{id}`. A bell and `/notifications` recompute access every time they are shown.

## Boundaries & Constraints

**Always:**
- **INV-1:** recipients and displayed items are filtered by `visibleTo`, never by a role name; every notification query is scoped to its owner on the server.
- **INV-4:** no text, title or name in `notifications.data`, job payloads, broadcasts or logs: ids and enum values only.
- **INV-5:** dates stored in UTC, displayed in `APP_DISPLAY_TIMEZONE`.
- **INV-6:** Pest on PostgreSQL `sav_test`.
- A notification failure, Redis being down included, never fails or rolls back the original action.
- UI texts exactly as Q62/Q72.

**Never:** Laravel's polymorphic notifications or `$user->notify()`; changing `AssignmentService`, `CreateTicket`, `visibleTo`, `RolePermissions` or the `user.{id}` authorization; changing `ChangeTicketStatus` beyond passing the author; publishing `TicketAssigned` at creation (Q71 §7); broadcasting ticket or assignment events (5.4); mention notifications (5.5); e-mail, browser notifications, sound, toast, settings, deletion; a GET that marks as read; a new npm or Composer dependency.

## I/O & Edge-Case Matrix

Fixtures: `assignmentTickets()` (Support = Sophie supervisor, Hery and Fanja agents, Olivia observer, Ivan intervenant, Ancien inactive, Lina supervisor; Logistique = Lova, Lina; admin without a team and requester of T and F). **T** = Support, Hery; **F** = Support, free; **C** = conversation, Support, Hery; **S** = `S-open`, Support, free. `ticketPerimeter()` for Direction/Mamy. "0" = no row and no broadcast.

| ID | Scenario | Input / State | Expected Output / Behavior | Error Handling |
|----|----------|--------------|---------------------------|----------------|
| E05-REQ-13 | Assigned by another | Sophie assigns S, then F, to Fanja | Fanja: `conversation.assigned`, `ticket.assigned`; everyone else 0 | none |
| E05-REQ-13/16 | Self-assign | Hery takes S and F | 0 | none |
| E05-REQ-13 | Assigns to oneself | Sophie reassigns T to Sophie | Hery `ticket.unassigned`; Sophie 0 | none |
| E05-REQ-13 | At creation | Hery creates a Direction ticket for Mamy; one for himself; one for a team only | Mamy exactly one `ticket.assigned`, `by_user_id` = Hery; 0; 0 | none |
| E05-REQ-13 | Team only | F → Logistique without assignee | 0, no team member | none |
| E05-REQ-13 | Every role as assignee | Sophie assigns a Support ticket to admin (added to Support), Lina, Fanja, Ivan, Olivia; S to the three who can reply (admin, Lina, Fanja) | one row each, and only for them | none |
| E05-REQ-14 | Still sees it | T: Hery → Fanja in Support | Hery `ticket.unassigned`, Fanja `ticket.assigned` | none |
| E05-REQ-14 | Loses access | T, held by Fanja, → Logistique · Lova by Lina; same for C | Lova notified; Fanja 0 | none |
| E05-REQ-14 | Keeps access otherwise | former assignee is the requester, a member of the new team, or has global access | notified | none |
| E05-REQ-14 | Assignee removed | T → Support, nobody | Hery `ticket.unassigned` | none |
| E05-REQ-14 | Same assignee, new team | Lina holds a ticket; the admin moves it Support → Logistique, still Lina | 0 (Q72 §1) | none |
| E05-REQ-15 | Status changed | ticket requested by Fanja, `pending`; Ivan sets `resolved` | Fanja `ticket.status_changed`, `{from: pending, to: resolved}`; assignee and team 0 | none |
| E05-REQ-15 | Requester changes it; same status | Fanja changes it herself; Ivan re-sends the current status | 0; 0 | none |
| E05-REQ-15 | Requester of each role | requester admin, supervisor, agent, observer, intervenant (role changed since) | one row each: a requester sees the ticket | none |
| E05-REQ-16 | Inactive | recipient deactivated before the job runs | 0 | none |
| E05-REQ-16 | Access lost before the job | event queued, then recipient leaves the team or gets a role without `conversations.view` | 0, for both element types | none |
| E05-REQ-16 | Element or user missing | job with an unknown id | 0, job succeeds | none |
| E05-REQ-16 | Retry | same job handled twice, and two instances with the same `eventId` | one row, one broadcast | none |
| E05-REQ-16 | Not a duplicate | Hery → Fanja → Hery → Fanja | Fanja: two `assigned`, one `unassigned` | none |
| E05-REQ-16 | Database guard | second row with the same `(user_id, event_id)` | unique violation 23505 | database |
| E05-REQ-16 | Write fails | insertion throws; queue push throws; ticket re-read at creation throws | assignment, status, ticket and history kept; HTTP 302 with its toast | `Log::warning`, type and ids only |
| E05-REQ-16 | One recipient fails | job of the former assignee fails | the new assignee is still notified | same log |
| E05-REQ-16 | Rolled back | outer transaction rolled back | no job | none |
| E05-REQ-17 | Bell | 12 rows, 3 unread | 10 newest, the unread in bold; dot true | none |
| E05-REQ-17 | Page | 51 rows; `?page=9`; `?page=abc` | 50 then 1, newest first; last page; first page | redirect / default |
| E05-REQ-17 | Empty | no row | « Aucune notification. » in both; dot false | none |
| E05-REQ-17 | Thin data | rows of the five types | `data` keys ⊂ {conversation_id, ticket_id, by_user_id, from, to}; values int or enum | none |
| E05-REQ-17 | No longer visible | ticket T, title « Secret », then moved out of reach; same for a conversation | `text` = « Cet élément n'est plus accessible. », `detail` null, `canOpen` false; neither number, title, name, author, status nor element id anywhere in the response | none |
| E05-REQ-17 | Visible again | access returns | full sentence again | none |
| E05-REQ-17 | Unknown type or status value | row written by a later version | generic text, not openable, no 500 | none |
| E05-REQ-17 | Constant queries | 1 versus 10 rows of mixed types | same query count for bell and page | none |
| E05-REQ-18 | Open | POST open on an unread row; again | `read_at` set, 302 to the ticket or conversation; first `read_at` kept | none |
| E05-REQ-18 | Lost before the click | same, element out of the perimeter | read, 302 to `/notifications` | none |
| E05-REQ-18 | Mark all | Fanja has 3 unread, Hery 2 | Fanja 0, Hery 2; read dates already set unchanged | none |
| E05-REQ-18 | Someone else's | Hery, then the admin, opens Fanja's; unknown id; `abc` | nothing changed | 404 |
| E05-REQ-18 | Guest; deactivated | any of the four routes | nothing read | redirect to login; session ended as elsewhere |
| E05-REQ-19 | Signal | row created | one `notification.created` on `private-user.{recipient}` only, payload `{type, id}` | none |
| E05-REQ-19 | Reverb down | broadcast throws | row kept, job succeeds, no retry | `Log::warning`, ids only |
| E05-REQ-19 | Channel | owner of each of the five roles; another user; admin on another's channel; deactivated; guest; `user.abc` | 200; 403 for all the others | 403 |
| E05-REQ-19 | Client reload | event with bell closed; open; on `/notifications`; on a conversation with a draft | `navigation`; + bell; + list; draft, scroll and open dialog kept, list and thread not reloaded | none |

</intent-contract>

## Code Map

- `app/Domain/Assignments/Events/{ConversationAssigned,TicketAssigned}.php` -- already carry author and both assignees; change only the « Aucun écouteur » comment.
- `app/Domain/Tickets/Events/TicketStatusChanged.php`, `Actions/ChangeTicketStatus.php` -- no author: add `byUserId`. `TicketCreated` carries only `ticketId`; its author is always `created_by`.
- `app/Domain/Realtime/{BroadcastRealtimeEvents,Channels}.php`, `Enums/RealtimeEvent.php`, `Events/SessionTerminated.php` -- single broadcaster, `guarded()`, and the event to mirror.
- `app/Jobs/Telegram/FetchTelegramAttachment.php` -- job conventions (`default`, after commit, safe `failed()`).
- `app/Http/Middleware/HandleInertiaRequests.php` -- `navigation`, `perimeterOf`; `app/Http/Presenters/Tickets/TicketHistoryPresenter.php` -- French sentences in PHP; `TicketController::index` -- out-of-range page redirect.
- `app/Domain/Identity/Models/User.php` -- `Notifiable` is unused and its `notifications()` expects Laravel's polymorphic table.
- Front: `components/AppSidebar.vue`, `composables/useRealtime.ts` (shell listener, fallback), `lib/realtime.ts` (`CONVERSATION_EVENTS`), `components/conversations/ConversationListPagination.vue`, `lib/dates.ts`, `types/global.d.ts:32`.
- Tests: `tests/Pest.php` fixtures and `useReverbBroadcaster`, `authorizeChannel`, `countQueries`; `tests/Feature/Realtime/*`; `tests/Feature/Tickets/TicketStatusTest.php`; `tests/Arch/{RealtimeTest,TicketsTest}.php`.
- Traps:
  - `TicketsTest` counts any `visibleTo` not written `Ticket::query()->visibleTo(` or `Conversation::query()->visibleTo(` as the widened message scope.
  - `CONVERSATION_EVENTS` is "every event but one": without an exclusion, each notification reloads the conversation page. `realtime.test.ts:31` fixes its length.
  - Tests use the `sync` queue: jobs run inside the request, so existing assignment and status tests now write notifications.
  - `withCommittedFixtures`: put `notifications` first in `$tables` of both concurrency tests, otherwise its foreign key blocks deleting `users`.

## Tasks & Acceptance

**Execution:**
- [x] docs/07 Q72 and (Q72) in docs/01-06 -- written during planning; keep in the PR.
- [x] `database/migrations/2026_12_28_000000_create_notifications_table.php` -- per « Data » -- E05-REQ-16/17.
- [x] `app/Domain/Notifications/{Models/Notification,Enums/NotificationType}.php`, `database/factories/NotificationFactory.php`; remove `Notifiable` from `User` -- E05-REQ-17.
- [x] `TicketStatusChanged` + `ChangeTicketStatus` -- add `int $byUserId` last; update the exact parameter list in `TicketsTest` -- E05-REQ-15/16.
- [x] `app/Domain/Notifications/NotifyConcernedUsers.php` (subscriber, registered in `AppServiceProvider`) -- per « Targeting » -- E05-REQ-13..16.
- [x] `app/Jobs/Notifications/CreateUserNotification.php`, `app/Domain/Notifications/Actions/CreateNotification.php`, `Events/NotificationCreated.php` -- per « Job » -- E05-REQ-16.
- [x] `RealtimeEvent::NotificationCreated`, `app/Domain/Realtime/Events/NotificationSignal.php`, `BroadcastRealtimeEvents`; `php artisan enums:export` -- E05-REQ-19.
- [x] `app/Domain/Notifications/Queries/ListNotifications.php`, `Actions/{MarkNotificationRead,MarkAllNotificationsRead}.php`, `app/Http/Presenters/Notifications/NotificationPresenter.php` -- per « Display » -- E05-REQ-17/18.
- [x] `app/Http/Controllers/NotificationController.php`, `routes/web.php`, `HandleInertiaRequests`; `php artisan wayfinder:generate --with-form` -- per « HTTP » -- E05-REQ-17/18.
- [x] Front per « Client » -- E05-REQ-17..19.
- [x] Comments « Aucun écouteur » on the four events; `queue-default` line in `AGENTS.md` and comment in `compose.yaml`: the worker also creates notifications.
- [x] Tests: `tests/Feature/Notifications/{NotificationRecipientsTest,NotificationJobTest,NotificationDisplayTest,NotificationActionsTest,NotificationRealtimeTest}.php`, `tests/Arch/NotificationsTest.php`, `ChannelAuthorizationTest`, `NavigationPropsTest`, `resources/js/lib/{realtime,notifications}.test.ts` -- one test per matrix row plus the story « Verify » as one test.

**Acceptance Criteria:**
- INV-1: `app/Domain/Notifications`, its job, controller and presenter shall not contain `RoleName`; `Notification::query()` in `app/Http` shall always be scoped to the signed-in user.
- INV-4: the job and `NotificationCreated` constructors shall accept only int, string, array or `NotificationType`; the recipient tests shall seed distinctive title, name and message texts and find none of them in `data`, the queued payload, the broadcast or the logs.
- AD-4: `NotifyConcernedUsers` shall be the only listener that creates notifications, and only `CreateNotification` shall insert into the table.
- E05-REQ-16: for each type, a dataset over the five roles, inside and outside the perimeter, shall show a row if and only if `visibleTo` returns the element.
- E05-REQ-19: `ChannelAuthorizationTest` shall pass with `UserChannel` unedited.
- E05-REQ-17: WHILE a notification is unread, « Notifications » shall show a cyan dot with an accessible « non lues » label; unread rows shall also be announced as unread, not by bold alone.
- Stories 5.1 and 5.2: their tests shall pass unedited, apart from the table lists of the two concurrency tests.
- INV-6: WHEN `vendor/bin/pest` runs, the whole suite shall pass on PostgreSQL.

## Implementation Notes

## Plan Change Log

## Review Triage Log

| id | sev | finding | decision |
|---|---|---|---|
| R1 | major | opening a notification kept the page instance: a comment draft could be posted on another ticket | fixed (`preserveState: false`, keyed components, arch guard) |
| R2 | minor | raw job exception reached logs and failed_jobs | fixed (safe exception, tested with a real worker) |
| R3 | minor | notification page list loaded on partial reloads | fixed |
| R4 | minor | focus lost after « Tout marquer comme lu » | fixed |
## Design Notes

**Data:** `id`, `user_id` (FK, no cascade), `event_id uuid`, `type varchar(50)`, `data jsonb`, `read_at` nullable, timestamps (timezone as in the other tables). Unique `(user_id, event_id)`; index `(user_id, id)`; partial index `(user_id) WHERE read_at IS NULL`. Types: `conversation.assigned`, `conversation.unassigned`, `ticket.assigned`, `ticket.unassigned`, `ticket.status_changed`.

**Targeting** (synchronous subscriber: decides from the event only, checks no access):

| Event | Recipients |
|---|---|
| `ConversationAssigned`, `TicketAssigned` | nothing if `fromUserId === toUserId`; otherwise `toUserId` → assigned, `fromUserId` → unassigned |
| `TicketCreated` | the ticket's `assigned_user_id` → assigned, author `created_by` |
| `TicketStatusChanged` | the ticket's `created_by` → status changed |

- Drop null ids and the author. One `Str::uuid()` per event, created here and carried by the payload: a retry keeps it, a second identical assignment gets another. A hash of the event values would merge A→B→A→B.
- `TicketCreated` stays unchanged, as the story requires: the subscriber reads the row right after commit, in the same request, not in the job, so a later reassignment cannot change the recipient.
- Each handler is wrapped like `BroadcastRealtimeEvents::guarded`, and each recipient's dispatch separately: it runs after commit, so an exception would turn a saved action into a 500.

**Job** `CreateUserNotification(string $eventId, int $userId, NotificationType $type, array $data)`: queue `default`, `ShouldQueueAfterCommit`, `$tries = 3`, `$backoff = [5, 30]`, `$timeout = 30`; `failed()` logs type, event, user and element ids, never the exception message.

`CreateNotification`: load the user, stop if missing or inactive; stop unless the element exists in `visibleTo($user)`; `createOrFirst` on `(user_id, event_id)`; dispatch `NotificationCreated(notificationId, userId)` only if `wasRecentlyCreated`. The event is after-commit and its broadcast is guarded: a dead Reverb must not cause a retry. If the worker dies between insert and signal, the dot appears at the next navigation or reload.

**Display:** `NotificationPresenter` receives the rows and the user, collects ids, then runs one visible-tickets query, one visible-conversations query (with what `displayName()` and `topicLabel()` need) and one author-name query, reusing the request's `Perimeter`. Output: `{id, text, detail, at, unread, canOpen}`. No element id is sent: the server resolves the target on opening. An element absent from the visible set gives the generic text, `detail` null and `canOpen` false; this is the default branch, also used for unknown types.

**HTTP** (in the `auth` group, no permission, ids `[0-9]{1,18}`):
- `GET /notifications` → `notifications.index`; 50 per page, `id` descending.
- `POST /notifications/{notification}/ouvrir` → `notifications.open`; owner scope or 404; mark read; redirect to the element, or to the index when it is no longer visible.
- `POST /notifications/lues` → `notifications.read_all`; `back()`.
- Shared props: `navigation.hasUnreadNotifications` (one `exists`, false for a guest) and `notificationBell`, `Inertia::optional`, 10 rows: no list query on ordinary pages.

**Client:**
- `components/ui/popover/` from the reka-ui already installed. `components/notifications/NotificationBell.vue` replaces a link in `AppSidebar` after « Clients »: button, dot, popover. Its `role="dialog"` already disables the shortcuts of story 5.2.
- Opening the popover calls `reloadProps(['notificationBell', 'navigation'])`, skeleton meanwhile. Rows are shared with `pages/notifications/Index.vue` through `NotificationRow.vue`: a `<Link method="post" as="button">` when `canOpen`, plain text otherwise.
- « Tout marquer comme lu »: POST with `only`, `preserveState`, `preserveScroll`; shown only with unread rows.
- `lib/notifications.ts`, pure: `notificationProps(component, bellOpen)` → props to reload. Used by the shell's `notification.created` listener, through a `createReloadScheduler`, and by the fallback on `/notifications`.
- `CONVERSATION_EVENTS` also excludes `NotificationCreated`. The scheduler is cancelled when the shell unmounts.
- Cyan only on the dot, never as text (DESIGN.md). In the collapsed navigation the dot stays visible on the icon.

**Risks:**
1. **Leak to someone not concerned:** access is checked at creation and again at display and opening; five-role dataset, distinctive-text test, generic text as the default branch.
2. **Notification breaking an action:** listeners run after commit; everything is caught and tested with a throwing queue and a throwing insert.
3. **Duplicates or lost notifications:** UUID plus unique key; a value-based key would hide a real second assignment.
4. **Silent worker:** after deployment or a PHP change `queue-default` must be restarted, or the new job class is unknown.
5. **Delay:** `default` also downloads attachments with one process (Q28): a large file can delay a notification by up to 80 s. Accepted for the expected volume.
6. **Existing tests:** the `sync` queue adds rows and queries to assignment and status tests; fix fixtures, never weaken an assertion.
7. **Shared request cost:** one `exists` per full page, on a partial index.
8. A notification created while « Tout marquer comme lu » runs may be marked read unseen; it stays in the list. Accepted.
9. Q62 and Q72 are unconfirmed: targeting lives in the subscriber, sentences in the presenter, so a change stays local.

## Verification

**Commands:**
- `docker compose exec app vendor/bin/pest tests/Feature/Notifications tests/Feature/Realtime tests/Feature/Assignments tests/Feature/Tickets tests/Feature/Conversations tests/Feature/NavigationPropsTest.php tests/Feature/EnumsExportTest.php tests/Arch` -- expected: green.
- `docker compose exec app vendor/bin/pest` -- expected: whole suite green on PostgreSQL, twice in a row (no leaked fixture).
- `docker compose exec app php artisan migrate`, then `migrate:rollback --step=1`, then `migrate` -- expected: all succeed on the dev database.
- `docker compose exec app vendor/bin/pint --test`, `… vendor/bin/phpstan analyse --no-progress`, `… npx eslint .`, `… npx vue-tsc --noEmit`, `… npm test`, `… npm run build` -- expected: all clean.

**Manual checks (if no CLI):**
- `docker compose restart queue-default reverb`, then two browsers with throwaway accounts: a supervisor assigns a ticket; the agent, typing a reply, sees the dot appear without losing the draft, opens the bell, clicks and lands on the ticket; the dot disappears.
- The ticket moves to another team: the row reads « Cet élément n'est plus accessible. ». Stop `reverb`: the assignment still succeeds and the dot appears within about 30 seconds. Stop `queue-default`: the assignment succeeds; the notification arrives once the worker restarts.
- Bell and page in light and dark themes, collapsed navigation, keyboard only.

## Auto Run Result

Status: built. Full Pest 1745 passed (9735 assertions) after removing a duplicate `captureLogs()` test helper found by the full run, Vitest 157, Pint, phpstan 0, eslint, vue-tsc, build clean, no secrets. Real stack check (throwaway accounts, deactivated afterwards): assigning a ticket makes the dot appear without reload, the bell lists the sentence, a click opens the ticket and clears the dot. New decision: Q72 (À confirmer). Not browser-tested: R1 draft scenario, themes, collapsed navigation.
