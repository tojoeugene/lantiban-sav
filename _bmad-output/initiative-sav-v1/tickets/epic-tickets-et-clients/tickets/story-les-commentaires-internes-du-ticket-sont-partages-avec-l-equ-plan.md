---
title: "Les commentaires internes du ticket sont partagés avec l'équipe et ne partent jamais vers Telegram"
type: feature
ticket: '5'
created: '2026-12-19'
status: built
baseline_revision: '0b50c52d96bc6eb19a2159abdda1dab43f590711'
route: full
route_source: auto
risk: high
review: quick
review_source: pinned
lenses_ran: [quick]
review_loop_iteration: 1
followup_review_recommended: false
context:
  - _bmad-output/initiative-sav-v1/tickets/epic-tickets-et-clients/tickets/story-les-commentaires-internes-du-ticket-sont-partages-avec-l-equ.md
  - _bmad-output/initiative-sav-v1/ux-system-sav/DESIGN.md
  - _bmad-output/initiative-sav-v1/ux-system-sav/EXPERIENCE.md
  - _bmad-output/initiative-sav-v1/ux-system-sav/mockups/prototype/app.js
  - _bmad-output/initiative-sav-v1/arch-spine-sav/arch-spine-sav.md
  - docs/02-regles-metier.md
  - docs/03-ecrans-et-parcours.md
  - docs/04-donnees-et-relations.md
  - docs/07-questions-ouvertes.md
  - AGENTS.md
warnings: [oversized]
deferred: []
---

<intent-contract>

## Intent

**Traces:** E04-REQ-52, E04-REQ-53, E04-REQ-54, E04-REQ-55, E04-REQ-56, E04-REQ-57, INV-1, INV-2, INV-5, INV-6

**Problem:** `ticket_comments` exists only on paper: no table, model, route or UI; the ticket detail has no « Commentaires internes » thread, `ticket.comment_added` is not an action, and nothing proves a comment can never reach `telegram-outbound`. Q52 §4 left placement, empty state, composer copy, file-refusal text, plain-text rendering, closed tickets, `updated_at` and the history subject open: written as **Q58** (« À confirmer », docs/07) and carried with (Q58) into docs/01 F09, 02 R32, 03 §4.3, 04 (`ticket_comments`, `activity_logs`), 06 §2 during planning — keep in the PR.

**Approach:** A separate `ticket_comments` table and `TicketComment` model in the Tickets domain (never a `messages` row), one action `AddTicketComment` (insert + `ticket.comment_added` on the ticket in one transaction, after-commit `TicketCommentAdded`), `TicketPolicy::comment` (permission + `visibleTo`), a `POST /tickets/{ticket}/commentaires` route like the note route, a `TicketComments` query + presenter feeding a `comments` prop, and a yellow `TicketComments.vue` section with composer. Arch tests make the Telegram/queue isolation structural.

## Boundaries & Constraints

**Always:**
- **INV-1:** route in `can:tickets.view` + `can:tickets.comment` (403 before anything, observer included even on an unknown id); the FormRequest resolves the ticket via `ResolvesVisibleTicket` (404), then `TicketPolicy::comment` (`Permission::TicketsComment` && `visibleTo`), then validation. Detail `can.comment` from the same policy. Reading comments = whoever sees the ticket (`tickets.view` + `visibleTo`, already enforced by `show`). No role name.
- **INV-2:** comment code never imports or names `Message`, `MessageDirection`, `SendPendingMessages`, `TelegramClient`, `Facades\Http`, `Facades\Queue`, `telegram-outbound`; `TicketComment`/`ticket_comments` are named only under `app/Domain/Tickets/`, `app/Http/` (controller, request, presenter) and `app/Policies/`. Existing `OutboundQueueTest` assertions stay unchanged and green.
- **INV-5:** `created_at` set by Eloquent in UTC (`timestampsTz`); presented ISO Zulu, shown with `formatRelative` / `formatFull`.
- **INV-6:** Pest on PostgreSQL `sav_test`.
- AD-12: `activity_logs.details` = exactly `{"comment_id": id}`, subject = the ticket; never the body. AD-4/Q53 §6: `TicketCommentAdded(int $ticketId, int $commentId)` implements `ShouldDispatchAfterCommit`, no listener, absent from `BroadcastRealtimeEvents`.
- Only `body` is read from the request; ticket from the route, author from the session (Q58 §4). The ticket row is never written (status, dates, team, assignee, `updated_at`): no `$touches`, no `save()` on the ticket.
- UI texts exactly as Q52 §4 / Q58; body rendered with `{{ }}` interpolation + `whitespace-pre-wrap`, never `v-html`. Yellow = existing `bg-note border-note-border text-note-foreground` tokens.
- Everything via `docker compose exec app …`.

**Never:** comment stored in `messages` or with direction/send status/Telegram id; edit/delete route or button; `@mention`/notification (F14, F15, Lot 5); realtime broadcast or polling of comments (Q53); toast after adding; attachments on comments; lock on the ticket row; touching notes, the outbound queue, ticket status/history behaviour of story 4.4 beyond adding one `match` arm; editing `RolePermissions`/`Permission` (`tickets.comment` already exists and matches R17); a JSON endpoint.

## I/O & Edge-Case Matrix

Setup: `ticketPerimeter()`; **T** = `createEditableTicket()` (Support, by agent); **L** = Logistique ticket by admin; **D** = `TicketFactory` in Direction created by agent (requester perimeter only); **A** = `TicketFactory` in Direction assigned to the intervenant (assignment perimeter only). New dataset `ticket comment roles`: admin/supervisor/agent/intervenant 302, observer 403. Helper `storeTicketComment(Ticket $t, array $data = ['body' => 'Client rappelé'])`.

| ID | Scenario | Input / State | Expected Output / Behavior | Error Handling |
|----|----------|--------------|---------------------------|----------------|
| E04-REQ-52 | Add + read | agent posts « Client rappelé » on T; supervisor GETs detail | 302 back to `tickets.show`, no flash; row `{ticket_id, user_id: agent, body}`; `props.comments[0]` = `{id, author: 'Hery R.', body, at}` ISO Z | — |
| E04-REQ-52 | Order / scope | 3 comments at `travelTo` t1<t2<t3 on T; 1 on L | T shows t1,t2,t3 oldest first (tie → id); L's comment absent; observer sees all 3 | — |
| E04-REQ-52 | Text as typed | `"  ligne 1\nligne 2  "`; `<b>x</b>` | stored `"ligne 1\nligne 2"`; `<b>x</b>` stored and returned verbatim (escaped by Vue) | — |
| E04-REQ-53 | Isolation | `Queue::fake()`; post | `Queue::assertNothingPushed()`, `Http::assertNothingSent()` (preventStrayRequests on), `messages` count 0 | — |
| E04-REQ-53 | High-risk mix | `outboundConversation()` + ticket on it; `fakeTelegram(sendMessage ok, ok_556)`; reply R1, note « N1 secret », comment « C1 secret » on the ticket, reply R2 (sync queue) | `Http::assertSentCount(2)`, texts `['R1','R2']`, no request body contains `secret`; comment row exists, `messages` has 0 rows containing `C1` | — |
| E04-REQ-53 | Forged fields | `body` + `direction=outgoing`, `send_status=pending`, `ticket_id=L`, `user_id=admin`, `created_at` | saved on T, author = actor, server time; nothing pushed | ignored |
| E04-REQ-54 | Invalid | `''`; `"  \n "`; missing; `['a']`; 4 097 chars | « Saisissez un commentaire. » ×4; « Le commentaire ne doit pas dépasser 4 096 caractères. »; 0 comments, 0 logs, no event | session errors |
| E04-REQ-54 | Boundary | `str_repeat('é', 4096)` | accepted, stored intact | — |
| E04-REQ-54 | File | `file` upload; `attachment` upload; `files[]` | « Un commentaire ne peut pas porter de fichier. » on `file`; 0 rows, 0 logs | session errors |
| E04-REQ-55 | Rights | dataset `ticket comment roles` on T | 302×4 with 1 row each; observer 403, 0 rows | 403 |
| E04-REQ-55 | Perimeter | agent on L; `/tickets/999999/commentaires`; `/tickets/abc/commentaires` | 404 ×3, 0 rows | 404 |
| E04-REQ-55 | Requester / assignee | agent on D; intervenant on A | both 302, rows saved | — |
| E04-REQ-55 | Read-only | GET T as each role | `can.comment` true for admin/supervisor/agent/intervenant, false for observer; `comments` present for all | — |
| E04-REQ-56 | No side effect | T `pending`, due Friday, `updated_at` frozen at t0; then T `closed` with `closed_at` | after comment: status, priority, due_at, team_id, assigned_user_id, resolved_at, closed_at, `updated_at` unchanged; `ticket_assignments` count unchanged; closed ticket accepts the comment | — |
| E04-REQ-56 | Immutable | route table | only `POST tickets/{ticket}/commentaires`; no PUT/PATCH/DELETE uri containing `commentaires` | — |
| E04-REQ-57 | History | add on T | one `ticket.comment_added`: `user_id` actor, `subject_type 'ticket'`, `subject_id T`, `details === ['comment_id' => id]`; `json_encode(all details)` lacks body; detail `history[0].sentence` « a ajouté un commentaire » | rollback: `ActivityLogger::record` throws → 500, 0 comments, event not dispatched |
| E04-REQ-57 | Event / logs | `Event::fake([TicketCommentAdded::class])`; `MessageLogged` listener | dispatched once with `ticketId`, `commentId`; none on refusal; no log line contains body | — |

</intent-contract>

## Code Map

- `database/migrations/2026_12_23_000000_create_tickets_tables.php` -- FK/`timestampsTz` style to copy; latest migration `2026_12_24_000000_…`.
- `app/Domain/Messages/Actions/AddInternalNote.php`, `app/Http/Controllers/NoteController.php`, `app/Http/Requests/Conversations/NoteRequest.php` -- precedent (transaction + log + after-commit event; `prohibited` file + `after()` any-file guard; messages).
- `app/Domain/Tickets/{Models/Ticket.php,Events/TicketUpdated.php,Queries/TicketHistory.php}`, `app/Policies/TicketPolicy.php`, `app/Http/Requests/Tickets/{Concerns/ResolvesVisibleTicket.php,TicketStatusRequest.php}` -- patterns to extend.
- `app/Domain/Activity/Enums/ActivityAction.php`; `app/Http/Presenters/Tickets/TicketHistoryPresenter.php::sentence()` -- add one arm.
- `app/Http/Controllers/TicketController.php::show` -- add `comments` lazy prop and `can.comment`.
- `routes/web.php:122-147` -- tickets group.
- Front: `pages/tickets/Show.vue`, `components/tickets/TicketHistory.vue` (time/author markup to mirror), `components/conversations/ReplyComposer.vue:343-375` (note textarea classes, `@keydown.ctrl.enter.prevent`, `InputError`, `:disabled="processing"`), `types/tickets.ts`, `lib/tickets.ts`; mockup `app.js:469-472`, `app.css:240` (`.cmt`).
- Tests: `tests/Pest.php:618-740` (`ticketPerimeter`, datasets, `createEditableTicket`), `tests/Feature/Conversations/NoteTest.php` (isolation, mix, logging, file tests to mirror), `tests/Feature/Tickets/TicketDetailTest.php:119` (`can` exact array), `tests/Feature/Activity/ActivityLogTest.php:76-95` (exact action list), `tests/Arch/{OutboundQueueTest,TicketsTest}.php`.

## Tasks & Acceptance

**Execution:**
- [x] docs/07 Q58 + (Q58) in docs/01 F09, 02 R32, 03 §4.3, 04, 06 §2 -- written during planning; keep in the PR.
- [ ] `database/migrations/2026_12_25_000000_create_ticket_comments_table.php` -- per « Schema » -- E04-REQ-52/53.
- [ ] `app/Domain/Tickets/Models/TicketComment.php`; `Ticket::comments()` HasMany -- per « Schema » -- E04-REQ-52.
- [ ] `ActivityAction::TicketCommentAdded = 'ticket.comment_added'` -- E04-REQ-57.
- [ ] `app/Domain/Tickets/Events/TicketCommentAdded.php`; `app/Domain/Tickets/Actions/AddTicketComment.php` -- per « Action » -- E04-REQ-52/53/56/57.
- [ ] `app/Domain/Tickets/Queries/TicketComments.php`; `app/Http/Presenters/Tickets/TicketCommentPresenter.php`; `TicketHistoryPresenter` arm « a ajouté un commentaire » -- E04-REQ-52/57.
- [ ] `TicketPolicy::comment`; `app/Http/Requests/Tickets/StoreTicketCommentRequest.php`; `app/Http/Controllers/TicketCommentController.php`; `TicketController@show` props; `routes/web.php` -- per « HTTP » -- E04-REQ-53/54/55.
- [ ] Front per « Client »; `php artisan wayfinder:generate --with-form` -- E04-REQ-52/55/56.
- [ ] Tests: `tests/Feature/Tickets/TicketCommentTest.php` (one test per matrix row + the story « Verify » scenario as one test), `TicketDetailTest` (`can` gains `comment`, `comments` key), `TicketHistoryTest` (sentence), `ActivityLogTest` (new value last), `tests/Arch/TicketCommentsTest.php` (per AC), dataset `ticket comment roles` + `storeTicketComment()` in `tests/Pest.php`, `resources/js/lib/tickets.test.ts` (copy constants).

**Acceptance Criteria:**
- INV-2: WHEN the arch tests run, `AddTicketComment.php`, `TicketCommentController.php`, `StoreTicketCommentRequest.php`, `TicketComment.php` shall contain none of `SendPendingMessages`, `TelegramClient`, `Facades\Http`, `Facades\Queue`, `telegram-outbound`, `MessageDirection`, `Models\Message`; no file under `app/Domain/Messages/`, `app/Domain/Telegram/`, `app/Domain/Realtime/` or `app/Jobs/` shall name `TicketComment` or `ticket_comments`; `Schema::getColumnListing('ticket_comments')` shall equal `[id, ticket_id, user_id, body, created_at, updated_at]`.
- AD-4: `TicketCommentAdded` shall implement `ShouldDispatchAfterCommit`, take `['ticketId', 'commentId']`, and be absent from `BroadcastRealtimeEvents::subscribe`.
- INV-1: `TicketPolicy.php` shall contain `Permission::TicketsComment` and `visibleTo(`; the route shall gather `can:tickets.view` and `can:tickets.comment` and accept only POST.
- E04-REQ-56: `TicketComments.vue` shall contain no `v-html`, no « Modifier »/« Supprimer », and import no route other than `@/routes/tickets/comments` `store` (arch test reading the file).
- E04-REQ-52/55: WHILE `can.comment`, the section shall render the yellow textarea (`aria-label` « Ajouter un commentaire »), help and « Ajouter le commentaire » (`Lock` icon, disabled while processing); `Ctrl + Entrée` submits; success resets the field; errors `body`/`file` under the field, text kept. WHILE not, no composer, thread still shown. Empty thread: « Aucun commentaire. ».
- INV-6: WHEN `vendor/bin/pest` runs, the whole suite shall pass on PostgreSQL.

## Implementation Notes

## Plan Change Log

## Review Triage Log

| id | sev | finding | decision |
|---|---|---|---|
| 1 | minor | arch test migration slice used an absolute offset, case-sensitive | fixed |
| 2 | minor | forbidden-token check covered only 4 files; `->comments` not checked in Messages/Telegram/Realtime/Jobs | fixed (all files naming TicketComment, narrowed allowance, `->comments` pattern) |
| 3 | minor | NUL byte / invalid UTF-8 gave a 500 | fixed for comments (validation error + test); NoteRequest has the same pre-existing gap, left as is |
| 4 | minor | presenter type and nullsafe disagreed | fixed (`author` is non-null `string`) |
| 5 | minor | comment field without visible label / aria-describedby (same as ReplyComposer) | deferred |
| 6 | minor | plan bookkeeping | fixed (this update) |
## Design Notes

**Schema:** `ticket_comments`: `id`; `foreignId('ticket_id')->constrained('tickets')->restrictOnDelete()`; `foreignId('user_id')->constrained('users')->restrictOnDelete()`; `text('body')`; `timestampsTz()`; `index(['ticket_id','id'])`; `DB::statement("ALTER TABLE ticket_comments ADD CONSTRAINT ticket_comments_body_length CHECK (char_length(body) BETWEEN 1 AND 4096)")` (defence in depth; PG `char_length` and Laravel `max` both count code points). Model: `$fillable = []` (written with `forceCreate`), `author()` BelongsTo User via `user_id`, `ticket()` BelongsTo; no `$touches`.

**Action:**
```php
public function handle(User $author, Ticket $ticket, string $body): TicketComment
{
    return DB::transaction(function () use ($author, $ticket, $body): TicketComment {
        $comment = TicketComment::query()->forceCreate(['ticket_id' => $ticket->id, 'user_id' => $author->id, 'body' => $body]);
        // Le texte n'entre jamais dans l'historique (AD-12).
        $this->activity->record($author, ActivityAction::TicketCommentAdded, $ticket, ['comment_id' => $comment->id]);
        TicketCommentAdded::dispatch($ticket->id, $comment->id);
        return $comment;
    });
}
```

**HTTP:**
- `Route::middleware('can:tickets.comment')->post('/tickets/{ticket}/commentaires', [TicketCommentController::class, 'store'])->where('ticket', '[0-9]{1,18}')->name('tickets.comments.store')` inside `can:tickets.view`.
- `StoreTicketCommentRequest` (uses `ResolvesVisibleTicket`): `authorize()` = `Gate::forUser($this->user())->allows('comment', $this->ticket())`; rules `body => ['required','string','max:4096']`, `file => ['prohibited']`; `after()` adds `file` error when `allFiles() !== []`; messages `body.required|string` « Saisissez un commentaire. », `body.max` « Le commentaire ne doit pas dépasser 4 096 caractères. », `file.prohibited` « Un commentaire ne peut pas porter de fichier. ». `body(): string` = `$this->string('body')->value()`.
- `TicketCommentController@store`: `$add->handle($user, $request->ticket(), $request->body())`; `back(fallback: route('tickets.show', $ticket))`; no flash.
- `TicketController@show`: `'comments' => fn (): array => $this->comments->present($commentsQuery->handle($found))`; `$can['comment'] = $user->can('comment', $found)`.
- `TicketComments::handle(Ticket $ticket)`: `TicketComment::query()->where('ticket_id', $ticket->id)->with('author:id,name')->orderBy('id')->get()` (caller resolved a visible ticket; no limit, Q58 §1). Presenter → `list<array{id:int, author:?string, body:string, at:string}>` (`toIso8601ZuluString`).

**Client:**
- `components/tickets/TicketComments.vue` (props `ticketId`, `comments`, `canComment`): `<section aria-labelledby="comments">`, header « Commentaires internes » + muted « Jamais envoyés au client. »; `<ol data-test="ticket-comments">` items `rounded-lg border border-note-border bg-note px-3 py-2 text-note-foreground` with `<b>` author · `<time :datetime :title=formatFull>` `formatRelative`, body `<p class="whitespace-pre-wrap">`; empty `data-test="ticket-comments-empty"`. Composer: `useForm({ body: '' })`, `form.post(store(ticketId).url, { preserveScroll: true, onSuccess: () => form.reset() })`, guard `if (form.processing) return`; `Textarea` with note classes, `data-test="comment-input"`; button `data-test="comment-send"`; `InputError` for `form.errors.body` and `form.errors.file`.
- `lib/tickets.ts`: `TICKET_COMMENT_COPY = { title, subtitle, label, placeholder, help, submit, empty }` with Q58 strings; used by the component; Vitest asserts exact strings.
- `Show.vue`: insert `<TicketComments>` between the messages/conversation section and `<TicketHistory>`. Types: `TicketComment {id, author: string | null, body, at}`; `TicketDetailCan.comment: boolean`.

**Risks:** (1) Comment leaking to Telegram via a shared path (reusing `messages`/note code) — separate table and action, arch tests on names/imports, mixed reply/note/comment test against fake Telegram. (2) Perimeter or role leak — `can:` route + `visibleTo` 404 + policy; requester (D) and assignee (A) perimeters tested; observer 403. (3) Body leaking into `activity_logs`, events, logs — exact `details` assertion, event params ids only, `MessageLogged` capture. (4) Ticket side effects (`updated_at` bump via `$touches` or Eloquent relation save) — create via `TicketComment::forceCreate`, frozen `updated_at` test. (5) XSS through comment body — interpolation only, arch check no `v-html`. (6) Existing exact-list tests (`ActivityLogTest`, `TicketDetailTest` `can`) must be updated, not loosened. (7) Unbounded thread size — accepted for V1 (Q58 §1), index `(ticket_id, id)`.

## Verification

**Commands:**
- `docker compose exec app php artisan migrate` -- expected: `ticket_comments` created; `migrate:rollback --step=1` then `migrate` clean.
- `docker compose exec app php artisan wayfinder:generate --with-form` -- expected: `@/routes/tickets/comments` with `store`.
- `docker compose exec app vendor/bin/pest tests/Feature/Tickets tests/Feature/Conversations/NoteTest.php tests/Feature/Activity tests/Arch` -- expected: green.
- `docker compose exec app vendor/bin/pest` -- expected: whole suite green on PostgreSQL.
- `docker compose exec app vendor/bin/pint --test`, `… vendor/bin/phpstan analyse --no-progress`, `… npx eslint .`, `… npx vue-tsc --noEmit`, `… npm test`, `… npm run build` -- expected: all clean.
- `docker compose exec app php artisan enums:export && git diff --exit-code resources/js/types/enums.generated.ts` -- expected: no diff.

**Manual checks (if no CLI):**
- Dev stack, throwaway agent/observer in Support (manual only, never in tests/commits): agent adds a two-line comment with `Ctrl + Entrée` → field clears, yellow entry at the bottom, history « a ajouté un commentaire », no outgoing message in the linked conversation thread; a closed ticket still accepts a comment and stays « Fermé »; observer sees the thread without composer.

## Auto Run Result

Status: built. Full Pest 1457 passed (7388 assertions), Vitest 92, Pint, phpstan 0, eslint, vue-tsc, build, enums export clean, no secrets. Real stack check (throwaway admin, deactivated afterwards): a comment containing HTML tags is shown as plain text, history line « a ajouté un commentaire », no outgoing Telegram message created. New decision: Q58 (À confirmer). Deferred: aria-describedby on comment/note fields; NUL byte validation for notes.
