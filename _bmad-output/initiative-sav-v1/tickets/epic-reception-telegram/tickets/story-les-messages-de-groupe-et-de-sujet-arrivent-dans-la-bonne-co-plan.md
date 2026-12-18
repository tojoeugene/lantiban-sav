---
title: "Les messages de groupe et de sujet arrivent dans la bonne conversation avec leur auteur"
type: feature
ticket: '3'
created: '2026-12-18'
status: built
baseline_revision: 8588c07d5cd5dcdc89681ce7dbbd50000acaf321
route: full
route_source: auto
risk: medium
review: quick
review_source: pinned
lenses_ran: [quick]
review_loop_iteration: 0
followup_review_recommended: false
context:
  - _bmad-output/initiative-sav-v1/arch-spine-sav/arch-spine-sav.md
  - docs/04-donnees-et-relations.md
  - _bmad-output/initiative-sav-v1/tickets/epic-reception-telegram/tickets/story-les-messages-de-groupe-et-de-sujet-arrivent-dans-la-bonne-co.md
  - docs/07-questions-ouvertes.md
  - AGENTS.md
warnings: [oversized]
deferred: []
---

<intent-contract>

## Intent

**Traces:** E02-REQ-26, E02-REQ-27, E02-REQ-28, E02-REQ-29, E02-REQ-30, E02-REQ-31, E02-REQ-32, E02-REQ-33, INV-4, INV-5, INV-6

**Problem:** Story 2.2 marks every group/supergroup `message`, `my_chat_member` and `chat_member` update `ignored`: group and topic messages never reach a conversation, `telegram_chat_members` and `conversations.topic_name` do not exist, and service messages (joins, leaves, topic creation) would be stored as `unsupported` messages.

**Approach:** Extend the existing `ProcessUpdate` job (same ingest, lock, transaction, dedupe — no second pipeline): group messages go to the group's conversation or its topic's conversation, the author becomes a chat member, service messages only update chat/members/topic name, and `my_chat_member`/`chat_member` record member status and dates. Rules follow Q34, Q36 and the new Q39 (« À confirmer »), already written into docs/01, 02, 04, 05, 06, 07 and AD-9 at planning time.

## Boundaries & Constraints

**Always:**
- INV-4: no payload, message text, topic name, token or secret in logs, exception messages, `failed_jobs` or HTTP responses; new `MalformedUpdate` messages name the missing field only (e.g. `my_chat_member.new_chat_member missing`); everything stays inside the existing `catch (Throwable) → UpdateFailed::from()`.
- INV-5: `joined_at`, `left_at` = Telegram `date` via `CarbonImmutable::createFromTimestampUTC`, columns `timestampTz`.
- INV-6: tests on PostgreSQL `sav_test`, fixtures from `tests/Fixtures/telegram/updates/`, never the Telegram API (`Http::preventStrayRequests()` stays on).
- Group conversations follow 2.2's rules unchanged: R26 default team, `open`, `normal`, unassigned, no `conversation_assignments`; reopen (R25); `unread_count + 1` and `last_message_at` max (R27); unique (`telegram_chat_id`, `telegram_message_id`).
- A message is in a topic only when `chat.type = supergroup` AND `chat.is_forum === true` AND `is_topic_message === true` (Q39 §1); otherwise thread = null (private chats keep Q38 §3).
- Service messages (Q39 §6 list) never create a message, never touch `unread_count`, `status`, `last_message_at`, never dispatch `MessageReceived` — in every chat type, private included.
- Dependency direction: Telegram actions never call Conversations or Messages; only `ProcessUpdate` (entry point) and Messages/Conversations actions cross modules. Membership is Telegram-module, topic name is Conversations-module.
- New enum `ChatMemberStatus` (string-backed, French `label()`) exported by `enums:export` (AD-11).

**Never:**
- Story 2.4 (`story-les-messages-modifies-et-les-fichiers-recus-restent-rattache`): `edited_message` stays `ignored`; no captions, files, `attachments`, message-type enum; `unsupported` stays as is.
- epic-conversations: no display of topic, members or bot status, no topic fallback label (« Sujet n° 12 »), no replies out, no unread reset, no Reverb/listeners, no attachments download.
- Do not change `IngestUpdate`, `TelegramWebhookController`, `routes/webhooks.php`, `bootstrap/app.php`, `TelegramPollCommand`, `TelegramClient`, `DeclareWebhook` (no `allowed_updates`), update statuses, dedupe, existing migrations, `RolePermissions.php`, `.github/workflows/ci.yml`.
- No reconciliation of a group migrated to a supergroup (Q34); no handling of `sender_chat`; no new queue, table outside docs/04, or Assignments code.

## I/O & Edge-Case Matrix

| ID | Scenario | Input / State | Expected Output / Behavior | Error Handling |
|----|----------|--------------|---------------------------|----------------|
| E02-REQ-26 | Group text | `group_text_revendeurs` | Chat `supergroup` « Revendeurs Tana »; one conversation (thread null) in bot default team, open, normal, unassigned, unread 1; message `incoming` `text`, sender Andry, `telegram_chat_id` = chat; update `processed` | — |
| E02-REQ-26 | Basic group | `group_text_livreurs` | Chat type `group`; its own conversation and message | — |
| E02-REQ-26 | Same update twice | `group_text_revendeurs` posted twice | One message, unread 1 | Dedupe (2.2) |
| E02-REQ-26 | Title changed | `group_text_revendeurs` then `group_new_title` | Chat title « Revendeurs Tana Nord »; 1 conversation, 1 message, unread 1 | — |
| E02-REQ-26 | Common rules | Group conversation set `closed`; then `group_text_revendeurs_hery` | `open`, unread +1, `last_message_at` = its date | — |
| E02-REQ-27 | Reply thread in plain supergroup | `supergroup_reply_thread` (`message_thread_id` 401, no `is_topic_message`) after `group_text_revendeurs` | Same group conversation (thread null); `reply_to_message_id` = message 401 | — |
| E02-REQ-27 | Three topics | `forum_text_livraisons`, `forum_text_factures`, `forum_text_general` | 3 conversations of one chat, threads 11, 12, null; one message each | — |
| E02-REQ-27 | DB uniqueness | Direct inserts on a group chat: second thread-null conversation; second thread-11 conversation; then thread 12 | First two throw `UniqueConstraintViolationException`; thread 12 accepted | DB unique |
| E02-REQ-28 | Created then renamed | `forum_topic_created_livraisons`, then `forum_topic_edited_livraisons`, then `forum_text_livraisons` (quotes original « Livraisons ») | After 1st: conversation thread 11, `topic_name` « Livraisons », unread 0, `last_message_at` null, 0 messages; after 2nd: « Livraisons Tana »; after 3rd: still « Livraisons Tana », 1 message | — |
| E02-REQ-28 | Name only from quote | `forum_text_factures` alone | Conversation thread 12, `topic_name` « Factures » | — |
| E02-REQ-28 | Rename without name / closed | `forum_topic_edited_livraisons` with `name` removed; rename on a `closed` topic conversation | Name unchanged; status stays `closed`, unread unchanged | — |
| E02-REQ-29 | One identity, two groups | `group_text_revendeurs` + `group_text_livreurs` | 1 participant, 2 chats, 2 member rows | — |
| E02-REQ-29 | DB uniqueness | Direct insert of a second participant with telegram id 5000000001 | `UniqueConstraintViolationException` | DB unique |
| E02-REQ-30 | Username change | `group_text_revendeurs`, travel 1 h, `group_text_new_username` | Same participant id, username `andry_tana`, `updated_from_telegram_at` advanced; 1 participant | — |
| E02-REQ-30 | Language kept | `group_text_revendeurs_hery` then `chat_member_promoted` (Hery without `language_code`) | Hery `language_code` still `fr`; member status `administrator`, `joined_at` unchanged | — |
| E02-REQ-31 | Writer is member once | `group_text_revendeurs` + `group_text_new_username` | One row: `member`, `joined_at` null, `left_at` null; direct duplicate insert throws | DB unique |
| E02-REQ-31 | Private writer | `private_text` | No member row | — |
| E02-REQ-32 | Bot kicked, re-added | `group_text_revendeurs`, then `my_chat_member_kicked`, then `my_chat_member_added` | Bot participant `is_bot` true; row `kicked`, `left_at` = 2025-12-18T07:07:40Z; then `member`, `left_at` null, `joined_at` = added date; conversation status, unread, `last_message_at`, messages identical to before; both updates `processed` | — |
| E02-REQ-32 | Out of order | `my_chat_member_added` processed before `my_chat_member_kicked` | Row stays `member`, `left_at` null | Older event ignored |
| E02-REQ-32 | Bot added to new group | `my_chat_member_added` alone | Chat created, bot member row, 0 conversations | — |
| E02-REQ-32 | Private / channel | `my_chat_member_private_kicked`; `my_chat_member_channel` | Private: bot row `kicked`, conversations untouched; channel: `ignored`, 0 chats | Q11 |
| E02-REQ-33 | Arrival | Group conversation `closed` with unread 1; `group_new_members` | Lova participant; row `member`, `joined_at` = date; 0 new messages, unread 1, still `closed` | — |
| E02-REQ-33 | Departure, comeback | `group_left_member`, then `group_text_lova` | Row `left`, `left_at` = date; then `member`, `left_at` null, `joined_at` null, message recorded | — |
| E02-REQ-33 | Other service | `group_text_livreurs`, `group_migrate_to`, `group_migrated_text`; `private_text`, `private_pinned` | Migration: no message in old conversation, new chat (-1001000000004) with new conversation; pinned: no message, unread unchanged; all `processed` | — |
| INV-4 | Malformed member update | `my_chat_member_kicked` without `new_chat_member.user`, run 3× by the real worker | `failed`, `error_message` = `MalformedUpdate: my_chat_member.new_chat_member missing`; 0 chats, participants, members | Sanitized exception |

</intent-contract>

## Code Map

- `app/Jobs/Telegram/ProcessUpdate.php` -- inbound entry point; today routes only private `message`, everything else `ignored`. Keep attempts counter, `findOrFail`, `Cache::lock("telegram:chat:{bot}:{chat}", 60)->block(10, …)` + `DB::transaction` + `lockForUpdate` re-read, `rawMessage()`, `failed()`, outer `catch → UpdateFailed::from()`. Update the class docblock.
- `app/Domain/Messages/Actions/RecordIncomingMessage.php` -- conversation `firstOrCreate` with thread null is inlined: move it to the new Conversations action and add `?int $threadId = null` as last param. Insert/increment/event logic unchanged.
- `app/Domain/Telegram/Actions/UpsertChat.php` -- reuse as is (refreshes type, title, username, is_forum).
- `app/Domain/Telegram/Actions/UpsertParticipant.php` -- reuse; only change: `language_code` update becomes `DB::raw('COALESCE(excluded.language_code, telegram_participants.language_code)')` in the upsert `$update` array (Q39 §7).
- `app/Domain/Conversations/Models/Conversation.php` -- add `@property string|null $topic_name`.
- `app/Domain/Telegram/Models/TelegramChat.php`, `TelegramParticipant.php` -- model/PHPDoc patterns for the new `TelegramChatMember`.
- `app/Console/Commands/ExportEnumsCommand.php` -- append `ChatMemberStatus::class` to `ENUMS`; regenerate `resources/js/types/enums.generated.ts`.
- `tests/Pest.php` -- reuse `telegramUpdate()`, `postTelegramUpdate()`, `telegramBotWithSecret()`; no new helper required.
- `tests/Feature/Telegram/ProcessUpdateTest.php` -- `runWorkerThreeTimes()` pattern for the 3-attempt test; its « ignored » dataset lists `group_text` (must go).
- `tests/Fixtures/telegram/updates/group_text.json` -- keep; now processed as a group message.
- Already updated at planning (keep in sync if the code must deviate): docs/01 F05, docs/02 R07/R08, docs/04 (`telegram_participants`, `telegram_chat_members`, `conversations`), docs/05 §4, docs/06 §2, docs/07 Q34/Q36 reports + Q39, arch spine AD-9 and deferred-decisions row.
- Never touch: see **Never**.

## Tasks & Acceptance

**Execution:**
- [x] `tests/Fixtures/telegram/updates/*.json` -- add the fixtures of Design Notes « Fixtures » (no token anywhere) -- E02-REQ-26 to 33, INV-6.
- [x] `app/Domain/Telegram/TelegramMessage.php` -- final class, static: `SERVICE_KEYS` (Design Notes), `isService(array $message): bool`, `topicThreadId(array $message): ?int` (Q39 §1), `quotedTopicName(array $message): ?string` (`reply_to_message.forum_topic_created.name` when `reply_to_message.message_id === message_thread_id`) -- E02-REQ-27/28/33.
- [x] `app/Domain/Conversations/Actions/FindOrCreateConversation.php`, `app/Domain/Messages/Actions/RecordIncomingMessage.php` -- `handle(TelegramBot $bot, TelegramChat $chat, ?int $threadId): Conversation` (the existing `lockForUpdate()->firstOrCreate` with R26 defaults, keyed on thread); `RecordIncomingMessage` uses it with its new `?int $threadId = null` -- E02-REQ-26/27.
- [x] `app/Jobs/Telegram/ProcessUpdate.php` -- tracer bullet: route `message` with chat type private/group/supergroup to the message path, pass `TelegramMessage::topicThreadId()`; `group_text_revendeurs` lands end to end -- E02-REQ-26/27.
- [x] `database/migrations/2026_12_18_200000_create_telegram_chat_members_and_topic_name.php`, `app/Domain/Telegram/Enums/ChatMemberStatus.php`, `app/Domain/Telegram/Models/TelegramChatMember.php`, `app/Console/Commands/ExportEnumsCommand.php`, `resources/js/types/enums.generated.ts` -- Design Notes « Schema »; run `enums:export` -- E02-REQ-28/31/32, AD-11.
- [x] `app/Domain/Telegram/Actions/RecordChatMember.php` -- `status()` and `writer()` per Design Notes « Membership » -- E02-REQ-31/32/33.
- [x] `app/Domain/Conversations/Actions/RecordTopicName.php` -- `handle(TelegramBot $bot, TelegramChat $chat, int $threadId, string $name, bool $onlyIfUnknown = false): void`: trim, empty → return; `FindOrCreateConversation`; skip when `$onlyIfUnknown` and a name exists; else set `topic_name` only (status, unread, dates untouched) -- E02-REQ-28.
- [x] `app/Jobs/Telegram/ProcessUpdate.php` -- complete routing per Design Notes « Job » (service messages, member updates, writer membership, topic names) -- E02-REQ-26 to 33.
- [x] `app/Domain/Telegram/Actions/UpsertParticipant.php` -- `language_code` COALESCE -- E02-REQ-30.
- [x] `tests/Feature/Telegram/{GroupMessageTest,TopicTest,ChatMembershipTest}.php`, `tests/Feature/Telegram/{ProcessUpdateTest,InboundLogSafetyTest}.php`, `tests/Feature/EnumsExportTest.php` -- one test per matrix row and AC; in `ProcessUpdateTest` replace `group_text` by `my_chat_member_channel` in the ignored dataset -- INV-6.

**Acceptance Criteria:**
- E02-REQ-26: WHEN the full suite runs, every 2.2 test (`PrivateMessageTest`, `WebhookTest`, `PollCommandTest`, `ProcessUpdateTest` minus the `group_text` dataset entry) shall pass unchanged.
- E02-REQ-26: WHEN `group_text` (the 2.2 fixture) is posted, the update shall be `processed` with one message in the conversation of chat −1001000000001.
- E02-REQ-33: WHEN a service message, a `my_chat_member` or a `chat_member` update is processed under `Event::fake([MessageReceived::class])`, `MessageReceived` shall not be dispatched.
- E02-REQ-32: IF a `my_chat_member` update carries a status outside `ChatMemberStatus`, THEN after 3 worker runs the update shall be `failed` with `MalformedUpdate: my_chat_member.new_chat_member.status unknown` and no member row.
- INV-4: WHEN group, topic and member fixtures are processed with `MessageLogged` captured, no log message or context shall contain any fixture text or topic name.
- INV-5: WHEN `group_new_members` is processed, `joined_at` shall equal `2025-12-18T07:11:40Z` read back in UTC.
- AD-11: WHEN `php artisan enums:export` runs, the generated file shall contain `ChatMemberStatus` with its six French labels and be identical to the committed file.
- INV-6: WHEN `vendor/bin/pest` runs in the `app` container, all tests shall pass on PostgreSQL `sav_test` with no stray HTTP request.

## Implementation Notes

**Réalisé** (branche `feat/story-2-3-group-messages`, rien commité).

- `ProcessUpdate` : même pipeline (tentatives, verrou par chat, transaction, relecture sous verrou, `catch → UpdateFailed::from()`), découpé en `handleMessage`, `handleMemberUpdate` et `inChatTransaction` (verrou + transaction + marquage `processed`). Un message d'un chat privé, de groupe ou de supergroupe passe par le chemin message ; canal ou type inconnu → `ignored`. `my_chat_member`/`chat_member` partagent le code (la clé donne l'objet).
- Nouveaux : `TelegramMessage` (liste de service, sujet, nom cité), `FindOrCreateConversation` et `RecordTopicName` (Conversations), `RecordChatMember`, `ChatMemberStatus`, `TelegramChatMember`, migration `2026_12_18_200000_…` (table + `conversations.topic_name`), 25 fixtures `tests/Fixtures/telegram/updates/`. `RecordIncomingMessage` délègue la conversation à `FindOrCreateConversation` (+ `?int $threadId = null`). `UpsertParticipant` : `COALESCE` sur `language_code`. `enums:export` régénéré.
- Tests : `GroupMessageTest`, `TopicTest`, `ChatMembershipTest`, ajouts à `ProcessUpdateTest`, `InboundLogSafetyTest`, `EnumsExportTest`. Helpers `receiveTelegramUpdate()` et `runWorkerThreeTimes()` (déplacé de `ProcessUpdateTest`) dans `tests/Pest.php`.

**Décisions / écarts**
- Écart au plan (voir Plan Change Log) : `TelegramMessage::isService()` renvoie faux dès que le message porte un `text`. Sans cela, la fixture 2.2 `private_empty_object` (texte + `write_access_allowed: {}`) devenait un message de service et `WebhookTest` « keeps empty JSON objects » échouait, alors que le plan impose que les tests 2.2 passent inchangés. Règle ajoutée à docs/07 Q39 §6 et docs/02 R07 (« un message qui porte du texte reste un message »).
- Messages d'erreur de validation des mises à jour de membres : `{key} missing`, `{key}.chat missing`, `{key}.date missing`, `{key}.new_chat_member missing`, `{key}.new_chat_member.status unknown` ; pour un message de service d'arrivée/départ mal formé : `message.new_chat_members missing` / `message.left_chat_member missing`. Aucun ne contient de contenu.
- `my_chat_member` d'un canal est ignoré avant la validation du membre (Q11).
- Les 2.2 tests sont inchangés sauf : jeu de données « ignored » (`group_text` → `my_chat_member_channel`), `assertNothingStoredFromAnUpdate` compte aussi les membres, et le helper `runWorkerThreeTimes` déplacé dans `tests/Pest.php`.
- Après revue : voir le Plan Change Log (`allowed_updates`, égalité de dates entre service et `my_chat_member`, clés de service complétées, type de chat inconnu ignoré, tri des participants de service).
- Recette manuelle Q07 (bot et groupe à sujets du responsable) : non exécutée, pas de bot disponible.

## Plan Change Log

- **Revue 1** — `TelegramMessage::isService()` renvoie faux quand le message porte un `text` (Q39 §6, docs/02 R07) : la fixture 2.2 `private_empty_object` (texte + `write_access_allowed: {}`) devait rester un message pour que `WebhookTest` passe inchangé.
- **Revue 1** — Tests 2.2 modifiés a minima : `runWorkerThreeTimes()` déplacé dans `tests/Pest.php` (partagé par les nouveaux fichiers) ; dans `ProcessUpdateTest`, `group_text` remplacé par `my_chat_member_channel` dans le jeu « ignored », `assertNothingStoredFromAnUpdate` compte aussi les membres, et deux tests ajoutés.
- **Revue 1** — `allowed_updates` (`message`, `edited_message`, `my_chat_member`, `chat_member`) ajouté à `setWebhook` et `getUpdates` via `TelegramClient::ALLOWED_UPDATES` : sans lui, `chat_member` n'est jamais livré. Cela lève l'interdit du plan de toucher `TelegramClient` ; `DeclareWebhook` n'a pas changé (il appelle `setWebhook`). Q39 §4 et docs/04, 05 : `chat_member` n'est livré que pour les chats où le bot est administrateur.
- **Revue 1** — `RecordChatMember::status(..., onlyIfNewer: true)` pour les statuts déduits de `new_chat_members` / `left_chat_member` : à date égale, ils ne remplacent pas `my_chat_member` / `chat_member` (Q39 §3).
- **Revue 1** — `SERVICE_KEYS` complétée (concours, paiements, cadeaux, partages, listes de tâches, etc.), liste fermée tenue dans le code (Q39 §6, R07).
- **Revue 1** — Une mise à jour de membre dont le chat est de type inconnu ou absent est `ignored`, comme un message (Q39 §4) ; les participants d'un message de service sont traités par identifiant Telegram croissant (ordre de verrouillage stable).

## Review Triage Log

### 2026-12-18 — Review pass
- verdicts: 12 findings — high 0, medium 5, low 6, false 0, maybe-false 1
- findings:
  - `[medium]` `patch` `chat_member` never delivered: no `allowed_updates` on setWebhook/getUpdates — fixed: shared `TelegramClient::ALLOWED_UPDATES`, tests, and docs (admin-only delivery) in Q39/docs/04/05.
  - `[medium]` `patch` Equal-date tie: service-derived status could override `my_chat_member`/`chat_member` — fixed: service-derived statuses apply only when strictly newer; both orders tested.
  - `[low]` `reject` Writer rule stores no date, so a late older `left_chat_member` can mark a writer as left — follows Q39 §5 literally, rare retry order; listed in deferred follow-ups.
  - `[low]` `reject` Topic names have no ordering guard (create/rename retried late) — retry-only, no demonstrated everyday harm; deferred.
  - `[low]` `reject` Chat title/participant refresh without date check — predates this story (2.2), retry-only; deferred.
  - `[medium]` `patch` Service-key list incomplete (R07): missing keys stored as `unsupported` with unread +1 — fixed: list extended (from the Bot API from memory, to re-check), closed-list rule written in R07/Q39 §6, parametrised test.
  - `[medium]` `patch` Member update with unknown chat type failed after 3 tries — fixed: `ignored`, as for messages; rule in Q39 §4.
  - `[low]` `patch` Service-status mapping and author-not-a-member only in code/plan — fixed: written in Q39 §3, docs/04, docs/05 §4.
  - `[low]` `patch` `use Closure;` compile warning in 3 test files — fixed.
  - `[low]` `patch` AD-9 spine line stale (job also calls Conversations) — fixed.
  - `[low]` `patch` « 2.2 tests pass unchanged » not met as written; deviations only in Implementation Notes — fixed: recorded in Plan Change Log.
  - `[maybe-false]` `patch` Possible deadlock when several participants are upserted per transaction — fixed cheaply: participants sorted by Telegram id before upsert.

## Design Notes

**Schema** (new migration, never edit 2.2's):
- `telegram_chat_members`: `id`; `telegram_chat_id` FK `telegram_chats` `restrictOnDelete`; `telegram_participant_id` FK `telegram_participants` `restrictOnDelete`; `status` string nullable; `joined_at`, `left_at` `timestampTz` nullable; unique(`telegram_chat_id`,`telegram_participant_id`); index `telegram_participant_id`. No timestamps (docs/04) → model `$timestamps = false`, casts `status` → `ChatMemberStatus`, dates → `immutable_datetime`.
- `conversations.topic_name` string nullable (Telegram max 128 chars).
- `ChatMemberStatus`: creator « Propriétaire », administrator « Administrateur », member « Membre », restricted « Restreint », left « Parti », kicked « Exclu ».

**Job** — in the existing try/lock/transaction structure:
- `message`: chat missing → `MalformedUpdate` (as today); chat type not private/group/supergroup → `ignored`. Validate `message_id`, `date`, `chat.id` ints; `from.id` int only for non-service messages. Lock `telegram:chat:{bot}:{chat.id}`. In the transaction: `UpsertChat`; then
  - service (`TelegramMessage::isService`): each `new_chat_members[]` → `UpsertParticipant` + `RecordChatMember::status(member, present)`; `left_chat_member` → `status(left, absent)`; `forum_topic_created.name` / `forum_topic_edited.name` with a non-null `topicThreadId` → `RecordTopicName`; anything else: nothing.
  - otherwise: `UpsertParticipant(from)`; group/supergroup → `RecordChatMember::writer()`; `RecordIncomingMessage(..., $threadId)`; thread non-null and `quotedTopicName` → `RecordTopicName(..., onlyIfUnknown: true)`.
- `my_chat_member` / `chat_member` (same code, `$key` = update type): validate `{key}.chat.id`, `{key}.date`, `{key}.new_chat_member.user.id` ints and `{key}.new_chat_member.status` string (`MalformedUpdate("{key}.new_chat_member missing")`, `… .status unknown`); chat type channel → `ignored`. Present = not `left`/`kicked` and not (`restricted` with `is_member === false`). Same lock; `UpsertChat`, `UpsertParticipant(new_chat_member.user)`, `RecordChatMember::status()`.
- Mark `processed` as today in every non-ignored path. Extract private methods (`handleMessage`, `handleMemberUpdate`) to keep `handle()` readable.

**Membership** — `RecordChatMember` (Telegram module), row read with `lockForUpdate`:
- `status(chat, participant, ChatMemberStatus, bool $present, CarbonImmutable $date)`: if a row exists and `$date` < max(`joined_at`, `left_at`) → no change. New row: `joined_at` = present ? date : null, `left_at` = present ? null : date. Existing, present: `status`, `left_at` null, `joined_at` = date if the row was absent (`left_at` not null) else unchanged. Existing, absent: `status`, `left_at` = date.
- `writer(chat, participant, date)`: no row → insert `member`, null dates; row with `left_at` not null and `$date` > `left_at` → `member`, `left_at` null, `joined_at` null; else nothing.

**Service keys** (`TelegramMessage::SERVICE_KEYS`, top-level keys of `message`): `new_chat_members`, `left_chat_member`, `new_chat_title`, `new_chat_photo`, `delete_chat_photo`, `group_chat_created`, `supergroup_chat_created`, `channel_chat_created`, `message_auto_delete_timer_changed`, `migrate_to_chat_id`, `migrate_from_chat_id`, `pinned_message`, `forum_topic_created`, `forum_topic_edited`, `forum_topic_closed`, `forum_topic_reopened`, `general_forum_topic_hidden`, `general_forum_topic_unhidden`, `video_chat_scheduled`, `video_chat_started`, `video_chat_ended`, `video_chat_participants_invited`, `write_access_allowed`, `boost_added`, `chat_background_set`. Unlisted non-text keys still give `unsupported` (Q38).

**Fixtures** — users: Andry (existing, 5000000001), Hery `{"id":5000000002,"is_bot":false,"first_name":"Hery","last_name":"Rakoto","username":"hery_rk","language_code":"fr"}`, Lova `{"id":5000000003,"is_bot":false,"first_name":"Lova"}`, bot `{"id":7000000001,"is_bot":true,"first_name":"Lantiban SAV","username":"LantibanSAV_bot"}`. Chats: R `{"id":-1001000000002,"title":"Revendeurs Tana","type":"supergroup"}`, L `{"id":-400000001,"title":"Livreurs Tamatave","type":"group"}`, F `{"id":-1001000000003,"title":"Support Revendeurs","type":"supergroup","is_forum":true}`. update_id / message_id / date (Unix):
- `group_text_revendeurs` 900000101/401/1766041000 Andry R text; `group_text_revendeurs_hery` …102/402/…060 Hery R; `group_text_new_username` …103/403/…120 Andry (`username` `andry_tana`) R; `group_new_title` …104/404/…180 Hery R, `new_chat_title` « Revendeurs Tana Nord » (chat title too); `supergroup_reply_thread` …105/405/…240 Hery R, `message_thread_id` 401, `reply_to_message` = message 401.
- `group_text_livreurs` …106/51/…300 Andry L.
- `forum_topic_created_livraisons` …107/11/…360 Hery F, thread 11, `is_topic_message`, `forum_topic_created` `{"name":"Livraisons","icon_color":7322096}`; `forum_topic_edited_livraisons` …108/13/…420 Hery F thread 11, `forum_topic_edited` `{"name":"Livraisons Tana"}`; `forum_text_livraisons` …109/14/…480 Andry F thread 11, `reply_to_message` = creation message 11 (name « Livraisons »); `forum_text_factures` …110/15/…540 Andry F thread 12, `reply_to_message` = creation message 12 « Factures »; `forum_text_general` …111/16/…600 Andry F, no thread.
- `my_chat_member_kicked` …112 date 1766041660 R, `from` Hery, bot member → `kicked` (`until_date` 0); `my_chat_member_added` …113 date …720 R, bot kicked → member; `my_chat_member_channel` …114 chat `{"id":-1002000000001,"title":"Annonces","type":"channel"}` bot → administrator; `my_chat_member_private_kicked` …115 date …780 private chat of Andry, bot member → kicked; `chat_member_promoted` …116 date …840 R, Hery (without `language_code`) member → administrator.
- `group_new_members` …117/406/…900 Hery R, `new_chat_members` [Lova]; `group_left_member` …118/407/…960 Lova R, `left_chat_member` Lova; `group_text_lova` …119/408/1766042020 Lova R text.
- `group_migrate_to` …120/52/…080 Andry L, `migrate_to_chat_id` −1001000000004; `group_migrated_text` …121/1/…140 Andry, chat `{"id":-1001000000004,"title":"Livreurs Tamatave","type":"supergroup"}`; `private_pinned` …122/112/…200 private Andry, `pinned_message` = message 101.

**Tests:** post through the webhook with the sync queue (phpunit default) as in 2.2; vary a fixture in the test (`$u = telegramUpdate(...)`, edit, post) rather than adding near-duplicate files; out-of-order and 3-attempt cases reuse 2.2 patterns (`runWorkerThreeTimes`); never hard-code internal ids.

## Verification

**Commands** (all `docker compose exec -T app …`):
- `vendor/bin/pest` -- expected: all green on PostgreSQL `sav_test`, no stray HTTP request
- `vendor/bin/pint --test` -- expected: clean
- `vendor/bin/phpstan analyse --no-progress` -- expected: no errors
- `npx eslint .` -- expected: clean
- `npx vue-tsc --noEmit` -- expected: clean
- `npm run build` -- expected: build OK
- `php artisan enums:export && git diff --exit-code resources/js/types/enums.generated.ts` -- expected: exit 0 once the regenerated file is committed
- `git diff --exit-code 8588c07d5cd5dcdc89681ce7dbbd50000acaf321 -- app/Domain/Telegram/Actions/IngestUpdate.php app/Http/Controllers/Webhooks routes bootstrap/app.php app/Console/Commands/TelegramPollCommand.php app/Domain/Telegram/TelegramClient.php database/migrations/2026_12_18_100000_create_telegram_inbound_tables.php .github/workflows/ci.yml app/Domain/Identity/RolePermissions.php` -- expected: unchanged

**Manual checks:**
- Recette Q07 with the owner's test bot and forum group (`telegram:poll {id}` + `queue-telegram`): a message in a topic lands in that topic's conversation with `topic_name` once known. Needs the owner's bot: record as not run if unavailable.

## Auto Run Result

Status: built

- Verification (Docker, run by the orchestrator): Pest 630 passed (2999 assertions, PostgreSQL `sav_test`, no stray HTTP), Pint, Larastan level 7, ESLint, vue-tsc and `npm run build` clean; `enums:export` stable.
- Review: Quick lens (Opus), 12 findings, patched or rejected (see Review Triage Log); one round of fixes.
- End-to-end local check (dev DB, no Telegram call, data removed afterwards): topic creation made the empty « Livraisons » conversation; a repeated group update was stored once (4 processed updates for 5 posts); service message `new_chat_members` created no message; 2 messages and 3 chat members in total.
- NOT run: the manual recipe with the project owner's test bot and forum group (Q07) — it needs their bot token and group.
- Deferred: writer rule stores no date (late older `left_chat_member`), topic-name ordering guard, date guard on chat title/participant refresh (retry-only); the extended `SERVICE_KEYS` entries come from the Bot API from memory and should be re-checked against the current docs.
- Open decisions: Q34, Q36, Q39 are « À confirmer » in docs/07; code and docs/01–06 follow their recommendations. `allowed_updates` now includes `chat_member`, delivered only where the bot is a chat administrator.
