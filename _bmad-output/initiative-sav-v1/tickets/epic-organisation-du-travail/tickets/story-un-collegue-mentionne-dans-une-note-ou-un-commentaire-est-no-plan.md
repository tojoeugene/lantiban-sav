---
title: "Un collègue mentionné dans une note ou un commentaire est notifié et ouvre l'élément"
type: feature
ticket: '5'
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
  - _bmad-output/initiative-sav-v1/tickets/epic-organisation-du-travail/tickets/story-un-collegue-mentionne-dans-une-note-ou-un-commentaire-est-no.md
  - _bmad-output/initiative-sav-v1/ux-system-sav/DESIGN.md
  - _bmad-output/initiative-sav-v1/ux-system-sav/EXPERIENCE.md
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

**Traces:** E05-REQ-25, E05-REQ-26, E05-REQ-27, E05-REQ-28, E05-REQ-29, E05-REQ-30, INV-1, INV-2, INV-4, INV-6

**Problem:** A note or a ticket comment cannot point a colleague to an element. Three Lot 4 defects sit in the same fields: a NUL byte in a note gives a 500, errors are not tied to their field, tab semantics are incomplete. Q64 left the menu, homonyms, altered text, check order and sentences open: written as **Q74** (« À confirmer », docs/07) and carried with (Q74) into docs/01-06 during planning; keep in the PR.

**Approach:** A new `app/Domain/Mentions` module stores account, position and length in the transaction of the note or comment, then publishes an id-only event that the existing `NotifyConcernedUsers` turns into notifications. The browser offers a menu on `@`; the server alone decides who may be mentioned, through `visibleTo`.

## Boundaries & Constraints

**Always:**
- **INV-1:** proposed and accepted colleagues come from the `view` policies (permission plus `visibleTo`), never from a second filter (AD-2) nor a role name.
- **INV-2:** a note, a comment or an internal mention never reaches the `telegram-outbound` queue or the Bot API.
- **INV-4:** no note or comment text and no name in the event, `notifications.data`, job payloads, broadcasts, history or logs.
- **INV-6:** Pest on PostgreSQL `sav_test`.
- Refused input stores nothing: no note or comment, mention, history line, event or notification.
- Text is rendered by Vue interpolation only.
- UI texts exactly as Q64/Q74.

**Never:** `v-html`, HTML or Markdown stored or returned; mentioning a participant, entities sent to Telegram, or a `@` menu in the reply tab (5.6); mentioning a team or in a ticket description; a mention giving access; changing `NoteAdded`, `TicketCommentAdded`, `visibleTo`, `RolePermissions`, the activity details, or the effects and limits of a note or comment (Q46, Q58); sharing a draft between tabs; a JSON endpoint; a new npm or Composer dependency.

## I/O & Edge-Case Matrix

Fixture `assignmentTickets()`: Support = Sophie (supervisor), Hery and Fanja (agents), Olivia (observer), Ivan (intervenant), Lina (supervisor), Ancien (inactive); Logistique = Lova, Lina; admin without a team. **S** = conversation `S-open`, Support. **T** = ticket, Support, held by Hery, requested by the admin. Author = Hery unless stated. "Refused" = error under the field, nothing stored.

| ID | Scenario | Input / State | Expected Output / Behavior | Error Handling |
|----|----------|--------------|---------------------------|----------------|
| E05-REQ-25 | Note and comment | « 👍 Vois avec @Fanja, @inconnu » with one mention of Fanja | text intact; one row, offset 13, length 6; `@inconnu` plain | none |
| E05-REQ-25 | Spaces removed | leading and trailing spaces or newlines around the text | client trims first and shifts positions; stored position matches the stored text | none |
| E05-REQ-25 | Altered text | `@Fan` at the position; `@Fanjaa`; `x@Fanja`; offset past the end; offset inside a surrogate pair; wrong length | text stored, no row, no notification | none |
| E05-REQ-25 | Renamed meanwhile | Fanja renamed before the submit | same: plain text | none |
| E05-REQ-25 | Prefix name | accounts `Fanja` and `Fanja R.`, text `@Fanja R.`, id of `Fanja R.` | only `Fanja R.` recorded | none |
| E05-REQ-25 | Overlap or same position twice | two entries on the same text | the first one only | none |
| E05-REQ-25 | No mention | key absent, `null` or `[]` | as today, no row, no event | none |
| E05-REQ-25 | Hostile text or name | `<img src=x onerror=…>` in the text; account named `<b>Zed</b>` | returned verbatim; shown as characters | none |
| E05-REQ-26 | Proposed for S | Hery opens the menu | Admin, Fanja, Lina, Olivia, Sophie by name; not Ivan, Lova, Ancien, Hery | none |
| E05-REQ-26 | Assignee outside the team | conversation `L-assigned`, held by Hery; author Lina | Hery proposed | none |
| E05-REQ-26 | Proposed for a comment | Direction ticket requested by Fanja; then T | Fanja proposed; Ivan proposed on T | none |
| E05-REQ-26 | Homonyms | two visible « Fanja » in different teams | both, each with its teams; no detail for the others | none |
| E05-REQ-26 | Not allowed to write | Olivia requests the prop on S and T | `[]` | none |
| E05-REQ-26 | Ordinary visit | page without the partial request | prop absent, no colleague query | none |
| E05-REQ-27 | Forged account | note: Ivan, Lova, Ancien, unknown id, the author; comment: Lova, Ancien, unknown, the author | refused, « Ce collègue n'a pas accès à cet élément. », same text for all | 302 with error |
| E05-REQ-27 | One bad among good | Fanja and Ivan | refused as a whole | same |
| E05-REQ-27 | Malformed | `mentions` a string; entry not an array; id `abc`, `-1`, 20 digits or `"1\0"`; negative offset; length 0; missing key | refused, same text, no 500 | same |
| E05-REQ-27 | Too many | 21 entries (even the same colleague); 20 entries | « Mentionnez 20 collègues au plus. »; accepted | same |
| E05-REQ-27 | Rights first | observer; author outside the perimeter, with mentions | 403; 404, no colleague check | 403 / 404 |
| E05-REQ-28 | Notified | Fanja in a note on S; in a comment on T | one `conversation.mentioned`; one `ticket.mentioned`; `data` = element id and `by_user_id` only | none |
| E05-REQ-28 | Twice in one text; two texts | — | two rows, one notification; two notifications | none |
| E05-REQ-28 | Opening | Fanja opens it | redirected to S or T, notification read | none |
| E05-REQ-28 | Access lost | before the job; after creation | no notification; generic text, not openable, no name or number | none |
| E05-REQ-28 | Assignee mentioned | Hery mentioned by Fanja in a comment on T | mention only, no assignment type | none |
| E05-REQ-28 | Notification fails | queue push throws | note and mentions kept, 302 | `Log::warning`, ids only |
| E05-REQ-28 | Rollback | history or mention write throws | no note, mention, event or job | exception |
| E05-REQ-29 | Queue | note and comment with mentions, `Queue::fake`, stray requests forbidden | only `CreateUserNotification` on `default`; nothing on `telegram-outbound`; nothing sent | none |
| E05-REQ-29 | Next reply | reply sent after a note with a mention | exactly today's request, without `entities` | none |
| E05-REQ-30 | Unreadable note | NUL in the middle; invalid UTF-8 | refused, « Saisissez une note. » | 302, no 500 |
| E05-REQ-30 | Field in error | text, mention or file error | field has `aria-invalid` and `aria-describedby` to the visible errors; neither without an error | none |
| E05-REQ-30 | Tabs | arrows, Home, End | next tab active and focused, its panel shown; drafts and mentions kept per tab | none |

</intent-contract>

## Code Map

- `app/Domain/Messages/Actions/AddInternalNote.php`, `app/Domain/Tickets/Actions/AddTicketComment.php` -- transaction to extend; `NoteController`, `TicketCommentController` call them.
- `app/Http/Requests/Conversations/NoteRequest.php`, `Tickets/StoreTicketCommentRequest.php` -- the comment already refuses NUL and invalid UTF-8; the note does not.
- `app/Policies/{ConversationPolicy,TicketPolicy}.php` -- `view`, `addNote`, `comment`.
- `app/Domain/Notifications/{NotifyConcernedUsers,Enums/NotificationType}.php`, `app/Http/Presenters/Notifications/NotificationPresenter.php`.
- `ConversationThread` query, `TicketComments` query, `MessagePresenter::present`, `TicketCommentPresenter`, `ConversationController::show`, `TicketController::show`.
- Front: `ReplyComposer.vue`, `TicketComments.vue`, `MessageBubble.vue`, `ConversationThread.vue`, `lib/composer.ts`, `useRealtime.ts` (`reloadProps`: asynchronous, keeps errors, handles 404), `components/ui/textarea`, `InputError.vue`, `TicketListFilters.vue:93`, `pages/admin/Users.vue:146`.
- Traps:
  - `TrimStrings` trims the text but not the positions, and also removes U+FEFF, U+200B, U+200E and edge NULs. The client must trim the same characters before computing positions.
  - `TicketCommentsTest` refuses the substring `Models\Message` in every file naming `TicketComment`: a class `Mentions\Models\MessageMention` would fail. Name the model `Mention`, table `message_mentions`. It also forbids `TicketComment` outside the tickets domain and four HTTP files.
  - `NotificationPresenter` treats every conversation type but one as « retiré », and every other ticket type as a status change: replace both defaults with explicit branches. `concernsConversation()` must know the new type.
  - `NotificationsTest` (Arch) fixes the list of listened events: add the new one, nothing else.
  - `NoRoleChecksTest`, `TicketsTest`: `Ticket::query()` only followed by `->visibleTo(` in HTTP and ticket queries; `Messages` and `Conversations` never import `Tickets`.
  - `offset` is reserved in PostgreSQL: quote it in raw constraints.
  - Tests that compare a whole comment or message array gain a `mentions` key: update the expected value only.
  - Composer tabs already have panels, `aria-controls` and arrows (story 3.3): protect, do not rewrite. The incomplete ones are ticket views and « Équipes et utilisateurs ».
  - Test helpers are global functions and each file must run alone.

## Tasks & Acceptance

**Execution:**
- [x] docs/07 Q74 and (Q74) in docs/01-06 -- written during planning; keep in the PR.
- [x] `database/migrations/2026_12_29_000000_create_message_mentions_table.php` -- per « Data » -- E05-REQ-25.
- [x] `app/Domain/Mentions/{Models/Mention,Enums/MentionType,MentionedColleague,MentionText}.php`, `Actions/RecordMentions.php`, `Events/ColleaguesMentioned.php`, `Queries/MentionableColleagues.php` -- per « Server » -- E05-REQ-25..28.
- [x] `app/Http/Requests/Concerns/ValidatesMentions.php`, both requests, both controllers, both actions; readable-text rule shared by note and comment -- E05-REQ-27/30.
- [x] `Message::mentions()`, `TicketComment::mentions()`, both queries (eager load), both presenters (`mentions: [{offset, length}]`, no account id); `mentionables` optional prop on both pages -- E05-REQ-25/26.
- [x] `NotificationType`, `NotifyConcernedUsers`, `NotificationPresenter` -- two types and sentences -- E05-REQ-28.
- [x] `resources/js/lib/mentions.ts`, `components/mentions/{MentionTextarea,MentionedText}.vue`, both composers, `MessageBubble.vue`, pages and types -- per « Client » -- E05-REQ-25/26/30.
- [x] `resources/js/lib/tabs.ts`, `TicketListFilters.vue`, `pages/admin/Users.vue` -- per « Accessibility » -- Lot 4 leftovers.
- [x] `arch-spine-sav.md` -- arrows `Messages --> Mentions`, `Tickets --> Mentions`, `Notifications -.-> Mentions`.
- [x] Tests: `tests/Feature/Mentions/{NoteMentionTest,CommentMentionTest,MentionableColleaguesTest,MentionNotificationTest}.php`, `tests/Unit/Mentions/MentionTextTest.php`, `tests/Arch/MentionsTest.php`, `NoteTest` (NUL, UTF-8), `resources/js/lib/{mentions,tabs}.test.ts` -- one test per matrix row, plus the story « Verify » as one test. New shared helpers go in `tests/Pest.php`: `mentionEntry()`, `storedMentions()`, `mentionableNames()`; `grep -rn "function <name>" tests` before adding any.

**Acceptance Criteria:**
- E05-REQ-26/27: for each of the five roles, active and inactive, in the team, assignee, requester (tickets) and outside, an account shall be proposed and accepted if and only if it is active, not the author, and `visibleTo` returns the element.
- INV-2: no file of `app/Domain/Mentions` shall name `SendPendingMessages`, `TelegramClient`, `Facades\Http`, `Facades\Queue` or `telegram-outbound`; `SendNextReply` shall not name mentions; the existing `OutboundQueueTest` and `TicketCommentsTest` shall pass unedited.
- INV-4: WHEN a note and a comment holding a distinctive text mention an account with a distinctive name, neither shall appear in the event, `data`, the queued payload, the broadcasts, `activity_logs` or the logs; the notification props shall not contain the text.
- E05-REQ-25: no `.vue` file shall contain `v-html`; WHEN hostile text is split, the joined segments shall equal the original text.
- E05-REQ-25: the thread and comment query counts shall be the same for 1 and 10 texts with mentions.
- INV-6: WHEN `vendor/bin/pest` runs, the whole suite shall pass on PostgreSQL.

## Implementation Notes

## Plan Change Log

## Review Triage Log

| Finding | Severity | Decision |
|---|---|---|
| Choosing a colleague during IME composition cuts a stale model and loses the mention | major | patched (no automated test, not tried on Android) |
| Menu stays closed after a refused submit or a failed list request | minor | patched |
| Menu reopens on an earlier mention when another name extends it | minor | patched |
| Homonyms with the same teams or none are indistinguishable | minor | patched: role label added (Q74 point 2, to confirm) |

## Design Notes

**Data** `message_mentions`, complete as in docs/04 so that 5.6 needs no change: `message_id`, `ticket_comment_id`, `mentioned_user_id` (nullable FKs, no cascade), `mentioned_telegram_user_id` bigint nullable, `mention_type`, `offset`, `length` integers, timestamps with timezone. Checks: exactly one of the two parents; `internal` has the user only, `telegram` the Telegram id only and a message; `offset >= 0`, `length > 0`. Unique `(message_id, offset)` and `(ticket_comment_id, offset)`, which also index the parents.

**Server:**
- Request: `mentions` = `[{user_id, offset, length}]`, all errors under the single key `mentions`. Order: rights, then count, shape, accounts, then text. The access check runs on every entry received, so an altered text never hides a forged account.
- `MentionableColleagues`: active users except the author, by lower-cased name then id, filtered by `$user->can('view', $element)`; one method lists, one checks at most 20 ids. This is one or more small queries per account, accepted for 5 to 11 agents because AD-2 forbids a reverse copy of `visibleTo`, and paid only when the menu opens. The module takes the element as a `Model` and imports neither conversations nor tickets.
- `MentionText`, pure: compares the UTF-16 slice with `@{current name}`, refuses a neighbour in `\p{L}\p{N}_`, drops overlaps, sorts by offset. Names are read by the server, never taken from the request.
- `RecordMentions` runs inside the caller's transaction, writes the rows, and dispatches `ColleaguesMentioned(?int conversationId, ?int ticketId, int byUserId, array userIds)` (`ShouldDispatchAfterCommit`, distinct ids) only if a row was written. The existing events stay unchanged; this one is not broadcast, since `note.added` and `ticket.comment_added` already reload the screens.
- `NotifyConcernedUsers`: one event id, one `send()` per account. `CreateNotification` rechecks account and access.
- `mentionables`: `Inertia::optional`, `[{id, name, detail}]`; `[]` unless `can('addNote')` or `can('comment')`. `detail` = team names, only for homonyms.

**Client:**
- `lib/mentions.ts`, pure and tested: `mentionQuery(text, caret, dismissedAt)`, `filterColleagues` (accents and case ignored), `insertMention` (adds a space after), `shiftMentions(mentions, before, after, caret)` (shifts what follows an edit, drops what it touches), `mentionsToSend(text, mentions)` (same trim as Laravel, same boundary rule as the server), `splitMentions(text, mentions)` → `{text, mention}[]`, ignoring invalid positions.
- `MentionTextarea.vue` wraps `Textarea` and holds the menu, so notes and comments share it. First `@` without `mentionables`: `reloadProps(['mentionables'])`; the menu opens when they arrive if the caret is still on the query. The form redirect drops the prop, so the next menu reads a fresh list.
- Keys while the menu is open: arrows, `Entrée` without modifier, `Échap` (stopped, so selection mode stays open; the same `@` does not reopen). `Ctrl+Entrée` always submits. Ignore keys during IME composition. Choosing with the mouse keeps the focus in the field.
- ARIA: the field keeps its textbox role, with `aria-autocomplete="list"`, `aria-controls` and `aria-activedescendant` while open; `role="listbox"` and `option`; result count in a polite live region. Placed above the field, scrollable; not a reka popover, which would take the focus.
- Mentions live in the note form and the comment form, reset with them, kept when refused. The reply form has none.
- `MentionedText.vue`: `font-semibold` spans in the existing `whitespace-pre-wrap` paragraph, without adding a space between segments. Used for internal notes and comments only.

**Accessibility:** `InputError` takes an `id` as a fallthrough attribute; `aria-describedby` lists only the errors present. Extract the generic arrow logic of `nextComposerMode` into `lib/tabs.ts`, keeping its name and tests. « Équipes et utilisateurs »: arrows, Home, End, roving `tabindex`, `aria-controls` only on the rendered panel. Ticket views filter one list and have no panels: `role="group"` with `aria-pressed` instead of tabs.

**Risks:**
1. **Internal text sent to Telegram:** no new path to the queue; architecture tests plus a real reply after a mentioned note.
2. **Leak by mention or menu:** one visibility rule, one refusal text, list only for those who may write, recheck in the job and at display.
3. **XSS:** segments are strings rendered by interpolation; tested with hostile text and names.
4. **Wrong position:** a browser and server trim mismatch would silently lose the mention; the same cases are tested on both sides (emoji, spaces, U+200B).
5. **Mention lost without warning** after a rename or a retyped name: visible because it is not bold (Q74 §4).
6. Q64 and Q74 are unconfirmed: rules live in `MentionText` and `MentionableColleagues`, sentences in the presenter.
7. `queue-default` must be restarted after deployment, or the new types are unknown to the running worker.

## Verification

**Commands:**
- `docker compose exec app vendor/bin/pest tests/Feature/Mentions`, then each new file alone -- expected: green, no undefined helper.
- `docker compose exec app vendor/bin/pest` -- expected: whole suite green, no « Cannot redeclare ».
- `docker compose exec app php artisan migrate`, then `migrate:rollback --step=1`, then `migrate` -- expected: all succeed.
- `docker compose exec app npm test` -- expected: green.
- `docker compose exec app vendor/bin/pint --test`, `… vendor/bin/phpstan analyse --no-progress`, `… npx eslint .`, `… npx vue-tsc --noEmit`, `… npm run build` -- expected: all clean.

**Manual checks (if no CLI):**
- `docker compose restart queue-default`, then two browsers with throwaway accounts: in a note, type `@fan`, choose with the keyboard, add; the colleague sees the dot, opens the notification and lands on the conversation, with the mention in bold. Same in a ticket comment. Nothing appears in Telegram.
- Half-erase a mention and add: plain text, no notification. `Échap` closes only the menu; `Ctrl+Entrée` submits with the menu open; a colleague's live update keeps the draft and its mentions.
- Menu readable in light and dark themes and on a small screen; tabs and errors with the keyboard and a screen reader.

## Auto Run Result

Status: built. Internal mentions in notes and ticket comments, with their notifications.

- Review: quick (Opus), 1 major and 3 minors, all patched.
- Verification: pint, phpstan, eslint, vue-tsc and npm run build clean; npm test 194; full Pest on PostgreSQL 1923 passed (12071 assertions).
- Browser: mention in a note and in a ticket comment, both notifications received by the mentioned account, conversation opened from the notification.
- Not checked: mobile keyboard (IME), screen reader, light theme.
- To confirm: Q74 (including the menu label and screen-reader sentences, point 8).
- Deployment: restart queue-default.
