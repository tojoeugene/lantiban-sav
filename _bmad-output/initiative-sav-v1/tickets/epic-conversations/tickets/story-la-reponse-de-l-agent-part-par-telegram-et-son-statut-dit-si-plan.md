---
title: "La réponse de l'agent part par Telegram et son statut dit si elle est arrivée"
type: feature
ticket: '2'
created: '2026-12-18'
status: built
baseline_revision: e80a1cef49170260b867f0715a5a0e0b0303c2ce
route: full
route_source: auto
risk: high
review: quick
review_source: pinned
lenses_ran: [quick]
review_loop_iteration: 1
followup_review_recommended: false
context:
  - _bmad-output/initiative-sav-v1/tickets/epic-conversations/tickets/story-la-reponse-de-l-agent-part-par-telegram-et-son-statut-dit-si.md
  - _bmad-output/initiative-sav-v1/ux-system-sav/DESIGN.md
  - _bmad-output/initiative-sav-v1/ux-system-sav/EXPERIENCE.md
  - _bmad-output/initiative-sav-v1/ux-system-sav/mockups/prototype/index.html
  - _bmad-output/initiative-sav-v1/arch-spine-sav/arch-spine-sav.md
  - docs/05-architecture-et-deploiement.md
  - docs/07-questions-ouvertes.md
  - AGENTS.md
warnings: [oversized]
deferred: []
---

<intent-contract>

## Intent

**Traces:** E03-REQ-18, E03-REQ-19, E03-REQ-20, E03-REQ-21, E03-REQ-22, E03-REQ-23, E03-REQ-24, E03-REQ-25, E03-REQ-26, E03-REQ-27, E03-REQ-28, E03-REQ-29, E03-REQ-30, E03-REQ-31, E03-REQ-32, E03-REQ-33, INV-1, INV-2, INV-3, INV-4, INV-5, INV-6

**Problem:** Story 3.1 shows conversations but nobody can answer. There is no composer, no reply route, no `sendMessage` in the Telegram client, no job on `telegram-outbound`, no send status in the thread and no Activity module. The columns `send_status`, `send_attempted_at` and `error_message` already exist on `messages`, but nothing writes them.

**Approach:** One vertical slice. A composer posts to `POST /conversations/{id}/reponses`. The `ReplyToConversation` action records an `outgoing` `pending` message in one transaction, with the history line `message.sent`, unread reset to 0 and `last_message_at`. After the commit it dispatches `SendPendingMessages(chatId)` on `telegram-outbound`. Under a per-chat lock, the job sends the oldest pending reply of the chat through `TelegramClient::sendMessage`. It then marks the reply `sent`, marks it `failed` with a `send_failure` reason, or releases itself for the delay it needs (429 for the whole bot, backoff 5/30/120 s). « Réessayer » posts to a retry route that sets the same message back to `pending`. The thread shows the status under each reply and a banner when 2 or more replies failed. Missing rules are written as **Q45** (« À confirmer »): network-error classification, the text after 3 failed retries, the `send_failure` column, the UI texts and the history names. Q45 is already carried into docs/07 v1.14, docs/01 F07, docs/02 R10, docs/03 §3.2, docs/04, docs/05 §5 and docs/06 §2.

## Boundaries & Constraints

**Always:**
- **INV-1:** routes sit under `can:conversations.view`, then `can:messages.reply` (403 first). The conversation is then resolved with `Conversation::query()->visibleTo($user)->findOrFail()` (404), and the `reply` policy is checked. No implicit model binding, no role name in `app/` (`tests/Arch/NoRoleChecksTest.php` stays green). Route ids use the constraint `[0-9]{1,18}`, as in 3.1.
- **INV-2:** the job reads only `direction = outgoing` rows. Only `SendPendingMessages` names the `telegram-outbound` queue. Only `ReplyToConversation` and `RetryReply` dispatch it (architecture test).
- **INV-3:** a reply stays `pending` until Telegram answers. `send_attempted_at` is written and committed before each HTTP call. Telegram is never called for a `pending` row whose `send_attempted_at` is already set: that row becomes `failed`/`uncertain` (Q27). Each reply gets at most one call per attempt, and a new attempt happens only after a known « not accepted » answer (Q45 §1, §3).
- **INV-4:**
  - Logs and failed jobs carry ids, method and code only: never the token, the Bot API URL, the message text or the Telegram chat id.
  - Exceptions from the job are rethrown as `SendFailed` (class name + SQLSTATE, no previous exception), like `UpdateFailed`.
  - The token is never sent to the frontend.
- **INV-5:** `telegram_date` comes from the `date` of Telegram's answer, stored in UTC. Props carry ISO 8601 `Z` dates.
- **INV-6:** Pest runs on PostgreSQL `sav_test`. `Http::preventStrayRequests()` stays on. Telegram is faked through `fakeTelegram()` and `tests/Fixtures/telegram/api/sendMessage.*.json`.
- **AD-12:** `activity_logs` is written in the action's transaction. No route or code updates or deletes it.
- Texts in French, exactly as in Q41/Q45/EXPERIENCE.md. Statuses come from the PHP enum `SendStatus`, exported (AD-11).

**Never:**
- 3.3: no « Note interne » tab, no note creation, no close/reopen/priority. 3.5: no « Joindre », no file sending. 3.6: no Reverb, Echo, listener or live update; the status updates on reload. Epic organisation-du-travail: no canned responses, no Telegram mentions, no history display, no `?` help.
- Do not change Lot 2 reception, the 3.1 list/detail behaviour or the `visibleTo` scopes, `RolePermissions.php`, `compose.yaml` (`queue-telegram` already reads `telegram-outbound,telegram-inbound`) or `.github/workflows/ci.yml`.
- `TelegramClient` and `TelegramApiException` only gain `sendMessage` and additive, defaulted fields. Existing methods, descriptions and `tests/Feature/Telegram/TelegramClientTest.php` assertions stay unchanged.
- No automatic message splitting, no automatic signature (R03), no `parse_mode`. No new Composer or npm package. No `fetch`. No DB trigger. No retry counter column: the counter lives in the cache.

## I/O & Edge-Case Matrix

Dataset: the 3.1 helper `conversationPerimeter()`, with Support/Logistique teams and one user per role. Bot token `7100000001:TEST-…`. Private chat id 5550001, forum chat -1001234 with topic thread 12.

| ID | Scenario | Input / State | Expected Output / Behavior | Error Handling |
|----|----------|--------------|---------------------------|----------------|
| E03-REQ-18 | Record | Agent (Support) POSTs `content` « Bonjour » on S-open (unread 3), with `Queue::fake()` | One message: `outgoing`, `text`, content « Bonjour », `sender_user_id` = agent, `send_status` pending, Telegram id/date null. One `SendPendingMessages` job on `telegram-outbound` with that `chatId`. No HTTP. Redirect to the detail URL | — |
| E03-REQ-18 | Atomic, before queue | `ActivityLogger` bound to a mock that throws | 500; no message, no job, unread still 3 | Rolled back |
| E03-REQ-19, INV-1 | R17 dataset | POST as admin / supervisor / agent / observer / intervenant on S-open; agent on L-free | 302 / 302 / 302 / 403 / 403; agent on L-free → 404. After each 403/404: no message, no job, no `activity_logs` row | 403 then 404 |
| E03-REQ-20 | Validation | `content` empty, `"   \n "`, 4 097 chars; 4 096 chars | First three: error on `content` (« Saisissez une réponse. » / « La réponse ne doit pas dépasser 4 096 caractères. »), nothing stored. 4 096 chars accepted | Inertia error bag |
| E03-REQ-29 | Quote | `reply_to` = incoming message with Telegram id 42; `reply_to` = note, a pending reply, a message of another conversation, `abc` | First: `reply_to_message_id` stored. Others: error on `reply_to` « Ce message ne peut pas être cité. », nothing stored | Inertia error bag |
| E03-REQ-21, E03-REQ-31 | Sent, exact payload | Job on forum topic 12, quote 42; fixture `sendMessage.ok` (`message_id` 555, `date` 1797600000) | Exactly one POST `…/sendMessage`, body `{chat_id:-1001234, text:'Bonjour', message_thread_id:12, reply_parameters:{message_id:42, allow_sending_without_reply:true}}`. Private, no quote: `{chat_id:5550001, text:'Bonjour'}` only. Row: `sent`, `telegram_message_id` 555, `telegram_date` 2026-12-18… (UTC of 1797600000), error/failure null. `MessageSent` dispatched | — |
| E03-REQ-25 | Attempt first | In the fake's callback, read the row | `send_attempted_at` is not null during the HTTP call | — |
| E03-REQ-22 | Refusals | `sendMessage.blocked` 403 « Forbidden: bot was blocked by the user »; `sendMessage.chat_not_found` 400 « Bad Request: chat not found »; `sendMessage.bad_request` 400 « Bad Request: message text is empty » | `failed`; `send_failure` bot_blocked / chat_not_found / refused; `error_message` = the exact description. Prop `sendError`: « Le bot ne peut plus écrire dans cette discussion. » / « Discussion introuvable sur Telegram. » / « Telegram a refusé l'envoi : Bad Request: message text is empty ». `MessageSendFailed` dispatched. Not released | Final |
| E03-REQ-23 | 429 | `sendMessage.too_many_requests` (`retry_after` 7), time frozen; then a job for another chat of the same bot; then the same chat after `travel(7)` with `ok` | First: released with delay 7, row `pending`, `send_attempted_at` null. Other chat: released 7, no HTTP. After 7 s: sent. Retry counter untouched | Wait |
| E03-REQ-24 | 5xx ×4 | `sendMessage.server_error` always; run, travel 5, run, travel 30, run, travel 120, run | Released 5, 30, 120 (each time `pending`, attempt date null), then `failed` `unreachable`, `error_message` « Internal Server Error », sendError « Telegram ne répond pas. Réessayez plus tard. ». Exactly 4 HTTP calls. A run started before the wait ends makes no call and is released for the remaining seconds | Final after 3 retries |
| E03-REQ-24 | Connect failure | `Http::failedConnection()` (cURL 6), and « cURL error 28: Connection timed out after 5001 milliseconds » | Treated as temporary: released 5, `pending` | Q45 §1 |
| E03-REQ-25 | No answer | « cURL error 28: Operation timed out after 10001 milliseconds with 0 bytes received »; `ok:true` without `result.message_id` | `failed` `uncertain`, `error_message` null, sendError « Envoi incertain : vérifiez dans Telegram avant de réessayer ». Not released, one call | Q45 §2 |
| E03-REQ-25 | Resumed after crash | `pending` row with `send_attempted_at` set | `failed` `uncertain`; `Http::assertNothingSent()`; the next pending reply of the chat is sent in the same run sequence | — |
| E03-REQ-26 | Order | Two replies POSTed back to back (`Queue::fake`), then the job drained; fixtures `ok`, `ok_556` | `Http::assertSentInOrder` (first text, then second); ids 555 then 556 | — |
| E03-REQ-26 | Concurrency | Chat lock held by the test; run the job; release the lock; run two jobs | First run: no HTTP, released 2. Then exactly one call per reply in total | — |
| INV-2 | Internal never sent | Internal note forced to `send_status` pending in the chat, plus one pending reply | Only the reply is sent; the note is untouched | — |
| E03-REQ-27 | Retry | `failed` reply (bot_blocked), POST retry as supervisor | Same `id`, `pending`, attempt/error/failure null; same content, author and `created_at`; message count unchanged; one job pushed; `activity_logs` gains `message.retried` | — |
| E03-REQ-27 | Retry refused | Retry on a `sent` reply; on an incoming message; observer on a failed reply; out-of-perimeter agent; message of another conversation | Error `message` « Cette réponse n'est plus en échec. » (row unchanged, no job, no log) / 404 / 403 / 404 / 404 | — |
| E03-REQ-32 | Side effects | Closed conversation with unread 3, `last_message_at` yesterday | After POST: unread 0, `last_message_at` = the reply's `created_at`, status still `closed`, priority unchanged | — |
| E03-REQ-33 | History | POST then retry | `activity_logs`: (`user_id`, `message.sent`, `message`, id, `{conversation_id}`, `created_at`) then `message.retried`. The `details` column never holds the text | — |
| E03-REQ-28 | Props | Thread with pending, sent and failed replies, an incoming message with a Telegram id, a note | Outgoing: `sendStatus` + `sendError` (failed only). Incoming/note: `sendStatus` null. `quotable` true for incoming/sent and false for note/pending | — |
| INV-4 | Logs | 403 refusal and uncertain path, logs captured; a job whose action throws a `QueryException`-like error carrying the text | Logged text and `SendFailed` message contain neither the token, nor `api.telegram.org`, nor « Bonjour secret 42 », nor `5550001` | Sanitised |

</intent-contract>

## Code Map

- `app/Domain/Telegram/TelegramClient.php` -- `call()` posts to `BASE_URL/bot{token}/{method}`. It catches `ConnectionException` and throws `TelegramApiException($method, $code, $description)`. Add `sendMessage`, the cURL classification and `parameters.retry_after` parsing here.
- `app/Domain/Telegram/TelegramApiException.php` -- has `errorCode`, `description`, `logContext()` and `isTokenRejected()`. Extend additively.
- `app/Jobs/Telegram/ProcessUpdate.php` -- pattern for a job used as an entry point: `onQueue` in the constructor, `Cache::lock` per chat, sanitised exceptions (`UpdateFailed::from`), ids-only `failed()` log.
- `app/Domain/Messages/Models/Message.php` -- `send_status` is uncast (string), `send_attempted_at` is cast. Relations `replyTo`, `senderUser`, `chat` (`telegram_chat_id` = internal `telegram_chats.id`), `conversation`. Add the `SendStatus`/`SendFailure` casts and `@property` entries.
- `app/Domain/Messages/Actions/RecordIncomingMessage.php` -- incoming replies find their quote by (`conversation_id`, `telegram_message_id`). Storing the Telegram id on sent replies makes customer quotes of agent replies resolve. Do not modify this file.
- `app/Domain/Conversations/Actions/MarkConversationRead.php` -- the unread reset uses `toBase()->update`. The reply's own update also sets `updated_at`, `last_message_at` and unread in a single statement.
- `app/Policies/ConversationPolicy.php` -- `reply()` = `MessagesReply` + `visibleTo` exists. Reuse as is.
- `app/Http/Controllers/ConversationController.php`, `routes/web.php` -- the `can:conversations.view` group and the `[0-9]{1,18}` constraint. Nest the new routes in that group.
- `app/Http/Presenters/Conversations/{MessagePresenter,ConversationPresenter}.php` -- the thread message shape; `detail()` already gives `can.reply`.
- `app/Domain/Messages/Queries/ConversationThread.php` -- its eager loads already cover `replyTo` and `senderUser`. Keep the 3.1 query-count tests identical.
- `app/Console/Commands/ExportEnumsCommand.php` -- `ENUMS` list; `tests/Feature/EnumsExportTest.php`.
- `tests/Pest.php` -- `actingAsRole`, `fakeTelegram` (method → fixture list, the last one repeats), `telegramFixture`, `inertiaGet`, `conversationPerimeter`. `tests/Feature/Telegram/TelegramClientTest.php` (`captureLogs`) and `InboundLogSafetyTest.php` (`loggedText`) are log-safety patterns.
- `database/factories/MessageFactory.php` -- `outgoing(User)` sets `send_status` to 'sent'. `TelegramChatFactory` has `private()`/`forum()`. `TelegramBotFactory` gives the token `{botId}:TEST-…`.
- `resources/js/components/conversations/{ConversationThread,MessageBubble}.vue` -- the thread and its bubbles; the outgoing header already has the « Réponse » label. `resources/js/pages/conversations/Index.vue` -- `onKeydown` (J/K/] with `isTyping`). `resources/js/components/ui/input/Input.vue` -- style to copy for Textarea.
- Mockup (read only): `ux-system-sav/mockups/prototype/app.js` lines 270–320 (status `.st`, composer, `Ctrl+Entrée`) and `app.css` (`.composer`, `.st.fail`).
- `phpunit.xml` uses `QUEUE_CONNECTION=sync` and `CACHE_STORE=array`. Job tests therefore call `handle` on `(new SendPendingMessages($id))->withFakeQueueInteractions()` and assert `assertReleased(n)` / `assertNotReleased()`. Never let a delayed self-dispatch run on `sync`.

## Tasks & Acceptance

**Execution:**
- [ ] `database/migrations/2026_12_20_000000_create_activity_logs_table.php` -- creates `activity_logs` per docs/04:
  - columns: `id`; `user_id` nullable FK users `restrictOnDelete`; `action` string(64); `subject_type` string(64); `subject_id` unsignedBigInteger; `details` jsonb nullable; `created_at` timestampTz, not null, `useCurrent`;
  - indexes on (`subject_type`, `subject_id`) and `user_id`.
  -- AD-12.
- [ ] `database/migrations/2026_12_20_000001_add_send_failure_to_messages.php` -- adds `send_failure` string(32) nullable, plus `CREATE INDEX messages_outbound_pending_index ON messages (telegram_chat_id, id) WHERE direction = 'outgoing' AND send_status = 'pending'`. `down` reverses both -- Q45 §5.
- [ ] `app/Domain/Messages/Enums/{SendStatus,SendFailure}.php` -- `SendStatus` = pending « Envoi en cours… », sent « Envoyé », failed « Échec de l'envoi ». `SendFailure` = bot_blocked, chat_not_found, refused, uncertain, unreachable. It has `notice(?string $description): string`, with the Q41/Q45 texts (refused: « Telegram a refusé l'envoi : {description} »), and `static fromRefusal(int $code, string $description): self` (403 → BotBlocked; 400 + `chat not found` (case-insensitive) → ChatNotFound; otherwise Refused) -- E03-REQ-22.
- [ ] `app/Domain/Messages/Models/Message.php`, `database/factories/MessageFactory.php` -- casts `send_status` → `SendStatus` and `send_failure` → `SendFailure`. Factory states: `outgoing()` now uses `SendStatus::Sent`; add `pending()` (status pending, Telegram id/date null), `failed(SendFailure, ?string $description)` and `attempted()` (`send_attempted_at` now) -- INV-6.
- [ ] `app/Domain/Activity/{Enums/ActivityAction.php,Models/ActivityLog.php,ActivityLogger.php}`, `app/Providers/AppServiceProvider.php`:
  - `ActivityAction` enum: `MessageSent = 'message.sent'`, `MessageRetried = 'message.retried'`.
  - `ActivityLog`: `UPDATED_AT = null`, `details` cast to array, and `updating`/`deleting` model events that throw `LogicException`.
  - `ActivityLogger::record(?User, ActivityAction, Model $subject, array $details = []): ActivityLog`.
  - `Relation::enforceMorphMap(['conversation' => Conversation::class, 'message' => Message::class])`.
  -- E03-REQ-33, R21.
- [ ] `app/Domain/Telegram/TelegramApiException.php`, `app/Domain/Telegram/TelegramClient.php` -- see Design Notes « Client ». `sendMessage(token, int $chatId, string $text, ?int $threadId, ?int $replyToMessageId): array{message_id:int, date:int}` -- E03-REQ-21/29/30/31, AD-6.
- [ ] `tests/Fixtures/telegram/api/sendMessage.{ok,ok_556,blocked,chat_not_found,bad_request,too_many_requests,server_error,ok_without_result}.json` -- real Bot API shapes (Design Notes « Fixtures »).
- [ ] `app/Domain/Messages/SendThrottle.php` -- cache gates and the retry counter (Design Notes « Job ») -- E03-REQ-23/24.
- [ ] `app/Domain/Messages/Events/{MessageSent,MessageSendFailed}.php` -- `ShouldDispatchAfterCommit`, `(messageId, conversationId)`, no listener (AD-4). `app/Domain/Messages/Exceptions/SendFailed.php` -- copy of the `UpdateFailed::from` logic -- INV-4.
- [ ] `app/Domain/Messages/Actions/SendNextReply.php` -- `handle(int $chatId): ?int` per Design Notes « Job » -- E03-REQ-21–26.
- [ ] `app/Jobs/Telegram/SendPendingMessages.php` -- per Design Notes « Job » -- E03-REQ-23/26, INV-2/3.
- [ ] `app/Domain/Messages/Actions/{ReplyToConversation,RetryReply}.php` -- per Design Notes « Actions » -- E03-REQ-18/27/32/33.
- [ ] `app/Http/Requests/Conversations/ReplyRequest.php`, `app/Http/Controllers/ReplyController.php`, `routes/web.php` -- per Design Notes « HTTP ». **Tracer bullet:** do the migrations, `SendStatus`, `sendMessage`, `ReplyToConversation`, the job's success path and the store route first, with a bare textarea composer; check one reply reaches `sent` in a feature test. Then add the failure paths and the UI -- E03-REQ-18/19/20/27/29.
- [ ] `app/Http/Presenters/Conversations/MessagePresenter.php` -- adds `sendStatus` (value or null), `sendError` (`send_failure?->notice(error_message)` when failed; failed with null reason → Uncertain text; else null) and `quotable` (`direction !== internal && telegram_message_id !== null`) -- E03-REQ-22/28/29.
- [ ] `app/Console/Commands/ExportEnumsCommand.php`, `resources/js/types/enums.generated.ts`, `tests/Feature/EnumsExportTest.php` -- add `SendStatus` (not `SendFailure`: its text is computed server-side), then run `enums:export` -- AD-11.
- [ ] `resources/js/types/conversations.ts` -- `ThreadMessage` gains `sendStatus: SendStatus | null; sendError: string | null; quotable: boolean`.
- [ ] `resources/js/lib/sendStatus.ts`, `resources/js/lib/sendStatus.test.ts` -- `sendStatusView(status)` → `{label (SendStatusLabels), icon: 'clock'|'check'|'alert', tone: 'muted'|'success'|'destructive'}`; `failedReplyCount(messages)`; `showFailureBanner(messages)` (≥ 2) -- E03-REQ-28.
- [ ] `resources/js/components/ui/textarea/{Textarea.vue,index.ts}` -- shadcn-vue Textarea, same classes and `useVModel` as `Input.vue`, no package.
- [ ] `resources/js/components/conversations/ReplyComposer.vue`, `MessageBubble.vue`, `ConversationThread.vue`, `resources/js/pages/conversations/Index.vue` -- per Design Notes « UI » -- E03-REQ-18/20/27/28/29.
- [ ] Tests: `tests/Feature/Telegram/{SendPendingMessagesTest,OutboundLogSafetyTest}.php`, `tests/Feature/Telegram/TelegramClientTest.php` (+ sendMessage cases), `tests/Feature/Conversations/{ReplyTest,RetryReplyTest}.php`, `tests/Feature/Activity/ActivityLogTest.php`, `tests/Arch/OutboundQueueTest.php` -- one test per matrix row and AC; the R17 dataset is shared by store and retry -- INV-1–6.

**Acceptance Criteria:**
- INV-2: WHEN `vendor/bin/pest tests/Arch` runs, it shall find the literal `telegram-outbound` only in `app/Jobs/Telegram/SendPendingMessages.php`. It shall find `SendPendingMessages` used in `app/` only by `ReplyToConversation` and `RetryReply`.
- INV-2: WHEN an internal note row is forced to `pending` in a chat whose job runs, the fake Telegram shall receive no request carrying that note's text.
- INV-3: WHEN two jobs of the same chat run while one reply is pending, the fake Telegram shall receive exactly one `sendMessage` for it.
- E03-REQ-18: WHEN an agent has the conversation open and is allowed to reply, the page shall render the composer. The composer has the tab « Répondre sur Telegram » and the button « Envoyer ». WHEN `R` and then `Ctrl+Entrée` are pressed, the reply shall be posted. Checked manually; the props `conversation.can.reply` are asserted by Pest.
- E03-REQ-18: WHILE the user cannot reply (observer), the detail props shall carry `conversation.can.reply` false, and the page shall render neither the composer nor any « Réessayer » or « Répondre à ce message » button (Pest props + manual check).
- E03-REQ-20: WHEN a reply over 4 096 characters is submitted from the composer, the text shall stay in the textarea and « La réponse ne doit pas dépasser 4 096 caractères. » shall show under it, with no message stored.
- E03-REQ-21: WHEN the reply was POSTed with the sync queue and the fake answered `sendMessage.ok`, GET on the detail shall show that message with `sendStatus` `sent`.
- E03-REQ-28: WHEN `npm test` runs, `sendStatus.test.ts` shall prove the three labels « Envoi en cours… », « Envoyé », « Échec de l'envoi ». It shall also prove that the banner shows for two failed replies and not for one.
- E03-REQ-33: WHEN the route list is inspected in a test, no route shall have a URI containing `activity` or `historique`. WHEN `ActivityLog::update()` or `delete()` is called, a `LogicException` shall be thrown and the row shall be unchanged.
- AD-11: WHEN `php artisan enums:export` runs, the committed `enums.generated.ts` shall be unchanged and shall contain `SendStatus` with its 3 labels.
- INV-6: WHEN `vendor/bin/pest` runs in the `app` container, the whole suite shall pass on PostgreSQL with no stray HTTP request, the 3.1 query-count tests included.

## Implementation Notes

- Backend built as planned: migrations (`activity_logs`, `messages.send_failure` + partial index), `SendStatus`/`SendFailure`, `Message` casts and factory states, `Activity` module with enforced morph map, `TelegramClient::sendMessage` + cURL classification + `retry_after`, `SendThrottle`, `SendNextReply`, `SendPendingMessages`, `ReplyToConversation`, `RetryReply`, `ReplyRequest`, `ReplyController`, routes, presenter props, enum export.
- `sendMessage` and `call()` mark `$text`, `$chatId` and `$params` with `#[\SensitiveParameter]`: without it a `TelegramApiException` stack trace carried the reply text and the Telegram chat id (found by the log-safety test).
- `ReplyToConversation` sets `last_message_at` to the reply's `created_at` directly (Q41 §6), not through `GREATEST(...)`: the raw expression failed phpstan (literal-string) and the simpler rule is the documented one.
- Apostrophes in UI texts are straight (`'`), as in Q41/Q45 and the I/O matrix, including « Cette réponse n'est plus en échec. » (the Design Notes had a typographic one).
- Frontend: Textarea (shadcn-vue style), `ReplyComposer`, status/retry/quote in `MessageBubble`, failure banner + composer in `ConversationThread`, `R` shortcut in `Index.vue`, `lib/sendStatus.ts` (+ tests). A refused retry shows its message as a `vue-sonner` toast. The banner text lives in `lib/sendStatus.ts` (UI text, not a status string). No browser check done (orchestrator).
- Tests added: `tests/Feature/Conversations/{ReplyTest,RetryReplyTest}`, `tests/Feature/Telegram/{SendPendingMessagesTest,OutboundLogSafetyTest}` + `TelegramClientTest` cases, `tests/Feature/Activity/ActivityLogTest`, `tests/Arch/OutboundQueueTest`, `EnumsExportTest` case; shared helpers/dataset in `tests/Pest.php` (`outboundConversation`, `runSendJob`, `storeReply`, `reply roles`).
- **Review patches:** (1) `TelegramApiException::isUncertain()` is also true for a code < 400, so a 2xx/3xx answer without `ok` ends `failed`/`uncertain`, never `refused`; (2a) `SendPendingMessages::failed()` calls `SendNextReply::abandon()`, which fails the chat's pending replies (`uncertain` if the attempt date is set, else `unreachable`); (2b) `SendPendingMessages::dispatchFor()` (used by `ReplyToConversation` and `RetryReply`) marks the reply `failed`/`unreachable` when the push throws, with no 500; `RetryReply` also forgets the retry counter (new budget of 3); (3) the bot token is read before the claim update; (5) the 429 test checks the counter right after the 429 run and a new test simulates a worker claiming the row between read and claim; (7) « Envoyé » uses `text-success`, « Envoi en cours… » keeps `opacity-80`. Toast fallback « La relance a échoué. » kept.

## Plan Change Log

## Review Triage Log

Quick-lens review (Opus): 0 blocker, 2 should-fix, 6 nits.

| # | Finding | Decision |
|---|---------|----------|
| 1 | An unreadable 2xx/3xx answer is classed `refused` instead of `uncertain` (Q45 §2/§5, R10 double-send risk) | **Patch**: a code below 400 counts as uncertain; test with a `200` HTML body. |
| 2 | A reply can stay `pending` with no job: job `failed()` only logs; `dispatch` can throw after the commit | **Patch**: `failed()` marks the chat's pending replies `failed` (`uncertain` if `send_attempted_at` is set, else `unreachable`); a dispatch failure marks the new reply `failed`/`unreachable` so « Réessayer » shows; note added to Q45. |
| 3 | Token decrypted after the claim | **Patch**: read the token before the claim update. |
| 4 | Invented toast fallback « La relance a échoué. » | **Patch**: add the text to Q45 §6. |
| 5 | Weak tests (429 not counted, double-job claim guard, unreadable answer, new retry budget after `unreachable`) | **Patch**. |
| 6 | Jobs pile up during long backoff waits | **Defer**: queue noise only, no correctness impact. |
| 7 | `success` tone never used on « Envoyé » | **Patch** (small). |
| 8 | The 4 096 limit counts code points; Telegram may count UTF-16 units | **Defer**: noted in Q45 as to confirm; no behaviour change now. |

## Design Notes

**Client.**
- `TelegramApiException` gains:
  - `?int $retryAfter = null` and `bool $notSent = false`, both defaulted;
  - `isRateLimited()` (code 429);
  - `isTemporary()` (code ≥ 500, or code null && `notSent`);
  - `isUncertain()` (code null && ! `notSent`).
- In `call()`:
  - catch `ConnectionException $e`. Set `notSent` when its message matches `^cURL error (6|7):` or `^cURL error 28: (Connection timed out|Resolving timed out|Failed to connect)`. Keep the description 'connection failed'. Never store or log `$e->getMessage()`.
  - on an error JSON, read `parameters.retry_after` (int).
- `sendMessage` builds the body as follows (keys only when set) and returns the `result`. If `result.message_id` or `result.date` is not an int, it throws `TelegramApiException('sendMessage', null, 'invalid response')`, which counts as uncertain.

```php
$params = ['chat_id' => $chatId, 'text' => $text]
    + ($threadId !== null ? ['message_thread_id' => $threadId] : [])
    + ($replyTo !== null ? ['reply_parameters' => ['message_id' => $replyTo, 'allow_sending_without_reply' => true]] : []);
```

**Job.**
- `SendPendingMessages implements ShouldQueue, ShouldBeUniqueUntilProcessing`, constructor `(public readonly int $chatId)` with `onQueue('telegram-outbound')`.
  - `uniqueId()` = chatId, `uniqueFor` = 600.
  - `$tries = 0`: waits are releases, not failures. `$maxExceptions = 3`, `$backoff = [5, 30, 120]`, `$timeout = 30` (< redis `retry_after` 90).
  - `static lockKey(int $chatId)` = `"telegram:outbound:chat:{$chatId}"`.
- `handle(SendNextReply $send)`:
  - `$lock = Cache::lock(lockKey, 60)`. If `! $lock->get()`, call `$this->release(2)` and return.
  - Otherwise run `$next = $send->handle($chatId)` in `try … finally $lock->release()`.
  - If `$next !== null`, call `$this->release($next)`.
  - Any `Throwable` → `throw SendFailed::from($e)`.
  - `failed()` logs `Telegram reply job failed` with `['telegram_chat_id' => $this->chatId]` (internal id).
- **Why `release` and not self-dispatch:**
  - On `sync`, a delayed self-dispatch would recurse forever; `release` is a no-op there.
  - With `UntilProcessing`, a new reply can still queue a job while one is waiting. The cache gates make that job wait too, so ordering and backoff hold.
  - A crashed worker's job comes back after `retry_after` and finds `send_attempted_at` set, which marks the reply uncertain.
- `SendThrottle` (cache keys, TTL = wait + 60 s):
  - `secondsToWait(int $botId, int $chatId): int`: max of `telegram:outbound:bot:{bot}:until` and `telegram:outbound:chat:{chat}:until` minus now, rounded up, never below 0;
  - `holdBot(int $botId, int $s)`, `holdChat(int $chatId, int $s)`;
  - `countRetry(int $messageId): int` (increment, TTL 1 day), `forget(int $messageId)`.
- `SendNextReply::handle(int $chatId): ?int`. It returns null when nothing remains, 0 to continue now, `n` to wait `n` seconds.
  1. `$head = Message::query()->where('telegram_chat_id', $chatId)->where('direction', Outgoing)->where('send_status', Pending)->orderBy('id')->with('conversation', 'replyTo', 'chat.bot')->first()`. If null → return null.
  2. `$wait = secondsToWait(bot, chat)`. If > 0 → return `$wait`.
  3. If `send_attempted_at` is set → `fail(Uncertain, null)`, return 0.
  4. Conditional update `send_attempted_at = now()` WHERE id AND pending AND attempted null. If 0 rows → return 0.
  5. `sendMessage(bot->token(), chat->telegram_chat_id, content, conversation->telegram_message_thread_id, replyTo?->telegram_message_id)`.
  6. On success → update WHERE pending: `sent`, `telegram_message_id`, `telegram_date` = `CarbonImmutable::createFromTimestampUTC(date)`, error and failure null. Then `forget`, `MessageSent::dispatch`, return 0.
  7. On a `TelegramApiException $e`:
     - **rate-limited**: reset attempt date to null, `holdBot($e->retryAfter ?? 5)`, return that value;
     - **temporary**: reset attempt date to null, `$n = countRetry`. If `$n <= 3`: `holdChat([5,30,120][$n-1])` and return that delay. Else `fail(Unreachable, description)` and return 0;
     - **uncertain**: `fail(Uncertain, null)`, return 0;
     - **other**: `fail(SendFailure::fromRefusal(code, description), description)`, return 0.
  - `fail()` = update WHERE pending: `failed`, `send_failure`, `error_message`. Then `forget`, `MessageSendFailed::dispatch`, and `Log::warning('Telegram reply failed', ['message_id', 'code', 'failure'])`.
  - No surrounding transaction: each update commits on its own, which INV-3 needs.

**Actions.**
- `ReplyToConversation::handle(User $author, Conversation $c, string $content, ?Message $replyTo): Message`:
  - Inside `DB::transaction`:
    - `Message::forceCreate`: `conversation_id`, `telegram_chat_id` = `$c->telegram_chat_id`, `sender_user_id`, `direction` outgoing, `message_type` text, `content`, `reply_to_message_id`, `send_status` pending.
    - `Conversation::whereKey()->toBase()->update(['unread_count' => 0, 'last_message_at' => DB::raw('GREATEST(COALESCE(last_message_at, ?::timestamptz), ?::timestamptz)'), 'updated_at' => now()])`, bound to the message's `created_at`. Status is not touched (Q41 §5).
    - `ActivityLogger::record($author, MessageSent, $message, ['conversation_id' => $c->id])`.
  - After the transaction: `SendPendingMessages::dispatch($c->telegram_chat_id)`.
- `RetryReply::handle(User $user, Message $message): void`:
  - Inside the transaction: `lockForUpdate` the row. If it is not outgoing+failed → `ValidationException::withMessages(['message' => 'Cette réponse n’est plus en échec.'])`.
  - Otherwise set pending, attempt date, error and failure null, then `record(MessageRetried, ['conversation_id' => …])`.
  - After the transaction: dispatch.

**HTTP.**
- Inside the `can:conversations.view` group, `Route::middleware('can:messages.reply')`:
  - `POST /conversations/{conversation}/reponses` → `ReplyController@store` (`conversations.replies.store`);
  - `POST /conversations/{conversation}/reponses/{message}/reessayer` → `@retry` (`conversations.replies.retry`);
  - both parameters use `[0-9]{1,18}`.
- `ReplyRequest`:
  - `authorize()` resolves `conversation()` once (`visibleTo(user)->findOrFail(route id)`, which gives 404), then returns `Gate::allows('reply', $conversation)`.
  - `rules()`: `content` `required|string|max:4096` (TrimStrings turns blanks into null). `reply_to`: `nullable|integer|` plus `Rule::exists('messages','id')->where('conversation_id', id)->whereNotNull('telegram_message_id')`.
  - `messages()`: the Q45 texts.
- `retry` does the same lookup (404), then `$this->authorize('reply', $c)`, then `$c->messages()->where('direction', Outgoing)->findOrFail($message)` (404), then `RetryReply`.
- Both return `back(fallback: route('conversations.show', $id))`.

**UI.**
- **`ReplyComposer.vue`**, keyed by `conversation.id`:
  - A `role="tablist"` with a single tab « Répondre sur Telegram » (`Send` icon); 3.3 adds the second tab.
  - Textarea with `aria-label="Réponse"`, placeholder « Écrire une réponse à {title}… » and `aria-invalid` on error. The error shows below it in `text-destructive`.
  - When quoting, a quote box above the textarea: author + excerpt on one line + `X` button « Annuler la citation ».
  - Footer: « Ctrl + Entrée pour envoyer » and the primary Button « Envoyer » (disabled while processing).
  - `useForm({content: '', reply_to: null})` posted with Wayfinder `store(conversation.id)` and `preserveScroll`. On success: reset, clear the quote, emit `sent`. On error: keep the text.
  - `Ctrl/⌘+Entrée` in the textarea submits. `defineExpose({ focus })`.
- **`MessageBubble.vue`**:
  - The outgoing header shows the `sendStatusView` icon (`Clock`/`Check`/`CircleAlert`, stroke 1.75) and the label.
  - When failed: the label is `text-destructive font-semibold`, followed by « · » and a link-style button « Réessayer », shown only when `canReply`. The button is disabled while posting and emits `retry`. `sendError` shows under the body in `text-destructive text-xs`.
  - `canReply && quotable` → a ghost icon button `Reply` with `aria-label` and `title` « Répondre à ce message ». It is always present (muted, full opacity on hover and focus) and emits `quote`.
- **`ConversationThread.vue`**:
  - Holds `quoted` (reset when `conversation.id` changes).
  - Above the stream: a banner `role="alert"` (`bg-destructive/10 text-destructive`, `CircleAlert`) « {n} réponses n'ont pas été envoyées. Réessayez sous chaque réponse en échec. » when `showFailureBanner`.
  - `retry` → `router.post(retry({conversation, message}).url, {}, {preserveScroll: true})`.
  - Under the stream, `<ReplyComposer v-if="conversation.can.reply">`. `sent` → `nextTick(scrollToBottom)`. `defineExpose({ focusComposer })`.
- **`Index.vue`**: `r`/`R` outside fields, when `conversation?.can.reply` → `preventDefault` and `thread.value?.focusComposer()`.
- Remove the « Pas de composeur » comment.

**Fixtures.**
- `ok` = `{"ok":true,"result":{"message_id":555,"date":1797600000,"chat":{…},"text":"Bonjour"}}`. `ok_556` is the same with 556.
- `too_many_requests` = `{"ok":false,"error_code":429,"description":"Too Many Requests: retry after 7","parameters":{"retry_after":7}}`.
- `server_error` = 500 « Internal Server Error ».
- `ok_without_result` = `{"ok":true,"result":true}`.

**Repetition.** `SendFailed` duplicates the ~15 lines of `UpdateFailed` on purpose. Lot 2 must not change, and the two name different failures. Merge them only when a third one appears.

## Verification

**Commands:**
- `docker compose exec -T app php artisan migrate` -- expected: both migrations run.
- `docker compose exec -T app php artisan enums:export && git diff --stat resources/js/types/enums.generated.ts` -- expected: only the `SendStatus` addition.
- `docker compose exec -T app php artisan wayfinder:generate --with-form` -- expected: `resources/js/routes/conversations/replies` exists.
- `docker compose exec -T app vendor/bin/pest tests/Feature/Telegram tests/Feature/Conversations tests/Feature/Activity tests/Feature/EnumsExportTest.php tests/Arch` -- expected: all green.
- `docker compose exec -T app vendor/bin/pest` -- expected: the full suite is green on `sav_test`.
- `docker compose exec -T app npm test` -- expected: `sendStatus.test.ts` and the existing tests pass.
- `docker compose exec -T app vendor/bin/pint --test` -- expected: no diff.
- `docker compose exec -T app vendor/bin/phpstan analyse --no-progress` -- expected: 0 errors.
- `docker compose exec -T app npx eslint .` -- expected: 0 problems.
- `docker compose exec -T app npx vue-tsc --noEmit` -- expected: 0 errors.
- `docker compose exec -T app npm run build` -- expected: success.
- `docker compose restart queue-telegram` -- expected: the worker reloads the new job class.

**Manual checks (if no CLI):**
- On `http://localhost:8080`, as an agent:
  - open a conversation, press `R`, type, press `Ctrl+Entrée`: the reply appears with « Envoi en cours… », then « Envoyé » after a reload;
  - « Répondre à ce message » shows the quote, and « Annuler la citation » removes it;
  - an observer sees no composer and no « Réessayer ».
- With the test bot (Q07): run `telegram:poll`, send a message, reply from the app: it arrives in Telegram from the bot, in the right topic of the forum group.

## Auto Run Result

Status: built

- Verification (Docker, re-run by the orchestrator after the review patches): Pest 839 passed (4465 assertions, PostgreSQL `sav_test`, no stray HTTP), `npm test` 25 passed, Pint (197 files), Larastan level 7, ESLint, vue-tsc and `npm run build` clean; `enums:export` leaves only the `SendStatus` addition.
- Review: Quick lens (Opus), 8 findings (0 blocker, 2 should-fix, 6 nits); 6 patched, 2 deferred (see Review Triage Log); one round of fixes.
- Real test bot (Q07, dev DB, throwaway admin account made inactive afterwards): inbound text, edit, photo, sticker and PDF reached the app through `telegram:poll`; two replies sent from the composer (one with a quote) reached Telegram, got `Envoyé` after a reload, with Telegram message ids stored and the quote linked to the original; no reply text in the logs. NOT run: failure and « Réessayer » paths against Telegram (covered by tests with the fake client), forum topics (the test group has no topics).
- Deferred: queue noise while a chat waits in backoff (several jobs wake together, no correctness impact); count unit of the 4 096-character limit (Q45 point 9); live status without reload (story 3.6).
- Open decisions: Q45 (and Q34, Q36–Q44) are « À confirmer » in docs/07; code and docs/01–06 follow their recommendations.
