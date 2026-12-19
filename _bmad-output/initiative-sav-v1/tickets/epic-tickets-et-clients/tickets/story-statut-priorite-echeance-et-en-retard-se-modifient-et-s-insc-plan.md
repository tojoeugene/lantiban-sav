---
title: "Statut, priorité, échéance et « en retard » se modifient et s'inscrivent à l'historique du ticket"
type: feature
ticket: '4'
created: '2026-12-19'
status: built
baseline_revision: 'fe32574060c42c2ddca51914ac72d14e8a8e6dd6'
route: full
route_source: auto
risk: medium
review: quick
review_source: pinned
lenses_ran: [quick]
review_loop_iteration: 1
followup_review_recommended: false
context:
  - _bmad-output/initiative-sav-v1/tickets/epic-tickets-et-clients/tickets/story-statut-priorite-echeance-et-en-retard-se-modifient-et-s-insc.md
  - _bmad-output/initiative-sav-v1/ux-system-sav/DESIGN.md
  - _bmad-output/initiative-sav-v1/ux-system-sav/EXPERIENCE.md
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

**Traces:** E04-REQ-43, E04-REQ-44, E04-REQ-45, E04-REQ-46, E04-REQ-47, E04-REQ-48, E04-REQ-49, E04-REQ-50, E04-REQ-51, INV-1, INV-5, INV-6

**Problem:** A ticket can be created and linked to messages, but nothing edits it afterwards: no « Modifier », no status change, no resolved/closed dates after creation, no `Ticket::overdue()` (AD-15), no `ticket.updated` / `ticket.status_changed`, and the detail shows no « Historique ». Q52 left the dialog, status menu, toasts, no-change behaviour, Fermé→Résolu dates, « En retard » placement, `ticket.updated` shape, multi-field phrase, singular, assigned names and history size/empty state open: written as **Q57** (« À confirmer », docs/07) and already carried with (Q57) into docs/01 F09 F18, 02 R15, 03 §4.3, 04 (`tickets`, `activity_logs`), 06 §2 during planning — keep in the PR.

**Approach:** Two domain actions (`UpdateTicket`, `ChangeTicketStatus`) on the precedent of `ChangeConversationStatus` (lock, re-read, no-op when unchanged, history in the transaction, after-commit event); scope `Ticket::overdue()` as the only « en retard » calculation; `TicketPolicy` (permission + `visibleTo`); two PUT routes on `TicketController`; a `TicketHistory` query + server-built French sentences; on the detail page an edit dialog, a status menu, « En retard » and a « Historique » section.

## Boundaries & Constraints

**Always:**
- **INV-1:** `PUT /tickets/{ticket}` sits in `can:tickets.view` + `can:tickets.update`; `PUT /tickets/{ticket}/statut` in `can:tickets.view` + `can:tickets.change_status` (403 before anything). The FormRequest then resolves the ticket by `Ticket::query()->visibleTo($user)->findOrFail()` (404) and checks `TicketPolicy::update` / `changeStatus` (permission + `visibleTo`), then validates (session errors). Detail `can` flags come from the same policy. No role name (`tests/Arch/NoRoleChecksTest.php`).
- **INV-5:** `resolved_at`/`closed_at` = `CarbonImmutable::now()` (UTC). « En retard » = `due_at < today in config('sav.display_timezone')` and status ∉ {resolved, closed}, only in `Ticket::overdue()`; never a stored column.
- **INV-6:** Pest on PostgreSQL `sav_test`; boundary test with `$this->travelTo()`.
- AD-12: history in the action's transaction, never the title/description text. AD-4: `TicketUpdated`, `TicketStatusChanged` implement `ShouldDispatchAfterCommit`, no listener, absent from `BroadcastRealtimeEvents` (Q53 §6).
- INV-7: neither action writes `team_id`/`assigned_user_id` (existing arch test must keep passing).
- AD-11: status menu and priority select read `TicketStatus`/`TicketPriority` + `*Labels` from `enums.generated.ts`; no new enum, no hand-copied label.
- UI texts exactly as Q52/Q57; everything via `docker compose exec app …`.

**Never:** team/assignee change (F11), tags (Lot 5), comments (story 4.5), list « En retard » filter/column or views (story 4.6), requester notification (Q25, Lot 5), realtime refresh; a JSON endpoint; DB trigger or stored overdue flag; sentences built in TypeScript from duplicated labels; editing `RolePermissions`/`Permission`; touching story 4.3 linking or numbering.

## I/O & Edge-Case Matrix

Setup: `ticketPerimeter()`; ticket **T** in Support (created via `CreateTicket` by agent, priority normal, due `2026-12-20`, customer A); **L** in Logistique created by admin; **D** in Support created by Mamy (Direction). New datasets `ticket update roles` (admin/supervisor/agent 302, observer/intervenant 403) and `ticket status roles` (admin/supervisor/agent/intervenant 302, observer 403).

| ID | Scenario | Input / State | Expected Output / Behavior | Error Handling |
|----|----------|--------------|---------------------------|----------------|
| E04-REQ-43 | Edit | agent PUT T: new title, priority high, `due_at` '' , customer B | 302 back, flash « Ticket enregistré. »; values persisted; `due_at` null; `team_id`, `assigned_user_id`, `ticket_assignments` unchanged | — |
| E04-REQ-43 | Limits | title 201 chars; priority `bloque`; due `2026-02-30`; customer 999999; title missing | Q55 §1 messages under the field; ticket and `updated_at` unchanged; 0 logs | session errors |
| E04-REQ-44 | Rights | dataset `ticket update roles` on T; agent on L; unknown id; Mamy on D | 302×3, 403×2; 404; 404; Mamy 302 (requester perimeter) | 403 / 404 |
| E04-REQ-45/46 | Status | intervenant: T new→pending→resolved; `status=bloque`; missing | both saved, flash « Statut mis à jour. »; « Choisissez un statut de la liste. », nothing written | session errors |
| E04-REQ-46 | Status rights | dataset `ticket status roles`; agent on L | observer 403; agent L 404 | 403 / 404 |
| E04-REQ-47 | Dates | resolved → closed → open; then closed → resolved; new → closed | `resolved_at` set; `closed_at` set, `resolved_at` kept; both null; `resolved_at` new, `closed_at` null (Q57 §3); `closed_at` only | — |
| E04-REQ-48 | No-op | status open→open; PUT with identical values | no save (`updated_at` same), 0 logs, no event, no flash | — |
| E04-REQ-49 | Overdue | due 2026-12-10; `travelTo('2026-12-10 20:59:00 UTC')` (23:59 MGT), then `21:00:00 UTC` (00:00 MGT 11th); then resolved; closed; due null | scope + detail `ticket.overdue`: false, true, false, false, false | — |
| E04-REQ-50 | History details | priority normal→high + title changed; status new→open | `ticket.updated` `{"fields":["title","priority"],"priority":{"from":"normal","to":"high"}}` (log JSON never contains the title); `ticket.status_changed` `{"from":"new","to":"open"}`; due cleared → `"due_at":{"from":"2026-12-20","to":null}` | rollback: logger throws → ticket unchanged, no event |
| E04-REQ-50 | Events | `Event::fake([TicketUpdated::class, TicketStatusChanged::class])` | each once with ticket id (+ fields / from, to); none on no-op | — |
| E04-REQ-51 | History display | `ticketConversation()`: create from `[m1]` (Support), add `[m2,m3]`, status → open; agent and observer GET detail | `history` = 4 entries, newest first: « a changé le statut de Nouveau à Ouvert », « a ajouté 2 messages », « a affecté le ticket à Support », « a créé le ticket »; author « Hery R. »; ISO `at` | — |
| E04-REQ-51 | Phrases | only priority; only due; title+description+customer; add 1 message; assigned with agent | « a changé la priorité de Normale à Haute »; « a changé l'échéance »; « a modifié le titre, la description et le client »; « a ajouté 1 message »; « a affecté le ticket à Support · Hery R. » | — |
| E04-REQ-51 | Scope/cap | logs of another ticket / a conversation with same id; 205 rows | excluded; 200 newest | — |

</intent-contract>

## Code Map

- `app/Domain/Tickets/Models/Ticket.php` -- add `overdue` scope; `visibleTo` already there. `Fillable` excludes team/assignee.
- `app/Domain/Conversations/Actions/ChangeConversationStatus.php` -- precedent (lock, no-op, log, event).
- `app/Domain/Activity/{ActivityLogger,Enums/ActivityAction,Models/ActivityLog}.php` -- add two cases; index `(subject_type, subject_id)` exists; morph map enforced in `AppServiceProvider`.
- `app/Http/Controllers/TicketController.php`, `app/Http/Presenters/Tickets/TicketPresenter.php`, `app/Http/Requests/Tickets/StoreTicketRequest.php` (rules/messages to share), `app/Http/Requests/Conversations/Concerns/ResolvesVisibleConversation.php` (pattern), `app/Policies/ConversationPolicy.php` (pattern; policies auto-discovered).
- `routes/web.php:122-135` -- tickets group.
- Front: `pages/tickets/Show.vue`, `components/tickets/NewTicketDialog.vue` (customer search block 243-290 to extract), `TicketStatusBadge.vue`, `components/conversations/PriorityIndicator.vue`, `lib/{dates,tickets}.ts`, `types/tickets.ts`; mockup `app.js:454-482` (Détails selects, `.late`, Historique), `app.css:95`.
- Tests: `tests/Pest.php:615-680` (`ticketPerimeter`, datasets, `ticketConversation`), `tests/Feature/Tickets/TicketDetailTest.php` (props), `tests/Feature/Activity/ActivityLogTest.php:76-95` (action list guard), `tests/Arch/TicketsTest.php`.

## Tasks & Acceptance

**Execution:**
- [x] docs/07 Q57 + (Q57) in docs/01, 02, 03, 04, 06 -- written during planning; keep in the PR.
- [ ] `Ticket.php` -- scope `overdue` per « Overdue » -- E04-REQ-49.
- [ ] `ActivityAction` -- `TicketUpdated = 'ticket.updated'`, `TicketStatusChanged = 'ticket.status_changed'` -- E04-REQ-50.
- [ ] `app/Domain/Tickets/Events/{TicketUpdated,TicketStatusChanged}.php`; `app/Domain/Tickets/Actions/{UpdateTicket,ChangeTicketStatus}.php` -- per « Actions » -- E04-REQ-43/45/47/48/50.
- [ ] `app/Domain/Tickets/Queries/TicketHistory.php`; `app/Http/Presenters/Tickets/TicketHistoryPresenter.php` -- per « History » -- E04-REQ-51.
- [ ] `app/Policies/TicketPolicy.php`; `app/Http/Requests/Tickets/Concerns/{ResolvesVisibleTicket,ValidatesTicketFields}.php`; `StoreTicketRequest` uses the fields trait (behaviour unchanged); `app/Http/Requests/Tickets/{UpdateTicketRequest,TicketStatusRequest}.php`; `TicketController@update`, `@updateStatus`, `@show` props; `TicketPresenter::detail` + `overdue`; `routes/web.php` -- per « HTTP » -- E04-REQ-43-46/49/51.
- [ ] Front per « Client »; `php artisan wayfinder:generate --with-form` -- E04-REQ-44/45/49/51.
- [ ] Tests: `tests/Feature/Tickets/{TicketUpdateTest,TicketStatusTest,TicketOverdueTest,TicketHistoryTest}.php`, `TicketDetailTest` (`can`, `overdue`, `history` keys), `ActivityLogTest` (two new values), `tests/Arch/TicketsTest.php`, datasets in `tests/Pest.php`, `resources/js/lib/tickets.test.ts` -- one test per matrix row, plus the story « Verify » scenario as one test.

**Acceptance Criteria:**
- INV-1/AD-15: WHEN the arch tests run, `TicketUpdated` and `TicketStatusChanged` shall implement `ShouldDispatchAfterCommit` and be absent from `BroadcastRealtimeEvents::subscribe`; no file under `database/migrations` shall contain `overdue`; under `app/` the pattern `due_at['"]?\s*,\s*['"]<` / `due_at <` shall appear only in `Ticket.php`.
- E04-REQ-44/45: WHILE `can.update` is false, « Modifier » shall not render; WHILE `can.changeStatus` is false, the status shall render as `TicketStatusBadge`, else as a select listing the five statuses in enum order with their generated labels (Vitest on `ticketStatusOptions()`).
- E04-REQ-43: the edit dialog shall open prefilled (`editTicketDefaults(ticket)`: due '' when null, customer name or « Aucun »), show errors under fields, close on success; « Annuler » closes without request (Vitest on `editTicketDefaults`).
- E04-REQ-49: WHILE `ticket.overdue`, « En retard » shall render next to the due date in `text-destructive font-semibold`; due shown by `formatDueDate`.
- E04-REQ-51: the « Historique » section shall render each entry as author (bold), sentence, `<time>` with `formatRelative` text and `formatFull` title; « Aucune action enregistrée. » when empty.
- INV-6: WHEN `vendor/bin/pest` runs, the whole suite shall pass on PostgreSQL, earlier stories included.

## Implementation Notes

## Plan Change Log

## Review Triage Log

| id | sev | finding | decision |
|---|---|---|---|
| 1 | minor | omitted description/due_at/customer_id treated as cleared on update | fixed (`present` rule; overdue test sends full payload) |
| 2 | minor | history and linked messages computed on every partial reload | fixed (lazy closures) |
| 3 | minor | dialog description sentence absent from the spec | fixed (added to Q57 §1 and docs/03 §4.3) |
| 4 | minor | aria-invalid missing on due date and priority | fixed |
| 5 | minor | duplicate `data-test="ticket-customer"` | fixed (`ticket-customer-choice`) |
| 6 | minor | update dataset missed priority required and 10 001-char description | fixed |

## Design Notes

**Overdue** (only calculation, AD-15):
```php
#[Scope]
protected function overdue(Builder $query): void
{
    $today = CarbonImmutable::now((string) config('sav.display_timezone'))->toDateString();
    $query->whereNotNull('tickets.due_at')->where('tickets.due_at', '<', $today)
        ->whereNotIn('tickets.status', [TicketStatus::Resolved->value, TicketStatus::Closed->value]);
}
```
Detail: `$overdue = Ticket::query()->visibleTo($user, $perimeter)->whereKey($found->id)->overdue()->exists();` (one cheap query; story 4.6 reuses the scope for list/filter).

**Actions** (both `DB::transaction`, `$row = Ticket::query()->whereKey($ticket->id)->lockForUpdate()->firstOrFail()`):
- `UpdateTicket::handle(User $by, Ticket $ticket, array $fields): list<string>` — `$fields` = `{title, description: ?string, priority: TicketPriority, due_at: ?string 'Y-m-d', customer_id: ?int}`. Compare in fixed order `title, description, priority, due_at (as $row->due_at?->toDateString()), customer_id`; `[]` → return without save/log/event. Else `forceFill` changed keys, `save()`, `record($by, TicketUpdated, $row, ['fields' => $changed] + from/to for priority (`->value`), due_at, customer_id)`, `TicketUpdated::dispatch($row->id, $changed)`.
- `ChangeTicketStatus::handle(User $by, Ticket $ticket, TicketStatus $to): bool` — same status → false. Resolved: `resolved_at = now, closed_at = null`; Closed: `closed_at = now` (resolved kept); New/Open/Pending: both null. `record(..., TicketStatusChanged, $row, ['from' => $from->value, 'to' => $to->value])`; `TicketStatusChanged::dispatch($row->id, $from->value, $to->value)`.
- Events: `public readonly int $ticketId` (+ `list<string> $fields` / `string $from, string $to`), `Dispatchable`, like `TicketCreated`.

**History:**
- `TicketHistory::handle(Ticket $ticket): Collection<int, ActivityLog>` — `ActivityLog::query()->where('subject_type', $ticket->getMorphClass())->where('subject_id', $ticket->id)->with('user:id,name')->orderByDesc('id')->limit(200)->get()`. Caller already resolved the visible ticket.
- `TicketHistoryPresenter::present(Collection $logs): list<array{id:int, author:?string, sentence:string, at:string}>` — batch-load team and user names referenced by `ticket.assigned` details (`Team::query()->whereKey(...)->pluck('name','id')`); `match` on `ActivityAction::tryFrom($log->action)`: Created « a créé le ticket »; Assigned « a affecté le ticket à {team} » / « … · {agent} »; MessagesAdded singular/plural on `count(message_ids)`; StatusChanged with `TicketStatus::from(..)->label()`; Updated per Q57 §6 (labels map `title`→« le titre », `description`→« la description », `priority`→« la priorité », `due_at`→« l'échéance », `customer_id`→« le client »; join `implode(', ', $init).' et '.$last`); any other action → skipped (story 4.5 adds `ticket.comment_added`). Read details with `$details['team_id'] ?? null` — never `'team_id' =>` (INV-7 arch regex).

**HTTP:**
- Routes inside `can:tickets.view`: `Route::middleware('can:tickets.update')->put('/tickets/{ticket}', [TicketController::class, 'update'])->where('ticket','[0-9]{1,18}')->name('tickets.update')`; `Route::middleware('can:tickets.change_status')->put('/tickets/{ticket}/statut', [..., 'updateStatus'])->...->name('tickets.status.update')`.
- `ResolvesVisibleTicket` trait: memoized `ticket(): Ticket` via `visibleTo(...)->findOrFail((string) $this->route('ticket'))`.
- `ValidatesTicketFields` trait: `ticketFieldRules()` / `ticketFieldMessages()` for `title, description, priority (nullable enum), due_at, customer_id` copied verbatim from `StoreTicketRequest`; Store merges them with its own `status`, `team_id`, `assigned_user_id` (its tests must stay green).
- `UpdateTicketRequest`: `authorize()` = `Gate::forUser($user)->allows('update', $this->ticket())`; rules = trait + `priority` gets `required` (`priority.required` « Choisissez une priorité de la liste. »); `fields()` as in Design « Actions ».
- `TicketStatusRequest`: `changeStatus` gate; `status` `['required', Rule::enum(TicketStatus::class)]`, both messages « Choisissez un statut de la liste. ».
- `TicketPolicy`: `update` (TicketsUpdate), `changeStatus` (TicketsChangeStatus), private `allows()` = permission && `Ticket::query()->visibleTo($user)->whereKey($ticket->getKey())->exists()`.
- `TicketController@update`: `$changed = $update->handle(...)`; flash « Ticket enregistré. » only when `$changed !== []`; `back(fallback: route('tickets.show', $ticket))`. `@updateStatus`: flash « Statut mis à jour. » only when changed. `@show`: props `ticket` (+ `overdue`), `linkedMessages`, `history`, `can: {update, changeStatus}` (`$user->can(...)`), `customerOptions` `Inertia::optional(fn () => $can['update'] ? $search->handle($request->query('recherche_client')) : [])` (same as index).

**Client:**
- Extract `components/tickets/CustomerPicker.vue` (v-model `customerId`, `customerName`, prop `customerOptions`, emits search; partial reload `only: ['customerOptions']`) from `NewTicketDialog.vue`; both dialogs use it (NewTicketDialog behaviour unchanged).
- `components/tickets/EditTicketDialog.vue`: title « Modifier le ticket »; `useForm(editTicketDefaults(ticket))` → `form.put(update(ticket.id).url, { preserveScroll: true, onSuccess: close })`; fields Titre, Description, Priorité (select from `TicketPriority`/`TicketPriorityLabels`), Échéance (`type="date"`, clearable), Client (picker); « Annuler » / « Enregistrer »; `InputError` per field.
- `components/tickets/TicketStatusMenu.vue`: shadcn `Select` (`aria-label` « Statut ») over `ticketStatusOptions()`; on change `router.put(statusUpdate(ticket.id).url, { status }, { preserveScroll: true })`; error under it from `page.props.errors.status`.
- `components/tickets/TicketHistory.vue`: section « Historique » (`aria-labelledby`), `<ol>` entries, empty text.
- `lib/tickets.ts`: `ticketStatusOptions(): {value, label}[]` (`Object.values(TicketStatus)` + `TicketStatusLabels`), `editTicketDefaults(ticket)`; tests in `lib/tickets.test.ts`.
- `pages/tickets/Show.vue`: header « Modifier » (`Button variant="outline"`, icon `Pencil`) when `can.update`; Détails: status menu or badge, « En retard » after the due date, history section after « Messages liés » / « Conversation ».
- Types: `TicketDetail.overdue: boolean`; `TicketDetailCan {update, changeStatus}`; `TicketHistoryEntry {id, author: string | null, sentence, at}`.

**Risks:** (1) Overdue off by the UTC/MGT 3 h gap or duplicated in PHP/TS — single scope, boundary test on both sides of 21:00 UTC, arch grep. (2) Perimeter leak or role check — policy on permission + `visibleTo`, 403/404 datasets, Mamy requester case. (3) Title/description text leaking into `activity_logs` — test asserts the JSON never contains the submitted title. (4) No-op writes (`updated_at`, log, event) on identical submit, notably `due_at` date vs string and `description` '' vs null — compare normalised values; tested. (5) INV-7 regression via `forceFill` of the whole request — explicit allow-list of five keys; existing arch test. (6) `StoreTicketRequest` refactor breaking 4.2/4.3 validation messages — reuse verbatim; their tests must stay green. (7) Lost updates under concurrency — `lockForUpdate`, last wins (Q57 §2). (8) Customer picker extraction regressing « Nouveau ticket » — keep `data-test` attributes.

## Verification

**Commands:**
- `docker compose exec app php artisan wayfinder:generate --with-form` -- expected: `@/routes/tickets` gains `update`, `@/routes/tickets/status` generated.
- `docker compose exec app vendor/bin/pest tests/Feature/Tickets tests/Feature/Activity tests/Arch` -- expected: green.
- `docker compose exec app vendor/bin/pest` -- expected: whole suite green on PostgreSQL.
- `docker compose exec app vendor/bin/pint --test`, `… vendor/bin/phpstan analyse --no-progress`, `… npx eslint .`, `… npx vue-tsc --noEmit`, `… npm test`, `… npm run build` -- expected: all clean.
- `docker compose exec app php artisan enums:export && git diff --exit-code resources/js/types/enums.generated.ts` -- expected: no diff (no new exported enum).

**Manual checks (if no CLI):**
- Dev stack, throwaway agent and intervenant in Support (manual only, never in tests/commits): agent « Modifier » → priority Haute, due cleared → « Ticket enregistré. », history « a modifié la priorité et l'échéance »; status menu → Résolu → « Statut mis à jour. »; ticket with past due shows « En retard » until resolved; intervenant sees the status menu but no « Modifier »; observer sees badge and history only.

## Auto Run Result

Status: built. Full Pest 1412 passed (7106 assertions), Vitest 91, Pint, phpstan 0, eslint, vue-tsc, build, enums export clean, no secrets. Real stack check (throwaway admin, deactivated afterwards): status changed to « En attente » (toast « Statut mis à jour. », history line), « Modifier » with a past due date shows « En retard » and the history line « a changé l'échéance ». New decision: Q57 (À confirmer). Not browser-tested: priority/title/description edit, « Résolu » clearing the closing date (Pest covered).
