---
title: "Les messages modifiés et les fichiers reçus restent rattachés au bon message, sans doublon"
type: feature
ticket: '4'
created: '2026-12-18'
status: built
baseline_revision: 5cdc5ddf3f274b0cd65a003ccf7bb5284b357b61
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
  - _bmad-output/initiative-sav-v1/tickets/epic-reception-telegram/tickets/story-les-messages-modifies-et-les-fichiers-recus-restent-rattache.md
  - docs/07-questions-ouvertes.md
  - AGENTS.md
warnings: [oversized]
deferred: []
---

<intent-contract>

## Intent

**Traces:** E02-REQ-34, E02-REQ-35, E02-REQ-36, E02-REQ-37, INV-4, INV-5, INV-6

**Problem:** `edited_message` updates are marked `ignored`, so an edit made in Telegram never reaches the stored message. Every message without text is stored as `unsupported` with no content: a photo loses its caption and the file reference. The `attachments` table and the message-type enum do not exist.

**Approach:** Extend the existing `ProcessUpdate` message path (same ingest, dedupe, lock and transaction; no second pipeline). An `edited_message` that targets a stored message of the same chat replaces only its content and `edited_at`. An edit whose original is unknown is recorded as a new incoming message with both dates (Q35). Each message gets a `MessageType` (PHP enum exported to TS). Its content is the text, else the caption. A file-bearing message also gets one `pending` attachment row holding the Telegram file reference. Nothing is downloaded. The rules follow Q35 and the new Q40 (« À confirmer »), which were written into docs/01, 02, 04, 05, 06, 07 and AD-9 at planning time.

## Boundaries & Constraints

**Always:**
- INV-4: no caption, text, file id, file name, payload, token or secret in logs, exception messages, `failed_jobs` or HTTP responses. New `MalformedUpdate` messages name only the field, e.g. `edited_message.edit_date missing`. Everything stays inside the existing `catch (Throwable) → UpdateFailed::from()`. `Attachment` hides `telegram_file_id` and `storage_path` from serialisation.
- INV-5: `edited_at` = Telegram `edit_date` and `telegram_date` = `date`, both via `CarbonImmutable::createFromTimestampUTC` into `timestampTz` columns.
- INV-6: tests run on PostgreSQL `sav_test` with fixtures from `tests/Fixtures/telegram/updates/`. `Http::preventStrayRequests()` stays on and no test ever calls the Telegram API.
- Stories 2.2/2.3 behaviour is unchanged, except the transitional `unsupported` type of Q38 §2, which Q40 replaces with the real type: dedupe by (`bot`, `update_id`), per-chat lock, unique (`telegram_chat_id`, `telegram_message_id`), R25/R26/R27 effects for new incoming messages, group/topic routing (`TelegramMessage::topicThreadId`), service messages and membership. `raw_payload` = the message object as received (`{}` kept).
- Dependency direction (spine): `Messages → Conversations → Telegram`. `app/Domain/Telegram` never imports Messages or Conversations. Only `ProcessUpdate` crosses modules as the entry point.
- `MessageType` and `AttachmentStatus` are string-backed enums with French `label()`, exported by `enums:export` (AD-11). No message-type string is copied into TypeScript.

**Never:**
- epic-conversations / Lot 3: no `getFile`, no download job, no `attachments` disk or storage path, no 20 MB check or `too_large`/`stored` transition, no display of attachments or of the type, no outgoing replies, no unread reset, no Reverb broadcast and no new `MessageEdited` event.
- Do not change `IngestUpdate`, `TelegramWebhookController`, `routes/`, `bootstrap/app.php`, `TelegramPollCommand`, `TelegramClient` (already includes `edited_message`), `DeclareWebhook`, `RecordChatMember`, `RecordTopicName`, `FindOrCreateConversation`, existing migrations, `RolePermissions.php` or `.github/workflows/ci.yml`.
- `edited_channel_post`/`channel_post` stay `ignored` (Q11). Deletions are not tracked (R24). A media replacement made through an edit does not change type or attachment (Q40 §4). No new table or column outside docs/04.

## I/O & Edge-Case Matrix

| ID | Scenario | Input / State | Expected Output / Behavior | Error Handling |
|----|----------|--------------|---------------------------|----------------|
| E02-REQ-34 | Known private edit | `private_text`, then `edited_message` | 1 message (msg 101). `content` « Bonjour, ma commande n'est toujours pas arrivée. », `edited_at` 2025-12-18T06:51:00Z, `telegram_date` still 06:40:00Z, type `text`, `raw_payload.text` still the original. Both updates `processed` | — |
| E02-REQ-34 | Conversation unchanged | `private_text`; conversation forced `closed`, `unread_count` 0; then `edited_message` under `Event::fake([MessageReceived::class])` | Still `closed`, unread 0, `last_message_at` unchanged, event not dispatched | — |
| E02-REQ-34 | Topic edit | `forum_text_livraisons` + `forum_text_factures`, then `forum_text_livraisons_edited` | Msg 14 (thread 11) has the new text and `edited_at` 07:27:00Z. Thread-12 conversation and its message are identical to before. Still 2 conversations and 2 messages | — |
| E02-REQ-34 | Same edit twice | `private_text`, `edited_message` posted twice | 2 update rows, 1 message, edit applied once | Dedupe (2.2) |
| E02-REQ-34 | Older edit late | `private_text`, `edited_message`, then the same edit with `update_id` 900000209, `edit_date` 1766040600, text « Ancien texte » | Content and `edited_at` keep the newer edit. Update `processed` | Older edit ignored |
| E02-REQ-34 | Caption edit / removed | `private_photo_caption`, then `private_photo_caption_edited`; variant with `caption` removed | Content « Routeur abîmé à l'arrivée » (variant: null). Type `photo`, still 1 attachment `PHOTO-FILE-L` | — |
| E02-REQ-34 | Edited service / channel | `edited_message` with `text` removed and `pinned_message` added; `edited_message` with chat type `channel` | Service: `processed`, nothing changes. Channel: `ignored`, 0 chats | — |
| E02-REQ-35 | Unknown original | `edited_message` alone | 1 incoming `text` message, `telegram_date` 06:40:00Z, `edited_at` 06:51:00Z, new conversation in the default team, unread 1, `last_message_at` 06:40:00Z, `MessageReceived` once | — |
| E02-REQ-35 | Reopen | `private_text_second`; conversation `closed`, unread 0; then `edited_message` (msg 101 unknown) | `open`, unread 1, 2 messages | — |
| E02-REQ-35 | Original arrives after its edit | `edited_message`, then `private_text` | 1 message with the edited text and `edited_at` kept, unread 1 | insertOrIgnore |
| E02-REQ-36 | Photo + caption | `private_photo_caption` | Type `photo`, content « Routeur abîmé ». 1 attachment: `pending`, `telegram_file_id` `PHOTO-FILE-L`, `size` 98112, name, mime and `storage_path` null. Unread 1 | — |
| E02-REQ-36 | PDF, no caption | `private_document_pdf` | Type `document`, content null. Attachment `pending`, `facture-2025-118.pdf`, `application/pdf`, 48213 | — |
| E02-REQ-36 | Voice, animation | `private_voice`; `private_animation` (carries `animation` + `document`) | `voice` + `audio/ogg` 9120; `animation` with exactly 1 attachment `ANIM-FILE-ID` `merci.mp4` | — |
| E02-REQ-36 | Other file kinds | `private_text` with text removed and one of `video`, `audio`, `video_note`, `sticker` (`{"file_id":"F-ID","file_unique_id":"U"}`); `private_sticker`; a group photo (`group_text_revendeurs` with text → `photo`) | Type = that key, 1 `pending` attachment `F-ID` (`STICKER-FILE-ID`). Group photo is in the group conversation | — |
| E02-REQ-36 | No Telegram call | `Http::fake()`, then the photo, PDF, voice, animation and caption-edit fixtures | `Http::assertNothingSent()` | — |
| E02-REQ-36 | Duplicate | `private_photo_caption` posted twice | 1 message, 1 attachment | Dedupe |
| E02-REQ-37 | Location / contact | `private_location`, `private_contact` | Types `location`, `contact`, content null, 0 attachments, unread +1 each | — |
| E02-REQ-37 | Venue, poll, dice, other | `private_text` with text removed, plus `venue`+`location` / `poll` / `dice` / `game` | `venue` / `poll` / `dice` / `unsupported`, content null, unread +1 | — |
| E02-REQ-37 | Reopen | `private_text`; conversation `closed`; `private_location` | `open`, unread +1 | — |
| INV-4 | Malformed edit | `edited_message` without `edit_date`, run 3× by the real worker | `failed`, `error_message` = `MalformedUpdate: edited_message.edit_date missing`, 0 messages | Sanitized exception |

</intent-contract>

## Code Map

- `app/Jobs/Telegram/ProcessUpdate.php` -- entry point. `match` sends `'message'` to `handleMessage`, and `default` (with `edited_message`) to `ignore`. `handleMessage` reads `payload['message']` and hard-codes `message.` in errors. `rawMessage()` reads `$payload->message`. Keep attempts, lock, transaction, `failed()` and the outer catch. Update the class docblock.
- `app/Domain/Messages/Actions/RecordIncomingMessage.php` -- `insertOrIgnore`, then increment/reopen/`last_message_at`, then `MessageReceived`. It already writes `'text'`/`'unsupported'` (transitional comment) and `content = text`: replace both with `TelegramContent`.
- `app/Domain/Messages/Models/Message.php` -- `message_type` is a plain string today. Add the cast, the `@property MessageType`, and `attachments(): HasMany`.
- `app/Domain/Telegram/TelegramMessage.php` -- `isService()`, `topicThreadId()`, `quotedTopicName()`. Reuse as is; it stays Messages-free.
- `app/Console/Commands/ExportEnumsCommand.php` -- add the enums to `ENUMS`, then regenerate `resources/js/types/enums.generated.ts`.
- `tests/Pest.php` -- reuse `telegramUpdate()`, `receiveTelegramUpdate($bot, $fixture, $tweak)`, `telegramBotWithSecret()`, `runWorkerThreeTimes()`.
- Tests that change on purpose (record in Implementation Notes):
  - `ProcessUpdateTest`: drop `edited_message` from the « ignored » dataset (keep it in the update-type dataset).
  - `PrivateMessageTest` « stores a private message without text as unsupported »: `private_sticker` becomes `sticker` with 1 attachment.
  - `GroupMessageTest` « still stores an unlisted non-text message as unsupported »: the tweak uses `game` and expects `MessageType::Unsupported`.
  - `toBe('text')` becomes `MessageType::Text`.
- `tests/Feature/Telegram/InboundLogSafetyTest.php` -- extend `expectNoSensitiveData` patterns.
- Docs already updated at planning (keep in sync if the code must deviate): docs/01 F04/F19, docs/02 R13/R29, docs/04 `messages`/`attachments`, docs/05 §4, docs/06 §2, docs/07 Q35 report, Q38 §2 pointer and Q40, spine AD-9 and Open questions.

## Tasks & Acceptance

**Execution:**
- [ ] `tests/Fixtures/telegram/updates/*.json` -- add the fixtures of Design Notes « Fixtures ». No token anywhere -- E02-REQ-34 to 37.
- [ ] `app/Domain/Messages/Enums/MessageType.php`, `app/Domain/Messages/Enums/AttachmentStatus.php`, `app/Console/Commands/ExportEnumsCommand.php`, `resources/js/types/enums.generated.ts` -- cases and labels from Design Notes. Run `php artisan enums:export` -- AD-11.
- [ ] `database/migrations/2026_12_18_300000_create_attachments_table.php`, `app/Domain/Messages/Models/Attachment.php`, `app/Domain/Messages/Models/Message.php` -- Design Notes « Schema ». Add the `MessageType` cast and the `attachments()` relation -- E02-REQ-36.
- [ ] `app/Domain/Messages/TelegramContent.php` -- final class with pure static helpers: `type(array $message): MessageType`, `content(array $message): ?string` and `file(array $message, MessageType $type): ?array` -- E02-REQ-36/37.
- [ ] `app/Domain/Messages/Actions/RecordIncomingMessage.php` -- tracer bullet. Use `TelegramContent` for type and content. Add a last param `?CarbonImmutable $editedAt = null` written to `edited_at`. After a real insert (not on ignore), create the `pending` attachment in the same transaction. `private_photo_caption` then lands end to end -- E02-REQ-36/37.
- [ ] `app/Domain/Messages/Actions/RecordEditedMessage.php` -- Design Notes « Edit » -- E02-REQ-34/35.
- [ ] `app/Jobs/Telegram/ProcessUpdate.php` -- route `'message', 'edited_message'` to `handleMessage($update, $key, …)`. Inject `RecordEditedMessage`. Make `rawMessage($update, $key)` read that key. Follow Design Notes « Job » -- E02-REQ-34/35.
- [ ] `tests/Feature/Telegram/{EditedMessageTest,AttachmentReceptionTest,MessageTypeTest}.php`, the 2.2/2.3 tests listed in the Code Map, `InboundLogSafetyTest.php` and `tests/Feature/EnumsExportTest.php` -- one test per matrix row and AC -- INV-4/5/6.

**Acceptance Criteria:**
- E02-REQ-34: WHEN the full suite runs, every 2.2/2.3 test shall pass, apart from the intentional changes listed in the Code Map.
- E02-REQ-36: WHEN an `Attachment` is serialised with `toArray()`/`toJson()`, the result shall contain neither `telegram_file_id` nor `storage_path`.
- E02-REQ-36: WHEN a photo whose sizes are listed out of order (largest first) is processed, the attachment shall be the largest `width × height`.
- INV-4: WHEN the photo, PDF, caption-edit and topic-edit fixtures are processed with `MessageLogged` captured, no log shall contain « Routeur abîmé », `PHOTO-FILE-L`, `DOC-FILE-ID`, `facture-2025-118.pdf` or « livraison demain ».
- INV-5: WHEN `edited_message` is processed after `private_text`, `edited_at` read back in UTC shall equal `2025-12-18T06:51:00Z`.
- AD-11: WHEN `php artisan enums:export` runs, the generated file shall contain `MessageType` (15 cases) and `AttachmentStatus` (5 cases) with their French labels, and shall be identical to the committed file.
- Spine: WHEN `grep -rE "Domain\\\\(Messages|Conversations)" app/Domain/Telegram` runs, it shall print nothing.
- INV-6: WHEN `vendor/bin/pest` runs in the `app` container, all tests shall pass on PostgreSQL `sav_test` with no stray HTTP request.

## Implementation Notes

- Built: `MessageType` and `AttachmentStatus` enums (exported to TS), `attachments` migration and `Attachment` model (hidden file id and path), `TelegramContent` (type, content, file; usable largest photo size), `RecordEditedMessage` (compare-and-update; an unknown original goes through `RecordIncomingMessage` with `editedAt`, and a lost insert race falls back to the compare-and-update branch), `ProcessUpdate` routing of `edited_message` through `handleMessage($update, $key, …)`, 8 fixtures, and three new test files plus additions to `InboundLogSafetyTest` and `EnumsExportTest`.
- Edited service message: marked `processed` without upserting chat or participant (nothing written).
- An edit with the same `edit_date` as the stored one is applied; only a strictly older one is ignored (Q40 §4, R13).
- Intentional changes to existing tests: `ProcessUpdateTest` (`edited_message` leaves the « ignored » dataset), `PrivateMessageTest` (`private_sticker` is now type `sticker` with 1 attachment), `GroupMessageTest` (the unlisted-type test uses `game` and expects `MessageType::Unsupported`), `toBe('text')` became `MessageType::Text`.
- Docs completed after review: Q40 §3/§4 rules in docs/07, docs/04 `attachments` and docs/02 R13; Q40 row in the Synthèse table; « (remplacé par Q40) » pointer in Q39 §6.
- Manual check with the owner's bot (Q07 recipe): not run, no bot available.

## Plan Change Log

## Review Triage Log

Quick lens (Opus), 7 findings, no high severity. All patched; none deferred or rejected.

1. Rule only in code (no attachment without a usable file id, photo tie-break, kept value types) — patch: written in Q40 §3, docs/04 `attachments`, marked (Q40); "au plus une pièce jointe".
2. `largestPhotoSize` chose the largest size before checking `file_id` — patch: unusable sizes are skipped first; test added.
3. `RecordEditedMessage` ignored a null return of the insert (lost race) — patch: row re-read with `lockForUpdate()` and the compare-and-update branch applied; test added.
4. Equal `edit_date` replay applied silently — patch: documented in Q40 §4 and R13 (last processed wins, only a strictly older edit is ignored); test added.
5. Q40 row missing in the docs/07 summary table, pointer missing in Q39 §6 — patch.
6. `$key` reused as a loop variable in the service branch of `ProcessUpdate` — patch: renamed `$serviceKey` / `$topicKey`.
7. Test strength — patch: literal 15 French labels in `EnumsExportTest`; unknown-original edit in a forum topic; edited service message leaves chat and participant untouched; same-date replay.

## Design Notes

**Enums:**
- `MessageType` (Messages module) cases and labels:

  | Value | Label |
  |---|---|
  | `text` | Texte |
  | `photo` | Photo |
  | `document` | Document |
  | `video` | Vidéo |
  | `audio` | Audio |
  | `voice` | Message vocal |
  | `video_note` | Message vidéo |
  | `animation` | GIF |
  | `sticker` | Autocollant |
  | `location` | Position |
  | `venue` | Lieu |
  | `contact` | Contact |
  | `poll` | Sondage |
  | `dice` | Dé |
  | `unsupported` | Non pris en charge |

  Add `public function hasFile(): bool`, true for photo to sticker.
- `AttachmentStatus` cases and labels:

  | Value | Label |
  |---|---|
  | `pending` | En attente |
  | `stored` | Enregistré |
  | `too_large` | Trop volumineux |
  | `unsupported` | Non pris en charge |
  | `failed` | Échec |

  docs/04 defines the set once. Only `pending` is written here.

**TelegramContent:**
- `type()`: if `text` is a string → `Text`. Otherwise the first key present among `animation, photo, video, video_note, voice, audio, document, sticker, venue, location, contact, poll, dice` gives the type, else `Unsupported`. Animation comes before document and venue before location (Q40 §1).
- `content()`: the string `text` ?? the string `caption` ?? null.
- `file()`: for a `hasFile()` type, take the object under that key. For `photo`, take the element with the largest `width*height` (the later one on a tie). Require a string `file_id`, otherwise return null and create no attachment. Return `['telegram_file_id' => …, 'original_name' => file_name|null, 'mime_type' => mime_type|null, 'size' => int file_size|null]`; only string or int values are kept.

**Schema** (a new migration; never edit 2.2's):
- `attachments` columns:
  - `id`
  - `message_id`: FK `messages`, `restrictOnDelete`, indexed
  - `telegram_file_id`: `text`, nullable
  - `storage_path`: `string`, nullable
  - `original_name`: `text`, nullable (no length failure)
  - `mime_type`: `string`, nullable
  - `size`: `bigInteger`, nullable
  - `status`: `string`, default `pending`
  - `timestampsTz`
- Model: `$hidden = ['telegram_file_id','storage_path']`, cast `status` → `AttachmentStatus`, `belongsTo(Message)`.

**Edit** -- `RecordEditedMessage::handle(TelegramBot $bot, TelegramChat $chat, TelegramParticipant $sender, array $message, ?string $rawJson, ?int $threadId): void`. Call it inside the job transaction; `$message` = `edited_message`, already validated.
1. Look up `Message` by (`telegram_chat_id` = `$chat->id`, `telegram_message_id`) with `lockForUpdate()`.
2. Not found → `RecordIncomingMessage::handle(..., $rawJson, $threadId, editedAt: $editDate)` (Q35; R25/R27 and the event come for free).
3. Found and `edited_at` not null and `$editDate` < `edited_at` → return.
4. Otherwise update only `content` (`TelegramContent::content`) and `edited_at`. Never touch type, attachments, `telegram_date`, `raw_payload`, the conversation or the event.

**Job** -- `handleMessage($update, string $key, …)`:
- `$data = payload[$key]` and error messages `"{$key}.chat missing"` etc. The strings for `message` stay identical.
- For `edited_message`, also require an int `edit_date` (`MalformedUpdate("edited_message.edit_date missing")`).
- An edited service message (`TelegramMessage::isService`) → no effect; the update is marked `processed` through `inChatTransaction`.
- Otherwise keep the same steps (chat, participant, writer membership, quoted topic name), calling `RecordEditedMessage` instead of `RecordIncomingMessage` when `$key === 'edited_message'`.

**Fixtures:**
- Andry/private chat as in `private_text`; forum chat F as in `forum_text_livraisons`.
- update_id / message_id / date (Unix):
  - `private_photo_caption` 900000201/120/1766042400. `photo` holds 3 sizes:
    - `PHOTO-FILE-S`: 90×68, 1520
    - `PHOTO-FILE-M`: 320×240, 18240
    - `PHOTO-FILE-L`: 1280×960, 98112

    Each has `file_unique_id`. `caption` « Routeur abîmé ».
  - `private_document_pdf` …202/121/…460: `document` `{file_name "facture-2025-118.pdf", mime_type "application/pdf", file_id "DOC-FILE-ID", file_unique_id "DOC-UNIQ", file_size 48213}`.
  - `private_location` …203/122/…520: `location` `{latitude -18.8792, longitude 47.5079}`.
  - `private_contact` …204/123/…580: `contact` `{phone_number "+261340000000", first_name "Hery", user_id 5000000002}`.
  - `private_voice` …205/124/…640: `voice` `{duration 4, mime_type "audio/ogg", file_id "VOICE-FILE-ID", file_unique_id "VOICE-UNIQ", file_size 9120}`.
  - `private_animation` …206/125/…700: `animation` and `document`, both `{file_name "merci.mp4", mime_type "video/mp4", file_id "ANIM-FILE-ID", file_unique_id "ANIM-UNIQ", file_size 120400}` (the animation also has width, height and duration).
  - `private_photo_caption_edited` …207: `edited_message` of msg 120, date 1766042400, `edit_date` 1766042760, same photo, caption « Routeur abîmé à l'arrivée ».
  - `forum_text_livraisons_edited` …208: `edited_message` copy of `forum_text_livraisons` msg 14, `edit_date` 1766042820, text « Le colis est parti ce matin, livraison demain. ».
- Vary fixtures inside tests (`receiveTelegramUpdate` tweak) rather than adding near-duplicate files. Never hard-code internal ids.

## Verification

**Commands** (all `docker compose exec -T app …`):
- `vendor/bin/pest` -- expected: all green on PostgreSQL `sav_test`, no stray HTTP request
- `vendor/bin/pint --test` -- expected: clean
- `vendor/bin/phpstan analyse --no-progress` -- expected: no errors
- `npx eslint .` -- expected: clean
- `npx vue-tsc --noEmit` -- expected: clean
- `npm run build` -- expected: build OK
- `php artisan enums:export && git diff --exit-code resources/js/types/enums.generated.ts` -- expected: exit 0 once the regenerated file is committed
- `git diff --exit-code 5cdc5ddf3f274b0cd65a003ccf7bb5284b357b61 -- app/Domain/Telegram/Actions app/Domain/Telegram/TelegramClient.php app/Domain/Conversations app/Http/Controllers/Webhooks routes bootstrap/app.php app/Console/Commands/TelegramPollCommand.php database/migrations/2026_12_18_100000_create_telegram_inbound_tables.php database/migrations/2026_12_18_200000_create_telegram_chat_members_and_topic_name.php .github/workflows/ci.yml app/Domain/Identity/RolePermissions.php` -- expected: unchanged

**Manual checks:**
- Q07 recipe with the owner's test bot (`telegram:poll {id}` + `queue-telegram`): edit a sent message, then send a captioned photo. Expect one message with the new text, and a photo message whose attachment is `pending`. This needs the owner's bot; record it as not run if the bot is unavailable.

## Auto Run Result

Status: built

- Verification (Docker, run by the orchestrator, twice: before and after the review patches): Pest 687 passed (3377 assertions, PostgreSQL `sav_test`, no stray HTTP), Pint, Larastan level 7, ESLint, vue-tsc and `npm run build` clean; `enums:export` exit 0 and the generated file matches the PHP enums.
- Review: Quick lens (Opus), 7 findings, no high severity, all patched (see Review Triage Log); one round of fixes.
- End-to-end local check (dev DB, real webhook, no Telegram call, data removed afterwards): a captioned photo created one `photo` message with one `pending` attachment; its edit replaced the caption and set `edited_at`; the same edit posted twice was stored once (3 processed updates for 4 posts); an edit whose original was unknown, in a forum topic, was stored as a new incoming message with its edit date in its own conversation. No file id or message text appeared in the logs.
- NOT run: the manual recipe with the project owner's test bot and forum group (Q07) — it needs their bot token and group.
- Open decisions: Q40 is « À confirmer » in docs/07 (with Q34, Q36–Q39 from earlier stories); code and docs/01–06 follow its recommendation.
