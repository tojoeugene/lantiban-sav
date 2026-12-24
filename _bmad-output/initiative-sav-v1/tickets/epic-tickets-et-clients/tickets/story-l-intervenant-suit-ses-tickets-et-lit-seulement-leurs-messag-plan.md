---
title: "L'intervenant suit ses tickets et lit seulement leurs messages liés, jamais la conversation"
type: feature
ticket: '7'
created: '2026-12-24'
status: built
baseline_revision: '9e95d1b3a59de32ebe49410f06c57a8de719124a'
route: full
route_source: auto
risk: high
review: quick
review_source: pinned
lenses_ran: [quick]
review_loop_iteration: 1
followup_review_recommended: false
context:
  - _bmad-output/initiative-sav-v1/tickets/epic-tickets-et-clients/tickets/story-l-intervenant-suit-ses-tickets-et-lit-seulement-leurs-messag.md
  - _bmad-output/initiative-sav-v1/arch-spine-sav/arch-spine-sav.md
  - _bmad-output/initiative-sav-v1/ux-system-sav/EXPERIENCE.md
  - docs/02-regles-metier.md
  - docs/03-ecrans-et-parcours.md
  - docs/07-questions-ouvertes.md
  - AGENTS.md
warnings: [oversized]
deferred: []
---

<intent-contract>

## Intent

**Traces:** E04-REQ-63, E04-REQ-64, E04-REQ-65, E04-REQ-66, INV-1, INV-6

**Problem:** `Message::visibleTo` covers only messages of readable conversations, so an intervener, or a supervisor of another team, opens a ticket and sees « Aucun message lié. » and gets 404 on its files. Widening that scope carelessly would leak the rest of the conversation. Content sent with a linked message, quotes, album files, access lifetime and stale personal-channel signals were unspecified: written as **Q60** (« À confirmer », docs/07) and carried with (Q60) into docs/01 F10, 02 R17/R19, 03 §4.3, 05 §3/§6, 06 §2 during planning — keep in the PR.

**Approach:** Split the scope: `Message::inVisibleConversations` (today's rule) and `Message::visibleTo` = that rule OR « non-note message linked to a visible ticket ». Only the ticket detail and `Attachment::visibleTo` use the widened scope; the thread and message selection move to the narrow one. Messages must not depend on Tickets (arch test), so Messages owns a small contract that Tickets implements. Linked messages get their own whitelisted payload.

## Boundaries & Constraints

**Always:**
- **INV-1:** access = permission + perimeter, computed on the server per request; no `RoleName` outside `app/Domain/Identity`. The linked branch comes only from `Ticket::visibleTo`, so it is empty without `tickets.view`.
- Every row of « Read paths » (Design Notes) has a test. **INV-6:** tests run on PostgreSQL.
- A note (`direction = internal`) never passes the linked branch, even if a `ticket_messages` row exists for it.
- A hidden quoted message is never loaded into the payload, not just hidden in Vue.
- Q60 copy verbatim: « Vous voyez uniquement les messages liés à ce ticket, pas le reste de la conversation. »

**Never:** change `Conversation::visibleTo`, `Ticket::visibleTo`, `ConversationPolicy`, `routes/channels.php`, channel classes, `RolePermissions`, unread or navigation counters; add a route, migration, permission, polling or ticket broadcasting (Lot 5, Q53 §6); « Mes tâches » / « M'affecter » (F11, F17); « Répondre », selection or badges on linked messages; import `App\Domain\Tickets` in Messages or Conversations.

## I/O & Edge-Case Matrix

Fixture `intervenantTicket()` (new, `tests/Pest.php`) on top of `ticketConversation()`: ticket **T** (team Support, assigned to `intervenant`, conversation G) linked to `m1` and `m2`; `m2` quotes the unlinked `m3` and has a stored `pixel.png`; `m3` has a stored `facture.pdf`; ticket **X** (team Direction, by admin, conversation G) linked to `m4`, which has a stored file.

| ID | Scenario | Input / State | Expected Output / Behavior | Error Handling |
|----|----------|--------------|---------------------------|----------------|
| E04-REQ-63 | Intervener detail | GET T | ids `[m1, m2]`, author/date/text/file; `conversationId` null; whole JSON contains none of the texts of m3, m4, n1, r1 | — |
| E04-REQ-63 | Exact payload | first linked message | keys exactly `id, direction, type, author, sentAt, content, notice, replyTo, attachments` | — |
| E04-REQ-63 | Visible by assignment only / by request only | T moved to Logistique, still assigned; then unassigned but `created_by` = intervener | still `[m1, m2]` | — |
| E04-REQ-63 | Other-team supervisor | `mamy` GET X | `[m4]`, `conversationId` null; GET G | 404 |
| E04-REQ-63 | Note linked in DB | insert `n1` on T | absent for intervener; `Message::visibleTo` excludes it | — |
| E04-REQ-64 | Ticket not visible | m4 linked only to X, intervener | absent from `Message::visibleTo` | file 404 |
| E04-REQ-64 | Hidden quote | m2 quotes m3 | `replyTo` null; m3 text absent | — |
| E04-REQ-64 | Visible quote | agent GET T; intervener after m3 is linked to another visible ticket | `replyTo` = author + excerpt | — |
| E04-REQ-65 | Files | intervener: m2 file, download and preview | 200, same headers as today | — |
| E04-REQ-65 | Unlinked files | m3 (same conversation), m4 | — | 404 on both routes, same as unknown id |
| E04-REQ-65 | Access lost | T reassigned out of perimeter | — | detail 404, m2 file 404 |
| E04-REQ-65 | Closed ticket | T closed | detail and file still served | — |
| E04-REQ-66 | Conversation pages | intervener: list, G, unknown id | no message data in props | 403 |
| E04-REQ-66 | Conversation writes | intervener: reply, retry, note, status, priority, create ticket, attach m3 to T | nothing written | 403 |
| E04-REQ-66 | Channels | `conversation.{G}`, `team.{Support}.conversations`, `conversations.unrouted` | — | 403 |
| Q60 §7 | Stale assignee | G assigned to intervener, `MessageReceived` | no `user.{id}` channel; conversation and team channels unchanged; a valid agent assignee still gets it | — |
| P07 | Mission | intervener sets T to pending, comments | both saved, shown on reload | — |
| Must not change | Agent on G | thread, unread, list, nav counter before/after linking | identical; thread = all of G incl. note | — |

</intent-contract>

## Code Map

- `app/Domain/Messages/Models/{Message,Attachment}.php` -- `visibleTo`; Attachment already follows Message, code unchanged.
- `app/Domain/Tickets/Queries/LinkedMessages.php`, `app/Http/Controllers/TicketController.php::show`, `app/Http/Presenters/Conversations/MessagePresenter.php` -- detail path.
- `app/Domain/Messages/Queries/ConversationThread.php`, `app/Http/Requests/Tickets/Concerns/ValidatesTicketMessages.php` -- the other two callers of `Message::visibleTo`.
- `app/Domain/Realtime/BroadcastRealtimeEvents.php::toConversation` -- personal channel of the assignee.
- `app/Providers/AppServiceProvider.php::register` -- contract binding.
- `resources/js/components/tickets/LinkedMessages.vue`, `pages/tickets/Show.vue`, `types/tickets.ts`, `lib/tickets.ts`; quote markup to mirror: `MessageBubble.vue:187`. `AppSidebar.vue` already filters by permission.
- Tests: `tests/Arch/TicketsTest.php` (Tickets isolation, `ticket_messages` naming), `Tickets/TicketDetailTest.php`, `Attachments/AttachmentDownloadTest.php`, `Realtime/{ChannelAuthorization,BroadcastEvents}Test.php`, `Conversations/ConversationAccessTest.php`.

## Tasks & Acceptance

**Execution:**
- [x] docs/07 Q60 + (Q60) in docs/01, 02, 03, 05, 06 -- written during planning; keep in the PR.
- [x] `app/Domain/Messages/Contracts/LinkedMessageAccess.php` -- interface, see Design Notes -- keeps the dependency direction.
- [x] `app/Domain/Tickets/Queries/VisibleTicketMessages.php` + binding in `AppServiceProvider::register` -- implements it from `Ticket::query()->visibleTo(` -- E04-REQ-63.
- [x] `Message.php` -- add `inVisibleConversations`, widen `visibleTo` -- E04-REQ-63/64.
- [x] `ConversationThread.php`, `ValidatesTicketMessages.php` -- switch to `inVisibleConversations` -- must not change.
- [x] `LinkedMessages.php` -- constrained `replyTo` eager load; update docblock -- E04-REQ-64.
- [x] `MessagePresenter::linked()` + `TicketController::show` -- whitelisted payload; `present()` unchanged -- Q60 §1.
- [x] `BroadcastRealtimeEvents::toConversation` -- add the personal channel only if the assignee is active and `can('view', $conversation)` -- Q60 §7.
- [x] Refresh the now-false « avant le Lot 4 » comments: `AttachmentController`, `Attachment::visibleTo`, `routes/web.php`, `attachment roles` dataset (the 404 stays: no linked ticket).
- [x] Front: type `LinkedMessage`; quote block and hint in `LinkedMessages.vue` / `Show.vue`; pure helper `showsLinkedOnlyHint(ticket)` in `lib/tickets.ts` (`hasConversation && conversationId === null`) with a Vitest case.
- [x] `tests/Feature/Tickets/IntervenantAccessTest.php` (matrix), plus `TicketDetailTest` « hides the linked messages… » rewritten to expect `m1` without a link. Extend the existing channel and broadcast tests.
- [x] `tests/Arch/TicketsTest.php` -- callers rule below.

**Acceptance Criteria:**
- INV-1: WHEN `tests/Arch` runs, `visibleTo` on messages shall be called in `app/` only by `Attachment.php` and `LinkedMessages.php`; no other production file may use the widened scope.
- E04-REQ-64: WHEN a spy `LinkedMessageAccess` is bound, the agent's conversation list, thread, reply, ticket creation from messages and attach, and any user's dashboard, customer page, participant page and ticket list shall call it zero times; the ticket detail and a file download shall call it at least once.
- E04-REQ-66: WHILE the user lacks `conversations.view`, `navigation.openConversations` shall be null, `realtime.conversations` empty, `realtime.unrouted` null, and customer and participant `conversations` null, even when the ticket's author is that participant.
- E04-REQ-63: WHILE the user cannot see the conversation, the detail shall show the Q60 hint and no « Voir dans la conversation »; WHILE they can, the reverse.
- The ticket detail shall run the same number of queries for 2 and 20 linked messages.
- INV-6: WHEN `vendor/bin/pest` runs, the whole suite shall pass on PostgreSQL.

## Implementation Notes

## Plan Change Log

## Review Triage Log

| id | sev | finding | decision |
|---|---|---|---|
| 1 | minor | a failing assignee lookup could drop the conversation and team signals | fixed (caught inside `assigneeSees`, ids logged + test) |
| 2 | minor | hint rendered above the linked messages, spec says below | fixed (moved below) |
## Design Notes

**Scopes:**
```php
interface LinkedMessageAccess {
    /** Sous-requête des `message_id` liés à un ticket visible. */
    public function messageIds(User $user, Perimeter $perimeter): \Illuminate\Database\Query\Builder;
}
// Message::visibleTo — build $perimeter once, group the OR so callers can chain safely
$query->where(fn (Builder $q) => $q
    ->where(fn (Builder $c) => $c->inVisibleConversations($user, $perimeter))
    ->orWhere(fn (Builder $l) => $l->withoutNotes()->whereIn('messages.id', $linked)));
```
`$linked` = `DB::table('ticket_messages')->select('message_id')->whereIn('ticket_id', Ticket::query()->visibleTo(…)->select('tickets.id'))`. The outer grouping is the critical line: an ungrouped `orWhere` would escape `whereKey` and conversation filters. An unbound contract throws, so it fails closed.

**Quote:** `'replyTo' => fn ($q) => $q->visibleTo($user, $perimeter)->withoutNotes()->with(['sender', 'senderUser:id,name'])`. A hidden quote loads as null.

**Read paths** (all places where message content, files or signals leave the server):

| Path | Rule after this story | Intervener on G |
|---|---|---|
| `tickets.show` linkedMessages, replyTo | `Message::visibleTo` | linked only |
| `tickets.show` comments, history | visible ticket; no message text | allowed |
| `attachments.download`, `.preview` | `Attachment` → `Message::visibleTo` | linked only, else 404 |
| `conversations.index`, `.show` (last message, thread, badges, counters) | `can:conversations.view`, then `Conversation::visibleTo` | 403 |
| conversation writes (reply, retry, note, state, tickets, attach) | `can:conversations.view` first | 403 |
| `customers.show`, `participants.show` conversations | `RelatedConversations` | null |
| `navigation.*`, `realtime` props, dashboard | permission | null / empty |
| `/broadcasting/auth` | channel classes | 403, except own `user.{id}` |
| broadcasts to `user.{id}` | assignee can still view | none |

There is no message search and no export. Ticket and customer search do not read `messages`. A later story that adds a reader of `messages` must add a row here and a test.

**Risks:** (1) ungrouped OR — chained-scope tests plus X/m4. (2) Payload leak through `present()` — exact-key test. (3) A future caller picking the wide scope — arch and spy tests. (4) Broadcast change adds one user read per event with an assignee; it stays inside `guarded()`. (5) Q60 unconfirmed — hint, payload and assignee check are each isolated.

## Verification

**Commands:**
- `docker compose exec app vendor/bin/pest tests/Feature/Tickets tests/Feature/Attachments tests/Feature/Conversations tests/Feature/Customers tests/Feature/Realtime tests/Feature/NavigationPropsTest.php tests/Arch` -- expected: green.
- `docker compose exec app vendor/bin/pest` -- expected: whole suite green on PostgreSQL.
- `docker compose exec app vendor/bin/pint --test`, `… vendor/bin/phpstan analyse --no-progress`, `… npx eslint .`, `… npx vue-tsc --noEmit`, `… npm test`, `… npm run build` -- expected: all clean.

**Manual checks (if no CLI):**
- Dev stack, after `docker compose restart queue-telegram queue-default`: a throwaway intervener follows P07 on a ticket created from the test group (never in tests or commits): two messages and the photo visible, hint shown, no « Conversations » entry, conversation URL « Vous n'avez pas accès à cette page. », unlinked file 404, status and comment saved. Deactivate the account afterwards.

## Auto Run Result

Status: built. Full Pest 1516 passed (7825 assertions), Vitest 101, Pint, phpstan 0, eslint, vue-tsc, build clean, no secrets. Real stack check (throwaway intervener, deactivated afterwards): ticket SAV-000003 shows the single linked message out of 11 with the hint, no « Conversations » nav, no conversation link, no « Modifier »; direct access to /conversations/1 is refused. New decision: Q60 (À confirmer).
