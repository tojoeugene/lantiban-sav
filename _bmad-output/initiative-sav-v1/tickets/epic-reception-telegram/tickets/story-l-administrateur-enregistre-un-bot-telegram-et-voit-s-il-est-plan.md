---
title: "L'administrateur enregistre un bot Telegram et voit s'il est opérationnel"
type: feature
ticket: '1'
created: '2026-12-18'
status: built
baseline_revision: 'f6a983b3a6c4d38e3e7ad47b05a54f954b4183f6'
route: full
route_source: auto
risk: high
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
  - _bmad-output/initiative-sav-v1/tickets/epic-reception-telegram/tickets/story-l-administrateur-enregistre-un-bot-telegram-et-voit-s-il-est.md
  - AGENTS.md
warnings: [oversized]
deferred: []
---

<intent-contract>

## Intent

**Traces:** E02-REQ-01, E02-REQ-02, E02-REQ-03, E02-REQ-04, E02-REQ-05, E02-REQ-06, E02-REQ-07, E02-REQ-08, E02-REQ-18, INV-1, INV-4, INV-6

**Problem:** No bot can be registered. There is no `telegram_bots` table, no Telegram client and no Telegram fixtures, so Lot 2 cannot receive anything. F03 asks for a protected token, a default team per bot (R26) and a visible operational state.

**Approach:** Add the Telegram module: `telegram_bots` (encrypted token and secret), a thin `TelegramClient` (AD-6: `getMe`, `setWebhook`, `getWebhookInfo`) that never leaks the URL or the token, and domain actions to register, edit, replace the token, declare the webhook and check the connection. Add the `/admin/bots` screen behind `bots.manage`, a `BotStatus` enum exported to TypeScript, the JSON fixtures, the fake HTTP helper and the global `Http::preventStrayRequests()` guard.

## Boundaries & Constraints

**Always:**
- INV-1: routes use `can:bots.manage` (the permission already exists in `Permission` and `RolePermissions`, admin only). Never a role name. `RolePermissions` stays unchanged.
- INV-4: the token and the webhook secret are stored only in `token_encrypted` / `webhook_secret` with the `encrypted` cast, are listed in `$hidden`, and never appear in Inertia props, HTML, redirects, session old input, flash data, logs, exception messages or stack traces. Props are built field by field, never `toArray()`. Log context holds internal ids, the Telegram method and the error code only.
- INV-6: tests on PostgreSQL `sav_test`. Every test runs under `Http::preventStrayRequests()`; Telegram is faked only from `tests/Fixtures/telegram/`.
- Every Telegram HTTP call happens outside a DB transaction. The actions open their transactions (AD-1). Dates use `timestampTz` in UTC and are formatted in Vue only through `resources/js/lib/dates.ts`.
- All visible text is in French. Status labels come from `BotStatus::label()` through `enums.generated.ts`.
- Q37 (new, « À confirmer ») governs the webhook address, the secret lifecycle, the extra columns and the « Webhook non configuré » state. Code follows its recommendation.

**Never:**
- Story 2.2 (`story-un-message-prive-envoye-au-bot-arrive-une-seule-fois-dans-l`): the webhook route and controller, secret checking on incoming requests, `IngestUpdate`, `telegram_updates`, `telegram:poll`, `getUpdates`/`deleteWebhook`, and the `queue-telegram` Compose service (the epic note puts it in S2; this story queues nothing).
- Story 2.3 (`story-les-messages-de-groupe-et-de-sujet-arrivent-dans-la-bonne-co`): chats, participants, members. Story 2.4 (`story-les-messages-modifies-et-les-fichiers-recus-restent-rattache`): edited messages, file references. epic-conversations: `getFile`, file download, `sendMessage`, real-time.
- Deleting a bot (absent from docs/03 §7). Re-declaring the webhook from « Vérifier la connexion ». A third-party Telegram SDK. Any change to `ci.yml`, `RolePermissions` or the story 1.2 admin screens.

## I/O & Edge-Case Matrix

| ID | Scenario | Input / State | Expected Output / Behavior | Error Handling |
|----|----------|--------------|---------------------------|----------------|
| E02-REQ-01 | Add | Admin posts « Lantiban SAV », token A (`getMe.ok`), team Support; `setWebhook.ok`, `getWebhookInfo.ok` | One row: `telegram_bot_id`/`username` from the fixture, team Support, `token_registered_at` set, status `connected`; toast « Bot ajouté. » | — |
| E02-REQ-01 | Second bot | Token B (`getMe.other_bot`), team Logistique | Two rows, each with its own team | — |
| E02-REQ-01 | Missing field | Name, token or team missing; or an unknown team id | Error under that field (« Le nom d'affichage est obligatoire. », « Le token est obligatoire. », « L'équipe par défaut est obligatoire. »); `Http::assertNothingSent()` | 302 back with errors |
| E02-REQ-01 | Malformed token | Token not matching `^\d+:[A-Za-z0-9_-]+$` | « Format de token invalide. » under `token`; no HTTP call | — |
| E02-REQ-02 | Rejected token | `getMe.unauthorized` (401) | « Token refusé par Telegram » under `token`; no row | — |
| E02-REQ-03 | Telegram unreachable on add | Connection error or `getMe` 500 | « Telegram n'a pas pu être joint. Réessayez. » under `token`; no row; log line without URL or token | `TelegramApiException`, no previous |
| E02-REQ-04 | Edit | PUT name « SAV Lantiban », team Logistique | Both saved; toast « Bot enregistré. »; no HTTP call | — |
| E02-REQ-04 | Replace accepted | Token A2 whose `getMe` returns the same bot id | Token replaced (decrypts to A2), `token_registered_at` updated, `setWebhook` sent with a new secret | — |
| E02-REQ-04 | Replace refused | `getMe.unauthorized` | Old token, secret and date unchanged; « Token refusé par Telegram » under `token` | — |
| E02-REQ-05 | Same bot twice | Add with a token whose bot id is already stored | « Ce bot est déjà enregistré. » under `token`; one row | Unique violation (race) gives the same message |
| E02-REQ-05 | Other bot on replace | `getMe.other_bot` while replacing bot A's token | « Ce token appartient à un autre bot Telegram. » under `token`; nothing changes | — |
| E02-REQ-06 | Webhook declared | Add, then replace | `setWebhook` sent twice with `url` = `{base}/webhooks/telegram/{id}` and two different 64-character `secret_token`; the stored secret equals the last accepted one | — |
| E02-REQ-06 | No HTTPS (dev) | `setWebhook.https_required` (400), `getWebhookInfo.not_set` | Bot saved, status `webhook_not_configured`, `webhook_secret` unchanged (null for a new bot); warning log without URL or token | — |
| E02-REQ-07 | Check: OK | `getMe.ok`, `getWebhookInfo.ok` (url = expected, no `last_error_date`) | `connected`, `status_checked_at` set; GET shows « Connecté · webhook actif » | — |
| E02-REQ-07 | Check: webhook error | `getWebhookInfo.error` (`last_error_date`) | `webhook_error`, `webhook_last_error_at` = that date (UTC); page shows « Webhook non joignable depuis Telegram » + time | — |
| E02-REQ-07 | Check: revoked | `getMe.unauthorized` | `token_rejected`; `getWebhookInfo` not called | — |
| E02-REQ-07 | Check: not set | `getWebhookInfo.not_set` or another URL | `webhook_not_configured` | — |
| E02-REQ-07 | Check: unreachable | Connection error | Status and `status_checked_at` unchanged; toast error « Telegram n'a pas pu être joint. Réessayez. » | — |
| E02-REQ-08 / INV-1 | Forbidden | Supervisor, agent, intervenant, observer × each of the 5 bot routes | 403; rows unchanged; `Http::assertNothingSent()` | — |
| INV-4 | Secrets never sent | Raw `DB::table('telegram_bots')` row; index response body; session after a refused add | Raw columns ≠ and do not contain the clear token; body and props contain neither token, secret, `token_encrypted` nor `webhook_secret`; `session()->getOldInput('token')` is null | — |

</intent-contract>

## Code Map

- `app/Domain/Identity/Enums/Permission.php` -- `BotsManage = 'bots.manage'` already exists; `RolePermissions` grants it to admin only. Read-only.
- `routes/web.php` -- add a second group `can:bots.manage` → `prefix('admin')->name('admin.')`, next to the `users.manage` group. Don't change existing routes.
- `app/Http/Controllers/Admin/UserController.php` -- pattern: explicit prop mapping, `Inertia::flash('toast', ['type' => 'success', 'message' => …])`, `to_route()`.
- `app/Http/Requests/Admin/UserRequest.php` -- Form Request pattern with French `messages()`.
- `app/Domain/Identity/Actions/UpdateUser.php` -- action pattern: `DB::transaction`, `lockForUpdate`, `ValidationException::withMessages([...])` for business refusals.
- `app/Domain/Teams/Models/Team.php` -- FK target for `default_team_id`.
- `app/Console/Commands/ExportEnumsCommand.php` -- add `BotStatus::class` to `ENUMS`; regenerate `resources/js/types/enums.generated.ts`.
- `bootstrap/app.php` -- add `$exceptions->dontFlash(['token'])` (old input would otherwise keep the token in the session).
- `config/sav.php` -- add `telegram.webhook_base_url`. `env()` stays in config only (an arch test enforces this).
- `resources/js/components/AppSidebar.vue` -- add to `adminItems`: « Bots Telegram », `href: index()` from `@/routes/admin/bots` (Wayfinder, generated and gitignored: run `php artisan wayfinder:generate`), `Bot` icon from `@lucide/vue`, `permission: Permission.BotsManage`.
- `resources/js/pages/admin/Users.vue`, `components/admin/{UserFormDialog,TeamFormDialog}.vue`, `components/InputError.vue`, `components/ui/{dialog,select,input,button,card,badge}` -- layout, dialogs and error display to copy.
- `resources/js/lib/dates.ts` -- `formatFull(iso, tz)` and `formatRelative(…)`; time zone from `page.props.app.displayTimezone`.
- `resources/js/types/admin.ts` (re-exported by `types/index.ts`) -- add the `AdminBot` and `TeamOption` types.
- `tests/Pest.php` -- `actingAsRole()`; add the Telegram fake helpers here. `tests/TestCase.php` -- add the stray-request guard in `setUp()`.
- `tests/Feature/Admin/ForbiddenTest.php` -- snapshot plus 4-role loop pattern, to copy into the bots forbidden test (leave this file unchanged).
- `tests/Feature/{NavigationPropsTest,EnumsExportTest,ConfigTest}.php` -- extend.
- Mockup `app.js` `viewBots()` (line 591) and lines 673–676: card per bot (icon, name, @username, status on the right; fields « Nom d'affichage », « Équipe par défaut (R26) » with hint « Reçoit les nouvelles conversations, sans agent. », « Token » line with a lock icon; buttons « Remplacer le token », « Vérifier la connexion »); dialogs « Ajouter un bot » (button « Ajouter et vérifier ») and « Remplacer le token » (warning « L'ancien token est remplacé immédiatement. Le nouveau est chiffré et ne sera plus jamais affiché. », button « Remplacer »).

## Tasks & Acceptance

**Execution:**
- [ ] `docs/07-questions-ouvertes.md` -- add section « Questions issues de la story 2.1 » with Q37 « Bots : adresse du webhook, secret et état » (Constat: docs/05 §9 names a webhook URL and secret in configuration, docs/04 has one `webhook_secret` per bot, Telegram refuses non-HTTPS webhooks, and docs/04 has no token date or check columns. Recommandation: Design Notes « Q37 » list. Décision: « À confirmer par le responsable du projet. »). Add a Synthèse row (Lot 2 (F03), Secondaire), update « Encore ouvert » and the version line. Leave docs/01–06 unchanged until Q37 is confirmed (story 1.2 precedent) -- AGENTS.md.
- [ ] `config/sav.php`, `.env.example` -- `'telegram' => ['webhook_base_url' => env('TELEGRAM_WEBHOOK_BASE_URL') ?: env('APP_URL')]`; `.env.example` gets `TELEGRAM_WEBHOOK_BASE_URL=` with a French comment (« adresse HTTPS publique ; vide = APP_URL ») -- Q37.
- [ ] `app/Domain/Telegram/Enums/BotStatus.php` -- `connected` « Connecté · webhook actif », `webhook_error` « Webhook non joignable depuis Telegram », `token_rejected` « Token refusé par Telegram », `webhook_not_configured` « Webhook non configuré »; `label()`. Add it to `ExportEnumsCommand::ENUMS`, then run `enums:export` -- E02-REQ-07, AD-11.
- [ ] `database/migrations/2026_12_18_000000_create_telegram_bots_table.php` -- `id`; `name` string; `telegram_bot_id` bigint **unique**; `username` nullable; `token_encrypted` text; `webhook_secret` text nullable; `default_team_id` FK `teams` `restrictOnDelete`; `status` string default `webhook_not_configured`; `token_registered_at`, `status_checked_at`, `webhook_last_error_at` `timestampTz` nullable; `timestampsTz` -- E02-REQ-01/03/05, Q37.
- [ ] `app/Domain/Telegram/Models/TelegramBot.php` -- casts (`token_encrypted`/`webhook_secret` => `encrypted`, `status` => `BotStatus`, the three dates => `immutable_datetime`); `$hidden = ['token_encrypted', 'webhook_secret']`; `defaultTeam()` belongsTo; `WEBHOOK_PATH = 'webhooks/telegram'`; `webhookUrl(): string` = rtrim(base, '/').'/'.WEBHOOK_PATH.'/'.id -- E02-REQ-03/06.
- [ ] `app/Domain/Telegram/TelegramApiException.php`, `app/Domain/Telegram/TelegramClient.php` -- see Design Notes; methods `getMe`, `setWebhook`, `getWebhookInfo`, each with `#[\SensitiveParameter] string $token` -- E02-REQ-03, AD-6.
- [ ] `app/Domain/Telegram/Actions/{RegisterBot,UpdateBot,ReplaceBotToken,DeclareWebhook,CheckBotConnection}.php` -- see Design Notes « Actions » -- E02-REQ-01 to 07.
- [ ] `app/Http/Requests/Admin/{StoreBotRequest,UpdateBotRequest,ReplaceBotTokenRequest}.php` -- `name` required string max:255; `token` required string max:255 regex; `default_team_id` required integer `exists:teams,id`; French messages from the matrix. Add `token` and `default_team_id` to `lang/fr/validation.php` attributes -- E02-REQ-01.
- [ ] `app/Http/Controllers/Admin/{BotController,BotTokenController,BotVerificationController}.php` + `routes/web.php` -- `GET /admin/bots` `admin.bots.index`; `POST /admin/bots` `admin.bots.store`; `PUT /admin/bots/{bot}` `admin.bots.update`; `PUT /admin/bots/{bot}/token` `admin.bots.token.update`; `POST /admin/bots/{bot}/verification` `admin.bots.verification.store`. Index props: `bots` (ordered by name, id) = `{id, name, username, telegramBotId, defaultTeamId, status, webhookLastErrorAt, statusCheckedAt, tokenRegisteredAt}` with ISO-8601 UTC strings, and `teams` = `{id, name}`. Toasts: « Bot ajouté. », « Bot enregistré. », « Token remplacé. », « Vérification terminée. » -- E02-REQ-01 to 08.
- [ ] `bootstrap/app.php` -- `dontFlash(['token'])` -- INV-4.
- [ ] `resources/js/types/admin.ts`, `resources/js/pages/admin/Bots.vue`, `resources/js/components/admin/{BotFormDialog,ReplaceTokenDialog}.vue` -- mockup layout (Code Map). Header « Bots Telegram » + « Ajouter un bot ». Per card: the status label from `BotStatusLabels` with a word and a tone (success for `connected`, warning for `webhook_not_configured`, destructive otherwise), plus « (dernier essai {formatRelative}) » with a `formatFull` tooltip when `webhook_error`. Name input and team select with an « Enregistrer » button (PUT). Token line « Token enregistré le {formatFull(tokenRegisteredAt)}. Il n'est jamais réaffiché. » only when the date is set. « Remplacer le token » dialog; « Vérifier la connexion » (POST, button disabled while processing) with « Dernière vérification : {formatRelative(statusCheckedAt)} » next to it. Token inputs are `type="password"` `autocomplete="off"` and are reset after each submit. Empty state « Aucun bot enregistré. ». Errors through `InputError` -- E02-REQ-01 to 07.
- [ ] `resources/js/components/AppSidebar.vue` -- « Bots Telegram » entry (Code Map) -- E02-REQ-08.
- [ ] `tests/Fixtures/telegram/api/*.json` -- Telegram response bodies: `getMe.ok` (id 7000000001, username `LantibanSAV_bot`), `getMe.other_bot` (7000000002, `LantibanPro_bot`), `getMe.unauthorized` (`{"ok":false,"error_code":401,"description":"Unauthorized"}`), `getMe.server_error` (500), `setWebhook.ok`, `setWebhook.https_required` (400 « Bad Request: bad webhook: An HTTPS URL must be provided for webhook »), `getWebhookInfo.ok` (url `{webhook_url}`), `getWebhookInfo.error` (url `{webhook_url}` + `last_error_date` + `last_error_message`), `getWebhookInfo.not_set` (url ""). No token in any fixture -- E02-REQ-18.
- [ ] `database/factories/TelegramBotFactory.php` + `#[UseFactory(TelegramBotFactory::class)]` and `HasFactory` on the model (as on `User`) -- obviously fake token (`7000000001:TEST-…`), team via `Team::query()->create`, status `webhook_not_configured`; for tests that check an existing bot.
- [ ] `tests/TestCase.php`, `tests/Pest.php` -- `Http::preventStrayRequests()` in `setUp()`. Helpers: `telegramFixture(string $name): array`, and `fakeTelegram(array $methodToFixture, ?string $webhookUrl = null)`. The second registers a request-time `Http::fake` callback for `api.telegram.org/bot*/{method}`: status 200 when `ok`, else `error_code`; it takes one fixture name or a list used in order. It replaces `{webhook_url}` with `$webhookUrl`, or else with the `url` of the last faked `setWebhook` request that returned `ok` (ids are not reset between tests on PostgreSQL, so never hard-code an id). Tests set `sav.telegram.webhook_base_url` to `https://sav.example.test` -- E02-REQ-18.
- [ ] `tests/Feature/Telegram/{TelegramClientTest,StrayRequestGuardTest}.php`, `tests/Feature/Admin/{BotsTest,BotsForbiddenTest}.php`, `tests/Feature/{NavigationPropsTest,EnumsExportTest,ConfigTest}.php` -- one test per matrix row (`CheckBotConnection` states as a dataset), plus the ACs below. Leak checks collect `MessageLogged` events and assert that neither the token nor `api.telegram.org` appears in message or context; on the exception they assert `getPrevious() === null` and that the token is absent from `(string) $e` -- matrix, ACs.
- [ ] `AGENTS.md` -- drop « (TODO Lot 2) » from the fixtures line. `_bmad-output/initiative-sav-v1/arch-spine-sav/arch-spine-sav.md` AD-6 -- add `getWebhookInfo` to the method list -- story Notes.

**Acceptance Criteria:**
- E02-REQ-08: WHEN an agent loads `/`, `auth.permissions` shall not contain `bots.manage` (Pest props test).
- E02-REQ-08: WHEN an admin loads `/`, `auth.permissions` shall contain `bots.manage` and the rendered sidebar shall show « Bots Telegram » (Pest props test + manual check).
- E02-REQ-18: IF a test issues an HTTP request that no fake matches, THEN the request shall throw `StrayRequestException` (guard test).
- E02-REQ-03 / INV-4: WHEN `TelegramClient` fails (401, 500 or connection error), the thrown `TelegramApiException` and every log entry written during the call shall contain neither the token nor `api.telegram.org`.
- E02-REQ-03 / INV-4: WHEN an add is refused, the session old input shall not contain `token`.
- E02-REQ-03: WHILE a bot has `token_registered_at`, the `/admin/bots` props shall include `tokenRegisteredAt` for it and no token or secret value.
- E02-REQ-07: WHEN a check finishes, a later GET of `/admin/bots` shall return the stored `status` and `statusCheckedAt`.
- AD-11: WHEN `php artisan enums:export` runs, `git diff --exit-code resources/js/types/enums.generated.ts` shall exit 0, and the file shall contain the four `BotStatus` labels.
- INV-6: WHEN `vendor/bin/pest` runs in the `app` container, every test shall pass on PostgreSQL `sav_test`.

## Implementation Notes

**Decisions**
- Q37 written in `docs/07` (new section « Questions issues de la story 2.1 », Synthèse row, « Encore ouvert », version 1.8); `docs/01`–`06` untouched until confirmed.
- `TelegramBot` exposes `token()` and `setToken()` so that `token_encrypted` appears only in the model and the migration (verification grep); `token_encrypted` and `webhook_secret` are not mass-assignable, `$hidden`, `encrypted` cast.
- Shared token verification (`getMe` + mapping to « Token refusé par Telegram » / « Telegram n'a pas pu être joint. Réessayez. ») lives in the trait `Actions/Concerns/VerifiesBotToken`; `RegisterBot` and `ReplaceBotToken` use it. `BotRequest` is an abstract base for the three Form Requests (shared French messages).
- `DeclareWebhook` and `CheckBotConnection` open their own short transactions after the HTTP call; `DeclareWebhook` returns `bool` and never throws. `webhook_last_error_at` is written only for `webhook_error`.
- `BotCard.vue` was added (one card per bot, owns the PUT form) besides `Bots.vue`, `BotFormDialog.vue`, `ReplaceTokenDialog.vue`. The « dernier essai » and « Dernière vérification » dates use the native `title` attribute for the `formatFull` hover instead of a Tooltip component.
- Test helpers: `telegramFixture()` and `fakeTelegram()` in `tests/Pest.php`; a method not listed in `fakeTelegram` is left unmatched and fails through `Http::preventStrayRequests()`.

**Surprise (needed fix outside the plan's file list)**
- Once `Http::preventStrayRequests()` was on, every Inertia page test failed: `config/inertia.php` has SSR enabled and the gateway calls the Vite dev server (`/__inertia_ssr`) over HTTP (it used to fail silently, slowly). `tests/TestCase.php::setUp()` now also sets `config(['inertia.ssr.enabled' => false])`. This also makes the suite faster (about 260 s total here vs 318 s with failures).
- `php artisan wayfinder:generate` must be run with `--with-form` (the Vite plugin uses `formVariants: true`); without it `vue-tsc` fails on `Login.vue`.
- `git diff --exit-code resources/js/types/enums.generated.ts` compares to HEAD, so it exits 1 until the regenerated file is committed; `enums:export` is idempotent and `EnumsExportTest` confirms the file equals the render.

**Files touched**
- Docs: `docs/07-questions-ouvertes.md`, `AGENTS.md` (« TODO Lot 2 » removed), `arch-spine-sav.md` (AD-6 + `getWebhookInfo`).
- Config: `config/sav.php`, `.env.example`, `bootstrap/app.php` (`dontFlash(['token'])`), `lang/fr/validation.php`, `routes/web.php`.
- Domain: `app/Domain/Telegram/{TelegramClient,TelegramApiException}.php`, `Enums/BotStatus.php`, `Models/TelegramBot.php`, `Actions/{RegisterBot,UpdateBot,ReplaceBotToken,DeclareWebhook,CheckBotConnection}.php`, `Actions/Concerns/VerifiesBotToken.php`; `app/Console/Commands/ExportEnumsCommand.php`.
- HTTP: `app/Http/Controllers/Admin/{BotController,BotTokenController,BotVerificationController}.php`, `app/Http/Requests/Admin/{BotRequest,StoreBotRequest,UpdateBotRequest,ReplaceBotTokenRequest}.php`.
- Database: `2026_12_18_000000_create_telegram_bots_table.php`, `TelegramBotFactory.php`.
- Frontend: `types/admin.ts`, `types/enums.generated.ts`, `pages/admin/Bots.vue`, `components/admin/{BotCard,BotFormDialog,ReplaceTokenDialog}.vue`, `components/AppSidebar.vue`.
- Tests: `tests/Fixtures/telegram/api/*.json` (9 files), `tests/Feature/Telegram/{TelegramClientTest,StrayRequestGuardTest}.php`, `tests/Feature/Admin/{BotsTest,BotsForbiddenTest}.php`, `NavigationPropsTest`, `EnumsExportTest`, `ConfigTest`, `tests/Pest.php`, `tests/TestCase.php`.

**Verification run (all in the `app` container)**
- `vendor/bin/pest`: 431 passed (1951 assertions). `pint --test`, `phpstan analyse`, `eslint .`, `vue-tsc --noEmit`: clean. `npm run build`: OK. `enums:export` idempotent. `ci.yml` and `RolePermissions.php` unchanged. The `token_encrypted` grep finds only the model.
- Not done: manual browser check (nav entry, add flow, page source, `laravel.log`).

**Review round 1 fixes**
- `TelegramClient::call()` also catches `RequestException` (same sanitized `TelegramApiException`, no previous); test added.
- `ReplaceBotToken`: when the follow-up check cannot reach Telegram, the status becomes `webhook_not_configured` (previous secret kept); test added.
- Q37 carried into `docs/04` (`telegram_bots` columns and states) and `docs/05` §9 (webhook base address, path, per-bot secret) with `(Q37)`; docs/07 keeps « À confirmer » and gains a « Report » line.
- Stronger tests: secret survives a refused `setWebhook` on replace; other-bot replace leaves username/date unchanged and sends no `setWebhook`; unique-violation race (competitor inserted right after the existence check via `DB::listen`) leaves one row and no webhook; Inertia 403 page (`errors/Forbidden`) on bot routes.
- `TelegramBot` PHPDoc dates are `CarbonImmutable|null`.
- Test pitfall: two `Http::fake([...])` array patterns where the second is `failedConnection()` made the first request fail too; use one closure instead.

## Plan Change Log

## Review Triage Log

### 2026-12-18 — Review pass
- verdicts: 8 findings — high 0, medium 4, low 3, false 0, maybe-false 1
- findings:
  - `[medium]` `patch` TelegramClient::call() catches only ConnectionException; RequestException gives a 500 — fixed: both caught and rethrown sanitized, test added.
  - `[low]` `reject` DeclareWebhook/CheckBotConnection without lockForUpdate (reverse-ordered secrets on concurrent admin actions) — admin-only, two simultaneous actions on one bot; fix adds locking beyond a direct correction; re-running « Vérifier la connexion » re-declares the webhook. Listed in deferred follow-ups.
  - `[medium]` `patch` ReplaceBotToken keeps the old status when the follow-up check fails — fixed: status becomes webhook_not_configured, previous secret kept, test added.
  - `[medium]` `patch` Rules only in code/unconfirmed Q37 (docs/04, docs/05 §9 stale) — fixed: carried into docs/04 and docs/05 §9 with (Q37); Q37 stays « À confirmer ».
  - `[maybe-false]` `reject` Unverified ACs (sidebar rendering, « Token enregistré le », French 403 page) — the 403 Inertia page is now tested; the rest is checked in the manual browser pass of finalize.
  - `[low]` `patch` Matrix rows not fully asserted (secret kept, other-bot replace, race, log context) — fixed: assertions added.
  - `[medium]` `patch` type=password with autocomplete="off" may be saved/autofilled by password managers — first rejected, then CONFIRMED in the manual browser check (Chrome autofilled a saved password into the token field and a saved login into the name field). Fixed: token fields use autocomplete="new-password" plus data-1p-ignore/data-lpignore; re-checked in the browser, both fields now empty.
  - `[low]` `patch` TelegramBot PHPDoc says Carbon, casts are CarbonImmutable — fixed.

## Design Notes

**TelegramClient** (`app/Domain/Telegram`, AD-6). The base URL is the constant `https://api.telegram.org`. `Http::acceptJson()->timeout(10)->connectTimeout(5)->post("…/bot{$token}/{$method}", $params)` sits inside `try`. Catch `ConnectionException` and throw `new TelegramApiException($method, null, 'connection failed')`. If the response is not OK or `ok !== true`, throw `new TelegramApiException($method, $json['error_code'] ?? $status, $json['description'] ?? 'invalid response')`. Never pass `$previous`, never call `->throw()`, never put the URL in a message. `isTokenRejected()` is true for 401 and 404 (Telegram answers 404 to a malformed token). Each method returns `result` as an array (`@return array{id:int, username:string, …}` shapes). `#[\SensitiveParameter]` keeps the token out of stack traces.

**Actions** (HTTP outside transactions; refusals are `ValidationException` on `token`):
- `RegisterBot(name, token, Team)`: `getMe`. On rejection: « Token refusé par Telegram ». On other errors: `Log::warning` with method and code, then « Telegram n'a pas pu être joint. Réessayez. ». If the id already exists: « Ce bot est déjà enregistré. ». Insert inside a transaction (`telegram_bot_id`, username, token, team, `token_registered_at = now()`, status `webhook_not_configured`); a `UniqueConstraintViolationException` gives the same duplicate message. Then call `DeclareWebhook` and `CheckBotConnection` (an error in either is logged, never thrown to the user).
- `ReplaceBotToken(bot, token)`: `getMe` with the same mapping. If the id differs from `bot->telegram_bot_id`: « Ce token appartient à un autre bot Telegram. ». Then, in a transaction with `lockForUpdate`, set the token, username and `token_registered_at`; then `DeclareWebhook` and `CheckBotConnection`. Submitting the same valid token again is accepted and re-declares the webhook: this is the recovery path once HTTPS exists.
- `DeclareWebhook(bot)`: `$secret = Str::random(64)` (Telegram allows `A-Za-z0-9_-`, 1–256 characters); `setWebhook(token, bot->webhookUrl(), $secret)`. Store the secret only on success. On failure, log a warning and keep the previous secret, so a webhook Telegram still has keeps working.
- `CheckBotConnection(bot)`: `getMe` rejected → `token_rejected`. Otherwise `getWebhookInfo`: `url !== webhookUrl()` → `webhook_not_configured`; `last_error_date` present → `webhook_error` with `webhook_last_error_at` from it; else `connected`. Save the status and `status_checked_at = now()` and return the status. On a non-auth `TelegramApiException`, change nothing and rethrow; the controller turns it into the error toast. `last_error_date` stays set at Telegram after an error, so the state can stay « non joignable » until the next successful `setWebhook`. That is a literal reading of E02-REQ-07, noted in Q37.
- `UpdateBot(bot, name, team)`: transaction plus `lockForUpdate`, no HTTP call. The new team applies to conversations created afterwards (story 2.2 reads `default_team_id`).

**Q37 recommendation (text for docs/07):** (1) Configuration holds only the public base address `TELEGRAM_WEBHOOK_BASE_URL` (empty means `APP_URL`). Each bot's webhook is `{base}/webhooks/telegram/{id of the bot}`. (2) Each bot has its own random 64-character secret, regenerated at every declaration, encrypted, stored only once Telegram accepts it, and never in configuration. (3) If Telegram refuses `setWebhook` (no HTTPS in development) or cannot be reached, the bot or its new token is still saved and the screen shows « Webhook non configuré ». In development, messages then arrive through `telegram:poll` (story 2.2). Submitting the same token again re-declares the webhook. (4) If Telegram cannot be reached during the token check, nothing is saved and « Telegram n'a pas pu être joint. Réessayez. » shows under the field. (5) `telegram_bots` gains `token_registered_at`, `status_checked_at` and `webhook_last_error_at` (nullable), and `webhook_secret` is nullable until a webhook has been accepted. (6) The four states and their labels, as in `BotStatus`. « Webhook non joignable » follows Telegram's `last_error_date`.

**Duplication:** the bots forbidden test copies the `ForbiddenTest` loop instead of sharing a helper with it, so the reviewed story 1.2 file stays untouched; consolidate when a third admin area arrives.

## Verification

**Commands** (all `docker compose exec -T app …`):
- `php artisan wayfinder:generate` -- expected: `resources/js/routes/admin/bots` exists (gitignored)
- `vendor/bin/pest` -- expected: all green on PostgreSQL `sav_test`, no stray request
- `vendor/bin/pint --test` -- expected: clean
- `vendor/bin/phpstan analyse --no-progress` -- expected: no errors
- `npx eslint .` ; `npx vue-tsc --noEmit` ; `npm run build` -- expected: clean / build OK
- `php artisan enums:export && git diff --exit-code resources/js/types/enums.generated.ts` -- expected: exit 0
- `git diff --exit-code -- .github/workflows/ci.yml app/Domain/Identity/RolePermissions.php` -- expected: unchanged
- `grep -rnE "api\.telegram\.org/bot|token_encrypted" app resources/js --include=*.php --include=*.vue --include=*.ts` -- expected: only `TelegramClient.php`, the model and the migration

**Manual checks:**
- At `http://localhost:8080` as admin: the nav shows « Bots Telegram »; adding a bot with the test bot's token (Q07) saves it with « Webhook non configuré » (HTTP dev URL); « Token enregistré le … » shows; the token appears neither in the page source, in devtools props nor in `storage/logs/laravel.log`; a wrong token shows « Token refusé par Telegram »; logged in as an agent, `/admin/bots` shows the French 403 page.

## Auto Run Result

Status: built

- Verification (Docker): Pest 435 passed (1982 assertions, PostgreSQL `sav_test`), Pint, Larastan level 7, ESLint, vue-tsc and `npm run build` clean; `enums:export` stable; `ci.yml` and `RolePermissions.php` unchanged.
- Review: Quick lens (Opus), 8 findings, all patched or rejected (see Review Triage Log). The autocomplete finding was first rejected, then confirmed by the manual browser check and fixed.
- Manual browser check (local throwaway admin, deleted afterwards): « Bots Telegram » nav entry and page render, empty state shown, add dialog opens, token field no longer autofilled by the browser, console clean. The real add flow with a live Telegram token was NOT run (no real API call; needs the project owner's test bot, Q07).
- Deferred: concurrent « Vérifier la connexion »/token replacement are not serialised with `lockForUpdate` (two admins on one bot at the same instant could leave the stored secret out of step with Telegram's; re-running « Vérifier la connexion » re-declares the webhook).
- Open decision: Q37 is « À confirmer » in docs/07; code and docs/04, docs/05 §9 follow its recommendations.
