---
title: "L'agent ajoute des notes internes jamais envoyées et ferme, rouvre ou priorise la conversation"
type: feature
ticket: '3'
created: '2026-12-18'
status: built
baseline_revision: 5f1420a5ac95b18f3e2d5bfffb5ca0009c9bca27
route: full
route_source: auto
risk: high
review: quick
review_source: pinned
lenses_ran: [quick]
review_loop_iteration: 1
followup_review_recommended: false
context:
  - _bmad-output/initiative-sav-v1/tickets/epic-conversations/tickets/story-l-agent-ajoute-des-notes-internes-jamais-envoyees-et-ferme-r.md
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

**Traces:** E03-REQ-34, E03-REQ-35, E03-REQ-36, E03-REQ-37, E03-REQ-38, E03-REQ-39, E03-REQ-40, E03-REQ-41, E03-REQ-42, INV-1, INV-2, INV-5, INV-6

**Problem:** After 3.2 an agent can reply, but cannot leave an internal note, close, reopen or reprioritise a conversation. The composer has one tab. `ConversationPolicy` has `addNote` but no route uses it. There is no policy for `conversations.update`. `ActivityAction` knows only `message.sent` and `message.retried`.

**Approach:** One vertical slice.
- `POST /conversations/{id}/notes` runs `AddInternalNote`. In one transaction it stores an `internal` `text` message with no send status and writes `message.note_added`. It never touches the conversation row, the queue or Telegram.
- `PUT /conversations/{id}/statut` and `PUT /conversations/{id}/priorite` take an explicit target value from the PHP enums. `ChangeConversationStatus` / `ChangeConversationPriority` lock the row, do nothing when the value is already in place, and otherwise save it and log `{from, to}`.
- The composer gains the « Note interne » tab. Each tab keeps its own draft.
- The thread header gains « Fermer »/« Rouvrir » and the « Priorité » menu, behind the new `can.update`.
- Missing rules are written as **Q46** (« À confirmer »): note length and texts, one draft per tab, explicit values instead of a toggle, lock with last-write-wins, closing does not touch replies/unread, automatic reopen not logged, history shape, toasts. Q46 is already carried into docs/07 v1.15, docs/01 F06/F08, docs/02 R09/R25, docs/03 §3.2, docs/04 and docs/06 §2.

## Boundaries & Constraints

**Always:**
- **INV-1:**
  - Note route under `can:conversations.view` then `can:notes.create`; status and priority routes under `can:conversations.view` then `can:conversations.update` (403 first).
  - Then `Conversation::query()->visibleTo($user)->findOrFail()` (404), then the policy (`addNote` / new `update`).
  - No implicit binding; ids constrained `[0-9]{1,18}`. No role name in `app/` (`tests/Arch/NoRoleChecksTest.php` stays green).
- **INV-2:**
  - `AddInternalNote` hard-codes `direction = internal` and `send_status = null`; it reads no direction or status from input.
  - It never references `SendPendingMessages`, `TelegramClient`, `Http` or `Queue`.
  - The existing `tests/Arch/OutboundQueueTest.php` lists stay exactly as they are; a new arch test guards `AddInternalNote`.
- **INV-5:** `created_at` and `updated_at` are UTC. Props keep ISO `Z` dates.
- **INV-6:** Pest on PostgreSQL `sav_test`, `Http::preventStrayRequests()` on (TestCase), no real Telegram call.
- **AD-12:** history is written in the action's transaction, through `ActivityLogger` only. `details` never holds the note text.
- **AD-4:** events implement `ShouldDispatchAfterCommit`, carry ids only and have no listener.
- **AD-11:** statuses and priorities come from `ConversationStatus` / `ConversationPriority` (already exported to `enums.generated.ts`). No value or label string in TypeScript.
- UI texts in French, exactly as in Q46 and EXPERIENCE.md.

**Never:**
- 3.4/3.5: no file on a note, no « Joindre ». 3.6: no Reverb, no listener, no live update. Epic organisation-du-travail: no `@mentions`, no history display, no assignment (`*_assignments` untouched), no `?` help dialog.
- Do not change Lot 2 reception (`RecordIncomingMessage` keeps reopening on an incoming message, with no history line). Do not change the reply/retry/send path (`ReplyToConversation`, `RetryReply`, `SendNextReply`, `SendPendingMessages`, `ReplyRequest`, `ReplyController`), `RolePermissions.php`, migrations, `compose.yaml` or `ci.yml`.
- No migration, no DB trigger or check constraint, no new package, no `fetch`, no toggle endpoint, no optimistic version column.

## I/O & Edge-Case Matrix

Dataset: `conversationPerimeter()` (Support/Logistique; one user per role; S-open, S-closed, L-assigned, L-free, N-none). « Note route » = POST `conversations.notes.store`; « status/priority route » = PUT `conversations.status.update` / `conversations.priority.update`.

| ID | Scenario | Input / State | Expected Output / Behavior | Error Handling |
|----|----------|--------------|---------------------------|----------------|
| E03-REQ-34, E03-REQ-35 | Record a note | Agent posts `content` « Client rappelé » on S-open with `Queue::fake()` | 302 to `conversations.show`. One message: `internal`, `text`, that content, `sender_user_id` = agent, `telegram_chat_id` = the conversation's, `send_status`/`telegram_message_id`/`telegram_date`/`send_attempted_at` null. `Queue::assertNothingPushed()`, `Http::assertNothingSent()`. `NoteAdded` dispatched with (messageId, conversationId) | — |
| E03-REQ-34 | Forged fields | Body adds `direction=outgoing`, `send_status=pending`, `reply_to`=an incoming id | Stored exactly as the row above (internal, null status, null reply_to). No job | Ignored |
| E03-REQ-34 | Validation | `content` `""`, `"   \n "`, 4 097 chars; 4 096 chars | First three: error on `content` (« Saisissez une note. » / « La note ne doit pas dépasser 4 096 caractères. »), no message, no log. 4 096 accepted | Inertia error bag |
| E03-REQ-37, E03-REQ-41 | Note leaves the conversation alone | S-closed with unread 2, `last_message_at` yesterday 10:00Z, `updated_at` frozen; note posted (redirect not followed) | `unread_count` 2, `last_message_at` and `updated_at` unchanged, status `closed`, priority unchanged | — |
| E03-REQ-36, INV-1 | Note R17 dataset | Post as admin / supervisor / agent / observer / intervenant on S-open; agent on L-free; agent on id 999999 | 302 / 302 / 302 / 403 / 403; 404; 404. After each refusal: no message, no `activity_logs` row | 403 then 404 |
| E03-REQ-35 | Send job on a note-only chat | Chat whose only message is a note (via the route); `runSendJob(chatId)` | `Http::assertNothingSent()`, note unchanged, job not released | — |
| INV-2 | Notes and replies mixed | Sync queue, `fakeTelegram(['sendMessage' => ['sendMessage.ok', 'sendMessage.ok_556']])`; post reply « R1 », note « N1 secret », reply « R2 », note « N2 secret » | Exactly 2 `sendMessage` requests, texts R1 then R2. No recorded request body contains « secret ». Both notes have `send_status` and `telegram_message_id` null | — |
| E03-REQ-38 | Close then reopen | Agent PUTs `status=closed` on S-open, then `status=open` | `closed`, then `open`. Flash toast « Conversation fermée. Elle se rouvrira au prochain message du client. », then « Conversation rouverte. ». Detail prop `status` `closed`, then `open` | — |
| E03-REQ-39 | Priority | Agent PUTs `priority=urgent` on S-open (normal) | `urgent`. No flash toast. Detail prop `priority` `urgent` | — |
| E03-REQ-39 | Unknown values | `priority` `critique`, `""`, missing; `status` `archived`, `CLOSED` | Errors « Priorité inconnue. » / « Statut inconnu. »; row and `updated_at` unchanged; no log, no event | Inertia error bag |
| E03-REQ-40, INV-1 | Status/priority R17 dataset | Both routes as the five roles on S-open; agent on L-free; out-of-perimeter request with an invalid value | 302 ×3, 403 ×2; 404; 404 (perimeter before validation). After each refusal: row unchanged, no log | 403 then 404 |
| E03-REQ-40 | Buttons hidden | Detail props for observer / agent / admin | `can` = `{reply:false, addNote:false, update:false}` / all true / all true | — |
| E03-REQ-42 | History | Note; priority normal→urgent; urgent again; close; close again; reopen | Rows in order: (agent, `message.note_added`, `message`, note id, `{conversation_id}`), (`conversation.priority_changed`, `conversation`, id, `{from:'normal', to:'urgent'}`), (`conversation.closed`, `{from:'open', to:'closed'}`), (`conversation.reopened`, `{from:'closed', to:'open'}`). The repeated values add no row and no event. No `details` contains the note text | — |
| E03-REQ-42 | Atomic | `ActivityLogger` bound to a mock that throws; post a note, then PUT close | 500. No note stored; status still `open` | Rolled back |
| E03-REQ-42 | Concurrency (Q46 §3) | Two stale `Conversation` instances of S-open (open, normal). A closes, then B closes; A sets `high`, then B sets `urgent` | One `conversation.closed` row only. Priority rows `{normal→high}` then `{high→urgent}`: the old value is re-read under the lock, not taken from the stale instance | Last write wins |
| E03-REQ-41 | Reply keeps closed; incoming reopens | Bot with a secret; `receiveTelegramUpdate($bot, 'private_text')`; close through the route; post a reply (`Queue::fake`); then receive `private_text_second` | `closed` after the reply. `open` after the incoming message. No `conversation.reopened` row for the automatic reopen | — |
| E03-REQ-38 | Closing keeps replies (Q46 §4) | S-open with one `pending()` and one `failed(BotBlocked)` reply; close; then retry the failed one | Both replies unchanged by the close. The retry gives `pending`; the conversation stays `closed`. Unread unchanged by the PUT | — |

</intent-contract>

## Code Map

- `app/Domain/Activity/Enums/ActivityAction.php` -- add 4 cases. `ActivityLogger::record(?User, ActivityAction, Model $subject, array $details)`; the morph map already has `conversation` and `message`.
- `app/Domain/Conversations/Enums/{ConversationStatus,ConversationPriority}.php` -- values and French labels already exist and are already exported. Reuse; do not edit.
- `app/Domain/Conversations/Models/Conversation.php` -- casts `status` and `priority` to the enums. Model `save()` sets `updated_at`.
- `app/Domain/Messages/Actions/ReplyToConversation.php` -- pattern for `forceCreate` + `ActivityLogger` inside `DB::transaction`. Read only.
- `app/Domain/Messages/Events/MessageSent.php` -- event pattern (`ShouldDispatchAfterCommit`, `Dispatchable`, readonly ids).
- `app/Policies/ConversationPolicy.php` -- `allows(user, Permission, conversation)`; `addNote` uses `NotesCreate`. Add `update` with `ConversationsUpdate`. `Permission::ConversationsUpdate` (`conversations.update`) is held by admin, supervisor and agent (R17 row « Changer le statut ou la priorité »).
- `app/Http/Requests/Conversations/ReplyRequest.php`, `app/Http/Controllers/ReplyController.php` -- patterns for `authorize()` with a perimeter lookup and for `back(fallback: …)`. Do not modify.
- `app/Http/Controllers/Admin/BotController.php` -- `Inertia::flash('toast', ['type' => 'success', 'message' => …])`; `resources/js/lib/flashToast.ts` shows it.
- `app/Http/Presenters/Conversations/ConversationPresenter.php::detail()` -- `can` array and `readOnly`. Add `update`; `readOnly` stays `! reply && ! addNote`.
- `app/Domain/Messages/Actions/RecordIncomingMessage.php` -- line ~95 reopens on an incoming message. Read only.
- `routes/web.php` -- the `can:conversations.view` group with the nested `can:messages.reply` group. Add sibling groups.
- `resources/js/components/conversations/ReplyComposer.vue` -- single-tab composer (`useForm`, `store`, quote box, `Ctrl+Entrée`, `defineExpose({focus})`). Extend it in place; do not rename.
- `resources/js/components/conversations/ConversationThread.vue` -- header (`StatusPill`, `PriorityIndicator`), composer under `v-if="conversation.can.reply"`, `quote()`, `defineExpose({focusComposer})`.
- `resources/js/components/conversations/MessageBubble.vue` -- already renders an internal note centred on `bg-note` with the literal « Note interne · jamais envoyée au client ». `quotable` is false for notes.
- `resources/js/pages/conversations/Index.vue` -- `onKeydown` (`isTyping`, `R` → `threadView.value?.focusComposer()`).
- `resources/js/components/ui/dropdown-menu/` -- `DropdownMenuRadioGroup` / `DropdownMenuRadioItem` exist. `resources/js/types/conversations.ts` -- `ConversationDetail.can`.
- `tests/Pest.php` -- `conversationPerimeter`, `actingAsRole`, `storeReply`, `runSendJob`, `fakeTelegram`, `telegramBotWithSecret`, `receiveTelegramUpdate($bot, fixture, $tweak)`, dataset `reply roles`. `tests/Feature/Conversations/ConversationDetailTest.php:320-324` asserts `can` exactly; update it to include `update`. `tests/Feature/Telegram/SendPendingMessagesTest.php:370` covers a note forced to `pending`; keep it.
- Mockup (read only): `ux-system-sav/mockups/prototype/app.js` lines 294 (header buttons), 313–322 (note tab, placeholder, button), 624–625 (toasts, priority popover); `app.css` `.composer.is-note`.

## Tasks & Acceptance

**Execution:**
- [ ] `app/Domain/Activity/Enums/ActivityAction.php` -- add `NoteAdded = 'message.note_added'`, `ConversationClosed = 'conversation.closed'`, `ConversationReopened = 'conversation.reopened'`, `ConversationPriorityChanged = 'conversation.priority_changed'` -- E03-REQ-42, AD-12.
- [ ] `app/Domain/Messages/Events/NoteAdded.php` (messageId, conversationId) and `app/Domain/Conversations/Events/{ConversationClosed,ConversationReopened,ConversationPriorityChanged}.php` (conversationId) -- copy of `MessageSent`, no listener -- AD-4.
- [ ] `app/Policies/ConversationPolicy.php` -- `update(User, Conversation)` = `allows(ConversationsUpdate)` -- E03-REQ-40, INV-1.
- [ ] `app/Domain/Messages/Actions/AddInternalNote.php` -- per Design Notes « Actions » -- E03-REQ-34/35/37/42, INV-2.
- [ ] `app/Domain/Conversations/Actions/{ChangeConversationStatus,ChangeConversationPriority}.php` -- per Design Notes « Actions » -- E03-REQ-38/39/42.
- [ ] `app/Http/Requests/Conversations/{Concerns/ResolvesVisibleConversation.php,NoteRequest.php,ConversationStatusRequest.php,ConversationPriorityRequest.php}` -- per Design Notes « HTTP » -- E03-REQ-34/36/39/40.
- [ ] `app/Http/Controllers/{NoteController,ConversationStateController}.php`, `routes/web.php` -- per Design Notes « HTTP ». **Tracer bullet:** do the enum, `NoteAdded`, `AddInternalNote`, `NoteRequest`, the note route and a bare « Note interne » tab first. Prove one note is stored and no job is pushed in a feature test. Then add status/priority and the rest of the UI -- E03-REQ-34–40.
- [ ] `resources/js/routes/conversations/` (generated, git-ignored) -- run `php artisan wayfinder:generate --with-form` right after the routes, before the Vue work, so `@/routes/conversations/notes|status|priority` exist.
- [ ] `app/Http/Presenters/Conversations/ConversationPresenter.php`, `resources/js/types/conversations.ts` -- `can.update` = `$user->can('update', $conversation)`; TS `can: { reply: boolean; addNote: boolean; update: boolean }` -- E03-REQ-40.
- [ ] `resources/js/lib/composer.ts`, `resources/js/lib/composer.test.ts` -- per Design Notes « UI »: `composerModes(can)`, `composerCopy(mode, title)`, `INTERNAL_NOTE_LABEL`. Vitest covers both modes, the default mode, and the reminder text -- E03-REQ-34.
- [ ] `resources/js/components/conversations/ReplyComposer.vue`, `MessageBubble.vue` (use `INTERNAL_NOTE_LABEL`), `ConversationThread.vue`, `resources/js/components/conversations/ConversationActions.vue` (new), `resources/js/pages/conversations/Index.vue` -- per Design Notes « UI » -- E03-REQ-34/38/39/40.
- [ ] Tests:
  - `tests/Pest.php`: datasets `note roles` and `conversation update roles`, same values as `reply roles` but kept separate so one R17 row can change alone; helpers `storeNote($c, $data = ['content' => 'Client rappelé'])`, `putStatus($c, $value)`, `putPriority($c, $value)`.
  - `tests/Feature/Conversations/{NoteTest,ConversationStateTest}.php`: one test per matrix row and AC.
  - `tests/Feature/Conversations/ConversationDetailTest.php`: `can` gains `update`.
  - `tests/Arch/OutboundQueueTest.php`: see the AC below.
  -- INV-1/2/6.

**Acceptance Criteria:**
- INV-2: WHEN `vendor/bin/pest tests/Arch` runs, the source of `app/Domain/Messages/Actions/AddInternalNote.php` shall contain none of `SendPendingMessages`, `TelegramClient`, `Facades\Http`, `Facades\Queue`, `telegram-outbound`, and shall contain `MessageDirection::Internal`. The two existing lists (queue name, job users) shall be unchanged.
- INV-2: WHEN a note is posted through the route with the sync queue, `Http::preventStrayRequests()` on and no Telegram method faked, the response shall be 302 and the note shall be stored (any Telegram call would fail the test).
- E03-REQ-34: WHEN an agent opens a conversation and presses `N` outside a field, the composer shall show the selected « Note interne » tab. The textarea shall have the `bg-note` background and the placeholder « Note visible uniquement par l'équipe. Elle ne sera jamais envoyée sur Telegram. ». The button shall read « Ajouter la note ». `Ctrl+Entrée` shall add the note, and it shall appear at the bottom of the thread with « Note interne · jamais envoyée au client ». Checked manually; the props are asserted by Pest; the copy is asserted by `composer.test.ts`.
- E03-REQ-34: WHEN text is typed in the « Note interne » tab and the user switches to « Répondre sur Telegram », the reply textarea shall be empty. WHEN the user switches back, the note text shall still be there (manual check).
- E03-REQ-38: WHEN the user can change the status, the thread header shall show « Fermer » on an open conversation and « Rouvrir » on a closed one, next to the `StatusPill` label « Ouverte » / « Fermée » from `ConversationStatusLabels`.
- E03-REQ-39: WHEN the « Priorité » menu opens, it shall list exactly Basse, Normale, Haute and Urgente, in that order, from `ConversationPriority`/`ConversationPriorityLabels`, with the current one checked.
- E03-REQ-40: WHILE `conversation.can.update` is false (observer), the header shall render neither « Fermer », « Rouvrir » nor « Priorité » (Pest props + manual check).
- E03-REQ-42: WHEN `ActivityLog::query()->pluck('details')` is JSON-encoded after the history row's scenario, it shall not contain « Client rappelé ».
- INV-6: WHEN `vendor/bin/pest` runs in the `app` container, the whole suite shall pass on PostgreSQL with no stray HTTP request, 3.1/3.2 tests included.

## Implementation Notes

- Built as planned, tracer bullet first (`ActivityAction` cases, `NoteAdded`, `AddInternalNote`, `NoteRequest`, `NoteController`, note route, `NoteTest`), then status/priority actions, requests, `ConversationStateController`, `ConversationPolicy::update`, `can.update`, then the UI.
- Backend files: `app/Domain/Messages/{Actions/AddInternalNote,Events/NoteAdded}.php`, `app/Domain/Conversations/{Actions/ChangeConversationStatus,Actions/ChangeConversationPriority,Events/ConversationClosed,Events/ConversationReopened,Events/ConversationPriorityChanged}.php`, `app/Http/Requests/Conversations/{Concerns/ResolvesVisibleConversation,NoteRequest,ConversationStatusRequest,ConversationPriorityRequest}.php`, `app/Http/Controllers/{NoteController,ConversationStateController}.php`, `routes/web.php`, `ConversationPolicy`, `ConversationPresenter`.
- Frontend files: `resources/js/lib/composer.ts` (+ test), `ReplyComposer.vue` (two tabs, one draft each, `v-show`), new `ConversationActions.vue`, `ConversationThread.vue`, `MessageBubble.vue` (`INTERNAL_NOTE_LABEL`), `pages/conversations/Index.vue` (`N`, `R` → `focusComposer(mode)`), `types/conversations.ts`.
- Tests: `NoteTest` (19), `ConversationStateTest` (19), `ConversationDetailTest` (`can.update`), `tests/Arch/OutboundQueueTest.php` (new `AddInternalNote` guard; the two existing lists untouched), `tests/Pest.php` (datasets `note roles`, `conversation update roles`; helpers `storeNote`, `putStatus`, `putPriority`).
- History `details` are stored in JSONB, so key order is not preserved (`to` before `from`): the history assertions use `toEqual`.
- The « reply keeps closed, incoming reopens » test uses `fakeTelegram(['sendMessage' => …])` on the sync queue instead of `Queue::fake()`, because faking the queue would also stop the inbound update from being processed.
- Python edits on Windows had written CRLF; stripped so `pint --test` passes (files are LF).
- Review patches: `isTyping` ignores `[role="menu"]` and `ConversationActions` is keyed by conversation id; no invented fallback toast text; the reopen test asserts the detail prop; arch test for the four events (`ShouldDispatchAfterCommit`); composer tabs follow the WAI-ARIA keyboard pattern (roving tabindex, arrows, Home/End via `nextComposerMode`, tested in `composer.test.ts`).

## Plan Change Log

## Review Triage Log

Quick-lens review (Opus): 0 blocker, 1 should-fix, 4 nits. All patched.

| # | Finding | Decision |
|---|---------|----------|
| 1 | Shortcuts (J/K/N/R) still fire while the « Priorité » menu is open (`isTyping` ignores `role="menu"`): a navigation under an open menu makes the next click change the wrong conversation | **Patch**: add `[role="menu"]` to `isTyping`; key `ConversationActions` by conversation id. |
| 2 | Invented fallback text « La modification a échoué. » | **Patch**: drop the fallback. |
| 3 | « closes then reopens » asserts only `closed` on the detail prop | **Patch**: assert `open` after the reopen. |
| 4 | No test proves the four events implement `ShouldDispatchAfterCommit` | **Patch**: arch test. |
| 5 | Composer tabs lack the WAI-ARIA keyboard pattern (roving tabindex, arrows) | **Patch**. |

## Design Notes

**Actions.**
- `AddInternalNote::handle(User $author, Conversation $c, string $content): Message`:
  - Inside `DB::transaction`: `Message::query()->forceCreate([conversation_id, telegram_chat_id => $c->telegram_chat_id, sender_user_id, direction => Internal, message_type => Text, content])`, then `record($author, NoteAdded, $message, ['conversation_id' => $c->id])`, then `NoteAdded::dispatch(...)`. It is dispatched after commit.
  - No `Conversation` query at all (Q41 §6, Q46 §4).
- `ChangeConversationStatus::handle(User $user, Conversation $c, ConversationStatus $to): bool` (true = changed). `ChangeConversationPriority` is the same with `priority`, `ConversationPriorityChanged` and its event.

```php
return DB::transaction(function () use ($user, $c, $to): bool {
    $row = Conversation::query()->whereKey($c->id)->lockForUpdate()->firstOrFail();
    $from = $row->status;
    if ($from === $to) return false;           // no row, no event (Q46 §3)
    $row->status = $to; $row->save();
    $action = $to === ConversationStatus::Closed ? ActivityAction::ConversationClosed : ActivityAction::ConversationReopened;
    $this->activity->record($user, $action, $row, ['from' => $from->value, 'to' => $to->value]);
    $to === ConversationStatus::Closed ? ConversationClosed::dispatch($row->id) : ConversationReopened::dispatch($row->id);
    return true;
});
```

- Touch only `status`/`priority` (and `updated_at` through `save`). Never touch unread, `last_message_at`, the assignment or messages.
- **Repetition:** the two state actions repeat ~15 lines on purpose. Each names its own action and event, and a shared « field changer » would hide which history name is written. Merge them only if a third conversation field appears.

**HTTP.**
- Trait `ResolvesVisibleConversation`:
  - `conversation(): Conversation` caches `Conversation::query()->visibleTo($user)->findOrFail((string) $this->route('conversation'))` (404);
  - it aborts 403 when there is no `User`.
- `NoteRequest`:
  - `authorize()` = `Gate::forUser($this->user())->allows('addNote', $this->conversation())`;
  - `rules()` = `['content' => ['required', 'string', 'max:4096']]` (TrimStrings turns blanks into null);
  - messages: `content.required`/`content.string` « Saisissez une note. », `content.max` « La note ne doit pas dépasser 4 096 caractères. ».
- `ConversationStatusRequest` / `ConversationPriorityRequest`:
  - `authorize()` uses `update`;
  - rules: `['required', Rule::enum(ConversationStatus::class)]` / `ConversationPriority`;
  - messages: `*.required`, `*.enum` → « Statut inconnu. » / « Priorité inconnue. ».
  - Laravel runs `authorize()` before the rules, so the order is 403 (route), 404 (perimeter), then 422.
- Routes, inside `can:conversations.view`, with the `[0-9]{1,18}` constraint:
  - `Route::middleware('can:notes.create')`: `POST /conversations/{conversation}/notes` → `NoteController@store` (`conversations.notes.store`);
  - `Route::middleware('can:conversations.update')`: `PUT /conversations/{conversation}/statut` → `ConversationStateController@updateStatus` (`conversations.status.update`), and `PUT /conversations/{conversation}/priorite` → `@updatePriority` (`conversations.priority.update`).
- Controllers call the action with `$request->conversation()` and the validated value (`ConversationStatus::from(...)`).
  - Status: when the action returns true, `Inertia::flash('toast', ['type' => 'success', 'message' => …])` with the Q46 §7 text (Closed / Open).
  - Priority: no toast.
  - All of them return `back(fallback: route('conversations.show', $conversation))`.
  - The redirect reloads `show`, which marks the conversation read as any visit does (R27, Q46 §4). Tests assert unread on the POST/PUT response without following the redirect.

**UI.**
- `lib/composer.ts`:
  - `type ComposerMode = 'reply' | 'note'`;
  - `composerModes(can: {reply, addNote}): ComposerMode[]` (order reply, note; only the allowed ones);
  - `composerCopy(mode, title)` → `{tab, placeholder, hint, submit, ariaLabel}`:
    - reply: « Répondre sur Telegram », « Écrire une réponse à {title}… », « Ctrl + Entrée pour envoyer », « Envoyer », « Réponse »;
    - note: « Note interne », « Note visible uniquement par l'équipe. Elle ne sera jamais envoyée sur Telegram. », « Ctrl + Entrée pour ajouter », « Ajouter la note », « Note interne ».
  - `INTERNAL_NOTE_LABEL = 'Note interne · jamais envoyée au client'`.
- **`ReplyComposer.vue`**:
  - New props `can: {reply, addNote}`. `mode` ref, initialised to `composerModes(can)[0]`.
  - Two forms: `replyForm = useForm({content, reply_to})` (unchanged submit) and `noteForm = useForm({content})` posted to `notes.store(id)` with `preserveScroll`. On success: reset `noteForm`, stay in note mode, emit `sent`.
  - One `<Textarea>` per mode, rendered with `v-show` so each keeps its draft. Never copy text between them.
  - Tabs (`role="tab"`, `aria-selected`, `aria-controls`) for `composerModes(can)` only. The note tab when selected and the note textarea use `bg-note text-note-foreground border-note-border`; the submit button shows the `Lock` icon in note mode.
  - The quote box and `form.errors.reply_to` show in reply mode only. A new `quote` prop value forces `mode = 'reply'`.
  - `Ctrl/⌘+Entrée` submits the active mode. `defineExpose({ focus(mode?: ComposerMode) })` sets the mode when allowed and focuses that textarea.
- **`ConversationActions.vue`** (header, rendered only when `conversation.can.update`):
  - `DropdownMenu` with trigger `Button variant="outline" size="sm"` (`Flag` icon) « Priorité ». Its content is a `DropdownMenuRadioGroup` (`:model-value="conversation.priority"`) of `Object.values(ConversationPriority)`, each item showing `<PriorityIndicator>`. Selecting a different value → `router.put(priority.update(id).url, {priority}, {preserveScroll: true, preserveState: true, onError: e => toast.error(e.priority ?? e.status)})`.
  - Button « Fermer » (`CircleCheck`) when `status === Open`, « Rouvrir » (`RotateCcw`) when Closed. It PUTs `{status: closed|open}` with the same options. Disabled while a request runs.
  - `preserveState: true` keeps the composer drafts across the reload.
- **`ConversationThread.vue`**:
  - Place `<ConversationActions>` in the header's second row, after the assignee.
  - Render the composer when `can.reply || can.addNote`, passing `:can`.
  - `quote()` calls `composer.focus('reply')`. Expose `focusComposer(mode?)`.
- **`Index.vue`**: `n`/`N` outside fields when `conversation?.can.addNote` → `preventDefault`, `threadView.value?.focusComposer('note')`. `R` now calls `focusComposer('reply')`.
- **`MessageBubble.vue`**: replace the literal with `INTERNAL_NOTE_LABEL`; nothing else changes.

## Verification

**Commands:**
- `docker compose exec -T app php artisan wayfinder:generate --with-form` -- expected: `resources/js/routes/conversations/notes`, `status`, `priority` exist.
- `docker compose exec -T app php artisan enums:export && git diff --stat resources/js/types/enums.generated.ts` -- expected: no diff (no enum change).
- `docker compose exec -T app vendor/bin/pest tests/Feature/Conversations tests/Feature/Telegram/SendPendingMessagesTest.php tests/Feature/Activity tests/Arch` -- expected: all green.
- `docker compose exec -T app vendor/bin/pest` -- expected: the full suite is green on `sav_test`.
- `docker compose exec -T app npm test` -- expected: `composer.test.ts` and the existing tests pass.
- `docker compose exec -T app vendor/bin/pint --test` -- expected: no diff.
- `docker compose exec -T app vendor/bin/phpstan analyse --no-progress` -- expected: 0 errors.
- `docker compose exec -T app npx eslint .` -- expected: 0 problems.
- `docker compose exec -T app npx vue-tsc --noEmit` -- expected: 0 errors.
- `docker compose exec -T app npm run build` -- expected: success.

**Manual checks (if no CLI):**
- On `http://localhost:8080`, as an agent:
  - press `N`: the yellow note tab opens with the reminder. Add a note with `Ctrl+Entrée`: it appears « Note interne · jamais envoyée au client »; the unread badge and the list order do not move because of it.
  - Type in the note tab, switch to « Répondre sur Telegram »: that field is empty.
  - « Fermer » shows the toast, the pill becomes « Fermée » and the button « Rouvrir ». « Priorité » → « Urgente » shows the triangle.
  - As an observer: no composer, no « Fermer », no « Priorité ».
- With the test bot (Q07): add a note in the bot's conversation; nothing appears in Telegram and the `queue-telegram` log shows no job. Then send a message from Telegram to a closed conversation: it reopens.

## Auto Run Result

Status: built

- Verification (Docker, re-run by the orchestrator after the review patches): Pest 879 tests green (878 in the full run plus the one test that had failed only because the orchestrator ran `npm run build` during the run, re-run alone and green; two `GroupMessageTest` failures of an earlier run came from a concurrent schema reset and pass alone), `npm test` 35 passed, Pint (212 files), Larastan level 7, ESLint, vue-tsc and `npm run build` clean; `enums:export` produced no diff.
- Review: Quick lens (Opus), 5 findings (0 blocker, 1 should-fix, 4 nits), all patched in one round (see Review Triage Log).
- Real test bot and browser (dev DB, throwaway admin and observer accounts made inactive afterwards): « Note interne » tab (yellow, own draft per tab, the reply draft survived status and priority changes); an internal note stored with no Telegram id and no send status, never sent; « Priorité » menu (Urgente) and « Fermer » / « Rouvrir » with the Q46 toasts; the history holds ids and from/to values only; the note text appears in no log. NOT run in the browser: the observer view (covered by tests), the `N` shortcut.
- Deferred: none from this story.
- Open decisions: Q46 (and Q34, Q36–Q45) are « À confirmer » in docs/07; code and docs/01–06 follow their recommendations.
