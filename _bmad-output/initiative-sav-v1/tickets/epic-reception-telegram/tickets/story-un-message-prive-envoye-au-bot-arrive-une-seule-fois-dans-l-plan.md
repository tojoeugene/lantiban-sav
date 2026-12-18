---
title: "Un message privé envoyé au bot arrive une seule fois dans l'équipe par défaut"
type: feature
ticket: '2'
created: '2026-12-18'
status: built
baseline_revision: b88ff79ea465ff6b33c460ce4603737aec72ab37
route: full
route_source: auto
risk: high
review: quick
review_source: pinned
lenses_ran: [quick]
review_loop_iteration: 0
followup_review_recommended: false
context:
  - _bmad-output/initiative-sav-v1/arch-spine-sav/arch-spine-sav.md
  - docs/04-donnees-et-relations.md
  - docs/05-architecture-et-deploiement.md
  - _bmad-output/initiative-sav-v1/tickets/epic-reception-telegram/tickets/story-un-message-prive-envoye-au-bot-arrive-une-seule-fois-dans-l.md
  - AGENTS.md
warnings: [oversized]
deferred: []
---

<intent-contract>

## Intent

**Traces:** E02-REQ-09, E02-REQ-10, E02-REQ-11, E02-REQ-12, E02-REQ-13, E02-REQ-14, E02-REQ-15, E02-REQ-16, E02-REQ-17, E02-REQ-19, E02-REQ-20, E02-REQ-21, E02-REQ-22, E02-REQ-23, E02-REQ-24, E02-REQ-25, INV-4, INV-5, INV-6

**Problem:** Bots can be registered (story 2.1) but nothing receives their updates: no webhook route, no `telegram_updates`, chats, participants, conversations or messages tables, no `telegram:poll`. F04 requires a private message to appear exactly once, with author and date, in the bot's default team.

**Approach:** Per-bot webhook `POST /webhooks/telegram/{bot}` (no session, no CSRF) checks the secret, then the shared `IngestUpdate` action stores the raw update once (`ON CONFLICT DO NOTHING`) and queues `ProcessUpdate` on `telegram-inbound`. The job, under a per-chat Redis lock and one transaction, upserts participant and chat, finds or creates the conversation and inserts the incoming message idempotently. `telegram:poll` feeds `getUpdates` into the same `IngestUpdate`. A `queue-telegram` worker joins Docker Compose.

## Boundaries & Constraints

**Always:**
- INV-4: the webhook secret, the bot token, the raw payload and message text never appear in logs, exception messages, `failed_jobs`, HTTP responses or command output. Log context = internal ids, update type, error class/code only. Secret compared with `hash_equals`; a bot whose `webhook_secret` is null refuses every request (403).
- INV-5: `messages.telegram_date` = Telegram `date` (Unix) converted to UTC `timestampTz`; all new date columns are `timestampTz`.
- INV-6: tests on PostgreSQL `sav_test` (`ON CONFLICT`, JSONB, `NULLS NOT DISTINCT`); every test under `Http::preventStrayRequests()`; updates come from `tests/Fixtures/telegram/updates/*.json`, Bot API answers from `tests/Fixtures/telegram/api/*.json`.
- One ingest path: webhook and `telegram:poll` both call `IngestUpdate`; uniqueness is enforced by DB constraints, not only by code.
- A new conversation gets `team_id` = bot `default_team_id`, `assigned_user_id` null, `open`, `normal`, and **no** `conversation_assignments` row (the table and the Assignments service do not exist yet; epic note, INV-7 later).
- Status, priority, direction, chat type and update status are PHP enums with French `label()`, exported by `enums:export` (AD-11).

**Never:**
- Story 2.3 (`story-les-messages-de-groupe-et-de-sujet-arrivent-dans-la-bonne-co`): group/supergroup messages (marked `ignored` here), topics and `topic_name` (Q36), `telegram_chat_members`, `my_chat_member`, service messages, participant-rename tests (E02-REQ-26 to 33).
- Story 2.4 (`story-les-messages-modifies-et-les-fichiers-recus-restent-rattache`): `edited_message` (marked `ignored` here), captions, file references, `attachments` table, message-type enum (E02-REQ-34 to 37).
- epic-conversations: conversation list/detail screens, unread reset, outgoing messages/`sendMessage`, `getFile`/downloads, Reverb broadcasting, listeners on `MessageReceived`, `ActivityLogger`.
- `deleteWebhook` (never called, not added to the client), Horizon, any new queue name, a third-party Telegram SDK, changes to the `/admin/bots` screen, to `RegisterBot`/`DeclareWebhook`/`CheckBotConnection`, to `RolePermissions` or `ci.yml`.

## I/O & Edge-Case Matrix

| ID | Scenario | Input / State | Expected Output / Behavior | Error Handling |
|----|----------|--------------|---------------------------|----------------|
| E02-REQ-09 | Secret missing / wrong | `private_text` posted without header, then with a wrong secret | 403 JSON; 0 rows in `telegram_updates`; nothing queued | — |
| E02-REQ-09 | Bot without secret | Bot with `webhook_secret` null, any header | 403; nothing stored | — |
| E02-REQ-09 | Unknown bot | `/webhooks/telegram/999999999` (and a non-numeric id) | 404; nothing stored | — |
| E02-REQ-09 | No session / CSRF | POST without cookie or CSRF token, correct secret | 200 (not 419); no `Set-Cookie` session header | — |
| E02-REQ-10, E02-REQ-12 | Valid update | `private_text` with the right secret, `Queue::fake()` | 200; one row: bot, `update_id` 900000001, `update_type` `message`, payload = fixture, `received`, `attempts` 0, `received_at` set; exactly one `ProcessUpdate` pushed on `telegram-inbound`; no conversation yet | — |
| E02-REQ-11 | Same update twice | `private_text` posted twice to one bot | Both 200; one row; one job pushed; with the sync queue, one message | DB unique (bot, update_id) |
| E02-REQ-11 | Two bots, same `update_id` | `private_text` to bot A and bot B | Two updates, two chats, two conversations, each in its bot's default team | — |
| E02-REQ-13 | Malformed body | No `update_id`; `"update_id": "900000001"`; body not JSON; JSON array | 422; nothing stored or queued | — |
| E02-REQ-14 | Success | `private_text` processed | `processed`, `processed_at` set, `error_message` null | — |
| E02-REQ-14 | 3 failures | `private_without_chat` run 3 times by the real worker | `failed`, `attempts` 3, `error_message` set (no payload text); 0 participants, chats, conversations, messages | Sanitized exception |
| E02-REQ-14 | Late failure, nothing partial | `private_text` with a failure forced after participant and chat are written | After 3 attempts: `failed`; 0 participants, chats, conversations, messages | Transaction rollback |
| E02-REQ-15 | Channel | `channel_post`, `edited_channel_post` | `ignored`, `processed_at` set; 0 chats, 0 conversations | — |
| E02-REQ-15 | Other types | `callback_query`; `group_text`; `edited_message` | `ignored`; 0 conversations | — |
| E02-REQ-16 | Poll, resume | Bot has update 900000001 stored; `getUpdates.two_updates` (900000001, 900000002); `telegram:poll {id} --once` | Request `offset` = 900000002; one new update stored; exit 0 | — |
| E02-REQ-16 | Webhook active | `getUpdates.conflict` (409) | Exit 1; French message naming the active webhook; no `deleteWebhook` sent | `TelegramApiException` 409 |
| E02-REQ-17 | Production | `APP_ENV=production`, `telegram:poll {id}` | Exit 1, refusal message; `Http::assertNothingSent()` | — |
| E02-REQ-19 | Private text | `private_text` (Andry, id 5000000001, date 1766040000) | Participant Andry (by `telegram_user_id`); chat `private` for this bot; message `incoming`, `message_type` `text`, content = fixture text, `telegram_date` 2025-12-18T06:40:00Z, `sender_participant_id` = Andry | — |
| E02-REQ-19 | Same message twice in a chat | Direct insert of two messages with the same (`telegram_chat_id`, `telegram_message_id`) | Second insert throws `UniqueConstraintViolationException` | DB unique |
| E02-REQ-20 | One conversation per chat and bot | `private_text` + `private_text_second` to bot A; `private_text` to bot B | Bot A: 1 conversation, 2 messages; bot B: its own conversation | — |
| E02-REQ-21 | New conversation | First message, bot default team « Support » | Conversation: team Support, `assigned_user_id` null, `open`, `normal`; no `conversation_assignments` table or row exists | — |
| E02-REQ-22 | Reopen | Conversation set `closed`, then `private_text_second` | `open` | — |
| E02-REQ-23, E02-REQ-24 | Three messages | `private_text`, `_second`, `_third` | `unread_count` 3; `last_message_at` = date of the third | — |
| E02-REQ-25 | Reply known / unknown | `private_reply_known` (replies to 101), `private_reply_unknown` (replies to 42) | First: `reply_to_message_id` = id of message 101; second: stored, link null | — |
| INV-4 | Logs clean | Full flow (ingest + process) and the 3-failure flow, `MessageLogged` captured | No log message or context contains the fixture text, the secret, the token or `"update_id"` JSON | — |

</intent-contract>

## Code Map

- `app/Domain/Telegram/TelegramClient.php` -- add `getUpdates(#[\SensitiveParameter] string $token, ?int $offset, int $timeout): array` (list of updates); `call()` gains an optional HTTP timeout (`$timeout + 10` for long polling). Keep the sanitizing logic intact. `TelegramApiException::$errorCode` 409 = webhook active.
- `app/Domain/Telegram/Models/TelegramBot.php` -- `webhook_secret` (nullable, `encrypted`), `token()`, `default_team_id`. Add `updates()`/`chats()` hasMany only if used. `WEBHOOK_PATH` comment « la route arrive avec la story 2.2 » → update.
- `database/factories/TelegramBotFactory.php` -- factories unguard: tests pass `['webhook_secret' => $secret]`.
- `app/Console/Commands/ExportEnumsCommand.php` -- append the new enums to `ENUMS`; regenerate `resources/js/types/enums.generated.ts`.
- `bootstrap/app.php` -- `withRouting(..., then: fn () => Route::middleware([])->group(base_path('routes/webhooks.php')))`; webhook stays out of the `web` group (no session, CSRF, Inertia, `EnsureUserIsActive`). Keep existing exception config.
- `routes/web.php` -- unchanged.
- `tests/Pest.php` -- reuse `fakeTelegram()` (any method name works, e.g. `getUpdates`) and `telegramFixture()`; add helpers. `tests/TestCase.php` -- unchanged.
- `phpunit.xml` -- `QUEUE_CONNECTION=sync`, `CACHE_STORE=array` (array store supports locks). The `database` queue tables (`jobs`, `failed_jobs`) exist for the 3-attempt tests.
- `app/Domain/Teams/Models/Team.php` -- `#[Fillable]` attribute pattern for new models.
- `app/Domain/Identity/Actions/UpdateUser.php` -- action pattern (`DB::transaction`, `lockForUpdate`).
- `compose.yaml` -- `x-app` anchor; add the worker service. `.env.example` already has `QUEUE_CONNECTION=redis`, `CACHE_STORE=redis`.
- `docker/app/php.ini` -- copied into the image as `zz-sav.ini`.
- Never touch: `app/Http/Controllers/Admin/*`, `resources/js/pages/admin/*`, `RolePermissions.php`, `.github/workflows/ci.yml`, existing migrations.

## Tasks & Acceptance

**Execution:**
- [x] `app/Domain/Telegram/Enums/{UpdateStatus,ChatType}.php`, `app/Domain/Conversations/Enums/{ConversationStatus,ConversationPriority}.php`, `app/Domain/Messages/Enums/MessageDirection.php` -- string-backed with `label()`: received « Reçu », processed « Traité », failed « En échec », ignored « Ignoré »; private « Privé », group « Groupe », supergroup « Supergroupe », channel « Canal »; open « Ouverte », closed « Fermée »; low « Basse », normal « Normale », high « Haute », urgent « Urgente »; incoming « Entrant », outgoing « Sortant », internal « Note interne ». Add all five to `ExportEnumsCommand::ENUMS`, run `enums:export` -- AD-11.
- [x] `database/migrations/2026_12_18_100000_create_telegram_inbound_tables.php` -- see Design Notes « Schema » (`telegram_updates`, `telegram_chats`, `telegram_participants`, `conversations`, `messages`) -- E02-REQ-10/11/19/20/21.
- [x] `app/Domain/Telegram/Models/{TelegramUpdate,TelegramChat,TelegramParticipant}.php`, `app/Domain/Conversations/Models/Conversation.php`, `app/Domain/Messages/Models/Message.php` -- casts (enums, `payload`/`raw_payload` => `array`, dates => `immutable_datetime`), relations used by the code, PHPDoc `@property` like `TelegramBot`. `TelegramUpdate::$timestamps = false`.
- [x] `tests/Fixtures/telegram/updates/*.json`, `tests/Fixtures/telegram/api/getUpdates.{two_updates,empty,conflict}.json` -- see Design Notes « Fixtures » -- E02-REQ-16, E02-REQ-19, INV-6.
- [x] `app/Domain/Telegram/Exceptions/{MalformedUpdate,UpdateFailed}.php`, `app/Domain/Telegram/Actions/IngestUpdate.php` -- see Design Notes « Ingest » -- E02-REQ-10/11/12/13.
- [x] `app/Http/Controllers/Webhooks/TelegramWebhookController.php`, `routes/webhooks.php`, `bootstrap/app.php` -- `POST /webhooks/telegram/{bot}` `->whereNumber('bot')`, name `webhooks.telegram`; see Design Notes « Webhook » -- E02-REQ-09/12/13.
- [x] `app/Domain/Telegram/Actions/{UpsertParticipant,UpsertChat}.php` -- upsert on `telegram_user_id` (refresh username, names, `language_code`, `is_bot`, `updated_from_telegram_at`, R08) and on (`telegram_bot_id`, `telegram_chat_id`) (type, title, username, `is_forum`); return the model -- E02-REQ-19.
- [x] `app/Domain/Messages/Events/MessageReceived.php`, `app/Domain/Messages/Actions/RecordIncomingMessage.php` -- see Design Notes « Recording » -- E02-REQ-19 to 25, AD-4.
- [x] `app/Domain/Telegram/Jobs/ProcessUpdate.php` -- see Design Notes « Job » -- E02-REQ-14/15, AD-9.
- [x] `app/Domain/Telegram/TelegramClient.php`, `app/Console/Commands/TelegramPollCommand.php` -- `getUpdates`; command per Design Notes « Poll » -- E02-REQ-16/17.
- [x] `compose.yaml` -- service `queue-telegram`: `<<: *app`, `command: ["php", "artisan", "queue:work", "redis", "--queue=telegram-outbound,telegram-inbound", "--sleep=1"]`, `restart: unless-stopped`, `depends_on: app: condition: service_healthy` -- AD-7, docs/05 §7.
- [x] `docker/app/php.ini` -- `zend.exception_ignore_args = On` (stack traces in logs never carry string arguments) -- INV-4.
- [x] `docs/04-donnees-et-relations.md`, `_bmad-output/initiative-sav-v1/arch-spine-sav/arch-spine-sav.md`, `AGENTS.md` -- docs/04 `messages`: add `telegram_chat_id` (chat of the conversation) and « contrainte unique telegram_chat_id + telegram_message_id »; AD-9: per-chat lock is `Cache::lock(...)->block()` (Design Notes « Job »), AD-6 method list unchanged; AGENTS.md « Lancer et vérifier »: `docker compose exec app php artisan telegram:poll {id du bot}` and `docker compose restart queue-telegram` after a PHP change.
- [x] `tests/Pest.php` -- helpers `telegramUpdate(string $name): array` (reads `updates/{name}.json`) and `postTelegramUpdate(TelegramBot $bot, array|string $body, ?string $secret)` (raw JSON body via `$this->call('POST', …, content: …)` with `CONTENT_TYPE: application/json` and the secret header only when non-null).
- [x] `tests/Feature/Telegram/{WebhookTest,ProcessUpdateTest,PrivateMessageTest,PollCommandTest,InboundLogSafetyTest}.php`, `tests/Feature/Telegram/TelegramClientTest.php`, `tests/Feature/EnumsExportTest.php` -- one test per matrix row and AC; 3-attempt tests drive the real worker (Design Notes « Tests »).

**Acceptance Criteria:**
- E02-REQ-12: WHEN the webhook stores a new update under `Queue::fake()`, the response shall be 200 and no participant, chat, conversation or message shall exist yet.
- E02-REQ-11: WHEN `ProcessUpdate` runs twice for one update (status forced back to `received` between runs, simulating two concurrent workers), there shall be one message, `unread_count` 1 and one `MessageReceived` event.
- E02-REQ-11: WHEN two `telegram_updates` rows with the same (`telegram_bot_id`, `update_id`) are inserted directly, the database shall throw `UniqueConstraintViolationException`; same for two conversations of one chat with a null thread id.
- E02-REQ-10: WHEN the queue push fails during ingest (e.g. `queue.default` pointed at a Redis connection that is not configured), the webhook shall answer 5xx and leave no `telegram_updates` row, so Telegram resends.
- E02-REQ-19 / AD-4: WHEN a private message is recorded, `MessageReceived` (implements `ShouldDispatchAfterCommit`) shall be dispatched once with the message id and conversation id only.
- E02-REQ-19: WHEN a private message without `text` arrives (`private_sticker`), it shall be stored as `incoming`, `message_type` `unsupported`, content null, and count as unread.
- E02-REQ-20: WHEN a private message carries `message_thread_id`, it shall land in the chat's single conversation (thread id null).
- E02-REQ-16: WHILE `telegram:poll` runs, neither its output nor the logs shall contain the token or message text.
- E02-REQ-09 / INV-4: the bodies of the 200, 403, 404 and 422 responses shall contain neither the secret nor the token.
- AD-7: `docker compose config` shall list a `queue-telegram` service whose command reads `--queue=telegram-outbound,telegram-inbound`.
- AD-11: WHEN `php artisan enums:export` runs, the generated file shall contain the five new enums with their French labels and be identical to the committed file.
- INV-6: WHEN `vendor/bin/pest` runs in the `app` container, every test shall pass on PostgreSQL `sav_test`.

## Implementation Notes

**Decisions**
- `ProcessUpdate` routes an update whose `message` has no `chat` object to the private path so that it fails with `MalformedUpdate: message.chat missing` (matrix row « 3 failures » needs `private_without_chat` to fail, not to be `ignored`). A `message` with a non-private `chat.type` is `ignored`.
- `UpdateFailed::from()` message = class basename of the cause (`RuntimeException`), `MalformedUpdate: <field> missing`, or `QueryException SQLSTATE <code>`; never a previous exception. `failed()` only flips a still-`received` update to `failed`.
- `telegram_updates.payload` is JSONB: key order is not preserved, so tests compare payloads with `toEqual`.
- Participant and chat writes use Eloquent `upsert` (atomic) then re-read; `Message` and `TelegramUpdate` inserts use `insertOrIgnore` (ON CONFLICT DO NOTHING).
- `getUpdates` sends only `timeout` and `offset` (no `allowed_updates`); HTTP timeout = `timeout + 10`.
- `Message` has no `$fillable` (rows come from actions or `forceCreate` in tests); `TelegramUpdate::payload` and `Message::raw_payload` are `$hidden`.
- docs/04 `messages` now lists `telegram_chat_id` and the unique (`telegram_chat_id`, `telegram_message_id`); arch spine AD-9 names `Cache::lock()->block()`; AGENTS.md documents `telegram:poll` and `restart queue-telegram`.

**Review fixes (round 2)**
- Raw payload fidelity: the webhook passes the raw body to `IngestUpdate::handle(bot, update, ?rawBody)`, stored as the JSONB `payload`; `ProcessUpdate` re-reads the stored message as objects (not arrays) and hands that JSON to `RecordIncomingMessage` (`?rawJson`) for `messages.raw_payload`, so `{}` stays `{}`. `telegram:poll` gets already-decoded arrays from `getUpdates`, so polled payloads still turn `{}` into `[]` (dev-only, accepted).
- `shouldRenderJsonWhen` now also matches `webhooks/*`, so a 5xx never renders the HTML debug page with headers and body (INV-4).
- Route constraint `[0-9]{1,18}` instead of `whereNumber`: an over-long id is a 404, not an int TypeError.
- `pgsql` connection has `'timezone' => 'UTC'` (INV-5).
- Dependency direction: spine « Sens des dépendances » puts entry points (Http) above the modules, and docs/05 §3 lists a top-level `app/Jobs/`; `ProcessUpdate` moved to `app/Jobs/Telegram/` (queue `telegram-inbound` unchanged). `IngestUpdate` (Telegram) still dispatches that job by class: a queue dispatch toward the entry layer, noted as a small known upward reference.
- Q38 added to docs/07 (« À confirmer », Synthèse, « Encore ouvert », version 1.9) and carried with `(Q38)` into docs/04 and AD-9 (lock wording, secret check in the webhook controller, `telegram:poll` bypasses it).
- Tests strengthened: `WebhookTest` asserts 0 participants/chats under `Queue::fake()`; `PollCommandTest` captures `MessageLogged`; new tests for `{}` fidelity, debug-mode 5xx without Accept header, long bot id, UTC session time zone.
**Files touched**: new enums (`UpdateStatus`, `ChatType`, `ConversationStatus`, `ConversationPriority`, `MessageDirection`), migration `2026_12_18_100000_create_telegram_inbound_tables`, 5 models, `IngestUpdate`, `UpsertParticipant`, `UpsertChat`, `RecordIncomingMessage`, `MessageReceived`, `ProcessUpdate` (`app/Jobs/Telegram/`), `MalformedUpdate`, `UpdateFailed`, `TelegramWebhookController`, `routes/webhooks.php`, `bootstrap/app.php` (`then:` hook), `TelegramClient::getUpdates`, `TelegramPollCommand`, `ExportEnumsCommand` + `enums.generated.ts`, `compose.yaml` (`queue-telegram`), `docker/app/php.ini`, fixtures (`updates/*`, `api/getUpdates.*`), `tests/Pest.php` helpers, tests (`WebhookTest`, `ProcessUpdateTest`, `PrivateMessageTest`, `PollCommandTest`, `InboundLogSafetyTest`, `TelegramClientTest`, `EnumsExportTest`), docs/04, arch spine, AGENTS.md.

**Verification run** (Docker): Pest 503 passed; pint --test, phpstan (level 7), eslint, vue-tsc, `npm run build` clean; `enums:export` idempotent (diff vs HEAD is the 5 new enums, to be committed); `route:list --path=webhooks` shows `POST webhooks/telegram/{bot}` without web/auth; ci.yml, RolePermissions, Admin controllers unchanged; `docker compose config --services` lists `queue-telegram` and the container started.

**Surprises / risks**
- `docker/app/php.ini` is baked into the image (`COPY`): `zend.exception_ignore_args = On` only applies after `docker compose build app` (not done to avoid recreating running services). Exceptions are already sanitized in code regardless.
- With the sync queue (tests), a processing failure surfaces through the webhook as 5xx and rolls the ingest back; production uses Redis so the webhook still answers 200.
- Manual check with the owner's test bot (Q07) was not run.

## Plan Change Log

## Review Triage Log

### 2026-12-18 — Review pass
- verdicts: 12 findings — high 0, medium 6, low 4, false 0, maybe-false 2
- findings:
  - `[medium]` `patch` Raw payload stored through assoc decode/re-encode turns `{}` into `[]` — fixed: raw body stored as JSONB, test with `{}` fixture (poll payloads keep the limit, dev-only, noted).
  - `[low]` `reject` Pre-commit queue race can use a try without counting `attempts` — tiny window, counter is informational, row converges to `failed` anyway.
  - `[medium]` `patch` Telegram job calling Messages goes upward in the dependency direction — fixed: job moved to `app/Jobs/Telegram/ProcessUpdate` (docs/05 §3); the small `IngestUpdate` → job reference is recorded.
  - `[medium]` `patch` Rules only in code (telegram_chat_id key, `unsupported`, private thread, lock wording) — fixed: Q38 « À confirmer » in docs/07, carried with (Q38) into docs/04 and AD-9.
  - `[low]` `reject` `telegram:poll` offset after a week without updates — dev-only command, unproven in practice.
  - `[medium]` `patch` Webhook 5xx with APP_DEBUG could echo secret/body — fixed: JSON rendering for `webhooks/*`, test without Accept header.
  - `[medium]` `patch` Over-long numeric bot id gives 500 instead of 404 — fixed: route constraint `[0-9]{1,18}`, test.
  - `[medium]` `patch` PostgreSQL session timezone not pinned (INV-5) — fixed: `timezone => UTC` on the pgsql connection, test.
  - `[maybe-false]` `reject` NUL character in payload makes jsonb insert fail — Telegram delivering U+0000 is unproven.
  - `[low]` `patch` E02-REQ-12 AC only partly tested — fixed: participant and chat counts asserted.
  - `[low]` `patch` E02-REQ-16 logs half untested — fixed: MessageLogged captured during poll.
  - `[maybe-false]` `reject` Concurrency approximated by sequential runs — the plan's AC accepts the simulation; the unique keys are the real backstop.

## Design Notes

**Schema** (one migration, `timestampsTz` except `telegram_updates`; FKs `restrictOnDelete`; Telegram ids `bigint`, never PK, AD-10):
- `telegram_updates`: `telegram_bot_id` FK; `update_id` bigint; `update_type` string(64); `payload` jsonb; `status` string default `received`; `attempts` unsignedSmallInteger default 0; `error_message` text null; `received_at` timestampTz; `processed_at` timestampTz null; unique(`telegram_bot_id`,`update_id`); index `status`.
- `telegram_chats`: `telegram_bot_id` FK; `telegram_chat_id` bigint; `type` string; `title`, `username` null; `is_forum` bool default false; unique(bot, chat).
- `telegram_participants`: `telegram_user_id` bigint unique; `username`, `first_name`, `last_name`, `language_code` null; `is_bot` bool default false; `updated_from_telegram_at` timestampTz null.
- `conversations`: `telegram_chat_id` FK `telegram_chats`; `telegram_message_thread_id` bigint null; `team_id` FK teams null; `assigned_user_id` FK users null; `status` default `open`; `priority` default `normal`; `unread_count` unsignedInteger default 0; `last_message_at` timestampTz null; `unique(['telegram_chat_id','telegram_message_thread_id'])->nullsNotDistinct()` (PG 15+; raw `ALTER TABLE … UNIQUE NULLS NOT DISTINCT` if the fluent modifier is missing); indexes `status`, `team_id`, `assigned_user_id`.
- `messages`: all docs/04 columns (`conversation_id`, `telegram_message_id` bigint null, `sender_participant_id`, `sender_user_id`, `direction`, `message_type` string(32), `content` text null, `reply_to_message_id` self-FK `nullOnDelete`, `telegram_date`, `edited_at`, `send_status` string null, `send_attempted_at`, `error_message`, `raw_payload` jsonb null) **plus `telegram_chat_id`** FK `telegram_chats` not null = the conversation's chat; unique(`telegram_chat_id`,`telegram_message_id`) (NULLs stay distinct, so notes and pending replies are fine); index(`conversation_id`,`telegram_date`). This is the « contrainte d'unicité adaptée … d'un même chat » of docs/04; a (conversation, message id) key would not hold per chat once topics exist (story 2.3).

**Ingest** — `IngestUpdate::handle(TelegramBot $bot, array $update): ?TelegramUpdate`:
- `update_id` must be an `int` (strict) → else throw `MalformedUpdate` (message without content). `update_type` = first key ≠ `update_id`, else `unknown`.
- In `DB::transaction`: `TelegramUpdate::query()->insertOrIgnore([... 'payload' => json_encode($update, JSON_THROW_ON_ERROR), 'status' => received, 'received_at' => now()])`; 0 rows → return null (duplicate, nothing queued). Else load the row and `ProcessUpdate::dispatch($row->id)` **inside** the transaction: a failed push rolls the row back and the caller gets an exception (5xx), so Telegram resends instead of the update being stuck `received` with no job. A worker that picks the job before commit fails to find the row and retries after backoff.
- Catch `QueryException` → throw `UpdateFailed::from($e)` (no previous): its bindings hold the payload.
- `UpdateFailed::from(Throwable $e)`: message = `class_basename($e)` + (`QueryException` → ` SQLSTATE {code}`; `MalformedUpdate` → its own message; otherwise nothing). Never `$previous`.

**Webhook** — `TelegramWebhookController::__invoke(Request $request, int $bot, IngestUpdate $ingest)`, in this order: `TelegramBot::find($bot)` null → `response()->json(['ok' => false], 404)`; `webhook_secret` null, header `X-Telegram-Bot-Api-Secret-Token` missing, or `! hash_equals($secret, $header)` → 403; decode **`$request->getContent()`** with `json_decode(..., true)` (never `$request->json()`/`input()`: the global `TrimStrings`/`ConvertEmptyStringsToNull` middleware rewrite those and the raw content must stay intact); not an array or `MalformedUpdate` → 422; else ingest → `{"ok":true}` 200 (also for duplicates). No logging of the request.

**Job** — `ProcessUpdate implements ShouldQueue` (`Queueable`), constructor `int $updateId`, `onQueue('telegram-inbound')`, `$tries = 3`, `$backoff = [5, 30]`, `$timeout = 60`.
- `handle()`: `TelegramUpdate::query()->whereKey($id)->where('status', received)->increment('attempts')` (outside the transaction so attempts survive rollbacks); load the row (`findOrFail`); not `received` → return. Route on `update_type` and payload: `message` whose `chat.type` is `private` → private path; everything else (`channel_post`, `edited_channel_post` (Q11), group/supergroup `message` (until 2.3), `edited_message` (until 2.4), `callback_query`, `my_chat_member`, unknown) → status `ignored`, `processed_at = now()`.
- Private path: validate `message.message_id`, `message.date`, `message.chat.id`, `message.from.id` are ints, else `MalformedUpdate` (e.g. « message.chat missing »). Then `Cache::lock("telegram:chat:{$botId}:{$chatId}", 60)->block(10, fn () => DB::transaction(...))`: re-read the update with `lockForUpdate` and return if no longer `received`; `UpsertParticipant`, `UpsertChat`, `RecordIncomingMessage`; set `processed`, `processed_at`, `error_message` null. `Cache::lock()->block()` instead of `WithoutOverlapping`: the middleware releases the job on contention and each release burns one of the 3 tries.
- Wrap the whole body: `catch (Throwable $e) { throw UpdateFailed::from($e); }` so the worker log and `failed_jobs` never see payload or SQL bindings.
- `failed(Throwable $e)`: `TelegramUpdate::whereKey($id)->update(['status' => failed, 'error_message' => $e->getMessage()])` (attempts already counted); `Log::warning('Telegram update failed', ['telegram_update_id' => …, 'telegram_bot_id' => …])`.
- Placement: the job is the inbound entry point (same role as the webhook controller in the spine's « Http » box); it calls Telegram actions and `Messages\Actions\RecordIncomingMessage`. Telegram actions themselves never call Conversations/Messages.

**Recording** — `RecordIncomingMessage::handle(TelegramBot $bot, TelegramChat $chat, TelegramParticipant $sender, array $message): ?Message`, called inside the job's transaction:
- Conversation: `Conversation::query()->lockForUpdate()->firstOrCreate(['telegram_chat_id' => $chat->id, 'telegram_message_thread_id' => null], ['team_id' => $bot->default_team_id, 'status' => open, 'priority' => normal, 'unread_count' => 0])`. Private chats always use thread id null (E02-REQ-20); 2.3 adds thread handling.
- Reply: `reply_to_message.message_id` → `Message::where('conversation_id', …)->where('telegram_message_id', …)->value('id')` or null (R14).
- Insert with `Message::query()->insertOrIgnore([...])` (`direction` incoming, `message_type` `text` if `text` is a string else `unsupported`, `content` = text or null, `telegram_date` = `CarbonImmutable::createFromTimestampUTC($message['date'])`, `raw_payload` = the `message` object, `telegram_chat_id` = `$chat->id`). 0 rows → return null: no counter change, no event (idempotence backstop).
- Else `$conversation->increment('unread_count', 1, ['status' => open, 'last_message_at' => max(current, telegram_date)])` (one SQL statement, R25/R27; `max` keeps the latest date if updates arrive out of order) and `MessageReceived::dispatch($message->id, $conversation->id)`.
- `unsupported` is transitional: story 2.4 replaces it with the message-type enum, captions and files.

**Poll** — `telegram:poll {bot : id du bot} {--once} {--timeout=25}`:
- `app()->isProduction()` → error « telegram:poll est réservé au développement : refusé avec APP_ENV=production. », exit 1, before any lookup or HTTP call.
- Unknown bot → « Bot introuvable. », exit 1.
- `offset` = `max(update_id)` of this bot + 1 (omitted when none). Loop: `getUpdates(token, offset, timeout)`; each update → `IngestUpdate` (an update raising `MalformedUpdate` is skipped with « Update n° {position dans le lot} ignoré : mal formé. »); print « {n} update(s) reçu(s), {m} nouveau(x). »; `offset` = last `update_id` + 1. `--once` stops after one call (tests pass `--timeout=0`).
- `TelegramApiException` 409 → « Un webhook est actif pour ce bot : Telegram refuse getUpdates. Le webhook n'a pas été supprimé. », exit 1. Other API errors → « Telegram n'a pas pu être joint ({code}). », exit 1. Never call `deleteWebhook`.

**Fixtures** (`tests/Fixtures/telegram/updates/`; Andry = `{"id":5000000001,"is_bot":false,"first_name":"Andry","username":"andry_r","language_code":"fr"}`, private chat id 5000000001): `private_text` (update 900000001, message 101, date 1766040000, text « Bonjour, ma commande n'est pas arrivée. »), `private_text_second` (900000002, 102, 1766040060), `private_text_third` (900000003, 103, 1766040120), `private_reply_known` (900000004, 104, replies to 101), `private_reply_unknown` (900000005, 105, replies to 42), `private_sticker` (900000006, 106, `sticker` only), `private_thread` (900000007, 107, `message_thread_id` 7), `private_without_chat` (900000008, no `chat`), `channel_post`, `edited_channel_post`, `callback_query`, `group_text` (chat −1001000000001, `supergroup`), `edited_message`, `malformed_no_update_id`, `malformed_string_update_id`. API: `getUpdates.two_updates` (result = `private_text` + `private_text_second` updates), `getUpdates.empty`, `getUpdates.conflict` (`{"ok":false,"error_code":409,"description":"Conflict: can't use getUpdates method while webhook is active; use deleteWebhook to delete the webhook first"}`). No token anywhere.

**Tests:**
- Bots via `TelegramBot::factory()->create(['webhook_secret' => $secret])`; never hard-code internal ids.
- Processing tests post through the webhook with the sync queue (phpunit default).
- 3-attempt tests: `config(['queue.default' => 'database'])`, post the fixture, then 3× `Artisan::call('queue:work', ['connection' => 'database', '--queue' => 'telegram-inbound', '--once' => true])` with `$this->travel(1)->minutes()` between runs. Late-failure test: register `Conversation::created(fn () => throw new RuntimeException('boom'))`.
- Log tests: collect `MessageLogged` (message + `json_encode`/`(string)` of context exceptions) and assert the fixture text, the secret and the token are absent.
- Production refusal: `$this->app->detectEnvironment(fn () => 'production')`.

## Verification

**Commands** (all `docker compose exec -T app …`):
- `vendor/bin/pest` -- expected: all green on PostgreSQL `sav_test`, no stray HTTP request
- `vendor/bin/pint --test` -- expected: clean
- `vendor/bin/phpstan analyse --no-progress` -- expected: no errors (level 7)
- `npx eslint .` -- expected: clean
- `npx vue-tsc --noEmit` -- expected: clean
- `npm run build` -- expected: build OK
- `php artisan enums:export && git diff --exit-code resources/js/types/enums.generated.ts` -- expected: exit 0 once the regenerated file is committed (`EnumsExportTest` checks equality before commit)
- `php artisan route:list --path=webhooks` -- expected: `POST webhooks/telegram/{bot}` with no `web`/`auth` middleware
- `git diff --exit-code -- .github/workflows/ci.yml app/Domain/Identity/RolePermissions.php app/Http/Controllers/Admin` -- expected: unchanged
- Host: `docker compose config --services` -- expected: includes `queue-telegram`

**Manual checks:**
- With the project owner's test bot (Q07) registered and « Webhook non configuré »: `docker compose up -d queue-telegram`, `docker compose exec app php artisan telegram:poll {id}`, send a private message to the bot: one `telegram_updates` row `processed`, one conversation in the default team, one message; `storage/logs/laravel.log` holds neither the text nor the token. Not possible without the owner's bot: record as not run.

## Auto Run Result

Status: built

- Verification (Docker, run by the orchestrator): Pest 507 passed (2333 assertions, PostgreSQL `sav_test`, `Http::preventStrayRequests` active), Pint, Larastan level 7, ESLint, vue-tsc and `npm run build` clean; `enums:export` stable; `ci.yml`, `RolePermissions.php` and `Controllers/Admin` unchanged.
- Review: Quick lens (Opus), 12 findings, all patched or rejected (see Review Triage Log); one round of fixes.
- End-to-end local check (dev DB, no Telegram call, data removed afterwards): wrong secret 403, unknown bot 404, the same update posted twice answered 200 twice and produced one processed update, one conversation (bot's default team) and one message, handled by the `queue-telegram` worker over Redis.
- NOT run: the manual recipe with the project owner's test bot and group (Q07) — it needs their bot token and group; automated tests use only the JSON fixtures.
- Deferred: `attempts` counter can miss a try in the pre-commit queue race; `telegram:poll` resume offset after a week without updates; polled payloads still lose `{}` (dev-only); `zend.exception_ignore_args` in `docker/app/php.ini` takes effect only after `docker compose build app`.
- Open decisions: Q37 and Q38 are « À confirmer » in docs/07; code and docs/04, docs/05, AD-9 follow their recommendations.
