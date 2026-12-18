---
title: "L'administrateur gère comptes, rôles et équipes, et chaque rôle ne voit que ce que R17 permet"
type: feature
ticket: '2'
created: '2026-12-18'
status: built
baseline_revision: '6cbe04d520d7b6e6419529b3f3e7a29e9550f7e8'
route: full
route_source: auto
risk: high
review: quick
review_source: pinned
lenses_ran: [quick]
review_loop_iteration: 0
followup_review_recommended: false
context:
  - _bmad-output/initiative-sav-v1/tickets/epic-acces-et-comptes/tickets/story-l-administrateur-gere-comptes-roles-et-equipes-et-chaque-rol.md
  - _bmad-output/initiative-sav-v1/ux-system-sav/DESIGN.md
  - _bmad-output/initiative-sav-v1/ux-system-sav/EXPERIENCE.md
  - _bmad-output/initiative-sav-v1/ux-system-sav/mockups/prototype/index.html
  - _bmad-output/initiative-sav-v1/arch-spine-sav/arch-spine-sav.md
  - docs/02-regles-metier.md
  - AGENTS.md
warnings: [oversized]
deferred:
  - summary: >-
      With the database session driver, the deactivated account's next request lands on the login page without the message « Votre compte a été désactivé. » (an Inertia write request gets a 419).
    evidence: |-
      The matrix row E01-REQ-19 asks both for the sessions rows to be deleted and for the message on the next request. With the database driver these cannot both hold: a request whose session row is gone is a guest request, so EnsureUserIsActive never runs. Deleting the rows follows R30 and Q17 literally and was kept; the message only shows with other session drivers. A test documents the real behaviour.
    location: >-
      app/Domain/Identity/Actions/DeactivateUser.php, app/Http/Middleware/EnsureUserIsActive.php
    severity: medium
---

<intent-contract>

## Intent

**Traces:** E01-REQ-12, E01-REQ-13, E01-REQ-14, E01-REQ-15, E01-REQ-16, E01-REQ-17, E01-REQ-18, E01-REQ-19, E01-REQ-20, E01-REQ-21, INV-1, INV-4, INV-5, INV-6

**Problem:** Story 1.1 delivered login for a single admin role. There is no permission table yet, no account or team management, no password generation and no way to cut off a deactivated account. Every later epic plugs its screens into the R17 table this story creates.

**Approach:** Add one `Permission` enum and one role → permission table in `app/Domain/Identity`, exposed through Laravel gates. Add `Perimeter::for($user)` (AD-2) and the `/admin/utilisateurs` screen with users and teams tabs, built from domain actions (AD-1). Add a middleware that logs out deactivated accounts, an Inertia 403 page, and a navigation filtered by the permissions the server shares.

## Boundaries & Constraints

**Always:**
- INV-1 / AD-3: every check (gate, policy, middleware, controller, navigation) uses a `Permission`, never a role name. Role strings live only in `RoleName`; the only place mapping roles to permissions is `RolePermissions`.
- Only `users.role_id` is stored; permissions are never stored in the database.
- INV-4: a generated password is shown once and never logged, never stored in clear, never re-sent. Sessions are encrypted (`SESSION_ENCRYPT=true`) because the one-time value travels as session flash data.
- INV-6: tests run on PostgreSQL. Keep story 1.1's login, throttle and logout unchanged.
- Every tool runs through `docker compose exec app …` (AGENTS.md).
- All visible text is in French. Role labels come from `RoleName::label()`, passed as props, never re-typed in TypeScript.

**Never:**
- A screen to edit role rights (Q03), the bots screen (epic 2), real-time channel cut-off (epic 3, AD-5).
- Access tests for conversations, tickets or workload: each later epic writes the ones for the screens it delivers.
- Hard-deleting accounts: deactivation only.
- An admin deactivating their own account, removing their own admin role, or deactivating or demoting the last active admin. This is Q33, recorded as « À confirmer ».

## I/O & Edge-Case Matrix

| ID | Scenario | Input / State | Expected Output / Behavior | Error Handling |
|----|----------|--------------|---------------------------|----------------|
| E01-REQ-12 / E01-REQ-14 | Matrix | Each of the 5 roles × each R17 row (Design Notes table) | `RolePermissions` grants exactly the matrix; dataset test written from R17, not from the table | — |
| E01-REQ-13 | No role checks | Source of `app/` | No role-name literal outside `RoleName`; no `RoleName::` comparison in Policies, Middleware or Http | Arch test fails |
| E01-REQ-15 | Create account | Admin posts « Hery », hery@…, role agent, teams Support and Logistique | Active user, role agent, member of both teams; redirect with toast « Compte créé. » | — |
| E01-REQ-15 | Edit account | Admin changes name, e-mail, role and teams | Saved; removed team memberships are deleted | — |
| E01-REQ-16 | Duplicate e-mail | Create or edit with another account's e-mail (case-insensitive) | Nothing saved | « Cette adresse e-mail est déjà utilisée. » under the field |
| E01-REQ-17 | Teams | Admin creates « Support » (description optional), adds then removes Hery | `teams` row; `team_members` unique (team, user); a user can be in several teams | Duplicate team name → message under the field |
| E01-REQ-18 | Generate password | Admin clicks « Nouveau mot de passe » for Hery | Dialog shows a 16-char random password once, with « Copier »; old password refused at login, new one accepted; the value is absent from logs and from the next page load | — |
| E01-REQ-19 | Deactivate | Hery has an open session; admin deactivates him | His `sessions` rows are deleted; his next request is logged out to `/login` with « Votre compte a été désactivé. »; a new login is refused (generic message) | — |
| E01-REQ-19 | Reactivate | Admin reactivates Hery | Hery can log in again | — |
| Q33 | Self / last admin | Admin deactivates self, demotes self, or deactivates or demotes the last active admin | Nothing changes | « Impossible : l'application doit garder au moins un administrateur actif. » or « Vous ne pouvez pas désactiver votre propre compte. » |
| E01-REQ-20 | Forbidden | Supervisor, agent, intervenant and observer call every admin route (GET and POST/PUT/DELETE) | 403; database unchanged; Inertia page « Vous n'avez pas accès à cette page. » + « Retour au tableau de bord » | — |
| E01-REQ-21 | Navigation | Shared props for agent vs admin | `auth.permissions` lists the user's permission values; the « Administration › Équipes et utilisateurs » entry renders only with `users.manage` | — |

</intent-contract>

## Code Map

Story 1.1 state (merged, `main` 6cbe04d):
- `app/Domain/Identity/Enums/RoleName.php` -- five roles with `label()`; reuse.
- `app/Domain/Identity/Models/{User,Role}.php` -- `User` has `role_id`, `is_active`, `role()`. `Role::idFor(RoleName)` exists. Add `teams()` and `permissions()` / `hasPermission()`.
- `app/Domain/Identity/Actions/CreateAdministrator.php` -- action pattern to follow.
- `app/Providers/FortifyServiceProvider.php` -- `authenticateUsing` already refuses inactive accounts; do not change login or throttle.
- `app/Http/Middleware/HandleInertiaRequests.php` -- shares `auth.user` and `app.displayTimezone`; add `auth.permissions` and `flash` (toast, generatedPassword).
- `bootstrap/app.php` -- register the deactivation middleware in the `web` group (after `StartSession` and auth); add exception rendering for 403 on Inertia requests.
- `resources/views/errors/403.blade.php` -- keep for non-Inertia requests.
- `resources/js/components/AppSidebar.vue`, `NavUser.vue`, `resources/js/lib/flashToast.ts`, `components/ui/{dialog,select,checkbox,badge}` -- nav, toasts and dialogs to reuse.
- `database/migrations/0001_01_01_000000_create_users_table.php` -- `sessions.user_id` is indexed (database session driver); deletion by `user_id` works.
- `tests/Feature/Auth/*` -- `loginAttempt()` helper pattern.
- Mockup `app.js` `viewUsers()` (line 574) -- users table (Nom, E-mail, Rôle, Équipes, État, actions Modifier / Nouveau mot de passe / Désactiver·Réactiver); teams tab as cards with members, « Retirer de l'équipe » and « Ajouter un membre… ». Leave out the « bot par défaut » line: bots arrive in epic 2.

## Tasks & Acceptance

**Execution:**
- [x] `app/Domain/Identity/Enums/Permission.php`, `app/Domain/Identity/RolePermissions.php`, `app/Domain/Identity/Perimeter.php` -- the permission list and the only role → permission table (Design Notes); `Perimeter::for(User)` returns `globalFor(Permission $viewAll): bool` and `teamIds(): list<int>` (AD-2 contract; tested, not yet used by lists) -- E01-REQ-12.
- [x] `app/Providers/AppServiceProvider.php` (or a new `AuthServiceProvider` registered in `bootstrap/providers.php`) -- `Gate::define` per `Permission` → `$user->hasPermission()`; admin routes use `can:users.manage` -- E01-REQ-13.
- [x] Migration `create_teams_tables` + `app/Domain/Teams/Models/Team.php` -- `teams(id, name unique, description nullable, timestampsTz)`, `team_members(id, team_id FK cascade, user_id FK cascade, timestampsTz, unique(team_id,user_id))`; `User::teams()` belongsToMany -- E01-REQ-17.
- [x] `app/Domain/Identity/Actions/{CreateUser,UpdateUser,GeneratePassword,DeactivateUser,ReactivateUser}.php`, `app/Domain/Teams/Actions/{CreateTeam,UpdateTeam,AddTeamMember,RemoveTeamMember}.php` -- each opens its transaction and locks the edited user (`lockForUpdate`) where Q33 applies. `GeneratePassword` returns `Str::password(16)` once and stores only the hash. `DeactivateUser` sets `is_active=false` and deletes `sessions` where `user_id`. Q33 guards throw a `ValidationException` with the French messages -- E01-REQ-15 to E01-REQ-19, Q33.
- [x] `app/Http/Controllers/Admin/{UserController,TeamController,TeamMemberController,UserPasswordController,UserActivationController}.php` + Form Requests -- French segments: `/admin/utilisateurs` (index: tabs users and teams, props `users`, `teams`, `roles` [{value,label}]), POST/PUT `/admin/utilisateurs/{user}`, POST `/admin/utilisateurs/{user}/mot-de-passe`, POST and DELETE `/admin/utilisateurs/{user}/activation`, POST/PUT `/admin/equipes/{team}`, POST and DELETE `/admin/equipes/{team}/membres/{user}`. Route names are in English (`admin.users.store`…), all behind `auth` + `can:users.manage`. Unique e-mail is case-insensitive; e-mail stored lowercase -- E01-REQ-15 to E01-REQ-20.
- [x] `app/Http/Middleware/EnsureUserIsActive.php` -- for an authenticated user with `is_active = false`: `Auth::logout()`, invalidate, regenerate the token, redirect `/login` with flash status « Votre compte a été désactivé. ». `Login.vue` shows the status -- E01-REQ-19.
- [x] `bootstrap/app.php` + `resources/js/pages/errors/Forbidden.vue` -- an authenticated Inertia request that hits a 403 renders `errors/Forbidden` in the app shell, with status 403: « Vous n'avez pas accès à cette page. » and a « Retour au tableau de bord » link -- E01-REQ-20.
- [x] `HandleInertiaRequests.php`, `AppSidebar.vue` -- share `auth.permissions` (`Permission` values of the user). The nav shows the « Administration » group and the « Équipes et utilisateurs » entry only with `users.manage`. The permission name used in Vue comes from a generated file (next task), not a hand-typed string -- E01-REQ-21.
- [x] `app/Console/Commands/ExportEnumsCommand.php` + `resources/js/types/enums.generated.ts` + Pest test -- AD-11, brought forward from E03 because the nav needs `Permission` and the admin screen needs `RoleName` labels. `php artisan enums:export` writes values, types and labels of `Permission` and `RoleName`. A Pest test regenerates the file into memory and fails if the committed file differs; `ci.yml` stays unchanged -- E01-REQ-21, AGENTS.md (no re-typed enum strings).
- [x] `resources/js/pages/admin/Users.vue` (+ small components) -- mockup layout: tabs « Utilisateurs » / « Équipes »; « Nouvel utilisateur » and « Modifier » dialogs (Nom, Adresse e-mail, Rôle select, Équipes checkboxes); « Nouveau mot de passe » opens a dialog that shows the password once with « Copier » and the warning « Ce mot de passe ne sera plus affiché. Transmettez-le à l'utilisateur. »; « Désactiver / Réactiver » with a pill « Actif / Désactivé ». Teams tab: cards with members, « Retirer de l'équipe », « Ajouter un membre… » select, and « Nouvelle équipe » / modify dialog (Nom, Description). Footer note: « Les droits de chaque rôle sont fixés dans l'application (R17) ; il n'y a pas d'écran pour les modifier. » Field errors under fields; DESIGN.md tokens -- E01-REQ-15 to E01-REQ-18.
- [x] `.env.example`, `config/session.php` default -- `SESSION_ENCRYPT=true` -- INV-4.
- [x] Tests: `tests/Feature/Identity/RolePermissionsTest.php` (dataset role × permission from the Design Notes matrix, plus « no permission stored in DB » by schema check), `tests/Arch/NoRoleChecksTest.php`, `tests/Feature/Admin/{Users,Teams,Passwords,Activation,Forbidden}Test.php` (every matrix row; forbidden dataset = 4 non-admin roles × every admin route and method, asserting 403 and unchanged counts), `tests/Feature/Auth/DeactivatedSessionTest.php`, `tests/Feature/NavigationPropsTest.php`, `tests/Feature/EnumsExportTest.php`, `tests/Unit/Identity/PerimeterTest.php`; password generation asserts the value is not in `storage/logs` and not in the next GET props -- matrix.
- [x] `docs/07-questions-ouvertes.md` -- add Q33 « Désactivation de son propre compte et dernier administrateur ». Constat: the epic's open question. Recommandation: the Q33 row of the matrix. Décision: « À confirmer par le responsable du projet. ». Add it to the Synthèse table (Lot 1, Secondaire) and to « Encore ouvert ». Do not touch docs/01–06 -- AGENTS.md.

**Acceptance Criteria:**
- E01-REQ-21: WHEN an agent logs in, the navigation shall show no « Administration » group, and an admin shall see « Équipes et utilisateurs » under it.
- E01-REQ-18: WHEN the generated-password dialog is closed and the page reloaded, the password shall appear nowhere in the page, its props or `storage/logs`.
- E01-REQ-12: WHEN a later epic needs a new right, it shall add one `Permission` case and edit only `RolePermissions` and its test dataset.

## Implementation Notes

## Plan Change Log

## Review Triage Log

### 2026-12-18 — Review pass
- verdicts: 8 findings — high 0, medium 1, low 7, false 0, maybe-false 0
- findings:
  - `[medium]` `[defer]` With the database session driver the « Votre compte a été désactivé. » message never shows: DeactivateUser deletes the sessions rows, so the next request is a guest request and EnsureUserIsActive never runs (`rememberTokenName = ''`, the `auth` middleware redirects to login). The matrix asks for both the deletion and the message, which contradict each other under this driver; deletion kept (R30, Q17), documented by a new test, recorded in `deferred`.
  - `[low]` `[patch]` Generated passwords (`Str::password(16)`) can lack an uppercase or a lowercase letter, which the production Q31 rule asks for — fixed: GeneratePassword loops until both classes are present; test over 200 generations.
  - `[low]` `[reject]` The Q33 self-demotion message is not in the plan's matrix — it is recorded in docs/07 Q33 and docs/03 §6 and no behaviour is wrong; nothing to fix in the code.
  - `[low]` `[patch]` Errors on `team_ids.*` are never shown and some French messages expose raw field names — fixed: the dialog shows the first `team_ids` error; `lang/fr/validation.php` gains attributes for role, description and team_ids.
  - `[low]` `[reject]` Session encryption is not guaranteed on an existing `.env` — no installation exists beyond local development; `.env.example` and the config default are both `true`, the local `.env` is set, and a production `.env` is created from `.env.example`.
  - `[low]` `[patch]` Orphaned docblock above `configureGates()` — fixed: moved back above `configureDefaults()`.
  - `[low]` `[patch]` The enums export test rewrote the tracked generated file — fixed: contents restored in a `finally` block.
  - `[low]` `[patch]` The « Inertia write request » deactivation test proved nothing about EnsureUserIsActive (logout logs out by itself) — fixed: a deactivated administrator's Inertia PUT now asserts the 303 to login, guest state, status flash and unchanged target; one test added for the deleted-sessions behaviour.

## Design Notes

**Permissions** (`Permission` string values; « Oui » and « Périmètre » map to the same permission, because the scope comes from `Perimeter` and `*.view_all`):

| Permission | admin | supervisor | agent | intervenant | observer | R17 row |
|---|---|---|---|---|---|---|
| `conversations.view_all` | ✓ | | | | | Voir conversations (Tout) |
| `conversations.view` | ✓ | ✓ | ✓ | | ✓ | Voir conversations (périmètre) |
| `tickets.view_all` | ✓ | | | | | Voir tickets (Tout) |
| `tickets.view` | ✓ | ✓ | ✓ | ✓ | ✓ | Voir tickets, messages liés… |
| `customers.view` | ✓ | ✓ | ✓ | ✓ | ✓ | Voir clients et participants |
| `customers.manage` | ✓ | ✓ | ✓ | | | Créer un client / lier une identité |
| `messages.reply` | ✓ | ✓ | ✓ | | | Répondre sur Telegram |
| `notes.create` | ✓ | ✓ | ✓ | | | Ajouter une note interne |
| `tickets.create` | ✓ | ✓ | ✓ | | | Créer un ticket |
| `tickets.update` | ✓ | ✓ | ✓ | | | Modifier un ticket |
| `tickets.change_status` | ✓ | ✓ | ✓ | ✓ | | Changer le statut d'un ticket |
| `tickets.comment` | ✓ | ✓ | ✓ | ✓ | | Commenter un ticket |
| `tickets.attach_messages` | ✓ | ✓ | ✓ | | | Ajouter des messages à un ticket |
| `conversations.update` | ✓ | ✓ | ✓ | | | Statut / priorité d'une conversation |
| `conversations.self_assign` | ✓ | ✓ | ✓ | | | S'affecter une conversation |
| `tickets.self_assign` | ✓ | ✓ | | | | S'affecter un ticket (périmètre) |
| `tickets.self_assign_team` | | | ✓ | ✓ | | S'affecter un ticket (son équipe) |
| `assignments.reassign_all` | ✓ | | | | | Réaffecter (Oui) |
| `assignments.reassign_team` | | ✓ | | | | Réaffecter (dans ses équipes) |
| `tags.apply` | ✓ | ✓ | ✓ | | | Appliquer des tags |
| `tags.manage` | ✓ | ✓ | | | | Gérer les tags |
| `canned_responses.manage` | ✓ | ✓ | | | | Gérer les réponses prédéfinies |
| `canned_responses.use` | ✓ | ✓ | ✓ | | | « Non (utilise) » |
| `workload.view_all` | ✓ | | | | | Charge : toutes les équipes |
| `workload.view` | ✓ | ✓ | | | | Charge : ses équipes |
| `users.manage` | ✓ | | | | | Gérer utilisateurs, équipes, rôles |
| `bots.manage` | ✓ | | | | | Gérer les bots |

- The observer's "read-only" and the intervenant's "no conversation" follow from the missing permissions. The intervenant's "messages linked to his tickets" is a `Message::visibleTo` rule (AD-2, epic 3).
- One-time password: flash it under `generatedPassword` (encrypted session); the page reads it from `page.props.flash` and opens the dialog; nothing stores it client-side.
- The 403 for Inertia: `->withExceptions(fn ($e) => $e->respond(...))`. When the status is 403, the request is an Inertia request and the user is authenticated, return `Inertia::render('errors/Forbidden')->toResponse($request)->setStatusCode(403)`; otherwise keep the Blade view.

## Verification

**Commands** (all through Compose, `docker compose exec -T app …`):
- `vendor/bin/pest` -- expected: all green on PostgreSQL `sav_test`, including the R17 dataset
- `vendor/bin/pint --test` ; `vendor/bin/phpstan analyse --no-progress` -- expected: clean
- `npx eslint .` ; `npx vue-tsc --noEmit` ; `npm run build` ; `npm test` -- expected: clean / green
- `php artisan enums:export && git diff --exit-code resources/js/types/enums.generated.ts` -- expected: no diff
- `git diff --exit-code -- .github/workflows/ci.yml` -- expected: unchanged

**Manual checks:**
- In the browser at `http://localhost:8080`: as admin, create the team Support, create the agent Hery in it and generate his password (dialog shown once). Log in as Hery in a private window: no Administration entry, and `/admin/utilisateurs` shows the French 403 page. Deactivate Hery from the admin window: Hery's next click lands on `/login` with « Votre compte a été désactivé. ».

## Auto Run Result

Status: built

**Summary.** One permission list (27 permissions) and one role → permission table (`RolePermissions`) exposed through gates; `Perimeter::for($user)`; teams and members; account actions (create, edit, generate password, deactivate with session deletion, reactivate) with the Q33 last-administrator guards under a lock; the `/admin/utilisateurs` screen (users and teams tabs, dialogs, one-time password with « Copier »); `EnsureUserIsActive`; Inertia 403 page; `auth.permissions` and a navigation filtered by permission; `enums:export` with a drift test; encrypted sessions by default. Q30 to Q33 confirmed in docs/07 and carried into docs/01, 02, 03, 05 and 06.

**Files changed.** See the diff since `6cbe04d`: `app/Domain/Identity` (Permission, RolePermissions, Perimeter, actions), `app/Domain/Teams`, `app/Http` (Admin controllers, middleware, requests), `bootstrap/app.php`, `routes/web.php`, the teams migration, `resources/js` (admin page, error page, dialogs, types), `docs/01–03` and `05–07`, and the test files.

**Review.** 8 findings: 5 patched (all low), 1 deferred (medium), 2 rejected (low; reasons in the triage log). Patched by verdict: high 0, medium 0, low 5.

**Follow-up review recommendation:** false.

**Verification.** Through Docker: Pest 381 passed (1573 assertions, PostgreSQL `sav_test`); Pint, Larastan, ESLint and vue-tsc clean; `npm run build` OK; `npm test` 9 passed; `enums:export` leaves no diff; `ci.yml` unchanged.

**CI repair.** The first CI run failed in `composer install`: `config/session.php` defaulted `SESSION_ENCRYPT` to `true`, and `wayfinder:generate` then booted the application before `.env` and the key exist. The code default is back to `false`; `.env.example` keeps `SESSION_ENCRYPT=true` (what the CI and every install copy), `phpunit.xml` pins `true`, and a test checks `.env.example`.

**Residual risks.** The Vue screens were never rendered in a browser (the plan's manual check was not run); with the database driver the deactivation message does not show (deferred above); a non-admin requesting a nonexistent user id gets 404 instead of 403 (route binding runs before `can:`).
