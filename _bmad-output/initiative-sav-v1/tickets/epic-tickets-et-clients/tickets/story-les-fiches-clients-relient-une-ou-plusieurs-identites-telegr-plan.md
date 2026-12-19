---
title: "Les fiches clients relient une ou plusieurs identités Telegram et sont visibles par tous"
type: feature
ticket: '1'
created: '2026-12-19'
status: built
baseline_revision: 'be7e4fd244b04154929fdac2abe54f58d9e4da42'
route: full
route_source: auto
risk: medium
review: quick
review_source: pinned
lenses_ran: [quick]
review_loop_iteration: 1
followup_review_recommended: false
context:
  - _bmad-output/initiative-sav-v1/tickets/epic-tickets-et-clients/tickets/story-les-fiches-clients-relient-une-ou-plusieurs-identites-telegr.md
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

**Traces:** E04-REQ-01, E04-REQ-02, E04-REQ-03, E04-REQ-04, E04-REQ-05, E04-REQ-06, E04-REQ-07, E04-REQ-08, E04-REQ-09, E04-REQ-10, E04-REQ-11, E04-REQ-12, E04-REQ-13, INV-1, INV-5, INV-6

**Problem:** No Customers module exists: no `customers` / `customer_identities` tables, no `/clients` or `/participants/{id}` pages, and the context panel shows the Telegram participant without client or link to a participant page. Permissions `customers.view` (all five roles) and `customers.manage` (admin, supervisor, agent) already exist in `RolePermissions` but guard nothing. Q50 left texts, dialog search, related-conversation order/limit, known-group order, history details and concurrency open: written as **Q54** (« À confirmer ») and carried into docs/01, 03, 04, 06.

**Approach:** New domain module `app/Domain/Customers` (model, four actions writing `customer.*` history in their transaction, two queries) plus a `Conversation::writtenBy` scope. Three thin controllers behind `can:customers.view` / `can:customers.manage`; three Inertia pages, two dialogs, a « Clients » nav entry and context-panel additions. Dialog search uses an Inertia optional prop (no JSON endpoint, spine « Validation et erreurs »).

## Boundaries & Constraints

**Always:**
- **INV-1:** routes `can:customers.view` (pages) and `can:customers.manage` (every write: 403 before validation, nothing changed); related conversations only through `Conversation::visibleTo($user, $perimeter)` — that scope already returns none without `conversations.view` (intervenant). Never a role name (`tests/Arch/NoRoleChecksTest.php` scans `app/`).
- **INV-5:** `timestampsTz`; dates exposed as ISO UTC, formatted in the browser.
- **INV-6:** Pest on PostgreSQL `sav_test`; no Telegram call (E04-REQ-11 uses `tests/Fixtures/telegram/updates`).
- History via `ActivityLogger::record` inside the action's `DB::transaction` (AD-12), subject = the customer (morph alias `customer`), details per Q54 §7 — never field values.
- UI texts exactly as Q50/Q54 and the mockup: « Clients », « Nouveau client », « Modifier », « Lier à un client », « Délier », « Saisissez le nom du client. », « Adresse e-mail invalide. », « Ce champ ne doit pas dépasser {n} caractères. », « Cette identité est déjà liée à ce client. », « Client créé. », « Client enregistré. », « Identité liée. », « Identité déliée. », « Aucun client enregistré. », « Aucun client ne correspond à ce nom. », « Effacer le filtre », « Aucune conversation dans votre périmètre. », « Votre rôle n'a pas accès aux conversations. », « Aucun client lié. », « Non lié », « Parti ».
- Everything through `docker compose exec app …`.

**Never:**
- Change Telegram reception (`RecordIncomingMessage`, membership) — E04-REQ-11 is a regression test only; change the context panel beyond the additions listed.
- Tickets on a customer page and client proposed at ticket creation (stories 4.2/4.3: `story-un-utilisateur-cree-un-ticket-numerote-sans-conversation-pou`, `story-l-agent-cree-un-ticket-depuis-des-messages-choisis-y-ajoute`); tags (epic-organisation-du-travail); deleting a customer (Q50); showing customer history (Q50 §7); broadcasting customer events (Q53 §6).
- A JSON search endpoint, a domain event with no listener, a `CustomerIdentity` pivot model, new permissions or `RolePermissions` edits.

## I/O & Edge-Case Matrix

Setup: `conversationPerimeter()`; participant P wrote an `incoming` message in `S-open` (Support) and `L-free` (Logistique); dataset `customer manage roles` = admin/supervisor/agent 302, observer/intervenant 403.

| ID | Scenario | Input / State | Expected Output / Behavior | Error Handling |
|----|----------|--------------|---------------------------|----------------|
| E04-REQ-01 | Create, then edit | agent `POST /clients` « Boutique Analakely », e-mail, phone; `PUT /clients/{id}` new phone | 302 → `customers.show`; row saved, then phone updated; toasts « Client créé. » / « Client enregistré. » | — |
| E04-REQ-02 | Invalid | name `''`; email `abc`; notes 4 097 chars; name 256; phone 51 | 302 back, errors on `name` / `email` / `notes` / `name` / `phone` with Q50 texts ({n} = 4 096, 255, 50); 0 customers | 422-style session errors |
| E04-REQ-03 | List | 60 customers; `?nom=ANALAK` | page 1: 50 rows ordered `lower(name), id`, `identitiesCount`; page 2: 10; filter keeps « Boutique Analakely »; `?page=9` redirects to last page | — |
| E04-REQ-04 | Link existing / create+link | agent `POST /clients/{c}/identites` `participant_id=P`; `POST /clients` with `participant_id=P` | two `customer_identities` rows; `telegram_participants` count unchanged; 302 back | unknown participant → 422 on `participant_id` |
| E04-REQ-04 | Dialog search | `GET` conversation/participant page, partial `only=customerOptions`, `recherche_client=analak` | ≤ 20 `{id,name,email}` ordered by name, case-insensitive `%`/`_` escaped; `[]` without `customers.manage` | — |
| E04-REQ-05 | Many-to-many | P1 + P2 on c1; P1 on c2; P1 on c1 again | c1 shows 2 identities; c2 link accepted; repeat → error `participant_id` « Cette identité est déjà liée à ce client. », still 1 row | `insertOrIgnore` 0 rows → ValidationException |
| E04-REQ-06 | Unlink | `DELETE /clients/{c}/identites/{P}`; again | link gone, customer + participant + messages kept, « Identité déliée. »; second call 404 | 404 |
| E04-REQ-07/08 | Read-only roles | observer, intervenant GET `/clients`, `/clients/{c}`, `/participants/{P}` | 200, `can.manage` false; all roles see nav permission `customers.view` | — |
| E04-REQ-08 | Forbidden writes | dataset roles: store, update, link, unlink | 403 for observer/intervenant, counts and values unchanged, no activity row | 403 |
| E04-REQ-09 | Participant page | P received in `group_text_revendeurs` and `group_text_livreurs`; the test sets `left_at` + `left` on the « Livreurs Tamatave » member row; P linked to c1 | `telegramId`, `firstName`, `lastName`, `username`, `customers:[c1]`, `groups` sorted by title with `left: true` on the departed one | missing id → 404 |
| E04-REQ-10 | Perimeter | c1 ← P; agent (Support), admin, intervenant open `/clients/{c1}` and `/participants/{P}` | agent: only `S-open`; admin: both (most recent first); intervenant: `conversations` null | — |
| E04-REQ-11 | Identity reuse | `receiveTelegramUpdate` `group_text_revendeurs`, `group_text_livreurs`, `group_text_new_username` | one participant 5000000001, username `andry_tana`, 2 groups on `/participants/{id}` | — |
| E04-REQ-12 | Context panel | private `S-open` without link, then linked to c1; observer | `conversation.participant` has `id`, `customers: []` then `[{id,name}]`; `can.linkCustomer` true for agent, false for observer; members carry `id` | — |
| E04-REQ-13 | History | create, update phone, update same values, link, unlink, create+link | rows `customer.created`, `customer.updated` `{"fields":["phone"]}`, nothing for the no-op, `customer.identity_linked`/`_unlinked` `{"participant_id":P}`; subject_type `customer` | rollback test: logger throws → no customer, no link |

</intent-contract>

## Code Map

- `app/Domain/Identity/RolePermissions.php`, `Enums/Permission.php` -- `CustomersView` / `CustomersManage` already mapped; gates per permission in `AppServiceProvider::configureGates`. Read only.
- `app/Providers/AppServiceProvider.php::configureMorphMap` -- add `'customer' => Customer::class`.
- `app/Domain/Activity/{ActivityLogger.php,Enums/ActivityAction.php}` -- add 4 cases `CustomerCreated='customer.created'`, `CustomerUpdated`, `CustomerIdentityLinked`, `CustomerIdentityUnlinked`.
- `app/Domain/Messages/Actions/AddInternalNote.php` -- action shape to copy (transaction + record).
- `app/Domain/Conversations/Models/Conversation.php:112` (`visibleTo`), `displayName()`, `kind()` -- add scope `writtenBy`.
- `app/Domain/Telegram/Models/{TelegramParticipant,TelegramChatMember,TelegramChat}.php` -- `displayName()`, `chat()`, `members()`; add `customers()` BelongsToMany on participant.
- `app/Http/Controllers/ConversationController.php::show` + `app/Http/Presenters/Conversations/ConversationPresenter.php` (`detail`, `participant`, `members`, `summary`) -- context data; `summary()` reused for related-conversation rows.
- `app/Http/Controllers/Admin/TeamController.php`, `app/Http/Requests/Admin/TeamRequest.php` -- controller/request/toast pattern (`Inertia::flash('toast', …)`).
- `routes/web.php` -- French paths, `->where('x', '[0-9]{1,18}')`, `can:` groups.
- `resources/js/components/AppSidebar.vue` (nav items with `permission`, `matchChildren`), `components/conversations/ContextPanel.vue`, `ConversationListPagination.vue`, `components/admin/TeamFormDialog.vue` (dialog + `useForm`), `types/conversations.ts` (`ConversationDetail`), `types/index.ts`.
- Mockup screens: `mockups/prototype/app.js:282-285` (panel), `522-553` (`viewClients`, `viewClient`, `viewParticipant`); skip the « Tickets » card/column (story 4.2).
- Tests to reuse: `tests/Pest.php` (`conversationPerimeter`, `inertiaGet`, `inertiaHeaders`, `receiveTelegramUpdate`), `tests/Feature/Conversations/ConversationDetailTest.php:268-303` (line 275 asserts the exact `participant` array: update it), `tests/Feature/Conversations/NoteTest.php` (rollback), `tests/Feature/Identity/RolePermissionsTest.php` (R17 rows already there), `tests/Feature/Telegram/ChatMembershipTest.php`.

## Tasks & Acceptance

**Execution:**
- [ ] `database/migrations/2026_12_22_000000_create_customers_tables.php` -- `customers` (`name` string 255, `email` string 255 null, `phone` string 50 null, `notes` text null, `timestampsTz`); `customer_identities` (`customer_id`, `telegram_participant_id` FKs `restrictOnDelete`, `timestampsTz`, unique pair, index `telegram_participant_id`); index `messages (sender_participant_id, conversation_id)` -- docs/04, Q54 §9.
- [ ] `app/Domain/Customers/Models/Customer.php`, `database/factories/CustomerFactory.php`, `TelegramParticipant::customers()`, morph map -- `participants()` BelongsToMany via `customer_identities` `withTimestamps()`.
- [ ] `app/Domain/Customers/Actions/{CreateCustomer,UpdateCustomer,LinkIdentity,UnlinkIdentity}.php`, `ActivityAction` cases -- per « Actions » -- E04-REQ-01, 04-06, 13.
- [ ] `app/Domain/Customers/Queries/{ListCustomers,SearchCustomers}.php`, `Conversation::writtenBy` scope -- per « Queries » -- E04-REQ-03, 04, 10.
- [ ] `app/Http/Requests/Customers/{CustomerRequest,CustomerIdentityRequest,CustomerListRequest}.php`, `app/Http/Controllers/{CustomerController,CustomerIdentityController,ParticipantController}.php`, `app/Http/Presenters/Customers/CustomerPresenter.php`, `routes/web.php` -- per « Routes and props » -- E04-REQ-01-10.
- [ ] `ConversationPresenter.php` + `ConversationController::show` -- participant `id`, `customers`, `can.linkCustomer`, optional `customerOptions` -- E04-REQ-12.
- [ ] `resources/js/pages/customers/{Index,Show}.vue`, `pages/participants/Show.vue`, `components/customers/{CustomerFormDialog,LinkCustomerDialog,CustomerConversations}.vue`, `ContextPanel.vue`, `pages/conversations/Index.vue` (pass `customerOptions`), `AppSidebar.vue` (« Clients », `Permission.CustomersView`, `matchChildren`), `types/customers.ts`, `types/conversations.ts`, `lib/customers.ts` (+ `customers.test.ts`) -- per « Client » -- E04-REQ-03, 07, 09, 12.
- [ ] Tests: `tests/Feature/Customers/{CustomerFormTest,CustomerListTest,CustomerIdentityTest,CustomerAccessTest,CustomerPageTest,ParticipantPageTest,CustomerActivityTest}.php`, dataset `customer manage roles` in `tests/Pest.php`, `ConversationDetailTest` additions/update -- one test per matrix row.

**Acceptance Criteria:**
- INV-1: WHEN any user without `customers.manage` sends store, update, link or unlink, the system shall answer 403 before validation and leave `customers`, `customer_identities` and `activity_logs` unchanged.
- E04-REQ-07: WHEN a signed-in user of any role loads a page, the nav shall show « Clients » (permission `customers.view`), and « Nouveau client », « Modifier », « Lier à un client », « Délier » shall render only when `can.manage` / `can.linkCustomer` is true (Vitest on `lib/customers.ts`, manual).
- E04-REQ-12: WHEN the private participant has no customer and the user can link, the panel shall show « Lier à un client »; WHEN linked, each customer name links to `/clients/{id}` and the button is gone; every participant/member name links to `/participants/{id}`.
- INV-6: WHEN `vendor/bin/pest` runs, the whole suite shall pass on PostgreSQL, earlier stories included.

## Implementation Notes

## Plan Change Log

## Review Triage Log

| id | sev | finding | decision |
|---|---|---|---|
| R1 | major | `customers/Index.vue` watcher overwrote the « Nom » filter while typing | fixed (watcher removed) |
| R2 | minor | no test for `customerOptions` on the conversation page | fixed (`ConversationCustomerOptionsTest`, 4 cases) |
| R3 | minor | `canManageCustomers` dead code | fixed (removed with its Vitest) |
| R4 | minor | dialogs lacked `DialogDescription` | fixed (sr-only) |
| R5 | minor | repeated « Lier » / « Délier » buttons had the same accessible name | fixed (aria-label) |
| P1 | found by Pest | `ActivityLogTest` guards ignored `customer` alias and `customer.*` actions | fixed (guards updated) |


## Design Notes

**Actions** (constructor-inject `ActivityLogger`, one `DB::transaction` each):
- `CreateCustomer::handle(User, array $fields, ?TelegramParticipant $link)` → create, record `CustomerCreated` (no details), then if `$link` call `LinkIdentity` inside the same transaction.
- `UpdateCustomer::handle(User, Customer, array $fields)` → `fill`, `getDirty()` keys; empty → return without saving or recording; else save + `CustomerUpdated` `['fields' => array_keys($dirty)]`.
- `LinkIdentity` must be race-safe without aborting the PG transaction:
```php
$inserted = DB::table('customer_identities')->insertOrIgnore([
    'customer_id' => $customer->id, 'telegram_participant_id' => $participant->id,
    'created_at' => now(), 'updated_at' => now(),
]);
if ($inserted === 0) {
    throw ValidationException::withMessages(['participant_id' => 'Cette identité est déjà liée à ce client.']);
}
$this->activity->record($user, ActivityAction::CustomerIdentityLinked, $customer, ['participant_id' => $participant->id]);
```
- `UnlinkIdentity`: `delete()` on the pair; 0 rows → `abort(404)`; else record `CustomerIdentityUnlinked`.

**Queries:** `ListCustomers::handle(?string $name)` → `withCount('participants')`, `ILIKE` with `%`/`_`/`\` escaped, `orderByRaw('lower(name)')->orderBy('id')`, `paginate(50)->withQueryString()`; redirect beyond last page like `ConversationController::listProps`. `SearchCustomers::handle(?string $q, int $limit = 20)` same filter/order, `get(['id','name','email'])`. `Conversation::writtenBy(array $participantIds)` = `whereExists` on `messages` with `direction = incoming` and `sender_participant_id in (...)`; callers chain `visibleTo($user, $perimeter)`, `with(['chat.participant','team:id,name','assignedUser:id,name'])`, `orderByDesc` `last_message_at` nulls last, `id` desc, `limit(50)`, and return `null` (not `[]`) when the user lacks `conversations.view` so the page can show « Votre rôle n'a pas accès aux conversations. ».

**Routes and props** (inside `auth`):
- `can:customers.view`: `GET /clients` `customers.index`, `GET /clients/{customer}` `customers.show`, `GET /participants/{participant}` `participants.show`.
- nested `can:customers.manage`: `POST /clients` `customers.store` (optional `participant_id`; no participant → redirect `customers.show`, else `back()`), `PUT /clients/{customer}` `customers.update`, `POST /clients/{customer}/identites` `customers.identities.store`, `DELETE /clients/{customer}/identites/{participant}` `customers.identities.destroy` (all `back()` + toast).
- `CustomerRequest`: trim; empty → null; `name required|string|max:255`, `email nullable|email|max:255`, `phone nullable|string|max:50`, `notes nullable|string|max:4096`, `participant_id nullable|integer|exists:telegram_participants,id`; messages per Q50 (`*.max` → « Ce champ ne doit pas dépasser :max caractères. » with `4 096` spelled with a non-breaking space as in `NoteRequest`).
- Pages: `customers/Index` {`customers` page + `filters.nom`, `can.manage`}; `customers/Show` {`customer`, `identities` [{id,name,username,telegramId}], `conversations` |null, `can.manage`}; `participants/Show` {`participant` {id,telegramId,firstName,lastName,username,name}, `customers`, `groups` [{id,title,left}], `conversations` |null, `can.manage`, `customerOptions` optional}. `customerOptions` = `Inertia::optional(fn () => $user->hasPermission(CustomersManage) ? $search->handle($request->query('recherche_client')) : [])` on `participants.show` and `conversations.show`.
- Groups: `TelegramChatMember` of the participant whose chat type ∈ {group, supergroup}; `left` = `left_at !== null || status ∈ {left, kicked}`; sort by display title.

**Client:** `LinkCustomerDialog` (props: `participantId`, `participantName`, `options`) reloads `router.reload({ only: ['customerOptions'], data: { recherche_client } })` debounced 250 ms without changing the browser URL (check the Inertia v3 option, e.g. `preserveUrl`); « Lier » = `useForm({participant_id}).post(identities.store(customerId))`, error shown in the dialog; « Créer un client » opens `CustomerFormDialog` with `participantId` and name prefilled (search text, else participant name). `lib/customers.ts`: `canManageCustomers(permissions)` and `contextCustomerState(customers, canLink)` → `'linked' | 'link' | 'none'`. No string enums retyped: only `Permission` from `enums.generated.ts` (no new exported enum, `ActivityAction` stays server-only).

## Verification

**Commands:**
- `docker compose exec app php artisan migrate` -- expected: new tables, no error.
- `docker compose exec app vendor/bin/pest tests/Feature/Customers tests/Feature/Conversations/ConversationDetailTest.php tests/Feature/Telegram/ChatMembershipTest.php tests/Arch` -- expected: green.
- `docker compose exec app vendor/bin/pest` -- expected: whole suite green.
- `docker compose exec app vendor/bin/pint --test`, `… vendor/bin/phpstan analyse --no-progress`, `… npx eslint .`, `… npx vue-tsc --noEmit`, `… npm test`, `… npm run build` -- expected: all clean (run `php artisan wayfinder:generate --with-form` first if `@/routes/customers` is missing).
- `docker compose exec app php artisan enums:export && git diff --exit-code resources/js/types/enums.generated.ts` -- expected: no diff.

**Manual checks (if no CLI):**
- Dev stack, test bot: from the bot's private conversation, « Lier à un client » → « Créer un client » → panel shows the customer link; `/participants/{id}` lists it; observer account sees the pages without buttons.

## Auto Run Result

Status: built. Full Pest 1214 passed + 2 guard tests fixed (Customers 62 passed, Activity 6 passed), Vitest 65, Pint, phpstan 0, eslint, vue-tsc, build, enums export clean, no secrets. Real stack check (throwaway admin, deactivated afterwards): client created, participant linked via « Lier à un client » search, client page shows the linked identity and conversation. New decision: Q54 (À confirmer).
