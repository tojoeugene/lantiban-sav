---
title: "L'agent retrouve ses conversations privées et de groupe et lit chaque fil dans l'ordre"
type: feature
ticket: '1'
created: '2026-12-18'
status: built
baseline_revision: 1a2a73e21de81daeb556aa6097867d66af0c587f
route: full
route_source: auto
risk: high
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
  - _bmad-output/initiative-sav-v1/tickets/epic-conversations/tickets/story-l-agent-retrouve-ses-conversations-privees-et-de-groupe-et-l.md
  - docs/07-questions-ouvertes.md
  - AGENTS.md
warnings: [oversized]
deferred: []
---

<intent-contract>

## Intent

**Traces:** E03-REQ-01, E03-REQ-02, E03-REQ-03, E03-REQ-04, E03-REQ-05, E03-REQ-06, E03-REQ-07, E03-REQ-08, E03-REQ-09, E03-REQ-10, E03-REQ-11, E03-REQ-12, E03-REQ-13, E03-REQ-14, E03-REQ-15, E03-REQ-16, E03-REQ-17, INV-1, INV-5, INV-6

**Problem:** Lot 2 stores conversations, messages, members and pending attachments, but no screen shows them. There is no `visibleTo` scope, no conversation policy, no `/conversations` route and no « Conversations » navigation entry. Agents cannot read anything they receive.

**Approach:** One vertical slice, `/conversations/{id?}`, on a single Inertia page `conversations/Index`. It has a filterable list (50 per page), the thread to its right, and a collapsible context panel. Access rests on a single `Conversation::visibleTo` / `Message::visibleTo` scope (AD-2), built on `Perimeter` and permissions (never role names). The list, the navigation counter, the detail lookup, the thread and the policy all reuse that scope. Opening a conversation resets its unread counter in one SQL statement. Rules come from R17, R20, R27, Q42, Q43 and the new **Q44** (« À confirmer »: thread order, conversation with no message, preview, context panel, filter menus, day separators). Q44 was written into docs/07 v1.13, docs/03 §3.1/§3.2 and docs/04 `messages` at planning time.

## Boundaries & Constraints

**Always:**
- INV-1: every read goes through `Conversation::visibleTo($user)` / `Message::visibleTo($user)`, and the routes through `can:conversations.view`. `visibleTo` grants global access with `conversations.view_all`, nothing without `conversations.view`, and otherwise `team_id ∈ Perimeter::teamIds()` OR `assigned_user_id = user`. No other filter decides visibility. No role name in `app/` (the `tests/Arch/NoRoleChecksTest.php` checks stay green).
- Permission check first (403), then scoped lookup (404). The detail route takes a plain integer id (`whereNumber`) resolved with `visibleTo(...)->findOrFail()`, **no implicit model binding**. Binding would answer 404 before the 403 for an intervenant, and would load an out-of-scope row.
- INV-5: dates leave the server as ISO 8601 UTC (`toIso8601ZuluString()`). They are formatted only in `resources/js/lib/dates.ts`, using `app.displayTimezone`.
- INV-6: Pest on PostgreSQL `sav_test`, data from factories, `Http::preventStrayRequests()` left on, no Telegram call.
- Status, priority, direction, type and kind values come from PHP enums exported to `enums.generated.ts`, with their labels (AD-11). No status or type string is copied into TypeScript.
- Props are explicit arrays from the presenters: never `raw_payload`, `telegram_file_id`, `storage_path`, a token or a whole model.
- UI text in French, wording from EXPERIENCE.md. shadcn-vue components already in `resources/js/components/ui`. DESIGN.md tokens. No infinite scroll.

**Never:**
- 3.2: no composer, no reply, no send status (« Envoi en cours… »), no retry, no reply-to action. 3.3: no note creation, no close/reopen/priority actions. 3.4: no download route, no image preview, no `too_large`/`failed` card wording. 3.5: no file sending. 3.6: no Reverb, no Echo, no live update, no « Nouveaux messages ↓ ».
- epic-tickets-et-clients: no selection mode, ticket chips, linked client or « Tickets de cette conversation ». epic-organisation-du-travail: no assign/transfer, tags, history panel, canned responses, or other shortcuts (`R`, `N`, `S`, `T`, `A`).
- Do not change Lot 2 reception (`IngestUpdate`, `ProcessUpdate`, `RecordIncomingMessage`, `RecordEditedMessage`, `FindOrCreateConversation`, `RecordChatMember`, `UpsertChat`), existing migrations, `RolePermissions.php` or `.github/workflows/ci.yml`. Adding `HasFactory`/`#[UseFactory]` and read-only relations to models is allowed.
- No write to `*_assignments` and no activity log entry (opening is not logged). No new npm or Composer package (no `@vue/test-utils`). No `fetch`: data only through Inertia props and reloads.

## I/O & Edge-Case Matrix

Shared dataset « périmètre » (one helper in `tests/Feature/Conversations/Pest.php` or a `beforeEach`): teams Support and Logistique. One user per role: admin (no team); supervisor, agent, observer and intervenant all in Support. Conversations:
- S-open: Support, private, open.
- S-closed: Support, group, closed.
- L-assigned: Logistique, open, assigned to the agent.
- L-free: Logistique, open, unassigned.
- N-none: `team_id` null, open, unassigned.

| ID | Scenario | Input / State | Expected Output / Behavior | Error Handling |
|----|----------|--------------|---------------------------|----------------|
| E03-REQ-01, INV-1 | Perimeter per role (dataset by role) | GET `/conversations`, GET each `/conversations/{id}`, shared counter | Visible id sets: admin = all 5; supervisor = observer = {S-open, S-closed}; agent = {S-open, S-closed, L-assigned}. Detail is 200 exactly for those ids and 404 for the others. `navigation.openConversations`: admin 4, supervisor 1, observer 1, agent 2. `Message::visibleTo` returns exactly the messages of those conversations | 404, no leak |
| E03-REQ-16 | Intervenant | GET list, GET detail of S-open, GET `/conversations/999999` (all with `X-Inertia`) | 403 with component `errors/Forbidden` for all three. `auth.permissions` lacks `conversations.view`. `navigation.openConversations` is `null`. `Message::visibleTo` is empty | 403 before lookup |
| E03-REQ-16 | Guest | GET list and detail | Redirect to `route('login')` | — |
| E03-REQ-15 | Out of scope / missing | Agent opens L-free (unread 3); agent opens id 999999 | 404 both. L-free `unread_count` is still 3 | 404 |
| E03-REQ-02 | Row content | Support group « Revendeurs Tana », unread 3: incoming « Colis manquant » at 10:00Z, then a note at 11:00Z. Assigned to agent « Hery R. », priority high | Row: `title` « Revendeurs Tana », `kind` `group`, `lastMessage.preview` « Colis manquant », `lastMessageAt` = that conversation's `last_message_at` in Z format, `unreadCount` 3, `team.name` « Support », `assignee.name` « Hery R. », `status` `open`, `priority` `high` | — |
| E03-REQ-02 | Preview without text | Last public message is a `location` with null content; another is a 150-char text | Preview « Position »; the other is the first 100 chars + « ... » (`Str::limit`) | — |
| E03-REQ-02 | Unassigned | `assigned_user_id` null | `assignee` null; Vue shows « Non affectée » | — |
| E03-REQ-03 | Filters | `?type=group`, `?type=private`, `?equipe={Support}`, `?agent={agent}`, `?non_affectees=1` (as admin) | Only groups / only private / only Support / only those assigned to the agent / only open AND unassigned (L-free, N-none; never S-closed even if unassigned). Echoed in `filters` | — |
| E03-REQ-03 | Invalid / foreign filter values | `?type=xyz&equipe=abc&agent=-1&non_affectees=oui`; supervisor with `?equipe={Logistique}` | Invalid values are ignored (same list as no filter, `filters` all null/false). The foreign team gives an empty list (perimeter kept) | Ignored (Q44 §5) |
| E03-REQ-03 | Filter menus | Supervisor (Support) vs admin | `filterOptions.teams` = [Support] vs [Logistique, Support] (by name). `filterOptions.agents` = Support members by name vs members of all teams | — |
| E03-REQ-04 | Sort and pages | 51 visible conversations with distinct `last_message_at`, plus two at the same date (one with unread). One topic conversation with `last_message_at` null | Page 1 = 50 rows by date desc; the unread one comes before its same-date twin. Page 2 has the rest; the null-date conversation is last. `pagination` = `{currentPage, lastPage, total}` with prev/next URLs keeping the filters | — |
| E03-REQ-05 | Fallback names | Private participant (no name, `@andry`); private participant (no name, no username, telegram id 123456); group with no title and chat id -1001234; participant « Andry » « Rakoto » | « @andry », « Participant 123456 », « Groupe -1001234 », « Andry Rakoto » | — |
| E03-REQ-09 | Topic | Forum conversation, thread 11 « Livraisons »; thread 12 with `topic_name` null | Row and detail `topic` = « # Livraisons » / « Sujet n° 12 ». A non-topic conversation has `topic` null | — |
| E03-REQ-06, E03-REQ-07 | Thread window | 60 messages with increasing dates; GET detail, then `?fil=2`; a conversation with exactly 50 messages | `fil=1`: the 50 most recent, oldest first (ids 11–60), `thread.hasPrevious` true. `fil=2`: 60, `hasPrevious` false. Exactly 50: `hasPrevious` false. `?fil=abc` behaves as 1 | Invalid `fil` → 1, capped at 1000 |
| E03-REQ-06 | Order key (Q44 §1) | Incoming with `telegram_date` 10:00Z, created later; note `created_at` 09:30Z; two incoming with the same `telegram_date` | Order: note, then incoming; same-date ones by id. Each `sentAt` = `telegram_date ?? created_at` in Z format | — |
| E03-REQ-06 | Author | Group incoming from participant « Lova » (no last name); outgoing and note by user « Hery R. » | `author` « Lova », « Hery R. », « Hery R. » | — |
| E03-REQ-08 | Three kinds | One incoming, one outgoing and one internal message (factory) | `direction` `incoming` / `outgoing` / `internal`. The observer also receives the internal one (R17 « voir notes ») | — |
| E03-REQ-10 | Quote | Reply to a stored message « Le colis est où ? » by « Lova »; incoming with `reply_to_message_id` null | `replyTo` = `{author: 'Lova', excerpt: 'Le colis est où ?'}`; the other has `replyTo` null | — |
| E03-REQ-11 | No text, no file | `location` (content null, no attachment); `unsupported`; `photo` without an attachment row | `notice` « Position · À consulter dans Telegram » / « Contenu non pris en charge. À consulter dans Telegram. » / « Photo · À consulter dans Telegram »; `content` null | — |
| E03-REQ-11 | Pending file | `photo`, caption « Routeur abîmé », 1 `pending` attachment `routeur.jpg` | `notice` null, `content` « Routeur abîmé », `attachments` = [`{id, status: 'pending', name: 'routeur.jpg', mimeType, size}`]. The response body does not contain the `telegram_file_id` value | — |
| E03-REQ-12 | Unread reset | S-open with unread 3, opened by the observer | DB `unread_count` 0. The supervisor's next list shows `unreadCount` 0. The response's own list row shows 0 | — |
| E03-REQ-13 | Context: private | Participant « Andry Rakoto », `@andry`, id 5550001 | `participant` = `{name: 'Andry Rakoto', username: 'andry', telegramId: 5550001}`, `members` null | — |
| E03-REQ-13 | Context: group | Bot « Lantiban SAV » `@LantibanSAV_bot` (its participant row is a member); members Lova (present), Rivo (`left_at` set), Zo (present) | `bot` = `{name, username}`; `members` names = [« Lova », « Zo »] (no Rivo, no bot); `participant` null | — |
| E03-REQ-14 | Nav counter | Agent: 2 open + 1 closed in perimeter, plus 1 open outside | `navigation.openConversations` = 2 on the dashboard page | — |
| E03-REQ-17 | Read-only | Observer vs agent on S-open | Observer: `conversation.readOnly` true, `can` = `{reply:false, addNote:false}`. Agent and admin: false, `{true,true}` | — |
| E03-REQ-17 | Empty states | No visible conversation, no filter; no match with `?type=group` | `conversations.data` [] and `pagination.total` 0, `filters` empty vs `type` `group` (Vue chooses the EXPERIENCE.md text) | — |

</intent-contract>

## Code Map

- `app/Domain/Identity/Perimeter.php` -- `Perimeter::for($user)->globalFor(Permission)` and `teamIds()`. Reuse as is; it is the only perimeter source (AD-2).
- `app/Domain/Identity/Enums/Permission.php`, `RolePermissions.php` -- `ConversationsViewAll` (admin), `ConversationsView` (admin, supervisor, agent, observer), `MessagesReply`, `NotesCreate`. Read only.
- `app/Providers/AppServiceProvider.php` -- one gate per permission, so `can:conversations.view` already works.
- `bootstrap/app.php` -- 403 + `X-Inertia` + signed-in user → `errors/Forbidden`. Reuse; do not touch.
- `app/Http/Middleware/HandleInertiaRequests.php` -- `share()`: add `navigation.openConversations` here.
- `app/Domain/Conversations/Models/Conversation.php` -- relations `chat`, `team`, `assignedUser`, `messages`. Add the scopes `visibleTo`/`open`, `displayName()`, `topicLabel()`, `#[UsePolicy]`, `#[UseFactory]`.
- `app/Domain/Messages/Models/Message.php` -- relations `sender`, `replyTo`, `attachments`; `raw_payload` hidden. Add `senderUser()`, the scopes `visibleTo`, `withoutNotes` (incoming + outgoing) and `timeline` (order key), `preview()`, `#[UseFactory]`.
- `app/Domain/Messages/Models/Attachment.php` -- hides `telegram_file_id` and `storage_path`. Add `#[UseFactory]` only.
- `app/Domain/Telegram/Models/{TelegramChat,TelegramParticipant,TelegramChatMember}.php` -- add `#[UseFactory]` + `HasFactory`, `TelegramChat::participant()` (private chat id = user id), `TelegramChat::members()`, `TelegramParticipant::displayName()`. A member is present when `left_at` is null (`RecordChatMember`).
- `app/Domain/Telegram/Enums/ChatType.php` -- `private` vs `group`/`supergroup` (`channel` never has a conversation).
- `app/Console/Commands/ExportEnumsCommand.php` -- `ENUMS` list; add `ConversationKind`, then run `php artisan enums:export`.
- `database/factories/{UserFactory,TelegramBotFactory}.php` -- patterns to follow (`withRole`, a team created inline).
- `tests/Pest.php` -- `actingAsRole()`. `tests/Feature/Admin/ForbiddenTest.php` -- Inertia 403 assertion pattern (`X-Inertia`, `X-Inertia-Version`). `tests/Feature/NavigationPropsTest.php` -- shared props pattern.
- `resources/js/components/AppSidebar.vue` + `types/navigation.ts` -- entries filtered by `permission`; add Conversations with a count.
- `resources/js/lib/dates.ts` (+ `dates.test.ts`) -- `formatRelative`, `formatFull`; add `formatTime`, `formatDayLabel`.
- `resources/js/types/global.d.ts` -- `sharedPageProps`; add `navigation`.
- `resources/css/app.css` -- `--spacing-nav` exists; add `--spacing-list: 360px`, `--spacing-context: 288px`. Bubble, note, signal and primary-soft colours already exist.
- Wayfinder `resources/js/routes|actions` are generated and git-ignored: run `php artisan wayfinder:generate --with-form` after adding routes.
- Mockup reference (read only): `ux-system-sav/mockups/prototype/app.js`, `viewInbox` / `viewThread`.

## Tasks & Acceptance

**Execution:**
- [ ] `database/migrations/2026_12_19_000000_add_message_timeline_index.php` -- `CREATE INDEX messages_conversation_timeline_index ON messages (conversation_id, (COALESCE(telegram_date, created_at)), id)`; `down` drops it. Do not edit earlier migrations -- Q44 §1, list and thread performance.
- [ ] `app/Domain/Conversations/Enums/ConversationKind.php`, `app/Console/Commands/ExportEnumsCommand.php`, `resources/js/types/enums.generated.ts` -- enum `private` « Privé » / `group` « Groupe », `fromChatType(ChatType)`, `chatTypes(): list<ChatType>`. Then run `enums:export` -- E03-REQ-02, AD-11.
- [ ] `app/Domain/Telegram/Models/{TelegramChat,TelegramParticipant,TelegramChatMember}.php`, `app/Domain/Conversations/Models/Conversation.php`, `app/Domain/Messages/Models/{Message,Attachment}.php` -- relations, scopes and name helpers from Design Notes « Model » -- E03-REQ-01/05/09, INV-1.
- [ ] `database/factories/{TelegramChatFactory,TelegramParticipantFactory,TelegramChatMemberFactory,ConversationFactory,MessageFactory,AttachmentFactory}.php` -- states in Design Notes « Factories » -- INV-6.
- [ ] `app/Policies/ConversationPolicy.php` -- `view` (permission `ConversationsView` AND `visibleTo` exists), `reply` (`MessagesReply` AND visible), `addNote` (`NotesCreate` AND visible). Registered with `#[UsePolicy]` on `Conversation` -- E03-REQ-17, INV-1.
- [ ] `app/Domain/Conversations/Actions/MarkConversationRead.php` -- one `UPDATE conversations SET unread_count = 0 WHERE id = ? AND unread_count > 0`; no lock, no history, no event -- E03-REQ-12.
- [ ] `app/Domain/Conversations/Queries/{ConversationFilters,ListConversations}.php` and `app/Domain/Messages/Queries/ConversationThread.php` -- Design Notes « Queries » -- E03-REQ-01/03/04/06/07.
- [ ] `app/Http/Requests/Conversations/ConversationListRequest.php` -- `authorize()` true (the route middleware authorises), `rules()` [], `filters(): ConversationFilters` and `threadBlocks(): int` with the tolerant parsing of Design Notes -- E03-REQ-03/07.
- [ ] `app/Http/Presenters/Conversations/{ConversationPresenter,MessagePresenter}.php` -- the prop shapes of Design Notes « Props » -- E03-REQ-02/05/08–11/13/17.
- [ ] `app/Http/Controllers/ConversationController.php`, `routes/web.php` -- in the `auth` group: `Route::middleware('can:conversations.view')`, GET `/conversations` → `index` (`conversations.index`), GET `/conversations/{conversation}` → `show` (`conversations.show`, `whereNumber`). `show`: scoped `findOrFail` → `MarkConversationRead` → list props → detail props. Both render `conversations/Index`. Tracer bullet: once the model, scope and policy tasks above are done, land these routes with a minimal page listing `title`, then fill in the request, presenters and UI -- E03-REQ-06/15/16.
- [ ] `app/Http/Middleware/HandleInertiaRequests.php`, `resources/js/types/global.d.ts` -- `'navigation' => ['openConversations' => fn () => <user has conversations.view> ? Conversation::query()->visibleTo($user)->open()->count() : null]` (null for guests) -- E03-REQ-14/16.
- [ ] `resources/js/lib/dates.ts`, `resources/js/lib/thread.ts`, `resources/js/lib/dates.test.ts`, `resources/js/lib/thread.test.ts` -- `formatTime(iso, tz)` (« 13:00 »), `formatDayLabel(iso, tz, now)` (« Aujourd'hui », « Hier », otherwise the `Intl` full date without time, e.g. « jeudi 1 janvier 2026 »), `groupByDay(messages, tz, now)` → `[{key, label, messages}]`. Vitest cases include the timezone-boundary days -- E03-REQ-06, INV-5, Q44 §6.
- [ ] `resources/js/types/conversations.ts`, `resources/js/types/index.ts` -- TS types mirroring the Props (enum types imported from `enums.generated.ts`).
- [ ] `resources/js/components/conversations/{ConversationFilters,ConversationRow,ConversationListPagination,ConversationThread,MessageBubble,ContextPanel,PriorityIndicator,StatusPill}.vue`, `resources/js/pages/conversations/Index.vue`, `resources/css/app.css` -- Design Notes « UI » -- E03-REQ-02/03/06–11/13/17.
- [ ] `resources/js/components/AppSidebar.vue`, `resources/js/types/navigation.ts` -- entry « Conversations » (`MessagesSquare`, `permission: Permission.ConversationsView`, href `index()` from `@/routes/conversations`), with an optional `count` drawn as a muted tabular number when it is not null -- E03-REQ-14/16.
- [ ] `tests/Feature/Conversations/{ConversationAccessTest,ConversationListTest,ConversationDetailTest}.php`, `tests/Feature/NavigationPropsTest.php`, `tests/Feature/EnumsExportTest.php` -- one test per matrix row and AC. The role dataset is shared by the list, the counter, the detail and `Message::visibleTo` -- INV-1, INV-6.

**Acceptance Criteria:**
- INV-1: WHEN the « périmètre » dataset is loaded for each of the five roles, the set of conversation ids in the list shall equal the set of ids whose detail returns 200, and the counter shall equal the number of open ones in that set.
- INV-1: WHEN `vendor/bin/pest tests/Arch` runs, it shall pass with `app/Policies/ConversationPolicy.php` and the new controller present.
- E03-REQ-01: WHEN GET `/conversations` is measured with `DB::enableQueryLog()`, for 3 and then 30 visible conversations (mixed private/group/topic, each with messages), the query count shall be identical.
- E03-REQ-06: WHEN GET `/conversations/{id}` is measured for a group with 5 and then 50 messages (replies, pending attachments, 3 members), the query count shall be identical.
- E03-REQ-06: WHEN a row is opened, the response shall carry both the list (`conversations.data`) and the detail (`conversation`, `thread`) on component `conversations/Index`.
- E03-REQ-16: WHEN the intervenant's dashboard is rendered, `navigation.openConversations` shall be null and `auth.permissions` shall not contain `conversations.view`. The sidebar renders the entry only with that permission.
- INV-5: WHEN a message has `telegram_date` 2026-01-01 10:00 UTC, its `sentAt` prop shall be `2026-01-01T10:00:00Z`. `formatTime` for `Indian/Antananarivo` shall return « 13:00 ».
- AD-11: WHEN `php artisan enums:export` runs, the committed `enums.generated.ts` shall be unchanged and contain `ConversationKind` with « Privé » and « Groupe ».
- INV-6: WHEN `vendor/bin/pest` runs in the `app` container, all tests shall pass on PostgreSQL with no stray HTTP request. `npm test` shall pass.

## Implementation Notes

Implemented on `feat/story-3-1-conversation-list-and-detail` (nothing committed). Deviations from the plan, each the safest reading:

1. **URL key `agent_id` instead of `agent`.** `tests/Arch/NoRoleChecksTest.php` rejects any quoted `'agent'` literal in `app/` (it is a `RoleName` value), so the PHP code cannot read or write a key named `agent`. The URL keys are now `type`, `equipe`, `agent_id`, `non_affectees` (defined once in `ConversationFilters::KEY_*`), and the `filters` prop is `{type, teamId, agentId, unassigned}` (camelCase, `teamId` for symmetry). The Arch test was not weakened.
2. **Detail route constraint** is `->where('conversation', '[0-9]{1,18}')` rather than `whereNumber`: an id longer than 18 digits overflows PostgreSQL `bigint` and would answer 500; it now answers 404 (tested). The controller still takes the raw string and resolves it with `visibleTo(...)->findOrFail()` (no implicit binding), after `can:conversations.view`.
3. **`MarkConversationRead` uses `->toBase()->update()`** so reading a conversation does not bump `conversations.updated_at` (one `UPDATE … WHERE id = ? AND unread_count > 0`, tested).
4. Test helpers (`inertiaGet`, `conversationPerimeter`) live in `tests/Pest.php` (Pest loads no per-folder `Pest.php`). Query-count tests do one warm-up visit first (the signed-in user's role is loaded once).
5. `router.reload` takes no `preserveScroll` option in Inertia 3 (it always preserves); the reading position is restored by hand after « Afficher les messages précédents ».
6. Fallback author labels for a message with no sender row (not in the plan): « Participant inconnu » (incoming) and « Utilisateur inconnu » (outgoing / note).
7. Members of a group carry `{id, name, username}` where `id` is the participant row id.

After the Opus review (patches applied):

8. **Partial reloads are cheap.** `conversations`, `filters`, `filterOptions` and `conversation` are closures, so `router.reload({only:['thread']})` runs no list, menu or context query. The controller builds one `Perimeter` per request and passes it (optional 2nd/3rd argument) to `Conversation::visibleTo`, `Message::visibleTo`, `ListConversations` and `ConversationThread`; the navigation counter reuses it through a request attribute. A partial reload reads the team memberships exactly once (tested).
9. **`fil` cap is 20 blocks (1 000 messages)**, clamped without error; at the cap `hasPrevious` is false. Written in docs/07 Q44 §7 and docs/03 §3.2.
10. **Docs (Q44):** fallback author labels (§4), bot shown as « nom · @nom d'utilisateur » (§4), deactivated members stay in the « Agent » menu and an out-of-range page redirects to the last page (§5).
11. **Out-of-range page** (`page` > last page with results) redirects to the last page keeping filters and the open conversation (an `HttpResponseException` thrown from the list closure); an empty list does not redirect.
12. UI: quote excerpt on one line (`truncate`); `J`/`K`/`]` ignored on `combobox` targets and when `defaultPrevented`.
13. Tests: intervenant covers every conversation (unread stays 3, no `conversations`/`conversation`/`thread` props) and an explicit test asserts the five roles are covered; a test pins `ConversationFilters::KEY_*` against `pages/conversations/Index.vue`.

## Plan Change Log

## Review Triage Log

Quick lens (Opus), 13 findings, no high severity. 10 patched, 3 deferred.

1. Partial reload recomputed list, menus and detail — patch: lazy props (closures), one Perimeter per request, test on the query log.
2. `fil` cap of 1 000 blocks could load 50 001 messages — patch: 20 blocks (1 000 messages), larger values clamped; cap written in Q44 §7 and docs/03.
3. Fallback labels « Participant inconnu » / « Utilisateur inconnu » only in code — patch: Q44 §4, docs/03.
4. Group context panel showed the bot name or username, not both — patch.
5. Quoted excerpt on two lines — patch: one line.
6. J/K/] shortcuts fired with a Select trigger focused — patch: `[role="combobox"]` ignored, `defaultPrevented` respected.
7. Page beyond the last page showed a false empty state — patch: server redirect to the last page; test.
8. aria-live on the whole thread — deferred to story 3.6 (live region for new messages).
9. Deactivated members in the « Agent » menu — patch (docs only): they stay listed, they may hold historical assignments (Q44 §5).
10. Index creation locks `messages` during migration — deferred: acceptable at current volume; use CONCURRENTLY if `messages` is large at deploy.
11. Filter URL keys duplicated in PHP and Vue — patch: Pest test pinning them.
12. 403 test could not show the unread counter untouched; dataset covers four roles — patch: unread 3 before and after; test that the five roles are covered.
13. Member sort (PHP byte order) differs from PostgreSQL collation — deferred (cosmetic).

## Design Notes

**Model.**

```php
#[Scope] protected function visibleTo(Builder $query, User $user): void {
    $perimeter = Perimeter::for($user);
    if ($perimeter->globalFor(Permission::ConversationsViewAll)) return;
    if (! $user->hasPermission(Permission::ConversationsView)) { $query->whereRaw('false'); return; }
    $query->where(fn (Builder $q) => $q->whereIn('conversations.team_id', $perimeter->teamIds())
        ->orWhere('conversations.assigned_user_id', $user->id));
}
```

- `Message::visibleTo($user)` = `whereIn('messages.conversation_id', Conversation::query()->visibleTo($user)->select('id'))`. Ticket-linked access is added by epic-tickets-et-clients (AD-2).
- `Message::timeline()` = `orderByRaw('COALESCE(messages.telegram_date, messages.created_at) DESC, messages.id DESC')`, matching the index. `Message::withoutNotes()` = `whereIn('direction', [Incoming, Outgoing])`.
- `TelegramChat::participant()` = `belongsTo(TelegramParticipant::class, 'telegram_chat_id', 'telegram_user_id')`. Telegram gives a private chat the user's id; for groups it matches nothing.
- `TelegramParticipant::displayName()`: trimmed « first last » if non-empty, else `@username`, else `Participant {telegram_user_id}`.
- `Conversation::displayName()`: for a private chat, the participant's name, or `Participant {chat.telegram_chat_id}` when no participant row exists. For a group, a non-empty `chat.title`, else `Groupe {chat.telegram_chat_id}`.
- `Conversation::topicLabel()`: null without a thread; `# {topic_name}` when the name is known; otherwise `Sujet n° {thread}`.
- `Message::preview()`: `Str::limit(content, 100)` when content is non-empty, else `message_type->label()`.

**Factories.**
- `TelegramChat`: `private()` (type private, id = a fresh positive int) and `group()` / `forum()` (negative `-100…` id, title).
- `TelegramParticipant`: names and username, overridable.
- `Conversation`: `for` chat, team, `assignedTo(User)`, `closed()`, `unread(n)`, `lastMessageAt()`.
- `Message`: `incoming()` (sender participant, `telegram_message_id` unique per chat, `telegram_date`), `outgoing(User)` (`sender_user_id`, `send_status` `sent`), `internal(User)` (no Telegram id or date), `ofType(MessageType)`. `telegram_chat_id` is taken from the conversation.
- `Attachment`: `pending()`. `TelegramChatMember`: `left()`.

**Queries.**
- `ConversationFilters` is a readonly DTO: `?ConversationKind $kind`, `?int $teamId`, `?int $agentId`, `bool $unassigned`, plus `isEmpty()`.
- Parsing in the Request:
  - `type` goes through `ConversationKind::tryFrom`.
  - `equipe` and `agent` must match `^[1-9]\d{0,17}$`.
  - `non_affectees` must be `'1'`.
  - `fil` must match `^[1-9]\d*$`, capped at 1000; otherwise 1.
  - Anything else counts as absent.
- `ListConversations::handle(User, ConversationFilters): LengthAwarePaginator` builds the query in this order:
  - Start from `visibleTo`.
  - Apply the filters: kind via `whereHas('chat', whereIn type)`, then team, then agent. Unassigned = `status open` AND `assigned_user_id` null.
  - Add `last_message_id` as a subselect: `Message::withoutNotes()->timeline()->whereColumn(conversation)->limit(1)`.
  - Sort with `orderByRaw('conversations.last_message_at DESC NULLS LAST')`, then `orderByRaw('(conversations.unread_count > 0) DESC')`, then `orderByDesc('conversations.id')`.
  - Eager-load `chat.participant`, `team:id,name`, `assignedUser:id,name`.
  - `paginate(50)->withQueryString()`, then one `Message::whereIn(id, …)` query whose result is mapped back onto the rows.
- Filter menus:
  - Teams: `Team` where id ∈ `teamIds()` (all teams with `view_all`), ordered by name.
  - Agents: distinct `User` rows that are members of those teams, ordered by name.
- `ConversationThread::handle(User, Conversation, int $blocks)`:
  - Query `Message::visibleTo($user)->where(conversation)->timeline()`.
  - Eager-load `sender`, `senderUser:id,name`, `replyTo.sender`, `replyTo.senderUser:id,name`, `attachments`.
  - `limit(50*$blocks + 1)`. `hasPrevious` = the extra row exists. Reverse the rest into ascending order.
- Detail extras: chat with `bot`; members = `chat.members()->whereNull('left_at')->with('participant')`, without the participant whose `telegram_user_id` = `bot.telegram_bot_id`, sorted by `displayName()`.

**Props** (camelCase keys):
- `conversations`: `{data: Row[], pagination: {currentPage, lastPage, total, prevUrl, nextUrl}}`.
  - Row = `{id, title, kind, topic, status, priority, unreadCount, lastMessageAt, lastMessage: {preview}|null, team: {id,name}|null, assignee: {id,name}|null}`.
- `filters`: `{type, team, agent, unassigned}`. `filterOptions`: `{teams: [{id,name}], agents: [{id,name}]}`.
- `conversation` (null on index):
  - `{id, title, kind, topic, status, priority, team, assignee, bot: {name, username}, participant: {name, username, telegramId}|null, members: [{id, name, username}]|null, readOnly, can: {reply, addNote}}`.
- `thread` (null on index): `{messages: Message[], hasPrevious, blocks}`.
  - Message = `{id, direction, type, author, sentAt, editedAt, content, notice, replyTo: {author, excerpt}|null, attachments: [{id, status, name, mimeType, size}]}`.
  - `notice` is null when `content` is non-empty or an attachment exists. Otherwise it is « Contenu non pris en charge. À consulter dans Telegram. » for `unsupported`, and `"{label} · À consulter dans Telegram"` for any other type (Q42 §7).

**UI** (`pages/conversations/Index.vue`):
- Layout: list `w-list` (360 px), thread (fluid), context panel `w-context` (288 px).
- Header « Conversations ».
- Filters:
  - Chips « Toutes / Privées / Groupes », and the « Non affectées » toggle, all with `aria-pressed`.
  - `Select` « Équipe » and « Agent », plus « Effacer les filtres » when any filter is active.
  - A filter change calls `router.get(current route, query, {preserveState: true, preserveScroll: true, replace: true})`. It keeps the open conversation and drops `page` and `fil`. URL keys: `type`, `equipe`, `agent`, `non_affectees`, `page`, `fil`.
- Rows are Wayfinder `show(id, {query: current filters + page})` `Link`s (so `Entrée` works natively), with `preserveState` and `preserveScroll`. Each row shows:
  - Initials avatar.
  - Bold title, plus a « Privé »/« Groupe » label from `ConversationKindLabels`.
  - `formatRelative` date with `formatFull` in `title`.
  - Optional `topic`, then the preview (foreground if unread, otherwise muted).
  - Cyan unread badge, hidden at 0.
  - Meta line: status pill · priority indicator (DESIGN.md shapes + label) · team · assignee or « Non affectée ».
  - Selected row: `bg-primary-soft` and a 3 px left border.
- `J`/`K` move to the next/previous row of the current page, outside inputs.
- Pagination: « Page X sur Y » with « Précédente » / « Suivante » links.
- Empty list:
  - `total` 0 and no filter: « Aucune conversation pour l'instant. » + « Les messages reçus par vos bots apparaîtront ici. ».
  - With filters: « Aucune conversation ne correspond à ces filtres. » + « Effacer les filtres ».
- No conversation open: « Sélectionnez une conversation pour l'afficher. ».
- Thread header: title, `topic`, kind label, « via @bot », status and priority. « Lecture seule » appears when `readOnly`.
- Stream:
  - `aria-live="polite"`, scrolled to the bottom when `conversation.id` changes.
  - Day separators from `groupByDay`.
  - « Afficher les messages précédents » when `hasPrevious`. It calls `router.reload({data: {fil: blocks + 1}, only: ['thread'], preserveScroll: true})` and keeps the reading position (restore `scrollHeight` delta).
- Message bubbles:
  - Incoming: left, `bg-bubble-in`. Outgoing: right, `bg-bubble-out`, with a « Réponse » label.
  - Internal: centred, 80 % width, `bg-note`, `Lock` icon + « Note interne · jamais envoyée au client ».
  - Header: author, then `formatTime` with `formatFull` in `title`, then « modifié » when `editedAt` is set.
  - Above the body: a quote box with the author and excerpt.
  - Body: `content` (pre-wrap), else `notice`.
  - Attachment card: `pending` shows « Récupération du fichier… » with the file name. Other statuses show only the name and `AttachmentStatusLabels[status]` until 3.4.
- Under the stream, nothing else: the composer arrives in 3.2.
- Context panel, sections in overline style:
  - Private: « Participant Telegram » with Nom, Utilisateur (`@…` or « — ») and ID (mono).
  - Group: « Groupe » with Bot and Sujet, then « Membres » as a list.
  - Toggle with the header button or `]`. Open by default at ≥ 1440 px, collapsed between 1280 and 1439 px (`useMediaQuery` from `@vueuse/core`).

## Verification

**Commands:**
- `docker compose exec -T app php artisan migrate` -- expected: the timeline index migration runs on the dev database.
- `docker compose exec -T app php artisan enums:export && git diff --stat resources/js/types/enums.generated.ts` -- expected: only the `ConversationKind` addition, which is committed with the change.
- `docker compose exec -T app php artisan wayfinder:generate --with-form` -- expected: `resources/js/routes/conversations` exists.
- `docker compose exec -T app vendor/bin/pest tests/Feature/Conversations tests/Feature/NavigationPropsTest.php tests/Feature/EnumsExportTest.php tests/Arch` -- expected: all green.
- `docker compose exec -T app vendor/bin/pest` -- expected: the full suite is green on `sav_test` (PostgreSQL).
- `docker compose exec -T app npm test` -- expected: `dates.test.ts` and `thread.test.ts` pass.
- `docker compose exec -T app vendor/bin/pint --test` -- expected: no diff.
- `docker compose exec -T app vendor/bin/phpstan analyse --no-progress` -- expected: 0 errors.
- `docker compose exec -T app npx eslint .` -- expected: 0 problems.
- `docker compose exec -T app npx vue-tsc --noEmit` -- expected: 0 errors.
- `docker compose exec -T app npm run build` -- expected: the build succeeds.

**Manual checks (if no CLI):**
- On `http://localhost:8080`, as an agent of Support with conversations in two teams, check:
  - Only own-perimeter rows are listed.
  - The « Groupes » filter appears in the URL.
  - Opening a topic group shows « # Livraisons », messages oldest → newest with day separators, scrolled to the bottom.
  - The unread badge disappears; `J`/`K`, `Entrée` and `]` work.
  - An out-of-team URL gives 404; an intervenant gets the 403 page and has no « Conversations » entry.
  - An observer sees « Lecture seule ».
- With the test bot: `docker compose exec app php artisan telegram:poll {id}`, then send a message. After a reload, the conversation is at the top with its unread count.

## Auto Run Result

Status: built

- Verification (Docker, run by the orchestrator after the review patches): Pest 738 passed (3778 assertions, PostgreSQL `sav_test`, no stray HTTP), `npm test` 20 passed, Pint, Larastan level 7, ESLint, vue-tsc and `npm run build` clean; `enums:export` exit 0.
- Review: Quick lens (Opus), 13 findings, no high severity; 10 patched, 3 deferred (see Review Triage Log); one round of fixes.
- Visual check in the browser (dev DB, throwaway admin account and seed data removed afterwards): list with the nav counter (2), unread badge (3) cleared on opening, preview excluding the internal note, group topic label; detail with messages in order, one-line quote, outgoing reply on the right, internal note visibly marked « jamais envoyée au client », context panel.
- NOT run: the manual recipe with the project owner's test bot and forum group (Q07).
- Deferred: live region for new messages (story 3.6), `CREATE INDEX CONCURRENTLY` if `messages` is large at deploy, French collation of member names.
- Open decisions: Q44 (and Q34, Q36–Q43) are « À confirmer » in docs/07; code and docs/01–06 follow their recommendations.
