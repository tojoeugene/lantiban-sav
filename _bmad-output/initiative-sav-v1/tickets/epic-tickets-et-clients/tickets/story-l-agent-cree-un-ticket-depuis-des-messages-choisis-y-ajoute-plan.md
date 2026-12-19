---
title: "L'agent crée un ticket depuis des messages choisis, y ajoute une relance et lie un message à deux tickets"
type: feature
ticket: '3'
created: '2026-12-19'
status: built
baseline_revision: '49c2f4957a604b75ade3b26573a9fcc6161d3f69'
route: full
route_source: auto
risk: high
review: quick
review_source: pinned
lenses_ran: [quick]
review_loop_iteration: 1
followup_review_recommended: false
context:
  - _bmad-output/initiative-sav-v1/tickets/epic-tickets-et-clients/tickets/story-l-agent-cree-un-ticket-depuis-des-messages-choisis-y-ajoute.md
  - _bmad-output/initiative-sav-v1/ux-system-sav/DESIGN.md
  - _bmad-output/initiative-sav-v1/ux-system-sav/EXPERIENCE.md
  - _bmad-output/initiative-sav-v1/ux-system-sav/mockups/prototype/index.html
  - _bmad-output/initiative-sav-v1/ux-system-sav/mockups/prototype/app.js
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

**Traces:** E04-REQ-27, E04-REQ-28, E04-REQ-29, E04-REQ-30, E04-REQ-31, E04-REQ-32, E04-REQ-33, E04-REQ-34, E04-REQ-35, E04-REQ-36, E04-REQ-37, E04-REQ-38, E04-REQ-39, E04-REQ-40, E04-REQ-41, E04-REQ-42, INV-1, INV-6, INV-7

**Problem:** Story 4.2 created tickets without a conversation only: `tickets.conversation_id` is never written, `ticket_messages` does not exist, `tickets.attach_messages` guards nothing, the thread has no selection mode, no pastilles, and the context panel and ticket detail show no tickets/messages. Q51 left refusals, selection-bar states, `S`/`T`/quick action, dialog content, the « same customer » reading, add-dialog texts, panel size, pastille order, detail content and creation history open: written as **Q56** (« À confirmer », docs/07) and already carried with (Q56) into docs/01 F09, 02 R31, 03 §3.2 §4.2 §4.3, 04 (`ticket_messages`, `activity_logs`), 06 §2 during planning.

**Approach:** Migration `ticket_messages`; one writer `App\Domain\Tickets\TicketMessageLinks` (re-checks R31 in the caller's transaction, `ON CONFLICT DO NOTHING RETURNING`); `CreateTicket` gains an optional conversation + message ids; new `AddMessagesToTicket` action and `TicketMessagesAdded` event; three Tickets queries (badges per message, tickets of a conversation, linked messages); `ConversationTicketController` with two nested routes; thread selection mode, pastilles, quick action, add dialog, panel section and ticket-detail « Messages liés ».

## Boundaries & Constraints

**Always:**
- **INV-1:** both routes sit inside `can:conversations.view`; create adds `can:tickets.create`, add adds `can:tickets.attach_messages` (403 before anything). Then the FormRequest `authorize()` resolves the conversation through `ResolvesVisibleConversation` (404) and checks new `ConversationPolicy::createTicket` / `attachMessages` (permission + `Conversation::visibleTo`). The ticket of an add is `Ticket::query()->visibleTo($user)->where('tickets.conversation_id', $conversation->id)->findOrFail(...)`: other conversation, none, invisible or unknown → 404 (Q56 §1). Pastilles, panel and add-dialog list read tickets only through `Ticket::visibleTo`; linked messages only through `Message::visibleTo` + `withoutNotes`. No role name (`tests/Arch/NoRoleChecksTest.php`).
- **R31/Q51 guard twice:** the request refuses (nothing written, no number consumed) unless every id is a visible, non-internal message of the route's conversation; `TicketMessageLinks::attach` re-checks ticket conversation non-null and every message `conversation_id = ticket.conversation_id` and direction ≠ internal inside the same transaction as the insert, else `ValidationException` (rollback).
- **INV-6:** Pest on PostgreSQL `sav_test`; unique `(ticket_id, message_id)` checked in `pg_indexes`; `resetTicketNumbers()` in every file asserting numbers.
- **INV-7:** creation from messages still assigns only through `AssignmentService::assignTicket`; an add writes no `team_id`/`assigned_user_id`/`ticket_assignments` and does not save the ticket (status, due date, assignment, `updated_at` unchanged).
- Dependency direction (arch spine): Tickets → Messages, never Messages/Conversations → Tickets. No `Message::tickets()` relation; badges are added in the HTTP layer.
- History in the action's transaction: creation `ticket.created` `{"message_ids":[…asc]}` then `ticket.assigned`; add `ticket.messages_added` `{"message_ids":[…added asc]}`; nothing when nothing added. `TicketMessagesAdded` implements `ShouldDispatchAfterCommit`, carries `ticketId` + `messageIds`, no listener, absent from `BroadcastRealtimeEvents` (Q53 §6).
- UI texts exactly as Q51/Q56 (French); statuses from `enums.generated.ts`; everything via `docker compose exec app …`.

**Never:**
- Widening `Message::visibleTo` / `Attachment::visibleTo`, linked messages for users who do not see the conversation, quoted-message reminder on the detail (story 4.7 `story-l-intervenant-suit-ses-tickets-et-lit-seulement-leurs-messag`); status/priority edit or displayed history (4.4); comments (4.5); list views/nav counter (4.6); realtime pastilles, tags, reassignment (epic-organisation-du-travail, Q53).
- Removing a link (Q51 §8); a `TicketMessage` Eloquent model; a JSON endpoint; DB triggers; prefilling title/description; touching `ConversationThread` query, composer, notes, attachments or realtime channels of Lot 3; editing `RolePermissions`/`Permission`.

## I/O & Edge-Case Matrix

Setup `ticketConversation()` (new, `tests/Pest.php`, on top of `ticketPerimeter()`): bot default team Support; group conversation **G** in Support with, in time order, `m1`, `m2` incoming from « Lova » (linked to customer « Boutique Analakely »), `r1` outgoing by agent (sent), `n1` internal note, `m3` incoming « relance » from Lova, `m4` incoming from « Rado » (no fiche); conversation **O** in Support (one incoming `o1`); conversation **L** in Logistique (one incoming). Datasets `ticket create roles` (exists) and new `ticket attach roles` (admin/supervisor/agent 302, observer/intervenant 403).

| ID | Scenario | Input / State | Expected Output / Behavior | Error Handling |
|----|----------|--------------|---------------------------|----------------|
| E04-REQ-29 | Create from selection | agent `POST /conversations/G/tickets` title, team Support, `message_ids [m1,m2]` | 302 back to G, flash « Ticket SAV-000001 créé. »; ticket `conversation_id` G; 2 `ticket_messages` rows; 1 `ticket_assignments` row | — |
| E04-REQ-28 | Note sent | `[m1,n1]` on create; `[n1]` on add | error `message_ids` « Ces messages ne peuvent pas être liés à un ticket. »; 0 tickets/links/activity; sequence untouched | session errors |
| E04-REQ-32 | Other conversation / unknown / duplicate | `[m1,o1]`; `[m1,999999]`; `[m1,m1]` | same error, nothing written | session errors |
| E04-REQ-38 | Bounds | `[]`, missing key; 51 ids (create and add) | « Choisissez au moins un message. »; « Choisissez 50 messages au plus. »; nothing written | session errors |
| E04-REQ-31 | Perimeter / permission | dataset roles on G; agent on L | 302 ×3, 403 observer + intervenant; agent on L 404; 0 tickets, number not consumed | 403 / 404 |
| E04-REQ-30 | Proposals (props) | agent GET G | `teamOptions` like `/tickets`; thread `m1.senderCustomers` = [Boutique Analakely], `m4.senderCustomers` = [], `r1.senderCustomers` = []; observer `teamOptions` = [] | — |
| E04-REQ-33 | Add relance | T1 (from m1,m2), agent `POST /conversations/G/tickets/T1/messages` `[m3]` | 3 links; flash « 1 message ajouté à SAV-000001. »; status, due_at, team, assignee, `updated_at`, assignment rows unchanged | — |
| E04-REQ-35 | Already linked | `[m1,m2]` → T1; `[m2,m4]` → T1 | « Ces messages sont déjà liés à ce ticket. », no activity, no event; then 1 link added, flash « 1 message ajouté à SAV-000001. », activity ids `[m4]` | session errors |
| E04-REQ-36 | Two tickets | T2 created from `[m2]` | m2 linked to T1 and T2; thread `m2.tickets` = `[T1, T2]` (number order) | — |
| E04-REQ-34 | Ticket of O / without conversation | add to ticket of O via G URL; to a ticket with `conversation_id` null | 404, 0 links | 404 |
| E04-REQ-37 | Add permission / ticket perimeter | `ticket attach roles` on T1; agent → Direction ticket of G created by admin | 403 observer + intervenant; 404; 0 links | 403 / 404 |
| E04-REQ-39/40 | Visibility | T1 (Support), T3 of G in Direction created by admin, both linked to m1; agent and admin GET G | agent: `m1.tickets` = [T1], `conversationTickets` `{total:1}`; admin: both, newest first in panel | — |
| E04-REQ-40 | Panel cap | 52 visible tickets of G | `total` 52, `data` 50 newest (`created_at`, `id` desc) | — |
| E04-REQ-41 | Detail | agent GET `/tickets/T1` after add | `linkedMessages` m1, m2, m3 oldest first (author, sentAt, content, attachments), never n1; `conversationId` G; Mamy (Direction) on T3: `linkedMessages` [], `conversationId` null | — |
| E04-REQ-42 | History + event | add with `Event::fake([TicketMessagesAdded::class])` | row `ticket.messages_added` `{"message_ids":[m3]}` subject `ticket`; event once with T1 id and `[m3]`; create: `ticket.created` `{"message_ids":[m1,m2]}` then `ticket.assigned` | rollback: logger throws → 0 links, no event |
| INV-1/R31 | Domain guard | call `TicketMessageLinks::attach` outside a transaction; inside with `o1`, with `n1`, with a ticket without conversation | `LogicException`; `ValidationException` ×3, 0 rows | exceptions |

</intent-contract>

## Code Map

- `app/Domain/Tickets/Actions/CreateTicket.php` -- extend: optional `?Conversation $conversation = null, array $messageIds = []` (LogicException if one without the other); forceFill `conversation_id`; link before `ticket.created`.
- `app/Domain/Tickets/Models/Ticket.php` -- add `conversation()` BelongsTo, `messages()` BelongsToMany(`Message`, `ticket_messages`); keep `#[Fillable]` (no `conversation_id`).
- `app/Domain/Messages/Models/Message.php:142-157` -- `visibleTo`, `withoutNotes`, `timeline` to reuse; read only.
- `app/Http/Requests/Tickets/StoreTicketRequest.php` -- parent of the new create request (rules, messages, `after()`, `fields()`, `team()`…).
- `app/Http/Requests/Conversations/Concerns/ResolvesVisibleConversation.php`, `NoteRequest` -- 404-then-policy pattern.
- `app/Policies/ConversationPolicy.php` -- add `createTicket` (TicketsCreate), `attachMessages` (TicketsAttachMessages) on the private `allows()`.
- `app/Http/Controllers/ConversationController.php::show` -- thread closure (present with badges), new props; `customerOptions` gate becomes `CustomersManage || TicketsCreate`.
- `app/Http/Presenters/Conversations/{ConversationPresenter::detail (can), MessagePresenter::present}`; `app/Http/Presenters/Tickets/TicketPresenter.php` (`teamOptions`, `detail`).
- `app/Http/Controllers/TicketController.php` -- move private `teamOptions()` query to `TicketTeamOptions`; `show` adds linked messages + `conversationId`.
- `app/Domain/Activity/Enums/ActivityAction.php` -- add `TicketMessagesAdded = 'ticket.messages_added'`.
- `app/Domain/Assignments/AssignmentService.php` -- read only (already checks transaction level: copy that guard).
- Front: `pages/conversations/Index.vue` (keyboard handler, `isTyping`), `components/conversations/{ConversationThread,MessageBubble,ContextPanel}.vue`, `components/tickets/{NewTicketDialog,TicketStatusBadge}.vue`, `pages/tickets/Show.vue`, `components/conversations/AttachmentCard.vue`, `lib/{tickets,dates}.ts`, `types/{conversations,tickets}.ts`. Mockup `app.js:258-330` (bubble, chips, selbar, panel), `341-390` (dialogs), `450-470` (detail); `app.css:97,189-206`.
- Tests: `tests/Pest.php` (`ticketPerimeter`, `resetTicketNumbers`, datasets), `tests/Feature/Conversations/ConversationDetailTest.php:323-327` (exact `can` arrays: update), thread-shape assertions, `tests/Feature/Activity/ActivityLogTest.php` (action list guard), `tests/Arch/TicketsTest.php` (`ticketSources`, `appSources`), `database/factories/TicketFactory.php`.

## Tasks & Acceptance

**Execution:**
- [x] docs/07 Q56 + (Q56) in docs/01, 02, 03, 04, 06 -- written during planning; keep in the PR.
- [ ] `database/migrations/2026_12_24_000000_create_ticket_messages_table.php` -- `id`, `ticket_id`/`message_id` FK `restrictOnDelete`, `unique(['ticket_id','message_id'])`, `index('message_id')`, no timestamps (docs/04) -- E04-REQ-35/36, INV-6.
- [ ] `app/Domain/Tickets/TicketMessageLinks.php` -- per « Linking » -- R31, E04-REQ-28/32/35.
- [ ] `Ticket` relations; `CreateTicket` extension; `app/Domain/Tickets/Actions/AddMessagesToTicket.php`; `app/Domain/Tickets/Events/TicketMessagesAdded.php`; `ActivityAction` case -- per « Actions » -- E04-REQ-29/33/42.
- [ ] `app/Domain/Tickets/Queries/{MessageTickets,ConversationTickets,LinkedMessages,TicketTeamOptions}.php` -- per « Queries » -- E04-REQ-30/39/40/41.
- [ ] `ConversationPolicy`, `app/Http/Requests/Tickets/{StoreConversationTicketRequest,AttachTicketMessagesRequest}.php` + `Concerns/ValidatesTicketMessages.php`, `app/Http/Controllers/ConversationTicketController.php`, `routes/web.php`, `ConversationController::show`, presenters, `TicketController` -- per « HTTP » -- E04-REQ-27/29-41.
- [ ] Front -- per « Client »; `php artisan wayfinder:generate --with-form` -- E04-REQ-27/29/30/33/39/40/41.
- [ ] Tests: `tests/Feature/Tickets/{TicketFromMessagesTest,TicketAddMessagesTest,TicketMessageLinksTest}.php`, `tests/Feature/Conversations/ConversationTicketsTest.php`, `TicketDetailTest` (linked messages), `tests/Arch/TicketsTest.php`, `ActivityLogTest`/`ConversationDetailTest` updates, `TicketFactory::forConversation`, `tests/Pest.php` helpers, `resources/js/lib/{selection,tickets}.test.ts` -- one test per matrix row, the story « Verify » scenario as one test, plus AC below.

**Acceptance Criteria:**
- INV-1/R31: WHEN the arch tests run, the string `ticket_messages` shall appear in `app/` only under `app/Domain/Tickets/`, `insert into ticket_messages` only in `TicketMessageLinks.php`, no file under `app/Domain/Messages` or `app/Domain/Conversations` shall import `App\Domain\Tickets`, every `Ticket::query()` in `app/Http` and `app/Domain/Tickets/Queries` shall be followed by `->visibleTo(` (existing test), and `TicketMessagesAdded` shall implement `ShouldDispatchAfterCommit` and be absent from `BroadcastRealtimeEvents::subscribe`.
- E04-REQ-27: WHILE `conversation.can.createTicket` and `can.attachMessages` are false (observer), the thread shall render neither « Sélectionner des messages », nor checkboxes, nor the quick action; `S` shall do nothing.
- E04-REQ-27: WHILE selection mode is open, a checkbox (`aria-label` « Sélectionner ce message ») shall render on incoming messages and replies only; the bar shall read « Aucun message sélectionné » / « 1 message sélectionné » / « {n} messages sélectionnés »; at 50 checked, unchecked boxes shall be disabled; `Échap` and « Annuler » shall close and clear (Vitest on `lib/selection.ts`).
- E04-REQ-30: `proposedCustomer` shall return the fiche only when every selected incoming message has exactly one, identical `senderCustomers` entry; null otherwise or without incoming message (Vitest).
- E04-REQ-29/33: WHEN creation or addition succeeds, the dialog and selection mode shall close and the flash toast shall show; WHEN the server returns a `message_ids` error, the dialog shall show it.
- E04-REQ-39: each badge shall render `{number} · {status label}` in mono and link to `tickets.show`.
- INV-6: WHEN `vendor/bin/pest` runs, the whole suite shall pass on PostgreSQL, earlier stories included.

## Implementation Notes

## Plan Change Log

## Review Triage Log

| id | sev | finding | decision |
|---|---|---|---|
| F1 | minor | dialog preview empty for caption-less media | fixed (falls back to the message type label) |
| F2 | minor | selection bar rendered at the top of the thread | fixed (moved above the composer) |
| F3 | minor | in-transaction refusal used « ce ticket » instead of the R31 wording | fixed (same string as the request validation + test) |
| F4 | minor | observer badge assertion missing | fixed |

## Design Notes

**Linking** — `TicketMessageLinks::attach(Ticket $ticket, array $messageIds): list<int>` (ids added, ascending):
```php
if (DB::transactionLevel() < 1) throw new LogicException(...);           // like AssignmentService
$ids = array_values(array_unique(array_map('intval', $messageIds)));
$valid = $ticket->conversation_id !== null && count($ids) > 0 && Message::query()
    ->whereKey($ids)->where('messages.conversation_id', $ticket->conversation_id)
    ->withoutNotes()->count() === count($ids);
if (! $valid) throw ValidationException::withMessages(['message_ids' => 'Ces messages ne peuvent pas être liés à ce ticket.']);
$rows = DB::select('insert into ticket_messages (ticket_id, message_id) values '.implode(',', array_fill(0, count($ids), '(?, ?)'))
    .' on conflict (ticket_id, message_id) do nothing returning message_id', $bindings, false);
```
Wording: the request's own message is « Ces messages ne peuvent pas être liés à un ticket. » (Q56 §1); the domain fallback says « … à ce ticket. » — keep both, only the request text is user-facing in tests.

**Actions** — `CreateTicket`: after `save()`, if conversation: `$linked = $links->attach($ticket, $messageIds)`; `record(..., TicketCreated, $ticket, $conversation ? ['message_ids' => $linked] : [])`; then `assignTicket`; then `TicketCreated::dispatch`. `AddMessagesToTicket::handle(User $by, Conversation $conversation, Ticket $ticket, array $messageIds): list<int>` in `DB::transaction`: if `$ticket->conversation_id !== $conversation->id` → `ValidationException` (`message_ids`, « Ces messages ne peuvent pas être liés à ce ticket. »); `$added = attach(...)`; `$added === []` → `ValidationException` « Ces messages sont déjà liés à ce ticket. »; `record($by, TicketMessagesAdded, $ticket, ['message_ids' => $added])`; `TicketMessagesAdded::dispatch($ticket->id, $added)`. Never `$ticket->save()`.

**Queries** (all in `app/Domain/Tickets/Queries`):
- `MessageTickets::handle(User, Perimeter, list<int> $messageIds): array<int, list<Ticket>>` — `Ticket::query()->visibleTo(...)->join('ticket_messages', 'ticket_messages.ticket_id', '=', 'tickets.id')->whereIn('ticket_messages.message_id', $ids)->orderByRaw("CAST(substring(tickets.ticket_number from '([0-9]+)$') AS bigint)")->orderBy('tickets.id')->get(['tickets.id','tickets.ticket_number','tickets.status','ticket_messages.message_id as linked_message_id'])` grouped by `linked_message_id`; `[]` for no ids (no query).
- `ConversationTickets::handle(User, Perimeter, Conversation): array{total: int, tickets: Collection<int, Ticket>}` — `visibleTo` + `where conversation_id`; `count()`; then `orderByDesc('created_at')->orderByDesc('id')->limit(50)->get(['id','ticket_number','title','status'])`.
- `LinkedMessages::handle(User, Perimeter, Ticket): Collection<int, Message>` — `$ticket->messages()->visibleTo($user, $perimeter)->withoutNotes()->with(['sender','senderUser:id,name','replyTo.sender','replyTo.senderUser:id,name','attachments'])->orderByRaw('COALESCE(messages.telegram_date, messages.created_at) ASC, messages.id ASC')->get()`; `collect()` when `conversation_id` null.
- `TicketTeamOptions::handle(): Collection<int, Team>` — the body of today's `TicketController::teamOptions` (teams by name/id, `activeMembers` by name/id). Consolidate: two callers now, one definition.

**HTTP:**
- Routes (inside `can:conversations.view`): `can:tickets.create` → `POST /conversations/{conversation}/tickets` `conversations.tickets.store`; `can:tickets.attach_messages` → `POST /conversations/{conversation}/tickets/{ticket}/messages` `conversations.tickets.messages.store`; `where` `[0-9]{1,18}` on both params.
- `Concerns/ValidatesTicketMessages` (trait): rules `message_ids` `['required','array','min:1','max:50']`, `message_ids.*` `['integer','distinct']`; messages: required/min « Choisissez au moins un message. », max « Choisissez 50 messages au plus. », `array`, `*.integer`, `*.distinct` « Ces messages ne peuvent pas être liés à un ticket. »; an `after` check (skipped if `message_ids` errors exist): `Message::query()->visibleTo($user)->withoutNotes()->where('messages.conversation_id', $conversation->id)->whereKey($ids)->count() !== count($ids)` → same text on `message_ids`; `messageIds(): list<int>`.
- `StoreConversationTicketRequest extends StoreTicketRequest` + `ResolvesVisibleConversation` + trait: `authorize()` = `Gate::forUser($user)->allows('createTicket', $this->conversation())`; `rules()`/`messages()`/`after()` merge parent's and trait's.
- `AttachTicketMessagesRequest`: same trait; `authorize()` resolves conversation (404), ticket (404 as in Always), then `attachMessages` gate; `ticket(): Ticket` memoized.
- `ConversationTicketController@store`: `CreateTicket::handle(..., $request->conversation(), $request->messageIds())`, flash « Ticket {n} créé. », `back(fallback: route('conversations.show', $conversation))`. `@attachMessages`: `$added = AddMessagesToTicket::handle(...)`, flash `count === 1 ? "1 message ajouté à {n}." : "{count} messages ajoutés à {n}."`, back.
- `ConversationController::show` (inject `MessageTickets`, `ConversationTickets`, `TicketTeamOptions`, `TicketPresenter`): thread closure loads `$window['messages']->loadMissing(['sender.customers' => fn ($q) => $q->select('customers.id','customers.name')->orderByRaw('lower(customers.name)')->orderBy('customers.id')])`, `$badges = $messageTickets->handle($user, $perimeter, ids)`, maps `present($message, $badges[$id] ?? [])`. New props: `conversationTickets` closure `{total, data:[{id,number,title,status}]}`; `teamOptions` closure (`[]` unless `$user->can('createTicket', $current)`). `MessagePresenter::present(Message $message, array $tickets = [])` adds `tickets: [{id, number, status}]` and `senderCustomers: [{id,name}]` (incoming with loaded `sender.customers`, else `[]`). `ConversationPresenter::detail` `can` adds `createTicket`, `attachMessages`.
- `TicketController@show`: eager `conversation`; props add `linkedMessages` (`MessagePresenter::present` of `LinkedMessages`) and `ticket.conversationId` = id when `$user->can('view', $found->conversation)`, else null.

**Client:**
- `lib/selection.ts` (+ test): `MAX_SELECTION = 50`, `isSelectable(m)` (direction ≠ Internal), `toggleSelected(ids: Set<number>, id): Set<number>` (refuses beyond 50), `selectionLabel(n)`, `messagesToAddLabel(n)` (« 1 message à ajouter. » / « {n} messages à ajouter. »), `inThreadOrder(messages, ids)`, `messageIdsError(errors)` (first of `message_ids` / `message_ids.*`). `lib/tickets.ts` (+ test): `proposedCustomer(messages)`, `defaultTeamForConversation(teamOptions, conversationTeamId)` (conversation team if present in options, else `defaultTeamId`).
- `ConversationThread.vue`: `selecting` + `selected` state (reset on conversation id change, kept across thread reloads, ids no longer present dropped); header button « Sélectionner des messages » (`aria-pressed`, shown when `can.createTicket || can.attachMessages`); new `SelectionBar.vue` (`role="region"`, `aria-label="Sélection"`, label, « Créer un ticket » if `can.createTicket`, « Ajouter à un ticket existant » if `can.attachMessages` and disabled when `conversationTickets.total === 0`, « Annuler »); `defineExpose` adds `openSelection`, `closeSelection`, `createFromSelection`. Receives `conversationTickets`, `teamOptions`, `customerOptions`.
- `MessageBubble.vue`: props `selecting`, `selected`, `selectable`, `selectDisabled`, `canCreateTicket`; checkbox before content; quick action button (icon `Ticket`, title/aria « Créer un ticket à partir de ce message », same hover opacity as the quote button, hidden while selecting); badges under the content via new `components/tickets/TicketChip.vue` (`Link` to `tickets.show`, DESIGN `ticket-chip`: card bg, primary text, border, `rounded-sm`, mono) « {number} · {TicketStatusLabels[status]} »; selected bubble outlined in primary.
- `NewTicketDialog.vue`: optional prop `source?: { conversationId: number; messages: ThreadMessage[]; teamId: number | null }`; when set: preview block « Messages liés ({n}) » (author, `formatRelative` date with `formatFull` as title, `content ?? notice` truncated) above the fields, `team_id = defaultTeamForConversation(...)`, customer preset from `proposedCustomer` (name shown, « Aucun » clears), `message_ids` sent, posts to `conversations.tickets.store`, `messageIdsError` shown above the preview; emits `created` on success. Without `source`, unchanged behaviour (story 4.2 tests keep passing).
- New `components/tickets/AddToTicketDialog.vue`: title « Ajouter à un ticket existant », `messagesToAddLabel(n)` + « Seuls les tickets de cette conversation sont proposés. », radio per ticket (mono number, `TicketStatusBadge`, title), first preselected, « Annuler » / « Ajouter », `useForm({ message_ids })` posting to `conversations.tickets.messages.store`, error shown, emits `added`.
- `ContextPanel.vue`: after the client/group blocks, overline « Tickets de cette conversation ({total}) », rows (mono number + `TicketStatusBadge`, title) as `Link`s, else « Aucun ticket. »; update the header comment.
- `pages/conversations/Index.vue`: props `conversationTickets?`, `teamOptions?`; `onKeydown`: `s`/`S` → `openSelection()` when allowed, `t`/`T` → `createFromSelection()`, `Escape` → `closeSelection()` (existing `isTyping` guard keeps dialogs and fields out).
- `pages/tickets/Show.vue` + new `components/tickets/LinkedMessages.vue`: section « Messages liés ({n}) » when `hasConversation` (author bold, `formatFull` date, `content ?? notice`, `AttachmentCard`s), « Aucun message lié. » when empty; header link « Voir dans la conversation » (`conversations.show(conversationId)`) when `conversationId !== null`.
- Types: `ThreadMessage` + `tickets: TicketBadge[]`, `senderCustomers: NamedRef[]`; `ConversationDetail.can` + `createTicket`, `attachMessages`; `TicketBadge`, `ConversationTicketList` in `types/tickets.ts`; `TicketDetail.conversationId`.

**Tests** — `ticketConversation()` returns `{users, teams, conversations: {G, O, L}, messages: {m1,m2,r1,n1,m3,m4,o1}, customers: {boutique}}`; helpers `storeConversationTicket(Conversation, array $overrides)` (valid defaults: title, Support, `[m1,m2]`) and `attachTicketMessages(Conversation, Ticket, array $ids)`; `TicketFactory::forConversation(Conversation)`; tests link fixtures with `DB::table('ticket_messages')->insert` (test code, outside `app/`). Rollback test: `$this->mock(ActivityLogger::class)->shouldReceive('record')->andThrow(...)` as `CustomerActivityTest:68` (the add records once).

**Risks:** (1) R31 breach (message or ticket of another conversation) — nested 404 + request check + in-transaction re-check, each tested. (2) Badge/panel leak of an invisible ticket — `Ticket::visibleTo` only, perimeter tests per role, arch regex. (3) Note linked or shown — `withoutNotes` in request, linker and detail query. (4) Number consumed by a refused creation — all checks in the request, sequence asserted untouched. (5) Duplicate link under concurrency — unique index + `ON CONFLICT … RETURNING`, so the log lists only real additions. (6) Lot 3 regressions: thread prop shape and exact `can` arrays in existing tests, two extra queries per thread reload (badges, customers: bounded by 1 000 ids) — update assertions, no N+1. (7) Messages→Tickets dependency creeping in via a relation — arch test. (8) `S`/`T`/`Échap` firing while typing or inside a dialog — existing `isTyping` guard; `S` ignored without permission.

## Verification

**Commands:**
- `docker compose exec app php artisan migrate` then `… migrate:rollback --step=1` and `… migrate` -- expected: `ticket_messages` created, dropped, recreated cleanly.
- `docker compose exec app php artisan wayfinder:generate --with-form` -- expected: `@/routes/conversations/tickets` (+ `messages`) generated.
- `docker compose exec app vendor/bin/pest tests/Feature/Tickets tests/Feature/Conversations tests/Feature/Activity tests/Arch` -- expected: green.
- `docker compose exec app vendor/bin/pest` -- expected: whole suite green.
- `docker compose exec app vendor/bin/pint --test`, `… vendor/bin/phpstan analyse --no-progress`, `… npx eslint .`, `… npx vue-tsc --noEmit`, `… npm test`, `… npm run build` -- expected: all clean.
- `docker compose exec app php artisan enums:export && git diff --exit-code resources/js/types/enums.generated.ts` -- expected: no diff (no new enum).

**Manual checks (if no CLI):**
- Dev stack, throwaway agent in the bot's default team, test group (manual only, never in tests/commits): `S`, tick two messages → « Créer un ticket » → toast, two badges, panel « Tickets de cette conversation (1) »; tick a later message → « Ajouter à un ticket existant » → « 1 message ajouté à … »; a note has no checkbox; `/tickets/{id}` lists the three messages with « Voir dans la conversation ».

## Auto Run Result

Status: built. Full Pest 1360 passed (6835 assertions), Vitest 88, Pint, phpstan 0, eslint, vue-tsc, build, enums export clean, no secrets. Real stack check (throwaway admin, deactivated afterwards): selection mode, 2 messages selected, ticket SAV-000002 created with proposed client and team, badges on both messages, « Tickets de cette conversation (1) » in the panel, « Messages liés (2) » on the ticket page. New decision: Q56 (À confirmer). Not browser-tested: « Ajouter à un ticket existant », keyboard shortcuts S/T.
