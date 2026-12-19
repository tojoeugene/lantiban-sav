---
title: "L'agent joint un fichier à sa réponse, dans les limites de taille et de type"
type: feature
ticket: '5'
created: '2026-12-19'
status: built
baseline_revision: '794ceb532f79cafed8b2e425ff1f0d4018860811'
route: full
route_source: auto
risk: high
review: quick
review_source: pinned
lenses_ran: [quick]
review_loop_iteration: 1
followup_review_recommended: false
context:
  - _bmad-output/initiative-sav-v1/tickets/epic-conversations/tickets/story-l-agent-joint-un-fichier-a-sa-reponse-dans-les-limites-de-ta.md
  - _bmad-output/initiative-sav-v1/tickets/epic-conversations/tickets/story-les-fichiers-recus-s-affichent-dans-le-fil-et-se-telechargen-plan.md
  - _bmad-output/initiative-sav-v1/ux-system-sav/DESIGN.md
  - _bmad-output/initiative-sav-v1/ux-system-sav/EXPERIENCE.md
  - _bmad-output/initiative-sav-v1/ux-system-sav/mockups/prototype/index.html
  - _bmad-output/initiative-sav-v1/arch-spine-sav/arch-spine-sav.md
  - docs/07-questions-ouvertes.md
  - AGENTS.md
warnings: [oversized]
deferred: []
---

<intent-contract>

## Intent

**Traces:** E03-REQ-50, E03-REQ-51, E03-REQ-52, E03-REQ-53, E03-REQ-54, E03-REQ-55, E03-REQ-56, INV-1, INV-2, INV-3, INV-4, INV-6

**Problem:** The composer sends text only. There is no « Joindre », no upload validation, no `sendPhoto`/`sendDocument` in `TelegramClient`, and `SendNextReply` always calls `sendMessage`. Docs did not fix the exact sniffed types, the photo byte/dimension limits, upload limits, file-missing handling or the composer texts: written as **Q48** (« À confirmer ») and carried into docs/01–06.

**Approach:** One vertical slice through the existing reply path.
- `ReplyRequest` validates one file (size, then type sniffed by `finfo` via the new `OutgoingFile`), caption ≤ 1 024, before anything is stored.
- `ReplyToConversation` writes the file to the private disk `attachments`, then in one transaction creates the `pending` reply (type `photo` or `document`) and its `stored` attachment; on failure the file is deleted. Same `SendPendingMessages::dispatchFor`.
- `SendNextReply` opens the file **before** claiming, then calls `sendPhoto`/`sendDocument` (multipart, caption, topic, quote), and on success stores `telegram_file_id`. A missing file fails with the new `SendFailure::FileMissing`, no call.
- `NoteRequest` refuses any file. The thread already renders `AttachmentCard` for every message.

## Boundaries & Constraints

**Always:**
- **INV-1:** the reply route keeps `can:messages.reply` + `ReplyRequest::authorize()` (policy `reply` + perimeter, 403/404) — `authorize()` runs before validation, so an unauthorised upload is never inspected or stored. Download of a sent file goes through the unchanged `AttachmentController` / `Attachment::visibleTo`. No role name in `app/`.
- **INV-2:** a note never carries a file; `AddInternalNote` and the two lists of `tests/Arch/OutboundQueueTest.php` are unchanged.
- **INV-3 / R10:** reply stays `pending` until Telegram answers; `send_attempted_at` is set by the existing claim before the call; a resumed attempt is « Envoi incertain »; same 5/30/120 s retries, 429 handling and « Réessayer ». The file is opened before the claim, so a disk error never leaves an attempt marked.
- **INV-4:** token, Bot API URL, file bytes, file name, caption and Telegram `file_id` never appear in logs, exceptions, `failed_jobs`, `error_message` or HTTP responses. `TelegramClient` keeps `#[\SensitiveParameter]` and converts every transport `Throwable` to a `TelegramApiException` without previous. Logs carry internal ids only.
- **Security:** size checked by the validator before any disk write; type = `finfo` on the uploaded content, never `getClientMimeType()`, `getClientOriginalExtension()` or `guessExtension()`; stored as `{Y}/{m}/{uuid}` with no extension; the name sent to Telegram and offered on download is `Attachment::downloadName()` (existing sanitiser).
- **INV-6:** Pest on PostgreSQL `sav_test`, `Http::preventStrayRequests()`, `Storage::fake('attachments')`, fake Telegram + fixtures only.
- UI texts in French, exactly as Q48 §10; limit number from `Attachment::maxSizeMb()`.

**Never:**
- Several files per reply, a file on a note, `sendVideo`/`sendAudio`/`sendVoice`/`sendAnimation`, sending by URL or by reused `file_id`, image resizing/conversion, a new package (no `@vue/test-utils`), a public disk or signed URL.
- Live refresh of the thread or statuses: story 3.6 (ref 3.6).
- Do not change: `AttachmentController`, `Attachment::visibleTo`, `FetchAttachment`, `FetchTelegramAttachment`, the fetch backfill command, the `AttachmentStatus`/`MessageType` cases, `RetryReply`, `SendThrottle`, `ci.yml`, the outbound arch lists.

## I/O & Edge-Case Matrix

Setup: `Storage::fake('attachments')`; « post » = `storeReply($c, [...])` (multipart); « job » = `runSendJob($chatId)`; files from `uploadedFixture()` (see Tasks); dataset `reply roles`.

| ID | Scenario | Input / State | Expected Output / Behavior | Error Handling |
|----|----------|--------------|---------------------------|----------------|
| E03-REQ-50 | **Tracer** PDF + caption | `Queue::fake()`; post `content` « Voici la facture », `file` `facture.pdf` | 302. One outgoing `pending` message, type `document`, content = caption; one attachment `stored`, `storage_path` `^\d{4}/\d{2}/[0-9a-f-]{36}$`, disk bytes = fixture, `mime_type` `application/pdf`, `original_name` `facture.pdf`, `telegram_file_id` null; `SendPendingMessages` pushed once on `telegram-outbound` | — |
| E03-REQ-50 | Sent | Same, then job with `fakeTelegram(['sendDocument' => 'sendDocument.ok'])` | One multipart POST `/sendDocument`: `chat_id`, `caption` « Voici la facture », `disable_content_type_detection` `true`, body contains the bytes and `filename="facture.pdf"`. Message `sent`, `telegram_message_id` 558; attachment `telegram_file_id` `OUT-DOC-1` | — |
| E03-REQ-50 | File only | Post `file` `pixel.png`, no `content` | Stored with content null; `sendPhoto` request has no `caption` field | — |
| E03-REQ-50 | Topic + quote | Topic conversation; `reply_to` a quotable message | Request has `message_thread_id` and `reply_parameters` (JSON string with `message_id`, `allow_sending_without_reply`) | — |
| E03-REQ-50 | Order | Text reply then file reply, same chat | `sendMessage` then `sendDocument` | — |
| E03-REQ-50, R10 | 500 ×4, then retry | `sendDocument` → `sendMessage.server_error` always; jobs as in `SendPendingMessagesTest` | 4 requests, then `failed` `unreachable`; file still on disk; `RetryReply` → 5th request with the same bytes | — |
| R10 | Uncertain | (a) transport throws `ConnectionException('cURL error 28: Operation timed out after 60000 ms')`; (b) message already has `send_attempted_at` | (a) one request, `failed` `uncertain`; (b) `Http::assertNothingSent()`, `failed` `uncertain` | No resend |
| Q48 §6 | Telegram refuses | `sendDocument.bad_request` | `failed` `refused`, `sendError` « Telegram a refusé l'envoi : … »; file kept; retry resends | — |
| Q48 §6 | File missing | Delete the disk file, run job | `Http::assertNothingSent()`; `failed`, `send_failure` `file_missing`, `send_attempted_at` null; thread `sendError` « Le fichier joint est introuvable. Joignez-le à une nouvelle réponse. » | — |
| E03-REQ-51 | Too big | `UploadedFile::fake()->create('big.pdf', 21 * 1024)`; and `max_size_mb` 1 with a 1 048 577-byte PDF | Error `file` « Le fichier dépasse 20 Mo. » (resp. « 1 Mo »); no message, no attachment, `allFiles()` `[]`, no job | 302 back |
| E03-REQ-51 | Exactly at limit | `max_size_mb` 1, PDF of 1 048 576 bytes | Accepted | — |
| E03-REQ-52 | Type by content | `programme.exe` uploaded as `facture.pdf` (client type `application/pdf`); `page.html` as `photo.jpg`; `dessin.svg`; empty file; plain ZIP named `devis.docx` | « Ce type de fichier n'est pas accepté. »; nothing stored | 302 back |
| E03-REQ-52 | Allowed | `facture.pdf`, `pixel.png`, `photo.jpg`, `devis.docx`, `notes.txt` (any client name) | Accepted; `mime_type` = sniffed type | — |
| E03-REQ-53 | Two files | `file` = `[a, b]`; and `file` + `other` file | « Joignez un seul fichier. »; nothing stored | 302 back |
| E03-REQ-53 | Caption length | PDF + 1 025 chars; PDF + 1 024 chars; text only 4 096 chars | Refused « La légende ne doit pas dépasser 1 024 caractères. »; accepted; accepted | — |
| E03-REQ-54 | Rights | Stored sent PDF; `attachments.download` as team agent / other-team agent | 200 with bytes / 404 | — |
| E03-REQ-54 | Thread props | After store | The message has `type` `document`, one attachment `{status: stored, name, mimeType, size, previewable: false, notice: null}`; PNG → `type` `photo`, `previewable` true | — |
| E03-REQ-55 | Photo or document | `photo.jpg` padded to 3 MB; `pixel.png` padded to 12 MB; PNG header 1×30 px; `devis.docx`; GIF | `sendPhoto`; `sendDocument`; `sendDocument`; `sendDocument`; `sendDocument`. Photo `telegram_file_id` = largest size `OUT-PHOTO-L` | — |
| E03-REQ-56 | Note with file | Post note route with `content` + `file` | Error `file` « Une note ne peut pas porter de fichier. »; no message; `Queue::assertNothingPushed()`; `Http::assertNothingSent()` | 302 back |
| INV-1 | R17 | Dataset `reply roles` posting a PDF | 302 ×allowed with a stored file; 403/404 rows store nothing and leave `allFiles()` `[]` | — |
| INV-1 | Rollback | Activity logger throws (pattern of `ReplyTest` « rolls back… ») | No message, no attachment, disk empty | 500 |
| INV-4 | Nothing leaks | Token `7100000003:TEST-upload-secret`, file bytes containing `SECRET-FILE-BYTES`, name `nom-secret.pdf`, caption `Légende secrète`; run 500 ×4 and the timeout case; `Event::listen(MessageLogged)` | Logs, `failed_jobs`, `messages.error_message`, `activity_logs.details` contain none of: token, `api.telegram.org`, `SECRET-FILE-BYTES`, `nom-secret`, `Légende secrète`, `OUT-DOC-1` | — |

</intent-contract>

## Code Map

- `app/Http/Requests/Conversations/ReplyRequest.php` -- rules/messages to extend; `authorize()` + `conversation()` unchanged.
- `app/Http/Requests/Conversations/NoteRequest.php` -- add the file refusal.
- `app/Http/Controllers/ReplyController.php:24` -- `store` passes the content; add the `OutgoingFile`.
- `app/Domain/Messages/Actions/ReplyToConversation.php` -- transaction to extend; keep `dispatchFor` after commit.
- `app/Domain/Messages/Actions/SendNextReply.php:44-110` -- head query (add `attachments` to `with`), claim, `sendMessage` call, success update. `fail()`/`handleFailure()` reused as is.
- `app/Jobs/Telegram/SendPendingMessages.php` -- `$timeout` 30 → 80, `Cache::lock(..., 60)` → 90. Nothing else.
- `app/Domain/Messages/Enums/SendFailure.php` -- add `FileMissing`.
- `app/Domain/Telegram/TelegramClient.php` -- `call()` and `sendMessage()` patterns; add `sendPhoto`, `sendDocument`.
- `app/Domain/Messages/Models/Attachment.php` -- reuse `maxSizeMb()`, `maxBytes()`, `downloadName()`; no change.
- `app/Http/Presenters/Conversations/MessagePresenter.php` -- already presents attachments of any message; no change expected.
- `app/Http/Controllers/ConversationController.php:67` -- detail render; add the `attachmentRules` prop.
- `resources/js/components/conversations/ReplyComposer.vue`, `ConversationThread.vue:275`, `resources/js/lib/{composer,attachments}.ts` (+ `.test.ts`), `resources/js/types/conversations.ts`.
- `docker/app/php.ini` -- upload limits.
- Tests to copy: `tests/Feature/Conversations/ReplyTest.php`, `tests/Feature/Telegram/SendPendingMessagesTest.php`, `OutboundLogSafetyTest.php`, `TelegramClientTest.php`, `tests/Pest.php` (`fakeTelegram`, `runSendJob`, `storeReply`, `storedAttachment`, dataset `reply roles`), fixtures `tests/Fixtures/files/{pixel.png,facture.pdf,page.html,dessin.svg}`.
- Mockup (read only): `ux-system-sav/mockups/prototype/app.js:320` (« Joindre », title « 20 Mo maximum », `clip` icon).

## Tasks & Acceptance

**Execution:**
- [x] `app/Domain/Messages/OutgoingFile.php` (new) -- per Design Notes « OutgoingFile » -- E03-REQ-52/55.
- [x] `app/Http/Requests/Conversations/ReplyRequest.php` -- per « Validation »; expose `outgoingFile(): ?OutgoingFile` -- E03-REQ-51/52/53.
- [x] `app/Http/Controllers/ReplyController.php`, `app/Domain/Messages/Actions/ReplyToConversation.php` -- per « Store » -- E03-REQ-50/54.
- [x] `app/Domain/Telegram/TelegramClient.php` -- per « Client » -- E03-REQ-55, INV-4.
- [x] `app/Domain/Messages/Enums/SendFailure.php`, `SendNextReply.php`, `app/Jobs/Telegram/SendPendingMessages.php` -- per « Send ». **Tracer bullet:** OutgoingFile, request, store, client `sendDocument`, send path; prove the « Tracer » and « Sent » rows before the rest -- E03-REQ-50/54, INV-3.
- [x] `app/Http/Requests/Conversations/NoteRequest.php` -- `'file' => ['prohibited']` + `after()` refusing any `allFiles()`, message « Une note ne peut pas porter de fichier. » -- E03-REQ-56, INV-2.
- [x] `docker/app/php.ini` -- `upload_max_filesize = 25M`, `post_max_size = 25M`, with a French comment (Q48 §2) -- E03-REQ-51.
- [x] `app/Http/Controllers/ConversationController.php`, `resources/js/types/conversations.ts`, `ConversationThread.vue` -- prop `attachmentRules: {maxSizeMb: int, accept: string}` on the detail page only, passed to the composer -- E03-REQ-50.
- [x] `resources/js/lib/attachments.ts` + test, `resources/js/lib/composer.ts` + test, `ReplyComposer.vue` -- per « UI » -- E03-REQ-50/51/56.
- [x] Fixtures and helpers -- per « Fixtures »:
  - `tests/Fixtures/files/{photo.jpg,devis.docx,programme.exe,notes.txt,archive.zip,anim.gif}`;
  - `tests/Fixtures/telegram/api/{sendPhoto.ok,sendDocument.ok,sendDocument.bad_request}.json`;
  - `tests/Pest.php`: `uploadedFixture(string $fixture, ?string $as = null, int $padTo = 0): UploadedFile`, `pngOfSize(int $w, int $h): string`.
- [x] Tests, one per matrix row and AC:
  - `tests/Feature/Conversations/ReplyAttachmentTest.php` (store, validation, R17, rollback, queue down, props, download);
  - `tests/Feature/Telegram/SendAttachmentTest.php` (send, photo/document, retries, uncertain, refused, file missing, order, topic/quote);
  - `tests/Feature/Attachments/OutgoingFileTest.php` (dataset of contents → accepted, sniffed mime, send-as);
  - additions to `NoteTest`, `OutboundLogSafetyTest`, `TelegramClientTest` (multipart fields, file id extraction, invalid response, transport error with the URL → no URL/token in the exception);
  - `tests/Arch/AttachmentsTest.php`: AC below.

**Acceptance Criteria:**
- INV-4: WHEN `vendor/bin/pest tests/Arch` runs, `getClientMimeType`, `getClientOriginalExtension` and `guessExtension` shall not appear in `app/`; `api.telegram.org` shall appear only in `TelegramClient.php`; the `OutboundQueueTest` lists shall be unchanged.
- E03-REQ-50: WHILE the « Répondre sur Telegram » tab is active, the composer shall show a « Joindre » button and the visible text « 20 Mo maximum »; choosing a file shall show its name, its size (`formatFileSize`) and « Retirer le fichier » (manual check).
- E03-REQ-51: WHEN a file over the limit is chosen, the composer shall show « Le fichier dépasse 20 Mo. » under the field and keep no file (Vitest on `attachmentSizeError`; manual check).
- E03-REQ-56: WHILE the « Note interne » tab is active, « Joindre » shall be absent (Vitest on `composerAllowsAttachment('note') === false`; manual check).
- E03-REQ-54: WHEN a sent PDF or PNG is in the thread, it shall render as a card or preview with « Télécharger », exactly like a received file (manual check).
- E03-REQ-51: WHEN `docker compose exec app php -r 'echo ini_get("upload_max_filesize"), " ", ini_get("post_max_size");'` runs after a rebuild, it shall print `25M 25M`.
- INV-6: WHEN `vendor/bin/pest` runs in the `app` container, the whole suite shall pass on PostgreSQL with no stray request, 3.1–3.4 tests included.

## Implementation Notes

- Code: `OutgoingFile` (new), `ReplyRequest` (rules, `after()`, `outgoingFile()`), `NoteRequest` (`prohibited` + `after()`), `ReplyController`, `ReplyToConversation` (file written first, deleted if the transaction throws), `TelegramClient` (`sendPhoto`, `sendDocument`, `sendFile`, `call()` with `$upload`, final `catch (Throwable)`), `SendFailure::FileMissing`, `SendNextReply` (stream opened before the claim, `match` on the call only, `file_id` saved in the success transaction), `SendPendingMessages` (timeout 80, lock 90), `ConversationController` (`attachmentRules` on the detail page), `docker/app/php.ini` (25M ×2; image rebuild left to the orchestrator).
- UI: `lib/attachments.ts` (`attachmentSizeError`, `attachmentLimitLabel`), `lib/composer.ts` (`composerAllowsAttachment`), `ReplyComposer.vue` (hidden input, « Joindre », chip, « Retirer le fichier », local `fileError`), props `attachmentRules` through `Index.vue` and `ConversationThread.vue`.
- Tests: new `ReplyAttachmentTest`, `SendAttachmentTest`, `OutgoingFileTest`; additions to `NoteTest`, `OutboundLogSafetyTest`, `TelegramClientTest`, `tests/Arch/AttachmentsTest.php`; fixtures and `uploadedFixture`, `pngOfSize`, `captureUploads` in `tests/Pest.php`.
- Deviation from the plan text: a multipart `Http\Client\Request` exposes its parts as a list (`data()` is not a field map) and its file stream is closed after the call, so « `$request['caption']` » and `$request->body()` cannot be read in assertions. A `captureUploads()` helper (a recording `Http::fake` callback registered before `fakeTelegram`) reads fields, filename and body during the call instead. The `max` rule on `content` and the `file.max` text are computed per request, as planned.
- The `Fixtures` check confirmed: `devis.docx` is sniffed as the OOXML Word type, no stop needed.
- Review patches: `TelegramClient::call()` turns `StrayRequestException` into a `LogicException('Stray Telegram request')` before the catch-all; `OutgoingFile::safeName()` gives the sent and stored name an extension from the sniffed type (extra accepted: `csv` for `text/plain`, `doc`/`xls`/`ppt` for `application/vnd.ms-office`); `ReplyToConversation` rethrows a `QueryException` as the binding-free `ReplyNotStored` and a failed file deletion no longer hides the original error; the log-safety test now covers an accepted `sendDocument.ok` send; `MessagePresenter` adds `retryable` (false for `file_missing`) and `MessageBubble` hides « Réessayer » accordingly (`RetryReply` unchanged); `ReplyComposer` returns focus to « Joindre » after « Retirer le fichier » and uses the real mode for `composerAllowsAttachment` (the file error already renders through `InputError`, which has `role="alert"`); test temp files are removed after each test (`tempFile()` in `tests/Pest.php`); new 429 test for `sendDocument` and `sendPhoto`.
- Not run here: the full Pest suite and the `php.ini` check after rebuild (orchestrator).
## Plan Change Log

## Review Triage Log

Quick lens (Opus, security), loop 1: 0 blockers.

| # | Finding | Decision |
|---|---------|----------|
| 1 | `call()` catch-all swallowed `StrayRequestException` | Patched: `LogicException`, test added |
| 2 | Client name kept: `facture.vbs` could reach a customer | Patched: extension from sniffed type; Q48 §4 « À confirmer » updated |
| 3 | Log-safety test could not fail (no accepted send) | Patched: real `sendDocument.ok` run |
| 4 | `QueryException` bindings (name, caption) could reach logs | Patched: `ReplyNotStored`, no bindings |
| N1 | Failing `delete()` hid the original exception | Patched |
| N2 | `queue-telegram` blocked by a 60 s upload | Deferred to Lot 6 |
| N3 | « Réessayer » offered after `file_missing` | Patched (UI only) |
| N4 | `composerAllowsAttachment('reply')` constant | Patched (real mode); focus back to « Joindre » |
| N5 | File error not announced | No change: `InputError` already `role="alert"` |
| N6 | Misleading message for a non-file `file` value | Skipped (harmless, forged request) |
| N7 | Temp fixtures never deleted | Patched: `tempFile()` + global `afterEach` |
| N8 | No 429 test on `sendDocument`/`sendPhoto` | Patched: test added |
## Design Notes

**OutgoingFile** (`final readonly class`, domain value object; the only place that knows the sendable types):
- Constants: `MIME_TYPES` (exact list of Q48 §3), `PHOTO_MIME_TYPES = ['image/jpeg','image/png','image/webp']`, `PHOTO_MAX_BYTES = 10_000_000`, `PHOTO_MAX_DIMENSION_SUM = 10_000`, `PHOTO_MAX_RATIO = 20`, `CAPTION_MAX = 1024`, `ACCEPT_EXTENSIONS` (`.jpg,.jpeg,.png,.webp,.gif,.pdf,.doc,.docx,.xls,.xlsx,.ppt,.pptx,.odt,.ods,.odp,.txt,.csv,.mp3,.m4a,.ogg,.oga,.mp4,.mov`).
- Properties: `path` (temp real path), `originalName`, `mimeType`, `size`, `messageType` (`Photo`|`Document`).
- `static inspect(UploadedFile $f): ?self`: `$mime = (new finfo(FILEINFO_MIME_TYPE))->file($f->getRealPath())`; `null` unless `in_array($mime, MIME_TYPES, true)`. `size = filesize(realPath)`. Photo when mime ∈ photo types, `size <= PHOTO_MAX_BYTES`, and `@getimagesize()` gives w, h > 0 with `w + h <= 10 000` and `max/min <= 20`; else Document. `originalName` = client name after `str_replace('\\','/')` + last segment, `mb_substr(…, 0, 255)` (output sanitising stays in `downloadName()`).
- `static acceptAttribute(): string` = `implode(',', ACCEPT_EXTENSIONS)` — a picker hint only.

**Validation** (`ReplyRequest`):
```php
'content' => ['nullable', 'string', 'required_without:file', 'max:'.($this->hasFile('file') ? OutgoingFile::CAPTION_MAX : 4096)],
'file'    => ['nullable', 'file', 'max:'.(Attachment::maxSizeMb() * 1024)],
```
- Messages: `content.required_without` « Saisissez une réponse. »; `content.max` « La légende ne doit pas dépasser 1 024 caractères. » when a file is present, else the existing 4 096 text; `file.file` « Joignez un seul fichier. »; `file.max` « Le fichier dépasse {n} Mo. »; `file.uploaded` « Le fichier n'a pas pu être reçu. Réessayez. ».
- `after()`: if `count(Arr::flatten($this->allFiles())) > 1` → `file` « Joignez un seul fichier. »; elseif no `file` error yet and a valid file → `$this->outgoing = OutgoingFile::inspect(...)`, `null` → `file` « Ce type de fichier n'est pas accepté. ». Size is thus checked before `finfo` and before any write.
- Above 25 Mo PHP/Laravel answer 413 (`PostTooLargeException`) and nothing is stored (Q48 §2); no custom handler.

**Store** (`ReplyToConversation::handle(User, Conversation, ?string $content, ?Message $replyTo, ?OutgoingFile $file = null)`):
1. Empty content → `null`. If `$file`: `$path = now('UTC')->format('Y/m').'/'.Str::uuid()`; `writeStream($path, fopen($file->path, 'rb'))` (close in `finally`).
2. `try { DB::transaction(...) } catch (Throwable $e) { if ($path) $disk->delete($path); throw $e; }`. Inside: message with `message_type` = `$file?->messageType ?? Text`; then, with a file, `Attachment::forceCreate([message_id, storage_path, original_name, mime_type, size, status => Stored])`; conversation update and `message.sent` unchanged (no file data in `details`).
3. `SendPendingMessages::dispatchFor($message)` unchanged (queue down → `unreachable`, file kept for « Réessayer »).
- No `AttachmentStored` event for outgoing files: the message itself is the news (3.6).

**Client** (`TelegramClient`):
- `sendPhoto(token, chatId, $stream, filename, ?caption, ?threadId, ?replyTo)` and `sendDocument(...)` → `array{message_id: int, date: int, file_id: string|null}`, both through a private `sendFile($method, $field, …)`.
- Multipart params are flat strings: `chat_id`, `caption` (only if non-empty), `message_thread_id`, `reply_parameters` = `json_encode(['message_id' => …, 'allow_sending_without_reply' => true])`, and for documents `disable_content_type_detection` = `'true'`. Laravel turns array values of a multipart body into part definitions, so never pass arrays.
- Extend `call()` with `?array $upload = null` (`field`, `contents` resource, `filename`) and use `->attach(...)` when set; uploads use `$httpTimeout = 60`. Add a final `catch (Throwable)` → `TelegramApiException($method, null, 'connection failed')` (uncertain), so no transport message (URL, token) escapes.
- Invalid `message_id`/`date` → `'invalid response'` like `sendMessage`. `file_id`: photo → element of `result.photo` with the largest `width*height` (tie: last); document → first string among `result.document|animation|video|audio.file_id`; else null (not an error).

**Send** (`SendNextReply::handle`), after the throttle wait and the existing « already attempted → uncertain » branch:
```php
$attachment = $head->attachments->first();
$stream = null;
if ($head->message_type !== MessageType::Text) {
    $stream = $attachment?->storage_path !== null ? $this->openStored($attachment->storage_path) : null; // readStream, null on missing/throw
    if ($stream === null) { $this->fail($head, SendFailure::FileMissing, null, null); return 0; }
}
try { /* token, claim (unchanged), then match type: Photo → sendPhoto, Document → sendDocument, Text → sendMessage */ }
finally { if (is_resource($stream)) fclose($stream); }
```
- Filename = `$attachment->downloadName()`; caption = `$head->content`.
- Success: one `DB::transaction` with the existing guarded message update plus `Attachment::whereKey($attachment->id)->update(['telegram_file_id' => $sent['file_id'], 'updated_at' => now()])` when `file_id` is not null. Then `forget` + `MessageSent` as today.
- `SendFailure::FileMissing` (`file_missing`), notice « Le fichier joint est introuvable. Joignez-le à une nouvelle réponse. ». Not exported to TS.
- `SendPendingMessages`: `$timeout = 80` (< Redis `retry_after` 90), lock 90 s — a 60 s upload must not outlive the chat lock. Update the class comment.
- **Repetition:** the three send branches share claim, failure and success code; keep one `match` on the call only, do not fork `handle()`.

**UI**:
- `lib/attachments.ts`: `attachmentSizeError(size: number, maxSizeMb: number): string | null` (`size > maxSizeMb * 1_048_576` → `Le fichier dépasse ${maxSizeMb} Mo.`), `attachmentLimitLabel(maxSizeMb)` → `${maxSizeMb} Mo maximum`. Vitest: 20 Mo exactly accepted, +1 byte refused, label.
- `lib/composer.ts`: `composerAllowsAttachment(mode: ComposerMode): boolean` (true only for `reply`). Vitest.
- `ReplyComposer.vue`: `replyForm` gains `file: File | null`. Hidden `<input type="file" class="sr-only" :accept="attachmentRules.accept" data-test="reply-file-input">` (no `multiple`). In the reply panel: `Button` variant outline « Joindre » (`Paperclip`, `data-test="attach-file"`) + muted `{{ attachmentLimitLabel }}`. On change: take `files[0]`; size error → local `fileError`, keep no file; else set `replyForm.file`. Reset the input value each time. Chip `data-test="composer-file"`: `Paperclip`, name, `formatFileSize`, `X` button `aria-label="Retirer le fichier"`. `<InputError :message="fileError ?? replyForm.errors.file" />`. Inertia sends `FormData` automatically when a `File` is present. `reset()` on success clears the file; a failed submit keeps it (Q48 §10). Nothing changes in the note panel.

**Fixtures** (write with `php -r` in the container; check `file --mime-type`, PHP `finfo` and `getimagesize`):
- `photo.jpg` = `base64_decode('/9j/4AAQSkZJRgABAQEASABIAAD/2wBDAP//////////////////////////////////////////////////////////////////////////////////////wgALCAABAAEBAREA/8QAFBABAAAAAAAAAAAAAAAAAAAAAP/aAAgBAQABPxA=')` — must give `image/jpeg` and `getimagesize` 1×1; if not, use any valid tiny JPEG.
- `devis.docx`: zip built with `ZipArchive`, entries in order `[Content_Types].xml`, `_rels/.rels`, `word/document.xml` (minimal XML). **Check PHP `finfo` returns `application/vnd.openxmlformats-officedocument.wordprocessingml.document`**; if it returns `application/zip`, stop and report (Q48 §3 would refuse real Word files).
- `archive.zip` (zip of `notes.txt`), `programme.exe` = `"MZ".str_repeat("\0", 126)`, `notes.txt` = `"Bonjour\n"`, `anim.gif` = minimal 1×1 GIF89a.
- Checked at planning time in the `app` container (PHP `finfo`): the JPEG above → `image/jpeg`, `getimagesize` 1×1; that 3-entry docx → the OOXML Word type; `"MZ"`+zeros → `application/x-dosexec`; empty → `application/x-empty`; GIF89a 1×1 → `image/gif`; a CSV → `text/plain` (accepted). `pngOfSize(1, 30)` = PNG signature + one `IHDR` chunk (`pack('NNCCCCC', $w, $h, 8, 6, 0, 0, 0)` + its `crc32`) → `image/png`, `getimagesize` 1×30.
- `.gitattributes` already marks `tests/Fixtures/files/** binary`.
- `sendDocument.ok`: `{"ok":true,"result":{"message_id":558,"date":1797600060,"chat":{…},"document":{"file_id":"OUT-DOC-1","file_unique_id":"U-DOC-1","file_name":"facture.pdf","mime_type":"application/pdf","file_size":<n>},"caption":"Voici la facture"}}`. `sendPhoto.ok`: `message_id` 557, `photo` `[{OUT-PHOTO-S, 90×90}, {OUT-PHOTO-L, 1280×1280}, {OUT-PHOTO-M, 320×320}]` (largest not last, to test the pick). `sendDocument.bad_request`: 400 « Bad Request: file must be non-empty ».
- Padding: `uploadedFixture('photo.jpg', padTo: 3 * 1_048_576)` appends `\0` bytes after the image (magic and dimensions unchanged). Read multipart fields in assertions with `$request['caption']`; check bytes with `str_contains($request->body(), $bytes)`.

## Verification

**Commands:**
- `docker compose build app && docker compose up -d` -- expected: services restart with the new `php.ini`; `docker compose restart queue-telegram` after PHP changes.
- `docker compose exec -T app php -r 'echo ini_get("upload_max_filesize"), " ", ini_get("post_max_size");'` -- expected: `25M 25M`.
- `docker compose exec -T app vendor/bin/pest tests/Feature/Conversations tests/Feature/Telegram tests/Feature/Attachments tests/Arch` -- expected: all green.
- `docker compose exec -T app vendor/bin/pest` -- expected: full suite green on `sav_test`.
- `docker compose exec -T app npm test` -- expected: `attachments.test.ts`, `composer.test.ts` and the rest pass.
- `docker compose exec -T app vendor/bin/pint --test` -- expected: no diff.
- `docker compose exec -T app vendor/bin/phpstan analyse --no-progress` -- expected: 0 errors.
- `docker compose exec -T app npx eslint .` / `npx vue-tsc --noEmit` / `npm run build` -- expected: clean.
- `docker compose exec -T app php artisan enums:export && git diff --exit-code resources/js/types/enums.generated.ts` -- expected: no diff (`SendFailure` is not exported).

**Manual checks (if no CLI):**
- Composer: « Joindre » and « 20 Mo maximum » visible in the reply tab, absent in the note tab; a 21 Mo file shows « Le fichier dépasse 20 Mo. » at once; a `.exe` renamed `.pdf` gives « Ce type de fichier n'est pas accepté. » after submit, with the text kept.
- With the test bot (Q07) and `telegram:poll`: send a PDF with a caption and a JPEG without text. They arrive in Telegram as document (with caption) and photo; the thread shows « Envoyé », a card and a preview, both downloadable. `docker compose logs queue-telegram` shows no token, file name or caption.

## Auto Run Result
Status: built

- Route `full`, risk `high` (raised from medium by the planner), review `quick` (Opus, security lens), 1 loop: 0 blockers, 4 should-fix + 9 nits, 9 patched (see Review Triage Log). Deferred: queue-telegram upload blocking inbound updates (Lot 6), `ReplyRequest` wording.
- Verification: Pest 1084 passed (5515 assertions), `npm test` 44, Pint 232 files, phpstan 0, eslint/vue-tsc/build/enums clean, no token pattern in code, tests or docs. `docker compose build app` needed once (`php.ini` upload limits 25M).
- Real bot (manual dev check): a reply with a PDF and a caption sent from the composer to the test group: `send_status = sent`, type `document`, Telegram id stored, shown in the thread with « Envoyé », name, size, download link; no token, file name or caption in logs.
- Review decision (Q48 §4, « À confirmer »): the name sent carries the extension of the sniffed type (`facture.vbs` as text → `facture.txt`), plus `csv`, `doc`, `xls`, `ppt` additions.
- Not browser-tested: photo send (`sendPhoto`), refusal messages, « Retirer le fichier » (covered by Pest/Vitest).
- « À confirmer »: Q48.
