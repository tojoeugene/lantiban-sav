---
title: "Un agent insère une réponse prédéfinie, l'ajuste puis l'envoie"
type: feature
ticket: '8'
created: '2026-12-25'
status: built
baseline_revision: '230e17d1f3a920527bd9484783429d074efe7be6'
route: full
route_source: auto
risk: low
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
deferred: []
---

<intent-contract>

## Intent

**Traces:** E05-REQ-42, E05-REQ-43, E05-REQ-44, E05-REQ-45, INV-1, INV-3, INV-6

**Problem:** Agents retype the same answers. The permissions `canned_responses.manage` and `canned_responses.use` exist, but no table, screen or menu uses them.

**Approach:** A small `CannedResponses` module behind `/admin/reponses` (pattern of `/admin/tags`), and a filterable menu in the reply tab that only edits the draft in the browser.

## Boundaries & Constraints

**Always:**
- **E05-REQ-42 — Gérer les réponses prédéfinies :** WHEN un utilisateur autorisé crée, modifie ou supprime une réponse prédéfinie, l'application shall l'enregistrer pour toute l'entreprise (F16, Q14).
- **E05-REQ-43 — Réponse prédéfinie refusée :** IF le titre ou le texte manque ou dépasse sa limite, THEN l'application shall refuser l'enregistrement avec un message (Q67).
- **E05-REQ-44 — Droit de gérer les réponses :** IF l'utilisateur n'a pas la permission de gérer les réponses prédéfinies, THEN l'application shall refuser sans rien modifier (R17).
- **E05-REQ-45 — Insérer une réponse :** WHEN un agent choisit une réponse prédéfinie, le composeur shall insérer son texte modifiable sans rien envoyer (F16).
- **INV-1 — Droits côté serveur :** Le serveur shall vérifier une permission et le périmètre R17 à chaque lecture et modification, jamais un nom de rôle.
- **INV-3 — Envoi confirmé :** L'application shall garder un message sortant `pending` jusqu'à la réponse de Telegram, puis le marquer envoyé ou en échec.
- **INV-6 — Tests sur PostgreSQL :** La suite de tests shall s'exécuter sur PostgreSQL, comme la vérification automatique, jamais sur SQLite.
- Refusal order: permission (403), unknown id (404), input (302 with error).

**Never:** variables, formatting, personal responses, categories; history lines, broadcasts or jobs for these texts; any change to `ReplyRequest`, `ReplyToConversation`, sending, or the note tab; dashboard (5.9), team load (5.10).

## I/O & Edge-Case Matrix

| ID | Scenario | Input / State | Expected Output / Behavior | Error Handling |
|----|----------|--------------|---------------------------|----------------|
| E05-REQ-42 | List | supervisor opens the screen | titles and texts, by title ignoring case | none |
| E05-REQ-42 | Create, edit | valid title and multi-line text | saved; creator kept, editor in `updated_by` | none |
| E05-REQ-42 | Delete | confirmed, text already sent once | row gone, sent message intact | none |
| E05-REQ-43 | Title | blank or unreadable; 100, then 101 characters | refused; saved, then refused | « Saisissez un titre. » / « Le titre ne doit pas dépasser 100 caractères. » |
| E05-REQ-43 | Text | blank or unreadable; 4 096, then 4 097 characters | refused; saved, then refused | « Saisissez un texte. » / « Le texte ne doit pas dépasser 4 096 caractères. » |
| E05-REQ-44 | Manage | five roles, four routes | admin and supervisor allowed; others refused even with invalid input, nothing written | 403 |
| E05-REQ-45 | Load menu | user who may reply; observer | sorted list; empty list | none |
| E05-REQ-45 | Insert | « Bonjour, » typed, caret at its end or in the middle | text added at the caret, all typed text kept, caret after it | none |
| E05-REQ-45 | Mention present | insertion before a chosen mention | mention kept, offset shifted | none |
| E05-REQ-45 | Edit, send | inserted text changed, then sent | one `pending` message with the changed text | existing reply errors |
| E05-REQ-45 | No match | filter without result, or no response at all | « Aucune réponse prédéfinie. » | none |

</intent-contract>

## Code Map

To find symbols, callers and single methods, use the codebase-memory tools (loading command in `AGENTS.md`) before reading whole files or searching in the shell; read a whole file before editing it.

- `app/Http/Controllers/Admin/TagController.php`, `app/Http/Requests/Admin/TagRequest.php`, `app/Domain/Tags/` -- pattern for controller, request (id resolved in `authorize()`, `regex` against NUL and invalid UTF-8), actions and list query.
- `resources/js/pages/admin/Tags.vue`, `components/admin/{TagFormDialog,DeleteTagDialog}.vue`, `components/AppSidebar.vue`, `routes/web.php` -- same, for the screen.
- `app/Http/Controllers/ConversationController.php` -- `show`: optional prop `groupMembers` is the model.
- `resources/js/composables/useRealtime.ts` -- `reloadProps`: async, keeps displayed errors, does not cancel a reply being sent.
- `resources/js/components/conversations/ReplyComposer.vue` -- plain `Textarea` in private chats, `MentionTextarea` in groups; « Joindre » row. Props pass through `pages/conversations/Index.vue` and `ConversationThread.vue`.
- `resources/js/lib/mentions.ts` -- `shiftMentions`; private `fold` (case and accents).
- `resources/js/components/ui/popover`, used by `NotificationBell.vue`.
- `tests/Pest.php` -- `tag manage roles`, `storeReply`, `inertiaGet`, `ticketConversation`. JS tests cover pure functions only, no mounted component.

## Tasks & Acceptance

**Execution:**
- [x] `docs/07-questions-ouvertes.md` -- Q77 and its references, written by the coordinator before the code -- no rule only in code.
- [x] **Tracer:** a stored response reaches the reply field of a conversation:
  - [x] `database/migrations/2026_12_31_000000_create_canned_responses_table.php` -- table per Design Notes -- E05-REQ-42.
  - [x] `app/Domain/CannedResponses/{Models/CannedResponse,Queries/ListCannedResponses}.php` -- model and sorted list -- one source for screen and menu.
  - [x] `app/Http/Controllers/ConversationController.php` -- optional prop `cannedResponses` -- E05-REQ-45.
  - [x] `resources/js/{lib/cannedResponses.ts,types/cannedResponses.ts}` -- filter, insertion, texts -- testable without DOM.
  - [x] `resources/js/components/conversations/CannedResponseMenu.vue`, `ReplyComposer.vue`, `MentionTextarea.vue`, and the two components passing props -- menu and insertion in both fields -- E05-REQ-45.
- [x] `app/Domain/CannedResponses/Actions/{SaveCannedResponse,DeleteCannedResponse}.php`, `app/Http/Requests/Admin/CannedResponseRequest.php`, `app/Http/Controllers/Admin/CannedResponseController.php`, `routes/web.php` -- management -- E05-REQ-42/43/44.
- [x] `resources/js/pages/admin/CannedResponses.vue`, `components/admin/{CannedResponseFormDialog,DeleteCannedResponseDialog}.vue`, `AppSidebar.vue` -- screen and navigation -- E05-REQ-42/44.
- [x] `arch-spine-sav.md` -- module row and arrow `CannedResponses --> Identity` -- keep the module list true.
- [x] `tests/Feature/CannedResponses/{ManagementTest,AccessTest,ComposerTest}.php`, `tests/Arch/CannedResponsesTest.php`, `resources/js/lib/cannedResponses.test.ts`, dataset `canned response manage roles` in `tests/Pest.php` -- every matrix row, plus the story « Verify » as one test.

**Acceptance Criteria:**
- E05-REQ-42: WHEN « Supprimer » is clicked, the screen shall ask for confirmation before any request.
- E05-REQ-44: WHILE the user lacks `canned_responses.manage`, the navigation shall not show « Réponses prédéfinies ».
- E05-REQ-45: WHEN the menu loads or a response is chosen, no message row and no job shall be created.
- E05-REQ-45: WHEN a response is chosen, the menu shall close and the reply field shall have the focus.
- E05-REQ-45: WHILE the « Note interne » tab is active, the « Réponses prédéfinies » button shall be absent.
- E05-REQ-45: WHILE the user cannot reply, the composer shall offer no reply tab, so no button.
- INV-6: WHEN `vendor/bin/pest` runs, existing tests shall pass unedited.

## Implementation Notes

- `insertAt` sert les deux champs ; `MentionTextarea.insertText` garde aussi les `@` insérés (`atSigns`), passés à `mentionQuery` comme des mentions, et `insert` les décale.
- Contrôle navigateur fait en montant le vrai `ReplyComposer` (serveur Vite) sur la page de connexion, sans compte ni donnée : souris, clavier, groupe avec mention, onglet note. L'écran `/admin/reponses` et l'insertion dans une vraie conversation ont ensuite été contrôlés avec un compte de recette, désactivé depuis.

## Plan Change Log

## Review Triage Log

### 2026-12-25 — Review pass
- verdicts: 2 findings — high 0, medium 0, low 2, false 0, maybe-false 0
- findings:
  - `[low]` `[patch]` Inserting a response that ends in a letter right before a chosen mention sends that mention as plain text, and the test hid it with a trailing space — real, but it is the existing rule Q75 §5, the same as typing by hand; the draft keeps the mention as the matrix asks. Test now uses a text the application can store, a new test covers the glued case, and the case is written in Q77 §8, docs/03 §9 and docs/06 §2.
  - `[low]` `[patch]` The rule "an inserted `@` does not open the menu" was only in the code — Q77 did not hold it. Added as Q77 §7, docs/03 §9 and docs/06 §2.

## Design Notes

- **Table** `canned_responses`: `title` varchar(100), `content` text, `created_by`, `updated_by` nullable (foreign keys to `users`), timestamps with timezone. No unique title. Sort by `lower(title)`, then `id`.
- **Routes** `admin.canned-responses.{index,store,update,destroy}` on `/admin/reponses`, under `can:canned_responses.manage`, ids `[0-9]{1,18}`. The request turns `\r\n` into `\n` before counting.
- **Prop** `cannedResponses`: `{id, title, content}[]`; empty unless the user passes the `reply` policy and has `canned_responses.use`. Reloaded with `reloadProps` at each opening, because a full visit clears it; « Chargement… » while absent.
- **Insertion** (Q77): at `selectionEnd`, exactly as stored, without added space or line break; selected text stays. `insertAt('Bonjour, merci', 8, 'nous')` gives `Bonjour,nous merci`, caret 12.
- `MentionTextarea` exposes `insertText(text)`: shifts mentions and `dismissedAt`, and never opens the « @ » menu for an `@` in the inserted text.
- The popover returns focus to its button on close: prevent it only after a choice, then set the caret in `nextTick`.
- **Texts:** button « Réponses prédéfinies », filter « Filtrer les réponses », toast « Réponse insérée : relisez puis envoyez. »; screen « Nouvelle réponse », « Modifier la réponse »; toasts « Réponse créée. », « Réponse enregistrée. », « Réponse supprimée. ». Show line breaks on the screen.

## Verification

**Commands:**
- `docker compose exec app php artisan migrate` -- expected: the new migration runs.
- `docker compose exec app vendor/bin/pest tests/Feature/CannedResponses tests/Feature/Conversations tests/Arch` -- expected: green.
- `docker compose exec app vendor/bin/pest` and `docker compose exec app npm test` -- expected: green.
- `docker compose exec app vendor/bin/pint --test`, `docker compose exec app vendor/bin/phpstan analyse --no-progress`, `docker compose exec app npx eslint .`, `docker compose exec app npx vue-tsc --noEmit`, `docker compose exec app npm run build` -- expected: clean.

**Manual checks:**
- Private chat and group: type « Bonjour, », insert by mouse then by keyboard only; the typed text stays, the field is focused, nothing is sent.
- Note tab: no button, and its draft is unchanged after an insertion in the reply tab.

## Auto Run Result

Status: built

Canned responses (E05-REQ-42 to 45): `/admin/reponses` for administrators and supervisors, and a filterable menu in the reply tab that inserts the text at the caret without sending.

- Files: module `app/Domain/CannedResponses` and one migration (`canned_responses`); admin routes, controller and request; optional prop `cannedResponses` in `ConversationController`; `CannedResponseMenu.vue`, `ReplyComposer.vue`, `MentionTextarea.vue` (`insertText`), `lib/cannedResponses.ts`, `lib/mentions.ts`; the admin screen, its two dialogs and the navigation entry; Q77 in docs; module row in the architecture spine; tests in `tests/Feature/CannedResponses`, `tests/Arch` and `lib/cannedResponses.test.ts`.
- Review: quick (Opus), 2 findings, both low and patched (a test and docs); none deferred, none rejected.
- Follow-up review: not recommended (patched: high 0, medium 0, low 2).
- Verification: Pest on PostgreSQL, every one of the 2106 tests passed. Feature ran on 3 processes; 4 of its tests cannot run that way (a helper defined in another test file, a fixed database name) and passed in a normal run. npm test, pint, phpstan, eslint, vue-tsc and npm run build clean.
- Browser (throwaway account, deactivated afterwards): refused empty form, creation, edit, confirmed deletion, navigation entry; in a real group conversation, filter and insertion by keyboard, typed text kept, focus on the field, nothing sent, no button on the note tab.
- Not checked in a signed-in private chat; the insertion there was checked on the mounted component only.
- Residual risk: a mention glued to a word by an insertion leaves as plain text, without a warning (Q75 §5, Q77 §8).
- To confirm: Q67, Q77.
- Deployment: run the migration.
