---
title: 'Un administrateur se connecte à une application vérifiée de bout en bout'
type: feature
ticket: '1'
created: '2026-12-18'
status: built
baseline_revision: 'bdcea61d16b444b67215b83e0f4c3d47041487b3'
route: full
route_source: auto
risk: high
review: quick
review_source: pinned
lenses_ran: [quick]
review_loop_iteration: 0
followup_review_recommended: true
context:
  - _bmad-output/initiative-sav-v1/ux-system-sav/DESIGN.md
  - _bmad-output/initiative-sav-v1/ux-system-sav/EXPERIENCE.md
  - _bmad-output/initiative-sav-v1/ux-system-sav/mockups/prototype/index.html
  - _bmad-output/initiative-sav-v1/arch-spine-sav/arch-spine-sav.md
  - _bmad-output/initiative-sav-v1/tickets/epic-acces-et-comptes/tickets/story-un-administrateur-se-connecte-a-une-application-verifiee-de.md
  - AGENTS.md
  - .github/workflows/ci.yml
warnings: [oversized]
deferred:
  - 'dates.test.ts (vp test) is not run by CI: ci.yml unchanged (Q26)'
  - summary: >-
      On a Linux host whose uid is not 1000, the app container user cannot write .env, storage/ or bootstrap/cache on the bind mount.
    evidence: |-
      compose.yaml passes UID: ${UID:-1000} and GID: ${GID:-1000}; bash does not export UID, so Compose interpolation always falls back to 1000. Works on the current Windows host; fix needs a documented UID/GID line in .env or AGENTS.md (agent-context file).
    location: >-
      compose.yaml:9
    severity: medium
---

<intent-contract>

## Intent

**Traces:** E01-REQ-01, E01-REQ-02, E01-REQ-03, E01-REQ-04, E01-REQ-05, E01-REQ-06, E01-REQ-07, E01-REQ-08, E01-REQ-09, E01-REQ-10, E01-REQ-11, INV-4, INV-5, INV-6

**Problem:** The repository holds only the specification; there is no application. Every later story needs a verified Laravel 13 + Vue project, a fully dockerized dev environment, e-mail login and the visual shell.

**Approach:** Start from `laravel/vue-starter-kit` `dev-main` (Laravel 13, Fortify, Inertia 3, Wayfinder). Strip every auth feature outside F01, add Pest and ESLint (Q26) and a Docker Compose environment in which every tool runs (user instruction, 2026-12-18: nothing is installed on the host). Then build login, logout, the admin creation command, the display timezone and the DESIGN.md tokens.

## Boundaries & Constraints

**Always:**
- INV-4: no default account or password in code, seeders, fixtures, logs or command output. INV-5: `APP_TIMEZONE=UTC`; display only through `APP_DISPLAY_TIMEZONE`. INV-6: Pest runs on PostgreSQL (`sav_test`), never SQLite.
- Every developer command (composer, artisan, pest, pint, phpstan, npm, eslint, vue-tsc, vite) runs inside a Compose service. The PHP image is PHP **8.3**, like CI. Run `composer` in that image so the lock file stays installable on 8.3.
- The CI check stays named « Tests et qualité ». Leave `.github/workflows/ci.yml` unchanged (Q26).
- Every visible text is in French and follows EXPERIENCE.md « Voice and Tone ». Code and identifiers are in English.
- `env()` is used only in `config/*.php`.

**Never:**
- Registration, e-mail verification, password reset, two-factor authentication, passkeys, password confirmation, self-service profile and password pages, or account deletion. None of these is in F01–F19 (AGENTS.md policy, Q05, Q06).
- Roles beyond seeding the five `roles` rows, plus the permission table, account and team screens and the deactivation middleware: all of these are story 1.2.
- A web font (DESIGN.md: system stack only), Laravel Sail, the kit's `.github/workflows/tests.yml` or `dependabot.yml`, any kit `.gitignore` line that ignores `AGENTS.md`, `CLAUDE.md`, `.claude` or `.agents`.
- Publishing PostgreSQL or Redis on the host. Host ports 5432 and 8000 are taken by another project.

## I/O & Edge-Case Matrix

| ID | Scenario | Input / State | Expected Output / Behavior | Error Handling |
|----|----------|--------------|---------------------------|----------------|
| E01-REQ-01 | Removed routes | GET `/register`, `/forgot-password`, `/reset-password/x`, `/verify-email`; POST `/register`, `/forgot-password` | 404 each | — |
| E01-REQ-04 | Create admin | `sav:create-admin` with name, valid e-mail and password + confirmation | Active user with role `admin` and a hashed password; output names the e-mail, never the password | Duplicate or invalid e-mail, or mismatched confirmation → French error, nothing created, exit ≠ 0 |
| E01-REQ-05 | Login, active account | Correct e-mail and password | Redirect to `/`, authenticated | — |
| E01-REQ-05 | Login, inactive account | Correct credentials, `is_active = false` | Not authenticated | « Adresse e-mail ou mot de passe incorrect. » |
| E01-REQ-06 | Wrong credentials | Unknown e-mail; then known e-mail with a wrong password | Not authenticated; same error both times | « Adresse e-mail ou mot de passe incorrect. » under the e-mail field |
| E01-REQ-07 | Throttle | 6 wrong attempts, same e-mail + IP, within one minute | 6th refused even with the right password | « Trop de tentatives. Réessayez dans 60 secondes. » |
| E01-REQ-08 | Logout | POST `/logout` while authenticated | Session invalidated, redirect `/login`; then GET `/` → `/login` | — |
| E01-REQ-09 | Guest on a private page | GET `/` without a session | Redirect `/login` | — |
| E01-REQ-10 | Display timezone | `2026-01-01T10:00:00Z` with "now" the same day, tz `Indian/Antananarivo` | `13:00`; yesterday → `Hier`; earlier this week → `Jeu.`; older → `12 déc.`; full date for the tooltip | Invalid date input → empty string |
| INV-5 | Config | Fresh app | `config('app.timezone') === 'UTC'`, `config('sav.display_timezone') === 'Indian/Antananarivo'`, Inertia shares `app.displayTimezone` | — |

</intent-contract>

## Code Map

The kit was inspected at `laravel/vue-starter-kit:dev-main` on 2026-12-18. Obtain it with `composer create-project laravel/vue-starter-kit:dev-main <tmp> --no-install --no-scripts`, then merge it into the repository root. Do not overwrite `AGENTS.md`, `CLAUDE.md`, `.github/`, `.gitattributes`, `docs/`, `_bmad*`, `.claude/` or `.agents/`.
- `chisel.php` and `app/Console/Commands/InstallFeaturesCommand.php` -- `php artisan install:features --answers='{"auth_features":[]}'` (with `LARAVEL_INSTALLER_NO_NODE=1`) removes registration, verification, 2FA, passkeys and confirmation. Afterwards delete chisel files, the command and `laravel/chisel`.
- `config/fortify.php` -- `features` must end empty (`resetPasswords` is not a chisel option: remove it by hand); `home` => `/`.
- `app/Providers/FortifyServiceProvider.php` -- `login` limiter (5/min, e-mail|IP) to keep; add `Fortify::authenticateUsing` (active check); drop the reset views and actions.
- `app/Providers/AppServiceProvider.php` -- production `Password::defaults` calls `uncompromised()` (an external HTTP call); drop that rule.
- `routes/settings.php`, `resources/js/pages/settings/*`, `Welcome.vue`, `DeleteUser.vue`, `Manage*`, `Passkey*`, `TwoFactor*` -- remove (Never list).
- `resources/js/composables/useAppearance.ts`, `app/Http/Middleware/HandleAppearance.php` -- reuse for the theme (light / dark / system, persisted).
- `resources/js/pages/auth/Login.vue`, `layouts/AuthLayout.vue`, `layouts/app/AppSidebarLayout.vue`, `components/AppSidebar.vue`, `NavUser.vue`, `UserMenuContent.vue`, `AppLogo*.vue` -- restyle and translate to the mockup.
- `resources/css/app.css` -- shadcn CSS variables: replace them with the DESIGN.md light and `.dark` tokens.
- `vite.config.ts` -- remove `bunny` fonts; keep the `wayfinder` plugin; add a dev server reachable from the host (`0.0.0.0:5173`, HMR to `localhost`).
- `.gitignore` -- the kit ignores `/resources/js/{actions,routes,wayfinder}`, but CI runs `vue-tsc` before `npm run build`. Generate them in composer `post-autoload-dump` (`php artisan wayfinder:generate --with-form`) so CI has them before `vue-tsc`, and ESLint-ignore them.
- `package.json` -- the kit uses `vite-plus` (`vp`); keep it for build, dev and tests. Commit a `package-lock.json` (CI runs `npm ci`); drop `pnpm-workspace.yaml`.
- `phpstan.neon` (level 7), `pint.json` -- keep; paths must include `app/Domain`.
- `_bmad-output/.../mockups/prototype/{app.css,app.js,megaphone.png}` -- login card and nav brand (`viewLogin`, `nav()`, `.login`, `.brand`); copy `megaphone.png` to `public/`.

## Tasks & Acceptance

**Execution:**
- [x] `docker/app/Dockerfile`, `docker/app/entrypoint.sh`, `docker/postgres/init/01-test-db.sql`, `compose.yaml` -- PHP 8.3 CLI image with `pdo_pgsql`, `redis`, `intl`, `bcmath`, `zip`, `pcntl`, Composer 2 and Node 22. Services: `app` (entrypoint: install vendor and node_modules if missing, create `.env` and key if missing, `migrate --force`, `artisan serve` on 8000, published on `${APP_PORT:-8080}`, healthcheck `/up`); `vite` (same image, starts after `app` is healthy, `npm run dev`, port 5173); `postgres:18` (volume on `/var/lib/postgresql`, init script creates `sav_test`); `redis:7`. Both data services have healthchecks and no host ports -- E01-REQ-03.
- [x] Kit import and trimming (Code Map) + `composer.json` -- replace PHPUnit with `pestphp/pest ^4` and `pestphp/pest-plugin-laravel`, remove `laravel/sail` and `laravel/chisel`, add the wayfinder `post-autoload-dump` step -- E01-REQ-01, E01-REQ-02.
- [x] `package.json`, `eslint.config.js` -- add ESLint 9 flat config (`eslint-plugin-vue`, `typescript-eslint`, `@vue/eslint-config-typescript`); `npx eslint .` passes; ignore `vendor`, `public`, `bootstrap/ssr`, generated wayfinder dirs and `components/ui`; scripts `lint`, `types:check`, `test` (`vp test run`) -- E01-REQ-02.
- [x] `.env.example`, `phpunit.xml`, `config/app.php`, `config/sav.php` -- pgsql on host `postgres` (`sav`/`sav`, local only); redis on host `redis`; `SESSION_DRIVER=database`; `APP_LOCALE=fr`; `APP_NAME="Lantiban SAV"`; `APP_TIMEZONE=UTC` read by `config/app.php`; `APP_DISPLAY_TIMEZONE=Indian/Antananarivo` read by `config/sav.php` (`display_timezone`). `phpunit.xml` forces `DB_CONNECTION=pgsql` and `DB_DATABASE=sav_test` and leaves `DB_HOST` to the environment, which is `postgres` in Compose and `127.0.0.1` in CI -- INV-5, INV-6.
- [x] `app/Domain/Identity/{Models/User.php,Models/Role.php,Enums/RoleName.php,Actions/CreateAdministrator.php}` + migrations -- move `User` to Identity and update auth config and factory; `users` gets `role_id` (FK) and `is_active` (default true) and loses `email_verified_at`; `roles(id, name unique)` seeded with the five `RoleName` values (docs/04) -- E01-REQ-04, E01-REQ-05.
- [x] `app/Console/Commands/CreateAdminCommand.php` -- `sav:create-admin`: prompts for name, e-mail and password (hidden, with confirmation); validates them in French; calls `CreateAdministrator`; prints « Administrateur créé : <e-mail> » -- E01-REQ-04.
- [x] `app/Providers/FortifyServiceProvider.php`, `config/fortify.php`, `lang/fr/{auth,validation,pagination,passwords}.php` -- `authenticateUsing` returns the user only if `is_active` and the password matches; `auth.failed` = « Adresse e-mail ou mot de passe incorrect. »; `auth.throttle` = « Trop de tentatives. Réessayez dans 60 secondes. »; LogoutResponse → `/login` -- E01-REQ-05 to E01-REQ-08.
- [x] `routes/web.php`, `app/Http/Middleware/HandleInertiaRequests.php` -- `/` = dashboard (named `dashboard`, `auth` middleware); `/login` for guests; shared props `auth.user` (id, name, email) and `app.displayTimezone`; the dashboard receives `now` (ISO UTC) -- E01-REQ-09, E01-REQ-10.
- [x] `resources/js/lib/dates.ts` + `resources/js/lib/dates.test.ts` -- the only date formatter: `formatRelative(iso, tz, now?)` and `formatFull(iso, tz)`, using `Intl.DateTimeFormat('fr-FR', { timeZone })`, following the EXPERIENCE.md Foundation rules -- E01-REQ-10.
- [x] `resources/css/app.css`, `Login.vue`, `AuthLayout`, sidebar layout and components, `Dashboard.vue`, `resources/views/app.blade.php` -- DESIGN.md tokens (colors light and dark, system font 14 px, radii) and the mockup's login card. Nav 232 px with the megaphone brand, a single « Tableau de bord » entry and a user menu (theme Clair / Sombre / Comme le système, « Se déconnecter »). The dashboard shows the current date and time through `dates.ts` and « Aucune tâche en cours. ». Remove the remember-me checkbox and the reset and register links, and add the mockup's line « Mot de passe oublié ? Demandez à un administrateur de vous en générer un nouveau. ». `<html lang="fr">` -- E01-REQ-11.
- [x] `tests/Pest.php`, `tests/Feature/Auth/*`, `tests/Feature/DashboardTest.php`, `tests/Feature/Console/CreateAdminCommandTest.php`, `tests/Feature/ConfigTest.php`, `tests/Arch/ArchTest.php` -- Pest with `RefreshDatabase` on Feature tests; one test per matrix row; the throttle test freezes time; arch test: no `env()` outside `config/`; delete the kit tests for removed features -- matrix.
- [x] `AGENTS.md` -- replace the « Lancer et vérifier » TODO with the verified `docker compose` commands: first start, tests, Pint, Larastan, ESLint, vue-tsc, build, JS tests, admin creation -- E01-REQ-02.

**Acceptance Criteria:**
- E01-REQ-03: WHEN a developer runs `docker compose up -d` on a fresh clone, the system shall serve the login page on `http://localhost:8080/login` with migrations applied on PostgreSQL 18 and Redis reachable.
- E01-REQ-02: WHEN the story's pull request is opened, the « Tests et qualité » check shall pass with Pest on PostgreSQL.
- E01-REQ-11: WHILE the theme is dark, the login page and shell shall use the DESIGN.md `*-dark` tokens, and the choice shall survive a reload.
- E01-REQ-11: The login page, shell and dashboard shall show no English text.

## Implementation Notes

- Kit `laravel/vue-starter-kit` dev-main (2ef8fbd) trimmed with `install:features --answers='{"auth_features":[]}'`, then chisel, Sail and PHPUnit removed; Pest 4 added. Composer and npm ran only in the `lantiban-sav-app:dev` image (PHP 8.3, Node 22).
- Fortify routes are not loaded (`Fortify::ignoreRoutes()`): `routes/web.php` declares only GET/POST `/login` and POST `/logout` with Fortify's controller, so no password-confirmation route remains. Logout redirect via `fortify.redirects.logout`.
- The `login` limiter (5/min, e-mail|IP) answers with a validation error on `email` (« Trop de tentatives… ») instead of an HTTP 429, so Inertia shows it under the field.
- `formatRelative`: « earlier this week » is read as 2 to 6 calendar days ago in the display timezone (no repeated weekday name); older dates show « 12 déc. » without the year, the full date is in the tooltip.
- Shell: plain 232 px nav (60 px icons below 1280 px, EXPERIENCE.md) instead of the shadcn Sidebar; unused shadcn sidebar/sheet/breadcrumb/navigation-menu/collapsible/input-otp removed.
- `users` has no `remember_token` (no remember-me) and no `password_reset_tokens` table. The five roles are inserted by the roles migration (reference data, no seeder).
- Docker on Windows: compiled Blade views live on a tmpfs (the 9p mount refuses `touch()`); `docker/app/php.ini` raises `memory_limit` for Larastan; Vite polls for file changes.

## Plan Change Log

## Review Triage Log

### 2026-12-18 — Review pass
- verdicts: 12 findings — high 0, medium 4, low 6, false 0, maybe-false 2
- findings:
  - `[low]` `[patch]` LogoutTest cannot fail if `invalidate()` is removed (fresh session id on each test request) — fixed: marker key set before logout, `assertSessionMissing` after.
  - `[medium]` `[patch]` Short date formats (weekday window, no year) are a rule that exists only in code — fixed: recorded as Q30 in docs/07, awaiting the project owner.
  - `[medium]` `[patch]` Production password policy exists only in code — fixed: recorded as Q31 in docs/07, awaiting the project owner.
  - `[low]` `[patch]` First-admin command not recorded in the spec — fixed: recorded as Q32 in docs/07, awaiting the project owner.
  - `[medium]` `[patch]` English Laravel error pages (404 on removed routes, 419…) and « Close » in shadcn dialogs break E01-REQ-11 — fixed: French views `resources/views/errors/{403,404,419,429,500,503}` with a shared layout, « Fermer » in dialog components, 404 body asserted in RemovedRoutesTest.
  - `[low]` `[patch]` `env()` arch test only scans autoloaded classes — fixed: `tests/Arch/NoEnvOutsideConfigTest.php` scans routes/, bootstrap/, database/, resources/views/.
  - `[low]` `[patch]` Password-reset broker and `password_timeout` left in config/auth.php — fixed: removed, with `lang/fr/passwords.php`.
  - `[low]` `[patch]` `failed_jobs.failed_at` uses `timestamp()` against the timestampTz convention — fixed: `timestampTz()`.
  - `[medium]` `[patch]` `config/database.php` falls back to SQLite without DB_CONNECTION — fixed: default `pgsql`.
  - `[low]` `[patch]` `.editorconfig` says 4 spaces for compose.yaml, which uses 2 — fixed: `indent_size = 2`.
  - `[maybe-false]` `[defer]` Container UID fixed at 1000 on Linux hosts — confirmed by reading compose.yaml, but untestable on this Windows host; if true, medium. Deferred (fix touches AGENTS.md / .env documentation); recorded in frontmatter `deferred`.
  - `[maybe-false]` `[reject]` `.npmrc` `ignore-scripts=true` could make a future dependency fail silently — no current dependency needs an install script; the CI simulation and `npm run build` pass; it is the kit's deliberate supply-chain default. Would be low at most.

## Design Notes

- **One dev image** for `app` and `vite`: the Wayfinder Vite plugin calls `php artisan`, so Node and PHP must share a container. This also lets every check run through `docker compose exec app …`.
- **Inactive account**: refused with the same generic message as wrong credentials, so the response never reveals that an account exists. The « Votre compte a été désactivé. » message applies to an open session, which is story 1.2 (R30).
- **Throttle message** is the fixed text of the contract (EXPERIENCE.md). Fortify's limiter decays after 60 s.
- **JS unit test** (`dates.test.ts`) runs locally through `vp test`. CI does not run it (ci.yml unchanged, Q26). Record this as a deferred item, not a CI edit.
- **Roles**: `RoleName` is the single place where role strings live. Story 1.2 builds the permission table on it.

## Verification

**Commands** (all through Compose, after `docker compose up -d --build`):
- `docker compose exec app vendor/bin/pest` -- expected: all green on PostgreSQL `sav_test`
- `docker compose exec app vendor/bin/pint --test` -- expected: no diff
- `docker compose exec app vendor/bin/phpstan analyse --no-progress` -- expected: no errors
- `docker compose exec app npx eslint .` -- expected: no errors
- `docker compose exec app npx vue-tsc --noEmit` -- expected: no errors
- `docker compose exec app npm run build` -- expected: build succeeds
- `docker compose exec app npm test` -- expected: `dates.test.ts` green
- `git diff --exit-code -- .github/workflows/ci.yml` -- expected: unchanged

**Manual checks:**
- `curl -s -o /dev/null -w "%{http_code}" http://localhost:8080/login` → 200; `/register` → 404.
- `docker compose exec app php artisan sav:create-admin`, then log in at `http://localhost:8080`, see the dashboard with the Antananarivo time, switch the theme to dark, reload, log out.

## Auto Run Result

Status: built

**Summary:** Laravel 13 project from `laravel/vue-starter-kit` (dev-main), trimmed to F01: e-mail login and logout through Fortify. Active accounts only; the error message is the same whatever is wrong. Login is limited to 5 attempts per minute, with the French message. There is no registration, e-mail verification, password reset, 2FA, passkeys or profile page. Pest and ESLint are added (Q26). Docker Compose has PHP 8.3 + Node 22, PostgreSQL 18 and Redis 7, and every tool runs in the `app` container. The `sav:create-admin` command creates the first administrator. Dates are stored in UTC and displayed in Antananarivo through a single formatter. The DESIGN.md light and dark tokens are applied to the login page, shell and empty dashboard, with every text in French.

**Files changed (main ones):**
- `compose.yaml`, `docker/app/{Dockerfile,entrypoint.sh,php.ini}`, `docker/postgres/init/01-test-db.sql` -- dockerized dev environment.
- `app/Domain/Identity/{Models/User,Models/Role,Enums/RoleName,Actions/CreateAdministrator}.php`, roles/users migrations -- identity model, five roles seeded.
- `app/Console/Commands/CreateAdminCommand.php` -- `sav:create-admin`.
- `app/Providers/FortifyServiceProvider.php`, `routes/web.php`, `config/fortify.php`, `lang/fr/*` -- login/logout only, active check, throttle message.
- `app/Http/Middleware/HandleInertiaRequests.php`, `app/Http/Controllers/DashboardController.php`, `config/sav.php`, `config/app.php` -- shared `auth.user` and `app.displayTimezone`, UTC storage.
- `resources/js/lib/dates.ts` (+ test), `resources/css/app.css`, `pages/auth/Login.vue`, `pages/Dashboard.vue`, nav and user menu components -- formatter, tokens, French UI.
- `resources/views/errors/*` -- French error pages.
- `tests/**` -- Pest feature, console and arch tests.
- `AGENTS.md` -- verified Compose commands; `docs/07` -- Q30–Q32 to be confirmed.

**Review:**
- 1 pass (quick lens), 12 findings.
- 10 patched: 4 medium, 6 low.
- 1 deferred: container UID on Linux.
- 1 rejected: `.npmrc` `ignore-scripts`, a deliberate kit default; no current dependency needs install scripts.

**Follow-up review recommended:** true. Four medium entries were patched. The new French error views (`resources/views/errors/*`, with their dark-mode cookie handling) and the Q30–Q32 entries in docs/07 have not been read by a reviewer.

**Verification (2026-12-18, `docker compose exec app …`):**
- Pest: 32 passed (156 assertions) on PostgreSQL `sav_test`.
- Pint, Larastan (level 7), ESLint and vue-tsc: no errors.
- `npm run build`: OK.
- `npm test`: 9 passed.
- `ci.yml`: unchanged.
- The implementer ran a CI simulation in a clean container, in the order of `ci.yml`: green.
- First `docker compose up` checked by the implementer: `/login` 200, `/register` 404 (French page).
- Browser checks by the implementer: login, dashboard with Antananarivo time, dark theme kept after reload, logout.

**Residual risks:**
- The GitHub « Tests et qualité » check has not run yet; the branch is not pushed (E01-REQ-02).
- Q30–Q32 await the project owner's decision.
- Slow bind mount on Windows: about 0.5 s per request, about 8 s for the first Vite load.
- The local dev database holds a test admin created by the implementer; reset the `postgres` volume before real use.
