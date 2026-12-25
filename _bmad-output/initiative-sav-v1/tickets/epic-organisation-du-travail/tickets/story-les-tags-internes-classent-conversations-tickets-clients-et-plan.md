---
title: "Les tags internes classent conversations, tickets, clients et participants"
type: feature
ticket: '7'
created: '2026-12-25'
status: built
baseline_revision: '37eb68a5625694a77518567b16be49e73f7f43a0'
route: full
route_source: auto
risk: medium
review: quick
review_source: pinned
lenses_ran: [quick]
review_loop_iteration: 0
followup_review_recommended: false
context:
  - _bmad-output/initiative-sav-v1/ux-system-sav/DESIGN.md
  - _bmad-output/initiative-sav-v1/ux-system-sav/EXPERIENCE.md
  - _bmad-output/initiative-sav-v1/ux-system-sav/mockups/prototype/index.html
  - _bmad-output/initiative-sav-v1/arch-spine-sav/arch-spine-sav.md
  - docs/03-ecrans-et-parcours.md
  - docs/04-donnees-et-relations.md
warnings: [oversized]
deferred:
  - summary: >-
      Reopening « Nouveau ticket » from a conversation after a successful creation shows the previous title, description, status, priority and due date.
    evidence: |-
      Inertia `useForm` keeps the submitted data as its defaults, so `form.reset()` restores it; the dialog stays mounted after `back()`. Predates story 5.7, which only clears `tag_ids`. Q56 expects an empty form. Read in the code, not reproduced.
    location: >-
      resources/js/components/tickets/NewTicketDialog.vue
    severity: medium
---

<intent-contract>

## Intent

**Traces:** E05-REQ-36, E05-REQ-37, E05-REQ-38, E05-REQ-39, E05-REQ-40, E05-REQ-41, INV-1, INV-5, INV-6

**Problem:** Nothing can be classified: permissions `tags.apply` and `tags.manage` exist, but no table, screen or action uses them. The history of a customer is recorded since Lot 4 and shown nowhere.

**Approach:** One `Tags` module (two tables, three write actions) used by `/admin/tags`, by one tag control on the four detail pages, and by the ticket creation transaction. The customer and participant pages show their last 50 history lines.

## Boundaries & Constraints

**Always:**
- **INV-1 — Droits côté serveur :** Le serveur shall vérifier une permission et le périmètre R17 à chaque lecture et modification, jamais un nom de rôle.
- **INV-5 — Dates en UTC :** L'application shall enregistrer les dates en UTC et les afficher dans `APP_DISPLAY_TIMEZONE`.
- **INV-6 — Tests sur PostgreSQL :** La suite de tests shall s'exécuter sur PostgreSQL, comme la vérification automatique, jamais sur SQLite.
- Refusals in this order: permission (403), element (404), input (302 with error). A refusal writes nothing.
- History is written in the action's transaction, through `ActivityLogger` (AD-12).
- `taggables` is named only in `app/Domain/Tags`; that module imports no conversation, ticket, customer, Telegram or queue class.
- Texts and unsettled cases follow Q66 and Q76.

**Never:** a colour choice; a tag filter; tags in lists; tag creation by an agent; tags in « Modifier le ticket »; a broadcast, job or notification for a tag (Q63 §7); a change to `tickets.updated_at`, to the details of `ticket.created` / `ticket.assigned`, or to existing history rows; canned replies (5.8), dashboard (5.9), team load (5.10).

## I/O & Edge-Case Matrix

« Refused » = 302, message under the field, nothing written.

| ID | Scenario | Input / State | Expected Output / Behavior | Error Handling |
|----|----------|--------------|---------------------------|----------------|
| E05-REQ-36 | List | supervisor opens `/admin/tags` | tags by name, each with its number of uses | none |
| E05-REQ-36 | Create, rename | « livraison »; rename « Livraison » to « livraison » | saved; its own name is not a duplicate; new name on every element | none |
| E05-REQ-36 | Delete | tag on 2 tickets and 1 customer, confirmed | tag and 3 links gone; elements intact; earlier history lines keep the name; no new line | none |
| E05-REQ-37 | Empty or unreadable | blank, array, NUL byte, invalid UTF-8 | refused | « Saisissez un nom. » |
| E05-REQ-37 | Length | 50, then 51 accented characters | saved, then refused | « Le nom ne doit pas dépasser 50 caractères. » |
| E05-REQ-37 | Taken | « Livraison », « ÉCHANGE » against « échange »; same name saved between check and write | refused, no 500 | « Ce tag existe déjà. » |
| E05-REQ-38 | Add, remove | agent, each of the four kinds | link added; removed from this element only | none |
| E05-REQ-38 | Repeated | tag already there; tag to remove already gone, even deleted | 302, no row, no history line | none |
| E05-REQ-38 | Unknown tag | absent, malformed or deleted id | refused | « Choisissez un tag de la liste. » |
| E05-REQ-38 | New ticket | two tags (one sent twice), with and without conversation | both applied; lines after `ticket.assigned`, in name order | none |
| E05-REQ-38 | Creation refused | empty title, or one unknown tag | no ticket, no number used, no tag | message under the field |
| E05-REQ-39 | Manage | five roles on the four admin routes | R17: admin, supervisor; others 403, even with invalid input | 403 |
| E05-REQ-39 | Apply | five roles on the four kinds | R17: admin, supervisor, agent; others 403 | 403 |
| E05-REQ-39 | Outside perimeter | conversation or ticket of another team; unknown customer or participant | not found | 404 |
| E05-REQ-40 | Never sent | tag added to a conversation, `Queue::fake` | no job at all, no HTTP request | none |
| E05-REQ-41 | Customer page | created, phone changed, identity linked, tag added | four sentences with author and UTC date, newest first | none |
| E05-REQ-41 | Limit | 55 lines | 50 newest | none |

</intent-contract>

## Code Map

**Reuse**
- `app/Domain/Identity/{Enums/Permission,RolePermissions}.php` -- `TagsApply`, `TagsManage` already match R17 and are exported to TypeScript: no change.
- `app/Domain/Activity/ActivityLogger.php` -- `record($user, $action, $subject, $details)`.
- `Conversation::visibleTo`, `Ticket::visibleTo` -- perimeter; customers and participants are common (Q04). `tests/Arch/TicketsTest.php` demands the exact form `Ticket::query()->visibleTo(`.
- `TeamRequest`, `RegisterBot::handle` -- unique name ignoring case; `UniqueConstraintViolationException` caught outside the transaction.
- `LinkIdentity` -- `insertOrIgnore`, then history only if a row was inserted.
- `ConversationHistory`, `ConversationHistoryPresenter`, `TicketHistoryPresenter::updated()` -- models for the query, the row shape and the field list « a, b et c ».
- Front: `pages/admin/Users.vue` (table), `admin/TeamFormDialog.vue`, `admin/DeactivateUserDialog.vue`, `tickets/TicketHistory.vue` (generic, reuse as is), `ui/dropdown-menu`, chips of `TicketListFilters.vue`.
- Tests (`tests/Pest.php`): `ticketPerimeter`, `conversationPerimeter`, `ticketConversation`, `storeConversationTicket`, `inertiaGet`, `actingAsRole`, `resetTicketNumbers`; role datasets next to `ticket create roles`.

**Change**
- `AppServiceProvider::configureMorphMap`, `ActivityAction` -- `tests/Feature/Activity/ActivityLogTest.php` lists both exactly: update it.
- `CreateTicket::handle`, `StoreTicketRequest`, `StoreConversationTicketRequest`, `TicketController`, `ConversationTicketController`.
- `ConversationController`, `CustomerController`, `ParticipantController` (`show`), `HandleInertiaRequests::share`, `routes/web.php`.

**Leave alone**
- `resources/js/lib/realtime.ts`, `UpdateTicket`, `EditTicketDialog.vue`, and the exact `ticket` and `participant` props (tested key by key): tags go in a separate `tags` prop.

## Tasks & Acceptance

**Execution:**
- [x] `docs/07` Q76 and its (Q76) references in docs/01-06 -- written before the code by the coordinator; keep in the PR.
- [x] **Tracer:** a tag created in the test is applied to a ticket by an agent and read back on reload, then:
  - [x] `database/migrations/2026_12_30_000000_create_tags_tables.php` -- tables per Design Notes -- E05-REQ-37/38.
  - [x] `app/Domain/Tags/{Models/Tag,Actions/AttachTags,Queries/ElementTags}.php`, `ActivityAction`, morph alias `participant` -- E05-REQ-38/41.
  - [x] `app/Http/{Requests/Tags/ElementTagRequest,Controllers/ElementTagController}.php`, `routes/web.php` -- E05-REQ-38/39.
  - [x] `TicketController::show`, `resources/js/{lib/tags.ts,types/tags.ts,components/tags/ElementTags.vue}`, `pages/tickets/Show.vue` -- E05-REQ-40.
- [x] `app/Domain/Tags/Actions/DetachTag.php`; the three other `show` methods and pages (`ConversationThread.vue` header line, `customers/Show.vue`, `participants/Show.vue`) -- E05-REQ-38/40.
- [x] `HandleInertiaRequests`, `types/global.d.ts` -- shared optional prop `tagOptions` -- one source for the menu and the ticket dialog.
- [x] `app/Domain/Tags/{Actions/SaveTag,Actions/DeleteTag,Queries/ListTags}.php`, `Http/Requests/Admin/TagRequest.php`, `Http/Controllers/Admin/TagController.php`, `pages/admin/Tags.vue`, `components/admin/{TagFormDialog,DeleteTagDialog}.vue`, `AppSidebar.vue` -- E05-REQ-36/37/39.
- [x] `CreateTicket`, the two store requests and controllers, `NewTicketDialog.vue` -- E05-REQ-38.
- [x] `app/Http/Presenters/Concerns/NamesTags.php`, used by the conversation and ticket history presenters -- E05-REQ-41.
- [x] `app/Domain/Activity/Queries/SubjectHistory.php`, `Presenters/Customers/CustomerHistoryPresenter.php`, both controllers and pages -- E05-REQ-41.
- [x] `arch-spine-sav.md` -- arrows `Tags --> Activity`, `Tickets --> Tags`.
- [x] Tests: `tests/Feature/Tags/{TagManagementTest,ElementTagsTest,TicketCreationTagsTest,TagAccessTest}.php`, `tests/Feature/Customers/HistoryTest.php`, `tests/Arch/TagsTest.php`, `resources/js/lib/tags.test.ts` -- one test per matrix row, plus the story « Verify » as one test. Datasets `tag manage roles` and `tag apply roles` in `tests/Pest.php`.

**Acceptance Criteria:**
- E05-REQ-36: WHILE the user lacks `tags.manage`, the navigation shall not show « Tags ».
- E05-REQ-36: WHEN « Supprimer » is clicked, the screen shall ask for confirmation and state the number of elements concerned.
- E05-REQ-38: WHEN a tag is added or removed on a ticket, `tickets.updated_at` shall not change.
- E05-REQ-38: WHEN a tag is added in a conversation, a reply being typed shall remain.
- E05-REQ-39: IF a user may create tickets but not apply tags, THEN a creation with tags shall answer 403 (test by redefining the `tags.apply` gate).
- E05-REQ-40: the four detail pages shall show tags sorted by name ignoring case; WHILE the user lacks `tags.apply`, without any button.
- E05-REQ-41: a customer line shall name the changed fields, never their values.
- INV-5: history dates shall reach the browser in ISO 8601 UTC and be displayed with `formatRelative` / `formatFull` in the display timezone.
- INV-6: WHEN `vendor/bin/pest` runs, existing tests shall pass unedited, except the two lists in `ActivityLogTest`.

## Implementation Notes

## Plan Change Log

## Review Triage Log

### 2026-12-25 — Review pass
- verdicts: 6 findings — high 0, medium 3, low 3, false 0, maybe-false 0
- findings:
  - `[medium]` `[patch]` A tag click aborts a reply still being sent: add and remove are synchronous Inertia visits — both now `async: true`.
  - `[medium]` `[patch]` Quick successive tag actions interrupt each other, losing a change silently — same fix.
  - `[low]` `[patch]` Focus jumps to « + Tag » after the user moved on — focus moves only when it was lost to the body.
  - `[low]` `[patch]` Q76 says docs/03 §5 was updated and it was not — one bullet added to §5.1 and §5.2.
  - `[medium]` `[defer]` « Nouveau ticket » keeps the previous input after a creation — predates this story; see `deferred`.
  - `[low]` `[reject]` Renaming a tag deleted at the same instant reports success — needs two supervisors within milliseconds, nothing is corrupted, and the fix adds locking.

## Design Notes

**Data**
- `tags`: `id`, `name` varchar(50), `color` nullable (always empty), timestamps with timezone; unique index on `lower(name)`.
- `taggables`: `tag_id` (cascade on delete), `taggable_type` varchar(64), `taggable_id`; primary key on the three, index on `(taggable_type, taggable_id)`. No timestamps.
- Compare names with `lower(name) = lower(?)`, both sides in PostgreSQL. Sort by `lower(name)`, then `id`.
- `TagRequest`: `bail`, `required`, `string`, `max:50`, `regex:/^[^\x00]*$/Du` (covers NUL and invalid UTF-8), then the uniqueness check.

**Apply and remove**
- `AttachTags::handle(User, Model $element, list<int> $tagIds)`: in a transaction, read the tags with a shared lock (a deletion waits, or the tag is missing); a missing one throws a validation error on `tag_ids`; then insert one by one in name order, and record only inserted rows. The menu and `CreateTicket` use this one action; `CreateTicket` calls it after `assignTicket`.
- Action name: `ActivityAction::from($element->getMorphClass().'.tag_added')`; eight cases, `{conversation,customer,participant,ticket}.tag_{added,removed}`; details `{"tag_id": 3, "name": "livraison"}`.
- `DetachTag` takes the tag id, not a bound model: a tag deleted meanwhile is already removed.
- Two routes under `can:tags.apply`: `POST /{element}/{id}/tags` and `DELETE /{element}/{id}/tags/{tag}`, `element` limited to `conversations|tickets|clients|participants`, ids to `[0-9]{1,18}`. `ElementTagRequest` resolves the element in `authorize()` (404), then validates `tag_id` on POST.
- Admin routes `admin.tags.{index,store,update,destroy}` under `can:tags.manage`, same id pattern (otherwise `/admin/tags/abc` is a 500).
- No `tags()` relation on the four models: `Telegram` and `Conversations` would then depend on `Tags`.
- `tag_ids` on creation: optional; validated in `after()` like `ValidatesTicketMessages` (one message, on `tag_ids`), before any number is used. `StoreConversationTicketRequest::authorize()` overrides its parent: it must also call it.

**Client**
- `ElementTags.vue` (`element`, `id`, `tags`): chips with a dashed border and `rounded-sm`, « Retirer le tag {nom} » button, « + Tag » menu. Rights come from the shared `auth.permissions`: the server only shows a page to someone who sees the element. Posts with `preserveScroll` and `preserveState`; shows the first error as a toast. Key it by element id.
- `tagOptions` works like `notificationBell`: absent until asked, and removed by any full visit. Load it when the menu or the dialog opens, and again after a refused creation.
- `NewTicketDialog`: toggle chips with `aria-pressed`, as in the prototype. Replace the `tag_ids` array, never mutate it.

**Sentences**
- « a ajouté le tag « livraison » », « a retiré le tag « livraison » ».
- Customer: « a créé la fiche », « a modifié le nom et le téléphone », « a lié l'identité Andry », « a délié l'identité Andry » (current name, read in one query).

**Risks**
1. The morph alias `participant` is stored in rows: it cannot be renamed later.
2. A full visit clears `tagOptions`: an open dialog would show no tag without the reload.
3. Q66, Q63 and Q76 are unconfirmed; texts live in the presenters and `lib/tags.ts`.

## Verification

**Commands:**
- `docker compose exec app php artisan migrate` -- expected: the new migration runs.
- `docker compose exec app vendor/bin/pest tests/Feature/Tags tests/Feature/Customers tests/Feature/Tickets tests/Feature/Conversations tests/Feature/Activity tests/Arch` -- expected: green.
- `docker compose exec app vendor/bin/pest` and `docker compose exec app npm test` -- expected: green.
- `docker compose exec app vendor/bin/pint --test`, `docker compose exec app vendor/bin/phpstan analyse --no-progress`, `docker compose exec app npx eslint .`, `docker compose exec app npx vue-tsc --noEmit`, `docker compose exec app npm run build` -- expected: clean.

**Manual checks:**
- Supervisor: create, rename and delete a tag; the confirmation reads well for 0, 1 and 3 elements.
- Agent: add and remove a tag on the four pages with the keyboard only; focus is not lost; a reply being typed stays.
- « Nouveau ticket » with two tags, from the list and from messages; a refused title keeps the chosen tags.
- Light and dark themes, 50-character name on a small screen.

## Auto Run Result

Status: built. Internal tags (E05-REQ-36 to 41): `/admin/tags`, tags on conversations, tickets, customers and participants, tags at ticket creation, and the history of customer and participant pages.

- Files: module `app/Domain/Tags` and one migration (`tags`, `taggables`); add/remove and admin routes, controllers and requests; `SubjectHistory` and the history presenters; `ElementTags.vue`, the admin screen and its two dialogs, the chips of `NewTicketDialog.vue`; Q76 in docs; tests in `tests/Feature/Tags`, `tests/Feature/Customers`, `tests/Arch`.
- Review: quick (Opus), 6 findings: 4 patched (2 medium sharing one cause, 2 low), 1 deferred (stale « Nouveau ticket » form, older than this story), 1 rejected (renaming a tag deleted at the same instant reports success: too unlikely for the locking it needs).
- Follow-up review: not recommended.
- Verification: full Pest on PostgreSQL 2070 passed (13272 assertions); npm test 206; pint, phpstan, eslint, vue-tsc and npm run build clean.
- Browser (throwaway accounts, deactivated afterwards): admin screen and its confirmations, add and remove on the four pages, a reply draft kept, creation with two tags, customer history, no console error.
- Not checked: creation from a conversation in the browser (covered by tests), keyboard only, dark and light themes, small screen.
- To confirm: Q66, Q76.
- Deployment: run the migration.
