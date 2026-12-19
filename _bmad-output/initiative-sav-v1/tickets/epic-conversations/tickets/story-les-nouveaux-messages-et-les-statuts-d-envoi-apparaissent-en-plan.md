---
title: "Les nouveaux messages et les statuts d'envoi apparaissent en direct, seulement chez les utilisateurs autorisés"
type: feature
ticket: '6'
created: '2026-12-19'
status: built
baseline_revision: '291bb3ed66215fdd09f8a7ed8d0743b952207496'
route: full
route_source: auto
risk: medium
review: quick
review_source: pinned
lenses_ran: [quick]
review_loop_iteration: 1
followup_review_recommended: false
context:
  - _bmad-output/initiative-sav-v1/tickets/epic-conversations/tickets/story-les-nouveaux-messages-et-les-statuts-d-envoi-apparaissent-en.md
  - _bmad-output/initiative-sav-v1/ux-system-sav/DESIGN.md
  - _bmad-output/initiative-sav-v1/ux-system-sav/EXPERIENCE.md
  - _bmad-output/initiative-sav-v1/arch-spine-sav/arch-spine-sav.md
  - docs/05-architecture-et-deploiement.md
  - docs/07-questions-ouvertes.md
  - AGENTS.md
warnings: [oversized]
deferred: []
---

<intent-contract>

## Intent

**Traces:** E03-REQ-57, E03-REQ-58, E03-REQ-59, E03-REQ-60, E03-REQ-61, E03-REQ-62, E03-REQ-63, E03-REQ-64, INV-1, INV-4, INV-6

**Problem:** Nothing is live: Reverb is not installed (`BROADCAST_CONNECTION=log`, no `routes/channels.php`, no Echo, no `reverb` service), the domain events of stories 2.x–3.5 have no listener, `DeactivateUser` publishes nothing, and the thread/list only change on a manual reload. Docs did not fix channel rules in permission terms, event names and channels, reload scope, unread semantics, banner timing, broadcast failure, server-side disconnect, dev ports/env: written as **Q49** (« À confirmer ») and carried into docs/01, 02, 03, 05, 06.

**Approach:** Install Reverb + Echo through Docker. One broadcast subscriber maps the existing domain events (plus a new `UserDeactivated`) to two thin `ShouldBroadcastNow` events on private channels authorised by permission + `visibleTo`. The browser subscribes to the channel names the server shares, coalesces events into one async Inertia partial reload, shows the banner and polls every 30 s while disconnected, handles `session.terminated`, and adds « Nouveaux messages ↓ » + an sr-only announcement.

## Boundaries & Constraints

**Always:**
- **INV-1:** channel authorisation = permission + perimeter through `ConversationPolicy::view` / `Perimeter`, plus `is_active`; never a role name (also in `routes/channels.php`). Every reload goes through the existing controllers (AD-5).
- **INV-4 / AD-5:** broadcast payload is exactly `{type, id, conversationId}` (session: `{type, id}`), ints + enum value; no text, participant/user name, file name, token. Failure logs carry the event value and ids only, never the exception message (Pusher URLs carry auth query params). `reverb:start` without `--debug`.
- Broadcast only after commit: subscriber methods run from the existing `ShouldDispatchAfterCommit` events.
- A broadcast failure never fails the action or the job (`SendNextReply` must not turn a confirmed send into an error).
- **INV-6:** Pest on PostgreSQL `sav_test`; `phpunit.xml` keeps `BROADCAST_CONNECTION=null`; no socket in tests; `Http::preventStrayRequests()` as today.
- UI texts exactly as Q49: « Connexion temps réel perdue. Reconnexion… », « Nouveaux messages ↓ », « 1 nouveau message » / « {n} nouveaux messages », « Votre compte a été désactivé. ». Event names from the exported PHP enum, never retyped in TS.
- Everything through `docker compose exec app …`; Composer/npm in the container.

**Never:**
- Change the actions/events of stories 1–5 or Lot 2 beyond: the subscriber, one `UserDeactivated::dispatch` line in `DeactivateUser`, doc-comment updates of the events, wrapping the `thread` prop in a closure and skipping `MarkConversationRead` on partial reloads in `ConversationController::show`.
- Broadcast a reply when it is recorded or retried, an edited message, or a read reset (Q49 §2). Channel `team.{id}.tickets`, notifications (epic-tickets-et-clients, epic-organisation-du-travail), production Reverb/HTTPS/nginx (epic-exploitation-production).
- Queue broadcasts, a 4th Redis queue, Reverb scaling, presence channels, client events (whisper), Inertia `Inertia::live` props, `@vue/test-utils`, a new JS test env.
- Put message data in a broadcast to save the reload.

## I/O & Edge-Case Matrix

Setup: `conversationPerimeter()` (Support/Logistique, `S-open`, `L-assigned` → agent, `N-none` team null); `Event::fake([ConversationUpdate::class, SessionTerminated::class])` lets domain events and the subscriber run; « auth(ch) » = `useReverbBroadcaster()` then `postJson('/broadcasting/auth', ['socket_id' => '1234.5678', 'channel_name' => 'private-'.ch])`.

| ID | Scenario | Input / State | Expected Output / Behavior | Error Handling |
|----|----------|--------------|---------------------------|----------------|
| E03-REQ-57 | **Tracer** incoming | `receiveTelegramUpdate` private text fixture → conversation `c` (team T) | One `ConversationUpdate`: `broadcastAs` `message.received`, channels `private-conversation.{c}`, `private-team.{T}.conversations`; `broadcastWith` `['type' => 'message.received', 'id' => msgId, 'conversationId' => c]` | — |
| E03-REQ-57 | Assigned outside team | Incoming on `L-assigned` | Channels also include `private-user.{agent}` | — |
| E03-REQ-57 | Team null | Event on `N-none` | Only `private-conversation.{id}` | — |
| E03-REQ-58 | Sent / failed | `runSendJob` with `sendMessage.ok`; another reply with `sendMessage.bad_request` | `message.send_confirmed` on conversation + team; `message.send_failed` on conversation only | — |
| E03-REQ-59 | Colleague actions | `storeNote`; `putPriority(high)`; `putStatus(closed)` then `(open)`; `runFetchJob` stored / too_large / 3× failed | `message.note_added`, `conversation.priority_changed`, `conversation.closed`, `conversation.reopened` on conversation + team; `attachment.stored` / `attachment.failed` ×2 on conversation only, `id` = attachment id | — |
| E03-REQ-59 | No-op change | `putPriority` with the current value | No `ConversationUpdate` (no domain event today) | — |
| E03-REQ-60 | Thin payload | Dataset of all flows above with text `Texte secret`, participant `Nom Secret`, file `secret-nom.pdf`, token `7100000009:TEST-rt-secret` | Each `broadcastWith()` has exactly keys `type,id,conversationId`, ints; `json_encode` of payload + channel names contains none of the secrets | — |
| E03-REQ-60 | Rollback | `ActivityLogger` bound to throw (pattern of NoteTest « rolls back ») then `storeNote` | No note, `Event::assertNotDispatched(ConversationUpdate::class)` | 500 |
| E03-REQ-60 | Reverb down | `Broadcast::extend('failing', …)` broadcaster that throws `BroadcastException('http://reverb/apps/x?auth_signature=SIG')`, default `failing`; `storeNote`; `runSendJob` ok | Note stored, 302; reply `sent`; one `warning` log `Realtime broadcast failed` with context `{event, id, conversation_id}` only; no `SIG` in logs | Swallowed |
| E03-REQ-61 | Conversation channel | auth(`conversation.{S-open}`) per role: admin, supervisor, agent, observer (Support), intervenant (Support), agent on `L-free`, agent on `L-assigned`, admin on `N-none`, missing id 999999, guest | 200 with `auth` starting `test-key:` for admin, supervisor, agent, observer, agent→`L-assigned`, admin→`N-none`; 403 otherwise | 403 |
| E03-REQ-61 | Team channel | auth(`team.{Support}.conversations`) and `team.{Logistique}.conversations` per role | admin: both 200; supervisor/agent/observer: Support 200, Logistique 403; intervenant: both 403 | 403 |
| E03-REQ-61 | Personal channel | auth(`user.{self}`), auth(`user.{other}`) | 200 / 403 | 403 |
| E03-REQ-62 | Deactivation | Admin deactivates agent (existing activation route) | `SessionTerminated` once: channel `private-user.{agent}`, `broadcastAs` `session.terminated`, payload `['type' => 'session.terminated', 'id' => agentId]`; then `actingAs(agent)` auth(`user.{agent}`) not 200 | — |
| E03-REQ-62 | Refused deactivation | Self or last admin | No `SessionTerminated` | 422/302 back as today |
| E03-REQ-62 | Login text | `GET /login?compte=desactive`; `?compte=x` | Prop `status` « Votre compte a été désactivé. »; `null` | — |
| E03-REQ-57 | Reload ≠ opening | `L-free` unread 3: full `inertiaGet(show)` → 0; reset to 3, then GET with partial headers `X-Inertia-Partial-Component: conversations/Index`, `X-Inertia-Partial-Data: thread` | 0; stays 3 and response props contain only `thread` | — |
| INV-1 | Shared channels | `realtime` prop per role | agent: `{user: 'user.{id}', conversations: ['team.{Support}.conversations']}`; admin: both teams sorted by id; intervenant: `conversations: []`; guest page: `realtime` null; detail page: `conversationChannel` `conversation.{id}` | — |

</intent-contract>

## Code Map

- `app/Domain/Messages/Events/*.php`, `app/Domain/Conversations/Events/*.php` -- 9 existing `ShouldDispatchAfterCommit` events with ids only; reuse as is (update the « sans listener » doc comments).
- `app/Domain/Messages/Actions/SendNextReply.php:148,262` -- dispatches `MessageSent` / `MessageSendFailed` inside a queue job: subscriber must not throw.
- `app/Domain/Messages/Actions/FetchAttachment.php:190,227`, `RecordIncomingMessage.php:106`, `AddInternalNote.php:40`, `ChangeConversationStatus.php:49-51`, `ChangeConversationPriority.php:40` -- dispatch points; no change.
- `app/Domain/Identity/Actions/DeactivateUser.php` -- add `UserDeactivated::dispatch($user->id)` after the session delete, inside the transaction.
- `app/Domain/Identity/Perimeter.php` (`globalFor`, `teamIds`), `app/Policies/ConversationPolicy.php` (`view`), `Conversation::visibleTo` -- the only authorisation sources.
- `app/Http/Controllers/ConversationController.php:39-58` -- `markRead` on every request: skip when partial; wrap `thread` in a closure; add `conversationChannel`.
- `app/Http/Middleware/HandleInertiaRequests.php` -- add shared `realtime`; `EnsureUserIsActive` already in `web` (inactive → redirect login).
- `app/Providers/FortifyServiceProvider.php:59` -- `loginView`; `resources/js/pages/auth/Login.vue:31` shows `page.flash.status`.
- `app/Console/Commands/ExportEnumsCommand.php` (`ENUMS`) -- add `RealtimeEvent`.
- `resources/js/pages/conversations/Index.vue` (`router.visit` with `preserveState`: page stays mounted across conversations), `ConversationThread.vue:54-125,233` (`scrollToBottom`, `showPrevious`, `aria-live` on the whole stream), `layouts/app/AppSidebarLayout.vue`, `app.ts`, `types/global.d.ts` (`ImportMetaEnv`), `lib/thread.ts`.
- `compose.yaml` (`x-app` anchor, `queue-default` as model), `docker/app/entrypoint.sh` (`.env` bootstrap), `.env.example`, `phpunit.xml:30`.
- Tests to copy: `tests/Pest.php` (`conversationPerimeter`, `inertiaGet`, `inertiaHeaders`, `receiveTelegramUpdate`, `runSendJob`, `storeNote`, `putStatus`, `putPriority`, `runFetchJob`, `fakeTelegramFile`), `tests/Feature/Conversations/NoteTest.php` (rollback), `tests/Feature/Admin/ActivationTest.php`, `tests/Arch/NoRoleChecksTest.php`, `tests/Feature/NavigationPropsTest.php`.

## Tasks & Acceptance

**Execution:**
- [x] Install (container): `composer require laravel/reverb:^1.0`, `php artisan install:broadcasting --reverb --without-node --no-interaction`, `npm install laravel-echo pusher-js @laravel/echo-vue`; then reconcile the generated files to « Install » in Design Notes (drop the default `App.Models.User.{id}` channel and any echo code injected in `app.ts`) -- infrastructure.
- [x] `compose.yaml`, `docker/app/entrypoint.sh`, `.env.example`, `config/broadcasting.php`, `config/reverb.php` -- per « Install » -- Q49 §8.
- [x] `app/Domain/Realtime/{Channels.php,Enums/RealtimeEvent.php,Events/ConversationUpdate.php,Events/SessionTerminated.php,BroadcastRealtimeEvents.php}`, `app/Domain/Identity/Events/UserDeactivated.php`, `DeactivateUser.php`, `AppServiceProvider` (`Event::subscribe`) -- per « Server ». **Tracer bullet:** enum, `Channels`, `ConversationUpdate`, subscriber for `MessageReceived` only; prove the « Tracer » row, then the rest -- E03-REQ-57..60, 62.
- [x] `app/Broadcasting/{UserChannel,ConversationChannel,TeamConversationsChannel}.php`, `routes/channels.php` -- per « Channels » -- E03-REQ-61, 62.
- [x] `ConversationController.php`, `HandleInertiaRequests.php`, `FortifyServiceProvider.php`, `ExportEnumsCommand.php` + `php artisan enums:export` -- per « Props » -- E03-REQ-57, 62.
- [x] `resources/js/lib/echo.ts`, `lib/realtime.ts` (+ test), `lib/thread.ts` (+ test), `composables/useRealtime.ts`, `AppSidebarLayout.vue`, `Index.vue`, `ConversationThread.vue`, `Login.vue`, `types/global.d.ts`, `types/index.ts` (props types) -- per « Client » -- E03-REQ-57, 62, 63, 64.
- [x] Tests, one per matrix row and AC: `tests/Feature/Realtime/{BroadcastEventsTest,ChannelAuthorizationTest,SessionTerminatedTest,RealtimePropsTest}.php`; `tests/Pest.php` helper `useReverbBroadcaster()`; extend `tests/Arch/NoRoleChecksTest.php` to scan `routes/channels.php`; `tests/Arch/RealtimeTest.php` (AC below); Vitest `realtime.test.ts`, `thread.test.ts`.

**Acceptance Criteria:**
- INV-1: WHEN `vendor/bin/pest tests/Arch` runs, no role-name literal shall appear in `app/` or `routes/channels.php`, and every class in `app/Domain/Realtime/Events` shall implement `ShouldBroadcastNow` with constructor parameters typed only `int`, `RealtimeEvent` or `array` (no model).
- E03-REQ-63: WHEN the status goes `connecting` at load and `connected` within 3 s, the banner shall never show; WHEN not connected for 3 s, the banner shall show and the poller reload every 30 000 ms; WHEN `connected` returns, banner hidden, poller stopped, one immediate reload (Vitest, fake timers).
- E03-REQ-57: WHEN two list events and one conversation event arrive within 300 ms, exactly one reload shall run with `only` = `conversations`, `navigation`, `thread`, `conversation` (Vitest).
- E03-REQ-64: WHEN a reload adds messages after the last known id while the reader is more than 80 px from the bottom, « Nouveaux messages ↓ » shall show and the thread shall not move; a click scrolls to the bottom; the sr-only status reads « 1 nouveau message » / « 3 nouveaux messages »; « Afficher les messages précédents » announces nothing (Vitest on helpers + manual).
- E03-REQ-62: WHEN `session.terminated` arrives, the client shall leave all channels, disconnect and navigate to `/login?compte=desactive`, showing « Votre compte a été désactivé. » (Vitest on `handleSessionTerminated`, manual).
- Q49 §8: WHEN `docker compose up -d --build` runs on a fresh clone, `reverb` shall be running, `.env` shall hold non-empty `REVERB_APP_KEY`/`REVERB_APP_SECRET`, and `curl -s -o /dev/null -w '%{http_code}' http://localhost:8081/app/<key>` shall not be `000`.
- INV-6: WHEN `vendor/bin/pest` runs in `app`, the whole suite shall pass on PostgreSQL with no stray request, earlier stories included.

## Implementation Notes

- Installed Reverb 1.15 (`laravel/reverb`), `laravel-echo`, `pusher-js`, `@laravel/echo-vue` in the container. The installer's default `App.Models.User.{id}` channel and the `configureEcho` call in `app.ts` were dropped; `bootstrap/app.php` registers `routes/channels.php` (`channels:`). `config/reverb.php` published unchanged; `broadcasting.php` reverb `client_options` = 1 s connect / 2 s total.
- `compose.yaml` service `reverb` (host port `REVERB_PUBLIC_PORT`, default 8081). `.env.example` + `docker/app/entrypoint.sh` complete an old `.env` (missing `REVERB_*`/`VITE_REVERB_*` lines appended, `BROADCAST_CONNECTION=log` → `reverb`, empty key/secret generated, never printed). Checked on the dev stack: 2 non-empty key/secret lines, `curl :8081/app/<key>` answers 500 (not 000: plain GET, no upgrade), a real `event(new ConversationUpdate(...))` from the app container reaches Reverb without error.
- Server: `app/Domain/Realtime/{Channels,BroadcastRealtimeEvents,Enums/RealtimeEvent,Events/ConversationUpdate,Events/SessionTerminated}`, `app/Domain/Identity/Events/UserDeactivated` (dispatched in `DeactivateUser` inside the transaction), `app/Broadcasting/{User,Conversation,TeamConversations}Channel`, `routes/channels.php`. One subscriber (`Event::subscribe` in `AppServiceProvider`) holds the event → name/channels table (list flag per Q49 §2). Failures are logged as `Realtime broadcast failed` with `{event, id, conversation_id}` only.
- Props: `ConversationController::show` skips `MarkConversationRead` on a partial request, wraps `thread` in a closure, adds `conversationChannel`; shared `realtime` prop in `HandleInertiaRequests` (reuses the controller's `Perimeter`); `FortifyServiceProvider` login view `status`; `RealtimeEvent` added to `ExportEnumsCommand::ENUMS` (regenerated `enums.generated.ts`).
- Client: `lib/echo.ts` (config, XSRF cookie authorizer, idempotent `startEcho`/`stopEcho`), `lib/realtime.ts` (scheduler, fallback, session handler), `lib/thread.ts` helpers, `composables/useRealtime.ts`, banner in `AppSidebarLayout`, `Index.vue` subscription, `ConversationThread.vue` (announcer, « Nouveaux messages ↓ », `aria-live` moved off the stream), `Login.vue` status. A child's `onMounted` runs before its layout's: both composables call the idempotent `startEcho()`.
- Deviations: (1) the fallback also reloads once when an established connection drops and returns within 3 s (events may have been missed), without a banner; the plan only listed the > 3 s case. (2) the session handler navigates with `window.location.assign` (full load, drops every timer and channel) rather than an Inertia visit. (3) `Event::fake([...])` is called per test (`fakeBroadcasts()`), not in a `beforeEach`, because the Reverb-down test needs the real dispatcher.
- Tests: `tests/Feature/Realtime/{BroadcastEventsTest,ChannelAuthorizationTest,SessionTerminatedTest,RealtimePropsTest}`, `tests/Arch/RealtimeTest`, `NoRoleChecksTest` scans `routes/channels.php`, Pest helpers `useReverbBroadcaster()` / `authorizeChannel()`, Vitest `realtime.test.ts`, `thread.test.ts`.
- Review patches: config files re-saved as UTF-8/LF; Reverb `accept_client_events_from` = `none`, published on `127.0.0.1` only; channel ids are strings checked with `ctype_digit` (403, never 500 or a log of user input); `BroadcastRealtimeEvents` wraps the whole handler (lookup included) in the try; 4th channel `conversations.unrouted` (global access, Q49 §13) + shared `realtime.unrouted` + client join; announcement counts unseen incoming messages only (id-set diff); one reload in flight with queued union; authorizer reloads the page on 401/419/redirect (at most once a minute); « ↓ » aria-hidden; tests added (non-numeric ids, unrouted auth/broadcast, lookup failure, redirect to login for a deactivated account).
- Not done here: the two-browser manual checks of the Verification section (needs a real Telegram bot and logins), and the full Pest suite (run separately by the orchestrator).

## Plan Change Log

## Review Triage Log

Quick lens (Opus, security), loop 1: 0 blockers.

| # | Finding | Decision |
|---|---------|----------|
| 1 | `config/broadcasting.php` saved as Windows-1252 | Patched: UTF-8/LF |
| 2 | `accept_client_events_from = members` (whispers between subscribers) | Patched: `none` |
| 3 | Non-numeric channel ids gave 500 and logged user input | Patched: `ctype_digit`, 403, dataset rows |
| 4 | Tests accepting any non-200, filler assertion | Patched: `assertRedirect(login)` |
| 5 | Lookup outside the try could throw into SendNextReply | Patched: whole handler in the try, test added |
| G1 | Conversation with no team never reaches global-access inboxes live | Patched: 4th channel `conversations.unrouted`, Q49 §13 « À confirmer » |
| N1 | `countNewMessages` assumed newest id last | Patched: `unseenMessages`; own and colleagues' messages not announced |
| N2 | `reloadProps` out-of-order landing | Patched: one reload in flight, queued union |
| N3 | 401/419 on re-subscribe failed silently | Patched: reload at most once a minute |
| N4 | « ↓ » read aloud | Patched: `aria-hidden` |
| N5 | Reverb published on all interfaces | Patched: `127.0.0.1:8081` |
| N6 | Permanent 30 s polling keeps the session alive; `allowed_origins ['*']`; entrypoint rewrites `log`; Arch regex; no Vitest for echo.ts; `compte=desactive` link text | Deferred (Lot 6 for the first two) |

## Design Notes

**Install** (end state, whatever the installer writes):
- `compose.yaml`: service `reverb: <<: *app`, `command: ["php","artisan","reverb:start","--host=0.0.0.0","--port=8080"]`, `ports: ["${REVERB_PUBLIC_PORT:-8081}:8080"]`, `restart: unless-stopped`, `depends_on: app: service_healthy`, French comment like `queue-default` (« après une modification PHP : `docker compose restart reverb` »). Host 8080 is the app, 8081 is free.
- `.env.example`: `BROADCAST_CONNECTION=reverb`; `REVERB_APP_ID=sav`, `REVERB_APP_KEY=`, `REVERB_APP_SECRET=`, `REVERB_HOST=reverb`, `REVERB_PORT=8080`, `REVERB_SCHEME=http`, `REVERB_SERVER_HOST=0.0.0.0`, `REVERB_SERVER_PORT=8080`, `REVERB_PUBLIC_PORT=8081`, `VITE_REVERB_APP_KEY="${REVERB_APP_KEY}"`, `VITE_REVERB_HOST=localhost`, `VITE_REVERB_PORT="${REVERB_PUBLIC_PORT}"`, `VITE_REVERB_SCHEME=http`, with French comments (Q49). No secret value.
- `entrypoint.sh` (bootstrap block, after `.env` creation): append to `.env` every `REVERB_*`/`VITE_REVERB_*` line of `.env.example` whose key is absent; replace an exact `BROADCAST_CONNECTION=log` by `reverb` (old default); fill empty `REVERB_APP_KEY`/`REVERB_APP_SECRET` with `php -r 'echo bin2hex(random_bytes(16));'` via `sed -i`. Never print the values.
- `config/broadcasting.php` reverb: `client_options => ['connect_timeout' => 1, 'timeout' => 2]`. `config/reverb.php`: keep the published defaults (single server, `scaling.enabled` false, `allowed_origins` `['*']`).
- `bootstrap/app.php`: channels registered via `withRouting(channels: …)` (installer); default `web` middleware.

**Server:**
- `RealtimeEvent` (string enum): `MessageReceived='message.received'`, `MessageSendConfirmed='message.send_confirmed'`, `MessageSendFailed='message.send_failed'`, `NoteAdded='message.note_added'`, `ConversationClosed='conversation.closed'`, `ConversationReopened='conversation.reopened'`, `ConversationPriorityChanged='conversation.priority_changed'`, `AttachmentStored='attachment.stored'`, `AttachmentFailed='attachment.failed'`, `SessionTerminated='session.terminated'`.
- `Channels`: `user(int)`, `conversation(int)`, `teamConversations(int)` → unprefixed names; the only place that builds names (events, shared props). Patterns in `routes/channels.php` are the literal templates.
- `ConversationUpdate implements ShouldBroadcastNow` (`Dispatchable`, no `SerializesModels`): ctor `(RealtimeEvent $event, int $id, int $conversationId, array $channels)`; `broadcastOn()` → `PrivateChannel` per name; `broadcastAs()` → `$event->value`; `broadcastWith()` → `['type' => …, 'id' => …, 'conversationId' => …]`. `SessionTerminated` same shape with `userId`.
- `BroadcastRealtimeEvents::subscribe()` returns the map; list flag per Q49 §2:
```php
MessageReceived::class => 'messageReceived',   // list: yes
MessageSent::class => 'messageSent',            // list: yes (send_confirmed)
MessageSendFailed::class => 'messageSendFailed',// list: no
NoteAdded::class, ConversationClosed::class, ConversationReopened::class, ConversationPriorityChanged::class // list: yes
AttachmentStored::class, AttachmentFailed::class // list: no
UserDeactivated::class => 'userDeactivated',
```
  Private `toConversation(RealtimeEvent, int $id, int $conversationId, bool $list)`: `Conversation::query()->whereKey($cid)->first(['id','team_id','assigned_user_id'])`; null → return; channels = conversation + (list ? team when not null + `user.{assigned}` when not null : []). Private `send(object $event, array $context)`: `try { event($event); } catch (Throwable) { Log::warning('Realtime broadcast failed', $context); }` with `['event' => value, 'id' => …, 'conversation_id' => …]`. Use `event()`, not `broadcast()` (its `PendingBroadcast` dispatches in a destructor).
- One subscriber, not one listener per event: the mapping table is the documentation.

**Channels** (`app/Broadcasting`, `join(User $user, …): bool`, all start with `$user->is_active &&`):
- `ConversationChannel::join(User, Conversation $conversation)` → `$user->can('view', $conversation)` (missing model → 403 by binding).
- `TeamConversationsChannel::join(User, Team $team)` → `Perimeter::for($user)->globalFor(Permission::ConversationsViewAll) || ($user->hasPermission(Permission::ConversationsView) && in_array($team->id, Perimeter::for($user)->teamIds(), true))` (one `Perimeter` instance).
- `UserChannel::join(User, int $id)` → `$user->id === $id`.
- `routes/channels.php`: `Broadcast::channel('user.{id}', UserChannel::class)`, `'conversation.{conversation}'`, `'team.{team}.conversations'`; nothing else.
- Test helper `useReverbBroadcaster()`: `config([...reverb key 'test-key', secret 'test-secret', app_id 'test', 'broadcasting.default' => 'reverb'])`, `Broadcast::forgetDrivers()`, `require base_path('routes/channels.php')` (channels register on the driver current at load time).

**Props:**
- `ConversationController::show`: `if (! $request->hasHeader('X-Inertia-Partial-Component')) $markRead->handle($current);` (comment Q49 §4, R27); `'thread' => fn () => [...]`; `'conversationChannel' => Channels::conversation($current->id)`.
- Shared `realtime` (closure; null for a guest): `user` = `Channels::user(id)`; `conversations` = team channel names for `Team::query()->orderBy('id')->pluck('id')` when `globalFor(ConversationsViewAll)`, else `teamIds()` sorted when `hasPermission(ConversationsView)`, else `[]`. Reuse `sharedPerimeter()`.
- `loginView`: `Inertia::render('auth/Login', ['status' => request()->query('compte') === 'desactive' ? 'Votre compte a été désactivé.' : null])`; `Login.vue` shows `status ?? page.flash.status` in the same `role="status"` element.

**Client:**
- `lib/echo.ts`: `realtimeConfigured()` (non-empty `VITE_REVERB_APP_KEY`); `startEcho()` calls `configureEcho({ broadcaster: 'reverb', key, wsHost, wsPort, wssPort, forceTLS: scheme === 'https', enabledTransports: ['ws','wss'], authorizer })`. Custom `authorizer` (Laravel doc pattern) POSTs `{socket_id, channel_name}` to `/broadcasting/auth` with `credentials: 'same-origin'`, `Accept: application/json`, `X-XSRF-TOKEN` = decoded `XSRF-TOKEN` cookie (no csrf meta in `app.blade.php`, and a meta would be stale after login). Use the Wayfinder URL if generated, else the literal with a comment (vendor route).
- `lib/realtime.ts` (pure, no Vue): `echoEvent(name) = '.' + name` (custom `broadcastAs` needs the dot); `CONVERSATION_EVENTS` = `RealtimeEvent` values minus `SessionTerminated`; `LIST_PROPS = ['conversations','navigation']`, `THREAD_PROPS = ['thread','conversation']`; `createReloadScheduler({ reload, delayMs = 300 })` (union of requested props, one call); `createFallback({ reload, onBanner, bannerDelayMs = 3000, pollMs = 30000 })` with `status(s: EchoConnectionStatus)`; `deactivatedLoginUrl()`; `handleSessionTerminated({ leaveAll, disconnect, navigate })`. Reload = `router.reload({ only, async: true })` so it never cancels a composer or action visit.
- `composables/useRealtime.ts`: `useRealtimeShell()` in `AppSidebarLayout` (needs `auth.user`): starts Echo if configured, tracks status via `echo().connector.onConnectionChange` into a module-level ref, banner state, listens `.session.terminated` on `private(realtime.user)`; on unmount (switch to auth layout) `leaveAllChannels()` + `disconnect()`. Not configured → status stays disconnected (banner + poll). `useConversationRealtime(conversationChannel)` in `Index.vue`: on the user channel only `listen`/`stopListening` its own handler (never `leave`: the shell owns it); `private()` + `leave()` for team channels and the current conversation channel (watch: leave old, join new); list events → `LIST_PROPS`, conversation events → `THREAD_PROPS` (+`LIST_PROPS`, the open row changes too); fallback poll reloads `LIST_PROPS` (+ `THREAD_PROPS` when a conversation is open).
- Banner in `AppSidebarLayout` at the top of `<main>`: `role="status"`, `data-test="realtime-banner"`, muted warning tokens from DESIGN.md, non-blocking.
- `ConversationThread.vue`: remove `aria-live` from the stream; add `<p class="sr-only" role="status" aria-live="polite" data-test="thread-announcer">`. Watch `thread.messages`: `countNewMessages(prevLastId, messages)` (ids greater than the previous last id, at the end); `isNearBottom({scrollHeight, scrollTop, clientHeight}, 80)` measured **before** the DOM update (`flush: 'pre'`) → scroll down, else show `data-test="new-messages"` button « Nouveaux messages ↓ »; hide on click or when the reader reaches the bottom (`@scroll`). `newMessagesAnnouncement(n)`. Previous-page loads keep the last id, so nothing is announced. Own reply keeps `@sent` scroll. Update the header comment (no more « arrive avec la story 3.6 »).

## Verification

**Commands:**
- `docker compose up -d --build` then `docker compose ps` -- expected: `reverb` running; after `.env` changes `docker compose restart vite reverb queue-telegram queue-default`.
- `docker compose exec -T app sh -c 'grep -cE "^REVERB_APP_(KEY|SECRET)=.+" .env'` -- expected: `2` (values never printed).
- `docker compose exec -T app vendor/bin/pest tests/Feature/Realtime tests/Feature/Conversations tests/Feature/Admin tests/Feature/Telegram tests/Feature/Attachments tests/Arch` -- expected: green.
- `docker compose exec -T app vendor/bin/pest` -- expected: full suite green on `sav_test`.
- `docker compose exec -T app npm test` -- expected: `realtime.test.ts`, `thread.test.ts` and the rest pass.
- `docker compose exec -T app vendor/bin/pint --test`, `vendor/bin/phpstan analyse --no-progress`, `npx eslint .`, `npx vue-tsc --noEmit`, `npm run build` -- expected: clean.
- `docker compose exec -T app php artisan enums:export && git diff --exit-code resources/js/types/enums.generated.ts` -- expected: no diff after commit.

**Manual checks (if no CLI):**
- Two browsers: agent Support and agent Logistique (create users/teams via admin). With `telegram:poll` and the test bot (Q07), a message to the bot appears in the Support list and open thread without reload, never in Logistique; a reply shows « Envoyé » by itself; a colleague's note, priority and close appear live. Scrolled up: « Nouveaux messages ↓ ». DevTools WS frames carry only `type`, `id`, `conversationId`.
- `docker compose stop reverb`: banner after ~3 s, list/thread update within 30 s; `docker compose start reverb`: banner disappears.
- Admin deactivates the agent: the agent's tab lands on the login page with « Votre compte a été désactivé. ».
- `docker compose logs reverb queue-telegram` show no message text, name or token.

## Auto Run Result
Status: built

- Route `full`, risk `medium` (flagged `oversized`), review `quick` (Opus, security lens), 1 loop: 0 blockers, 5 should-fix + 1 spec gap + 10 nits, all but the deferred ones patched (see Review Triage Log). The plan's 7 checkpoint questions were not put to a human (hands-off run): the plan follows each recommendation; they are listed in the Lot 3 report.
- Verification: Pest 1154 passed (5757 assertions), `npm test` 62, Pint 250 files, phpstan 0, eslint/vue-tsc/build/enums clean, no token pattern, all touched files UTF-8/LF.
- Reverb installed (laravel/reverb 1.15, laravel-echo, pusher-js, @laravel/echo-vue); new Compose service `reverb` on `127.0.0.1:8081`; new env vars `REVERB_*` / `VITE_REVERB_*`; `BROADCAST_CONNECTION=reverb` (Pest keeps `null`). Needs `docker compose up -d --build`.
- Browser check (throwaway admin, real stack): an internal note added from the server appeared in the open thread within seconds without reload; `docker compose stop reverb` showed the banner « Connexion temps réel perdue. Reconnexion… », `start reverb` made it disappear by itself.
- Not browser-tested: two-user channel isolation, `session.terminated` redirect, the 30 s polling fallback timing, « Nouveaux messages ↓ » (covered by Pest and Vitest).
- « À confirmer »: Q49.
