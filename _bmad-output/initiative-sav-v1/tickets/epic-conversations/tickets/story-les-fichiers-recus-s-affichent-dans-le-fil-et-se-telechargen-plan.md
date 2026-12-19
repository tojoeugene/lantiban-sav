---
title: "Les fichiers reçus s'affichent dans le fil et se téléchargent seulement par les utilisateurs autorisés"
type: feature
ticket: '4'
created: '2026-12-19'
status: built
baseline_revision: dce923bc34e63ff9e78dd9fc9cc97e4c3b525928
route: full
route_source: auto
risk: high
review: quick
review_source: pinned
lenses_ran: [quick]
review_loop_iteration: 1
followup_review_recommended: false
context:
  - _bmad-output/initiative-sav-v1/tickets/epic-conversations/tickets/story-les-fichiers-recus-s-affichent-dans-le-fil-et-se-telechargen.md
  - _bmad-output/initiative-sav-v1/ux-system-sav/DESIGN.md
  - _bmad-output/initiative-sav-v1/ux-system-sav/EXPERIENCE.md
  - _bmad-output/initiative-sav-v1/ux-system-sav/mockups/prototype/index.html
  - _bmad-output/initiative-sav-v1/arch-spine-sav/arch-spine-sav.md
  - docs/04-donnees-et-relations.md
  - docs/07-questions-ouvertes.md
  - AGENTS.md
warnings: [oversized]
deferred: []
---

<intent-contract>

## Intent

**Traces:** E03-REQ-43, E03-REQ-44, E03-REQ-45, E03-REQ-46, E03-REQ-47, E03-REQ-48, E03-REQ-49, INV-1, INV-4, INV-6

**Problem:** Lot 2 stores each received file as a `pending` attachment holding only a Telegram reference (Q40). Nothing downloads it. The thread shows « Récupération du fichier… » forever. There is no private disk, no download route, no `Attachment::visibleTo`, no `getFile` in `TelegramClient`, and no `queue-default` worker in Compose.

**Approach:** One vertical slice.
- After the reception transaction commits, `RecordIncomingMessage` dispatches `FetchTelegramAttachment(attachmentId)` on the `default` queue.
- The job runs the `FetchAttachment` action. It checks the size, calls `getFile`, then streams the file from Telegram with a byte cap into a temp stream. It writes the file to the private disk `attachments` under `{yyyy}/{mm}/{uuid}`, reads the MIME type from the content, and claims the row `pending → stored` with a guarded update.
- Too big → `too_large`. Three exceptions → `failed`, with a safe `error_message`. A 429 is a `release(retry_after)` and is not counted.
- `GET /pieces-jointes/{id}` and `GET /pieces-jointes/{id}/apercu` serve the file to users who can see the message (`Attachment::visibleTo`). Everyone else gets 404.
- The thread shows a preview, a card with « Télécharger », or the status text.
- `sav:fetch-pending-attachments` re-queues attachments that are still `pending`, including the ones already in the dev DB.
- Missing rules are written as **Q47** (« À confirmer »): dispatch moment and the backfill command, 429 not counted, the `error_message` column, the real type and size, the storage path and no deletion in V1, the download name and headers, intervenant 404, card texts and `unsupported`, logs. Q47 is already carried into docs/07 v1.16, docs/01 F19, docs/02 R19/R29, docs/03 §3.2, docs/04 `attachments`, docs/05 §7/§9/§10 and docs/06 §2.

## Boundaries & Constraints

**Always:**
- **INV-1:**
  - Both file routes resolve `Attachment::query()->visibleTo($user)->where('status', stored)->findOrFail($id)`. `Attachment::visibleTo` = `whereIn('attachments.message_id', Message::query()->visibleTo($user, $perimeter)->select('messages.id'))`. That is the only access check, and it already holds the `conversations.view`/`view_all` permission and the R17 perimeter.
  - No `can:` middleware on these routes, so the intervenant gets 404, not 403 (Q47 §6). Ids are constrained to `[0-9]{1,18}`.
  - No role name anywhere in `app/`.
- **INV-4:**
  - The Bot API URL and the file download URL (both carry the token) exist only inside `TelegramClient`. They are never returned, stored, logged, or put in an exception message. Mark `token` and `filePath` `#[\SensitiveParameter]`.
  - Jobs and actions log the attachment id only. `error_message` holds the `TelegramApiException` message (method, code, description) or a class basename. It never holds the file id, the `file_path`, or file bytes.
  - File bytes leave the server only through the two routes.
- **INV-6:** Pest on PostgreSQL `sav_test`, `Http::preventStrayRequests()` on, `Storage::fake('attachments')` in every test that writes or reads a file, no real Telegram call.
- **AD-4:** `AttachmentStored` / `AttachmentFailed` implement `ShouldDispatchAfterCommit`, carry ids only, and have no listener.
- **AD-9:** reception never calls Telegram. The only reception change is the dispatch line. The job implements `ShouldQueueAfterCommit`.
- **AD-11:** `AttachmentStatus` is unchanged and already exported. No status or label string is copied into TypeScript. The type label comes from `MessageTypeLabels`.
- **Status changes go through `FetchAttachment` only**, always as a guarded update `where status = pending`.
- UI texts in French, exactly as in Q47 §7.

**Never:**
- Out of scope, owned by later stories:
  - 3.5: agent uploads, « Joindre », type allow-list for sending.
  - 3.6: broadcast, listener, live card refresh.
  - Lot 4: intervenant access through `ticket_messages`.
  - Q42: no manual « Réessayer » for a `failed` file.
- No public disk, `storage:link`, `temporaryUrl`/signed URL, `serve => true` on `attachments`, S3, new package, image resizing or thumbnail generation, deletion or purge job, or `fetch` in Vue.
- Do not change:
  - outbound: `SendPendingMessages`, `SendNextReply`, `SendThrottle`;
  - `TelegramContent`, `ProcessUpdate`, `RolePermissions`, `ci.yml`;
  - the `AttachmentStatus` cases;
  - the two lists in `tests/Arch/OutboundQueueTest.php`.

## I/O & Edge-Case Matrix

Setup for every row:
- `Storage::fake('attachments')`.
- « job » = `runFetchJob($id)` (direct `handle`, fake queue interactions).
- « worker ×3 » = `config(['queue.default' => 'database'])` + `runWorkerThreeTimes('default')`.
- Binary fixtures in `tests/Fixtures/files/`: `pixel.png`, `facture.pdf`, `page.html`, `dessin.svg`.
- Dataset `conversationPerimeter()`.

| ID | Scenario | Input / State | Expected Output / Behavior | Error Handling |
|----|----------|--------------|---------------------------|----------------|
| E03-REQ-43 | Dispatch after reception | `Queue::fake([FetchTelegramAttachment::class])`; receive `private_photo_caption` | One job pushed on `default` with the new attachment id; attachment `pending`; `Http::assertNothingSent()` | — |
| E03-REQ-43 | After commit only | Sync queue, `fakeTelegram(['getFile' => 'getFile.pixel'])`; `DB::transaction` dispatches the job then throws | No HTTP request; row still `pending` | Rolled back |
| E03-REQ-43 | **Tracer**: photo end to end | Sync queue, `fakeTelegram(['getFile' => 'getFile.pixel'])`, `fakeTelegramFile(['pixel.png'])`; receive `private_photo_caption` | Row `stored`. `storage_path` matches `^\d{4}/\d{2}/[0-9a-f-]{36}$`. Disk bytes = fixture bytes. `mime_type` `image/png` (from the content; Telegram path says `.jpg`). `size` = fixture length. `getFile` was sent with `file_id` `PHOTO-FILE-L`. The download went to `https://api.telegram.org/file/bot{token}/photos/file_1.jpg`. `AttachmentStored(attachmentId, messageId, conversationId)` dispatched | — |
| E03-REQ-43 | Only once | Job on a `stored`, a `too_large`, a `failed` row | No HTTP request; rows unchanged | — |
| E03-REQ-43 | Lost race | The file fake callback sets the row to `stored` (other path) before it returns the body | The job's claim updates 0 rows. Its written file is deleted: `allFiles()` is `[]`. No event | — |
| E03-REQ-44 | Announced too big | Receive `private_document_pdf` tweaked `file_size` 26 214 400, sync queue, no fake | `too_large`; `Http::assertNothingSent()`; no file; `error_message` null; `AttachmentFailed` dispatched | Final |
| E03-REQ-44 | Discovered too big | Size null: (a) `getFile.large` (`file_size` 22 020 096); (b) `getFile.too_big` (400 « Bad Request: file is too big ») | `too_large`; exactly 1 request (no download); no file | Final |
| E03-REQ-44 | Download exceeds | `config(['sav.attachments.max_size_mb' => 1])`, `getFile.no_size`, file body 1 048 577 bytes | `too_large`; no file on the disk | Final |
| E03-REQ-44 | Setting | `max_size_mb` 1, attachment announced 2 097 152 | `too_large`, no request; detail notice « Fichier trop volumineux pour être récupéré (limite 1 Mo). » | — |
| E03-REQ-44 | Size mismatch | `getFile.pixel` (size N); body N+10 bytes; then N−10 bytes | Job throws `AttachmentFetchFailed` « size mismatch »; row `pending`; no file | Retried |
| E03-REQ-45 | 429 | `getFile.too_many_requests` (`retry_after` 7); then the same without `parameters` | `assertReleased(7)`, then `assertReleased(5)`; row `pending`; no exception | Wait, not counted |
| E03-REQ-45 | 3 failures | Worker ×3 with `getFile.server_error` always; then a variant where the file URL answers 500 always | Exactly 3 `getFile` requests (variant: 3 downloads). `failed`. `error_message` « Telegram getFile failed (500): Internal Server Error » (variant: « Telegram downloadFile failed (500): download failed »). `AttachmentFailed` dispatched. One `failed_jobs` row | Final |
| INV-4 | Nothing leaks | Same 3-failure run with token `7100000002:TEST-file-secret-token`, plus a run where the file fake throws `ConnectionException` whose message contains the full URL; `Event::listen(MessageLogged)` | Logs, `attachments.error_message` and `failed_jobs.payload`/`exception` contain none of: the token, `api.telegram.org`, `/file/bot`, `PHOTO-FILE-L`, `photos/file_1`, the file bytes | — |
| E03-REQ-46 | Thread props | Detail with 6 attachments: `pixel.png` stored, `facture.pdf` stored, HTML stored as `text/html` (named `photo.jpg`), `pending`, `too_large`, `failed` | Each `{id, status, name, mimeType, size, previewable, notice}`. `previewable` true only for the PNG. `notice` null, null, null, « Récupération du fichier… », « Fichier trop volumineux pour être récupéré (limite 20 Mo). », « Le fichier n'a pas pu être récupéré. ». The body has no `storage_path`, `telegram_file_id`, `error_message` or file path | — |
| E03-REQ-47 | Download | Agent GETs `attachments.download` for the PDF | 200. `Content-Type: application/octet-stream`. `Content-Disposition: attachment; filename=facture.pdf`. `X-Content-Type-Options: nosniff`. `Cache-Control` has `private` and `no-store`. `streamedContent()` = fixture bytes | — |
| E03-REQ-47 | Preview | `attachments.preview` for the PNG; for the PDF; for the HTML; for `dessin.svg` stored as `image/svg+xml` | PNG: 200 `inline`, `image/png`, nosniff. PDF, HTML, SVG: served exactly like the download row (`attachment`, `application/octet-stream`) | — |
| E03-REQ-47 | Safe name | `original_name`: `../../etc/passwd`; `C:\Users\x\facture.pdf`; `"devis"\r\n.pdf`; U+202E + `fdp.exe`; `reçu été.pdf`; null with `image/png`; `...` with `application/pdf` | `passwd`; `facture.pdf`; `devis.pdf`; `fdp.exe`; header `filename*=utf-8''re%C3%A7u%20%C3%A9t%C3%A9.pdf`; `fichier-{id}.png`; `fichier-{id}.pdf` | — |
| E03-REQ-48, INV-1 | R17 dataset | Both routes on a stored file of S-open as admin / supervisor / agent / observer / intervenant; agent on L-free, on L-assigned (assigned to them), on N-none; id 999999; guest | 200 ×4, 404; 404, 200, 404; 404; redirect to login | 404 |
| E03-REQ-48 | Not stored | Agent on S-open: `pending`, `too_large`, `failed` rows; a `stored` row whose disk file is missing | 404 on both routes. The missing file logs `attachment_id` only | 404 |
| E03-REQ-49 | Not blocking | S-open with one `failed` and one `pending` attachment | `conversations.show` 200 with both cards; reply (`Queue::fake()`) 302 and stored; note 302 and stored | — |
| Q47 §1 | Backfill | 3 `pending`, 1 `stored`, 1 `failed`; `Queue::fake()`; run `sav:fetch-pending-attachments` twice | Each run pushes exactly the 3 pending ids on `default`; exit 0; output « 3 pièce(s) jointe(s) en attente mise(s) en file. » | — |

</intent-contract>

## Code Map

- `app/Domain/Messages/Models/Attachment.php` -- `$hidden` already holds `telegram_file_id`, `storage_path`. Add `error_message`, the `visibleTo` scope, `PREVIEW_MIME_TYPES`, `isPreviewable()`, `downloadName()`, and `static maxSizeMb()`/`maxBytes()`.
- `app/Domain/Messages/Models/Message.php:142` -- `visibleTo(Builder, User, ?Perimeter)` pattern to copy. Relations: `chat()` → `TelegramChat::bot()` → `TelegramBot::token()` (decrypted; see `SendNextReply.php:73`).
- `app/Domain/Messages/Enums/AttachmentStatus.php` -- 5 cases, already exported. Do not edit.
- `app/Domain/Messages/Actions/RecordIncomingMessage.php:79-86` -- `forceCreate` of the `pending` attachment. Add the dispatch only. It is also used for an edited message whose original is unknown.
- `app/Domain/Telegram/TelegramClient.php` -- `call()` pattern (catch `ConnectionException`/`RequestException`, throw a `TelegramApiException` with no previous). Add `getFile`, `downloadFile`.
- `app/Domain/Telegram/TelegramApiException.php` -- `isRateLimited()`, `retryAfter`, `description`, `errorCode`. Reuse; do not edit.
- `app/Jobs/Telegram/SendPendingMessages.php`, `app/Domain/Messages/Exceptions/SendFailed.php` -- patterns: `$tries = 0` + `$maxExceptions`, `release` for waits, `failed()` with an id-only log, a safe exception wrapper. Copy the pattern; do not share code.
- `app/Domain/Messages/Events/MessageSent.php` -- event pattern.
- `app/Http/Presenters/Conversations/MessagePresenter.php:46-55` -- attachments array; extend it. Message `notice()` stays as it is.
- `app/Http/Controllers/ConversationController.php` -- no change. `ConversationThread` already eager-loads `attachments`.
- `routes/web.php` -- `auth` group. Add the two routes **outside** the `can:conversations.view` group.
- `config/filesystems.php`, `config/sav.php`, `.env.example`, `compose.yaml` (the `queue-telegram` service is the model), `AGENTS.md` (« Lancer et vérifier »). `storage/app/.gitignore` (`*`) already ignores `storage/app/attachments`.
- `app/Console/Commands/CreateAdminCommand.php` -- command style (French output).
- `resources/js/components/conversations/MessageBubble.vue:181-203` -- current attachment card, placed after content. `resources/js/types/conversations.ts:81` -- `MessageAttachment`. `@/types/enums.generated` exports `MessageTypeLabels`.
- Mockup (read only): `ux-system-sav/mockups/prototype/app.js:271-275` (`.att`, `.att.bad` dashed, `.thumb`), `app.css:199-201`.
- `tests/Pest.php` -- `fakeTelegram` only matches `/bot{token}/{method}`, so file URLs need a new helper. `runWorkerThreeTimes()` is hard-wired to `telegram-inbound` and travels 1 minute. `runSendJob`, `conversationPerimeter`, `receiveTelegramUpdate`.
- `tests/Feature/Conversations/ConversationDetailTest.php:200-232` -- asserts the attachment prop shape exactly; update it.
- Tests that receive file fixtures on the sync queue would now hit Telegram: `tests/Feature/Telegram/{AttachmentReceptionTest,EditedMessageTest,InboundLogSafetyTest,MessageTypeTest,PrivateMessageTest}.php`.
- `tests/Feature/Telegram/InboundLogSafetyTest.php` -- `loggedText()` pattern for INV-4.

## Tasks & Acceptance

**Execution:**
- [ ] `config/sav.php`, `config/filesystems.php`, `.env.example` -- per Design Notes « Config » -- E03-REQ-44/47.
- [ ] `database/migrations/2026_12_21_000000_add_error_message_to_attachments.php` -- `text('error_message')->nullable()` -- E03-REQ-45.
- [ ] `app/Domain/Messages/Models/Attachment.php`, `database/factories/AttachmentFactory.php` -- per Design Notes « Model ». Factory states `stored(string $path)`, `tooLarge()`, `failed()` -- INV-1, E03-REQ-47.
- [ ] `app/Domain/Telegram/TelegramClient.php` -- `getFile`, `downloadFile` per Design Notes « Client » -- E03-REQ-43, INV-4.
- [ ] `app/Domain/Messages/Events/{AttachmentStored,AttachmentFailed}.php` (attachmentId, messageId, conversationId), `app/Domain/Messages/Exceptions/AttachmentFetchFailed.php` -- AD-4, INV-4.
- [ ] `app/Domain/Messages/Actions/FetchAttachment.php`, `app/Jobs/Telegram/FetchTelegramAttachment.php` -- per Design Notes « Fetch » -- E03-REQ-43/44/45.
- [ ] `app/Domain/Messages/Actions/RecordIncomingMessage.php` -- `$attachment = Attachment::query()->forceCreate(...)`, then `FetchTelegramAttachment::dispatch($attachment->id);`. Nothing else changes -- E03-REQ-43.
- [ ] `app/Http/Controllers/AttachmentController.php`, `routes/web.php` -- per Design Notes « HTTP ». **Tracer bullet:** do config, migration, model, client, action and job happy path, the dispatch, and the download route first. Prove the « Tracer » matrix row plus one 200 download in a feature test. Then add the failure paths, the presenter and the UI -- E03-REQ-47/48.
- [ ] `resources/js/routes/attachments/` (generated, git-ignored) -- `php artisan wayfinder:generate --with-form` right after the routes.
- [ ] `app/Console/Commands/FetchPendingAttachmentsCommand.php` -- `sav:fetch-pending-attachments`, per Design Notes « Command » -- Q47 §1.
- [ ] `compose.yaml`, `AGENTS.md` -- add the `queue-default` service (copy of `queue-telegram`, `--queue=default`). Add one AGENTS.md line: « Le worker `queue-default` récupère les fichiers reçus ; après une modification PHP : `docker compose restart queue-default`. Fichiers restés en attente : `docker compose exec app php artisan sav:fetch-pending-attachments`. » -- AD-7.
- [ ] `app/Http/Presenters/Conversations/MessagePresenter.php`, `resources/js/types/conversations.ts` -- add `previewable`, `notice` per Design Notes « Presenter » -- E03-REQ-46.
- [ ] `resources/js/lib/attachments.ts`, `resources/js/lib/attachments.test.ts` -- `formatFileSize(bytes: number | null): string | null` (Design Notes « UI »). Vitest covers null, 0, 512, 225 280, 1 258 291 and 35 651 584 -- E03-REQ-46.
- [ ] `resources/js/components/conversations/AttachmentCard.vue` (new), `MessageBubble.vue` -- per Design Notes « UI » -- E03-REQ-46.
- [ ] Tests:
  - Fixtures:
    - `tests/Fixtures/telegram/api/getFile.{pixel,document,large,no_size,too_big,server_error,too_many_requests}.json`. `file_size` in `pixel`/`document` = the exact byte length of the binary fixture.
    - `tests/Fixtures/files/{pixel.png,facture.pdf,page.html,dessin.svg}`, per Design Notes « Fixtures ».
    - `.gitattributes`: add `tests/Fixtures/files/** binary`, so the bytes (and the sizes in the `getFile` fixtures) never change.
  - `tests/Pest.php`:
    - `fakeTelegramFile(list<string|int> $responses)`: a string serves `tests/Fixtures/files/{name}` with 200, an int is an error status; the last one repeats. Pattern `https://api.telegram.org/file/*`.
    - `storedAttachment(Conversation $c, string $fixture, array $attributes = []): Attachment`: puts the bytes on the fake disk and creates an incoming message plus a `stored` attachment.
    - `runFetchJob(int $id): FetchTelegramAttachment`, like `runSendJob`.
    - `runWorkerThreeTimes(string $queue = 'telegram-inbound')`, traveling 2 minutes.
    - Dataset `attachment roles` (admin/supervisor/agent/observer 200, intervenant 404).
  - New `tests/Feature/Attachments/{FetchAttachmentTest,AttachmentDownloadTest,AttachmentDisplayTest,AttachmentLogSafetyTest}.php` and `tests/Feature/Console/FetchPendingAttachmentsCommandTest.php`: one test per matrix row and per AC.
  - `tests/Feature/Telegram/TelegramClientTest.php`: `getFile` with an invalid `file_path` → `TelegramApiException` « invalid response »; `downloadFile` errors carry no URL or token.
  - `tests/Arch/AttachmentsTest.php`: see the AC below.
  - Existing tests:
    - Add `Queue::fake([FetchTelegramAttachment::class])` to `beforeEach` of the five reception test files in the Code Map. Any file the full run flags with a stray request gets the same line.
    - Update `ConversationDetailTest` to the new prop shape.
  -- INV-1/4/6.

**Acceptance Criteria:**
- INV-4: WHEN `vendor/bin/pest tests/Arch` runs:
  - the string `api.telegram.org` shall appear in `app/` only in `app/Domain/Telegram/TelegramClient.php`;
  - `FetchTelegramAttachment` shall implement `ShouldQueueAfterCommit`, and its source shall contain `onQueue('default')`;
  - `AttachmentStored` and `AttachmentFailed` shall implement `ShouldDispatchAfterCommit`;
  - the existing `OutboundQueueTest` lists shall be unchanged.
- E03-REQ-47: WHEN the config is loaded:
  - `filesystems.disks.attachments.root` shall not start with `public_path()`;
  - `serve` shall be false;
  - `filesystems.links` shall be unchanged;
  - `git check-ignore storage/app/attachments/x` shall succeed (manual).
- E03-REQ-47: WHEN `php artisan route:list --path=pieces-jointes` runs, it shall list exactly `attachments.download` and `attachments.preview`, both `GET` with `auth` and without `can:` middleware.
- E03-REQ-46: WHEN a stored PNG is in the thread, the bubble shall show the image (`<img loading="lazy">` on the preview URL), then « {nom ou Fichier} · Photo · {taille} » and a « Télécharger » link with the `download` attribute, followed by the caption. WHEN a stored PDF is in the thread, it shall show a card with a paperclip, name, « Document · {taille} » and « Télécharger » (manual check; props asserted by Pest).
- E03-REQ-46: WHEN an attachment is `too_large`, its card shall have a dashed border and the muted colour, with name, size when known, and the notice. WHEN it is `pending`, `failed` or `unsupported`, the card shall show only the name and the notice, with no « Télécharger » (manual check).
- E03-REQ-46: WHEN a message has a caption and an attachment, the caption paragraph shall come after the attachment in the DOM (manual check in the browser).
- AD-7: WHEN `docker compose config --services` runs, it shall list `queue-default`. WHEN the stack is up, `docker compose ps queue-default` shall show it running.
- INV-6: WHEN `vendor/bin/pest` runs in the `app` container, the whole suite shall pass on PostgreSQL with no stray HTTP request, including the 3.1–3.3 tests.

## Implementation Notes

Order followed: config, migration, model and factory, `TelegramClient`, events and exception, `FetchAttachment` and job, dispatch in `RecordIncomingMessage`, controller and routes (tracer proved by the `FetchAttachmentTest` end-to-end test and one 200 download), then failure paths, presenter, command, Compose, UI and the remaining tests.

**Files**
- Backend: `config/{sav,filesystems}.php`, `.env.example`, `database/migrations/2026_12_21_000000_add_error_message_to_attachments.php`, `Attachment` model (`visibleTo`, `isPreviewable`, `maxSizeMb`/`maxBytes`, `downloadName`, `error_message` hidden) and factory states `stored`/`tooLarge`/`failed`, `TelegramClient::getFile`/`downloadFile`, `AttachmentStored`/`AttachmentFailed`, `AttachmentFetchFailed`, `FetchAttachment`, `FetchTelegramAttachment`, the dispatch line in `RecordIncomingMessage`, `AttachmentController` and two routes, `FetchPendingAttachmentsCommand`, `MessagePresenter` (`previewable`, `notice`), `compose.yaml` (`queue-default`), `AGENTS.md`.
- Frontend: `lib/attachments.ts` (+ Vitest), `AttachmentCard.vue`, `MessageBubble.vue` (cards before the caption), `MessageAttachment` type.
- Tests: `tests/Feature/Attachments/{FetchAttachment,AttachmentDownload,AttachmentDisplay,AttachmentLogSafety,AttachmentStorage}Test.php`, `tests/Feature/Console/FetchPendingAttachmentsCommandTest.php`, `tests/Arch/AttachmentsTest.php`, `TelegramClientTest` additions, fixtures `tests/Fixtures/files/*` and `getFile.*.json`, `.gitattributes`, Pest helpers (`fakeTelegramFile`, `storedAttachment`, `runFetchJob`, `runWorkerThreeTimes($queue)`, dataset `attachment roles`). The five reception test files and `ConversationDetailTest` were adjusted as planned.

**Decisions and surprises**
- The disk and route checks of the plan's « Arch » AC live in `tests/Feature/Attachments/AttachmentStorageTest.php`: `tests/Arch` does not boot the Laravel application, so `config()` and the router are unavailable there. The source-level checks (address only in `TelegramClient`, `ShouldQueueAfterCommit` + `onQueue('default')`, events after commit) are in `tests/Arch/AttachmentsTest.php`.
- Pest evaluates closures given to `->with()`: the transport-error case of the download test is a string key, the closure is built inside the test.
- `Http::fake` stubs are first-match: variants of the same URL (429 with and without `retry_after`) are separate dataset rows, not two fakes in one test.
- A partial `Queue::fake([FetchTelegramAttachment::class])` replaces the queue manager, so a real `queue:work` then reads the fake and processes nothing (9 existing tests failed: `EditedMessageTest`, `InboundLogSafetyTest`). New Pest helper `runQueueWorkerOnce($queue)` puts the real manager back before running the worker; `runWorkerThreeTimes` and the three direct `Artisan::call('queue:work', …)` of `InboundLogSafetyTest` use it. Jobs that were not faked had already been pushed to the real queue.
- The row « Lost race » is covered by a fake whose file callback flips the row to `stored` before answering.
- Review patches (triage log, 12 items): type sniffed with `finfo` on the downloaded content, empty or unknown content giving `application/octet-stream`; 55 s wall-clock deadline in `downloadFile` (counted `timeout`) plus `failOnTimeout`; our own `Content-Disposition` with an ASCII fallback (`Attachment::contentDisposition`); `downloadFile` catches any `Throwable` around the transport call and checks every `fwrite`; `FetchTelegramAttachment` is `ShouldBeUnique` per attachment id (600 s), so a second backfill run pushes nothing new; written file deleted on any failure between write and claim; long names keep their extension; fixed 240 px preview box and `aria-label` on « Télécharger »; the dispatch in `RecordIncomingMessage` runs in `DB::afterCommit` after `MessageReceived`, inside `rescue(report: true)` (the job is pushed when the `PendingDispatch` is destroyed, so the closure is a block). **Recovery path when a push fails or a job is lost: the attachment stays `pending` and `sav:fetch-pending-attachments` re-queues it** (after the 600 s unique lock at the latest). The command message counts attachments found, not jobs actually pushed.

## Plan Change Log

## Review Triage Log

Quick-lens review (Opus, security-minded): no token leak, no access hole; 4 should-fix, 8 nits. All patched.

| # | Finding | Decision |
|---|---------|----------|
| 1 | `Storage::mimeType()` throws on extension-less text/empty/unknown-binary files (`throw => true`), so such files can never be stored | **Patch**: sniff with finfo on the temp file, fall back to `application/octet-stream` (Q47 §4); fixture rows for a text file and an empty file. |
| 2 | Streamed download has no wall-clock limit: a slow 20 MB file loops forever on worker timeout | **Patch**: deadline in the read loop that throws a counted `TelegramApiException`; `failOnTimeout` as a safety net. |
| 3 | `Str::ascii` of names like « ½ », « ÷ », « ／ » yields `/` in the Content-Disposition fallback: 500 on download/preview | **Patch**: build the fallback and the header ourselves (`HeaderUtils::makeDisposition`); dataset rows. |
| 4 | Download route never tested on a previewable image | **Patch**: dataset row asserting `attachment` and `application/octet-stream` on a PNG. |
| 5 | `downloadFile` catches only Laravel exceptions; Guzzle stream errors embed the URL (token) | **Patch**: catch `Throwable` around `get()`; test with a Guzzle `RequestException` carrying the URL. |
| 6 | Re-running the backfill multiplies attempts | **Patch**: `ShouldBeUnique` per attachment id. |
| 7 | A Redis failure at commit skips `MessageReceived` and leaves the file pending | **Patch**: dispatch wrapped in `rescue(..., report: true)`; note in Implementation Notes. |
| 8 | Partial file left on disk if the write throws | **Patch**: delete the path on any Throwable. |
| 9 | `fwrite` result unchecked | **Patch**. |
| 10 | Truncation can drop the extension | **Patch**. |
| 11 | `<img>` without reserved height; identical « Télécharger » link names | **Patch**: fixed box, `aria-label`. |
| 12 | Weak tests (type test goes through the test helper, no edited-message dispatch test, no 429 on the file URL) | **Patch**. |

## Design Notes

**Config.**
- `config/sav.php`: `'attachments' => ['max_size_mb' => max(1, (int) env('ATTACHMENT_MAX_SIZE_MB', 20))]`.
- `config/filesystems.php` disk `attachments`: `['driver' => 'local', 'root' => env('ATTACHMENT_STORAGE_PATH') ?: storage_path('app/attachments'), 'visibility' => 'private', 'serve' => false, 'throw' => true, 'report' => false]`.
- `.env.example`: `ATTACHMENT_MAX_SIZE_MB=20` and `ATTACHMENT_STORAGE_PATH=` (with a comment: empty means `storage/app/attachments`).
- In dev, that folder is on the bind mount, so files survive `docker compose up --build` and `down`. A production volume is E06.

**Model.**
- `PREVIEW_MIME_TYPES = ['image/jpeg', 'image/png', 'image/webp', 'image/gif']`. `isPreviewable()` = `status === Stored && in_array($this->mime_type, PREVIEW_MIME_TYPES, true)`.
- `maxSizeMb()` = `max(1, (int) config('sav.attachments.max_size_mb'))`; `maxBytes()` = `maxSizeMb() * 1_048_576`.
- `downloadName(): string`:
  1. `str_replace('\\', '/', original_name ?? '')`, then keep what follows the last `/`.
  2. `preg_replace('/[\p{Cc}\p{Cf}"]/u', '', …)`.
  3. Collapse whitespace to one space, then `trim(…, " .")`.
  4. `mb_substr(…, 0, 150)`.
  5. If empty: `"fichier-{$this->id}"`, plus `'.'.MimeTypes::getDefault()->getExtensions($mime)[0]` when there is one.
  - `\p{Cf}` removes bidi overrides (extension spoofing). Laravel's `download()` builds the ASCII fallback and `filename*`.

**Client** (`TelegramClient`).
- `getFile(#[\SensitiveParameter] string $token, #[\SensitiveParameter] string $fileId): array{file_path: string, file_size: int|null}`:
  - `call($token, 'getFile', ['file_id' => $fileId])`.
  - A missing `file_path`, or one that does not match `#^[A-Za-z0-9_./-]+$#` or contains `..`, → `TelegramApiException('getFile', null, 'invalid response')`.
- `downloadFile(#[\SensitiveParameter] string $token, #[\SensitiveParameter] string $filePath, int $maxBytes, $target): int` (`$target` is a writable stream resource):

```php
try {
    $response = Http::withOptions(['stream' => true])->timeout(60)->connectTimeout(5)
        ->get(self::BASE_URL.'/file/bot'.$token.'/'.$filePath);
} catch (ConnectionException|RequestException) {
    throw new TelegramApiException('downloadFile', null, 'connection failed');
}
if (! $response->successful()) throw new TelegramApiException('downloadFile', $response->status(), 'download failed');
$length = $response->header('Content-Length');
if (is_numeric($length) && (int) $length > $maxBytes) return $maxBytes + 1;   // nothing read
try {
    $body = $response->toPsrResponse()->getBody(); $read = 0;
    while ($read <= $maxBytes && ! $body->eof()) {
        $chunk = $body->read(min(1_048_576, $maxBytes + 1 - $read));
        if ($chunk === '') break;
        fwrite($target, $chunk); $read += strlen($chunk);
    }
} catch (Throwable) { throw new TelegramApiException('downloadFile', null, 'connection failed'); }
return $read;   // > $maxBytes means "over the cap"; never reads more than $maxBytes + 1
```

**Fetch.**
- `FetchAttachment::handle(int $id): void` (throws `TelegramApiException` / `AttachmentFetchFailed`):
  1. `$a = Attachment::with('message.chat.bot')->find($id)`. If it is null or not `Pending`, return; no call (« Only once »).
  2. If `telegram_file_id === null`, call `finish(Failed, 'no file reference')` and return. If `size !== null && size > Attachment::maxBytes()`, call `finish(TooLarge)` and return.
  3. `$file = getFile(token, file_id)`. Catch a `TelegramApiException` with `errorCode === 400` and a description containing `file is too big` (case-insensitive) → `finish(TooLarge)`. Rethrow any other. If `file_size > maxBytes` → `finish(TooLarge)`.
  4. `$limit = $file['file_size'] ?? maxBytes`. Open `$tmp = fopen('php://temp/maxmemory:2097152', 'w+b')` and close it in a `finally`. `$bytes = downloadFile(token, file_path, $limit, $tmp)`.
     - `$bytes > $limit`: `finish(TooLarge)` when `file_size` is null; otherwise throw `AttachmentFetchFailed::because('size mismatch')`.
     - `file_size !== null && $bytes !== file_size` → throw `because('size mismatch')`.
  5. `rewind($tmp)`. `$path = now('UTC')->format('Y/m').'/'.Str::uuid()`. `$disk->writeStream($path, $tmp)`.
  6. In a `try`, with `$disk->delete($path)` and a rethrow on any `Throwable`:
     - `$mime = $disk->mimeType($path) ?: 'application/octet-stream'` (finfo reads the content; the path has no extension).
     - Then `DB::transaction`: `$claimed = Attachment::whereKey($id)->where('status', Pending)->update([storage_path, mime_type, size => $bytes, status => Stored, error_message => null, updated_at => now()])`.
     - If claimed, `AttachmentStored::dispatch(...)`.
  7. If not claimed, `$disk->delete($path)` (lost race; Q47 §5).
- `finish(AttachmentStatus $status, ?string $error = null)` and `markFailed(int $id, string $error)`:
  - Guarded update `where status = pending` setting `status` and `error_message` (`Str::limit($error, 500)`).
  - `AttachmentFailed::dispatch(...)` when a row changed (for both `failed` and `too_large`).
- `FetchTelegramAttachment implements ShouldQueueAfterCommit`:
  - Properties: `$tries = 0`, `$maxExceptions = 3`, `$backoff = [10, 60]`, `$timeout = 80` (< redis `retry_after` 90). Constructor `public readonly int $attachmentId`, `$this->onQueue('default')`.
  - `handle(FetchAttachment $fetch)`:
    - `try { $fetch->handle($this->attachmentId); }`.
    - `catch (TelegramApiException $e)`: if `isRateLimited()`, `release($e->retryAfter ?? 5)` and return; otherwise throw `AttachmentFetchFailed::fromTelegram($e)`.
    - Rethrow an `AttachmentFetchFailed` as it is. Wrap any other `Throwable` in `AttachmentFetchFailed::from($e)`.
  - `failed(Throwable $e)`:
    - `Log::warning('Telegram attachment fetch failed', ['attachment_id' => …])`.
    - Then `markFailed($id, $e instanceof AttachmentFetchFailed ? $e->getMessage() : class_basename($e))` inside its own try/catch, which logs the id only.
- `AttachmentFetchFailed` (no previous exception, ever):
  - `fromTelegram($e)` keeps `$e->getMessage()`, which is safe by construction;
  - `from($e)` = class basename (+ SQLSTATE), as in `SendFailed`;
  - `because(string)`.
- **Repetition:** the job copies the `SendPendingMessages` shape (release for waits, `maxExceptions`, safe wrapper). It does not reuse `SendThrottle`. A file download has no per-chat order, and a 429 here holds only this job. Sharing the outbound cache keys would stall replies behind a download. Keep them separate.

**HTTP.**
- Routes, inside `Route::middleware('auth')`, after the conversations group, with `->where('attachment', '[0-9]{1,18}')`:
  - `GET /pieces-jointes/{attachment}` → `AttachmentController@download` (`attachments.download`);
  - `GET /pieces-jointes/{attachment}/apercu` → `@preview` (`attachments.preview`).
- Shared `serve(Request $r, string $id, bool $inline): StreamedResponse`:
  - `$a = Attachment::query()->visibleTo($r->user())->where('status', Stored)->whereNotNull('storage_path')->findOrFail($id)`.
  - If `! $disk->exists($a->storage_path)`, `Log::warning('Attachment file missing', ['attachment_id' => $a->id])` and `abort(404)`.
  - `$h = ['X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'private, no-store']`.
  - `$inline && $a->isPreviewable()` → `$disk->response($path, $a->downloadName(), $h + ['Content-Type' => $a->mime_type], 'inline')`.
  - Otherwise `$disk->download($path, $a->downloadName(), $h + ['Content-Type' => 'application/octet-stream'])`.

**Command.**
- `sav:fetch-pending-attachments`, description « Remet en file la récupération des pièces jointes en attente ».
- `Attachment::query()->where('status', Pending)->whereNotNull('telegram_file_id')->chunkById(100, …)` dispatches one job each. The command runs outside any transaction, so the jobs are pushed at once.
- `$this->info("{$n} pièce(s) jointe(s) en attente mise(s) en file.")`, exit `SUCCESS`.
- Idempotent: the job ignores rows that are no longer pending.

**Presenter.**
- Add `'previewable' => $a->isPreviewable()` and `'notice' => match ($a->status) {…}` to each attachment:
  - Pending → « Récupération du fichier… »;
  - TooLarge → `"Fichier trop volumineux pour être récupéré (limite {$mb} Mo)."` with `Attachment::maxSizeMb()`;
  - Failed → « Le fichier n'a pas pu être récupéré. »;
  - Unsupported → « Fichier non pris en charge. À consulter dans Telegram. »;
  - Stored → null.
- `size`/`mimeType` are the stored values. Never add a URL or path: the frontend builds URLs with Wayfinder.

**UI.**
- `formatFileSize`:
  - null → null; `< 1024` → `"{n} o"`; `< 1 048 576` → `"{max(1, round(n/1024))} Ko"`;
  - else `new Intl.NumberFormat('fr-FR', { maximumFractionDigits: 1 }).format(n / 1_048_576) + ' Mo'`, which gives « 220 Ko », « 1,2 Mo », « 34 Mo ».
- `AttachmentCard.vue`:
  - Props `{ attachment: MessageAttachment; typeLabel: string }`. URLs come from `download(id).url` / `preview(id).url` in `@/routes/attachments`. Root `data-test="attachment-card"` with `:data-attachment-status`.
  - **Previewable:**
    - `<a :href="previewUrl" target="_blank" rel="noopener">` wrapping `<img :src="previewUrl" :alt="name ?? typeLabel" loading="lazy" class="max-h-60 max-w-full rounded-md border object-contain">`;
    - under it, `{name ?? 'Fichier'} · {typeLabel} · {size}`;
    - then `<a :href="downloadUrl" download>Télécharger</a>`.
  - **Stored, not previewable:** card `rounded-lg border bg-card px-3 py-2` with `Paperclip`, the name, `{typeLabel} · {size}` and « Télécharger » (`Download` icon).
  - **too_large:** the same card with `border-dashed text-muted-foreground`, the name, the size when known, and `notice`.
  - **pending / failed / unsupported:** the card with the name and `notice` (`CircleAlert` icon for failed/unsupported). No link.
- `MessageBubble.vue`:
  - Render `<AttachmentCard v-for … :type-label="MessageTypeLabels[message.type]">` right after the quote block and **before** the content `<p>`, so the caption sits under the file (E03-REQ-46).
  - Remove the inline card and the `AttachmentStatusLabels` import.
  - Update the header comment (files can now be downloaded).

**Fixtures.**
- `pixel.png` = `base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==')`.
- `facture.pdf` = `"%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF\n"`.
- `page.html` = `<!DOCTYPE html><html><body><script>alert(1)</script></body></html>`.
- `dessin.svg` = `<?xml version="1.0"?><svg xmlns="http://www.w3.org/2000/svg"/>`.
- Write them with `php -r` in the container. Check `file --mime-type` and `filesize`, then put the exact sizes in the `getFile` fixtures.
- `getFile.pixel`: `{"ok":true,"result":{"file_id":"PHOTO-FILE-L","file_unique_id":"U-L","file_size":<len>,"file_path":"photos/file_1.jpg"}}`.
- `too_big`: `{"ok":false,"error_code":400,"description":"Bad Request: file is too big"}`.
- `too_many_requests`: same shape as `sendMessage.too_many_requests` with `retry_after` 7.
- **Existing tests:** with the sync queue, a received file now runs the job inside the webhook request. A failing job would then surface through `ProcessUpdate`, so failure tests call `runFetchJob` or the database worker, never the webhook.

## Verification

**Commands:**
- `docker compose exec -T app php artisan migrate` -- expected: the `error_message` migration runs on the dev DB.
- `docker compose exec -T app php artisan wayfinder:generate --with-form` -- expected: `resources/js/routes/attachments` exists.
- `docker compose exec -T app php artisan enums:export && git diff --exit-code resources/js/types/enums.generated.ts` -- expected: no diff.
- `docker compose exec -T app vendor/bin/pest tests/Feature/Attachments tests/Feature/Console tests/Feature/Telegram tests/Feature/Conversations tests/Arch` -- expected: all green.
- `docker compose exec -T app vendor/bin/pest` -- expected: the full suite is green on `sav_test`.
- `docker compose exec -T app npm test` -- expected: `attachments.test.ts` and the existing tests pass.
- `docker compose exec -T app vendor/bin/pint --test` -- expected: no diff (LF line endings).
- `docker compose exec -T app vendor/bin/phpstan analyse --no-progress` -- expected: 0 errors.
- `docker compose exec -T app npx eslint .` -- expected: 0 problems.
- `docker compose exec -T app npx vue-tsc --noEmit` -- expected: 0 errors.
- `docker compose exec -T app npm run build` -- expected: success.
- `docker compose config --services` -- expected: includes `queue-default`; then `docker compose up -d queue-default`.
- `git check-ignore -q storage/app/attachments/x && echo ignored` -- expected: `ignored`.

**Manual checks (if no CLI):**
- In dev, run `docker compose exec app php artisan sav:fetch-pending-attachments`. Watch `docker compose logs queue-default`: it shows job lines with no token and no `api.telegram.org`. Reload a conversation with old photos: previews appear, and the caption sits under the image. Download a document: the file saves with its original name.
- With the test bot (Q07) and `telegram:poll`, send a photo and a PDF, then reload. Preview and card are shown. Open the preview URL in a tab: it shows inline. Open the download URL: it saves.
- As an account outside the conversation's team, open the same `/pieces-jointes/{id}`: 404 page. `storage/app/attachments/{yyyy}/{mm}/` holds uuid-named files with no extension, and nothing under `public/`.

## Auto Run Result
Status: built

- Route `full`, risk `high`, review `quick` (Opus, security lens), 1 loop: 0 blockers, 4 should-fix + 8 nits, all patched (see Review Triage Log).
- Verification: Pest 983 passed (5140 assertions), `npm test` 40, Pint 227 files, phpstan 0, eslint/vue-tsc/build/enums clean, no token pattern in code, tests or docs.
- Real bot (manual dev check): the 4 files of the test group (JPEG photo, animated sticker, PDF, voice OGG) fetched by `queue-default`, stored `0600` under UUID names, displayed in the thread (inline photo preview, cards with name, type, size, « Télécharger »); no token in logs.
- Found by the real-bot check: the Windows bind mount refuses `chmod()` (`UnableToSetVisibility`), so every write failed in dev. Fix: named Docker volume `attachments` on `storage/app/attachments` (same pattern as the compiled views tmpfs), directory created and owned by `app` in `docker/app/Dockerfile`. Dev only; needs `docker compose build app && docker compose up -d`.
- Not browser-tested: forced download click, `too_large` notice, intervenant 404 (covered by Pest).
- « À confirmer »: Q47.
