---
title: "Un agent mentionne un participant du groupe dans sa réponse Telegram, avec la bonne entité"
type: feature
ticket: '6'
created: '2026-12-25'
status: done
baseline_revision: ''
route: full
route_source: auto
risk: high
review: quick
review_source: pinned
lenses_ran: [quick]
review_loop_iteration: 1
followup_review_recommended: false
context:
  - _bmad-output/initiative-sav-v1/tickets/epic-organisation-du-travail/tickets/story-un-agent-mentionne-un-participant-du-groupe-dans-sa-reponse.md
  - _bmad-output/initiative-sav-v1/tickets/epic-organisation-du-travail/tickets/story-un-collegue-mentionne-dans-une-note-ou-un-commentaire-est-no-plan.md
  - _bmad-output/initiative-sav-v1/arch-spine-sav/arch-spine-sav.md
  - docs/07-questions-ouvertes.md
  - AGENTS.md
warnings: [oversized]
deferred: []
---

<intent-contract>

## Intent

**Traces:** E05-REQ-31, E05-REQ-32, E05-REQ-33, E05-REQ-34, E05-REQ-35, INV-1, INV-2, INV-3, INV-4, INV-6

**Problem:** An agent cannot address one person in a group reply, least of all a person without a username. Q65 left known members, unsafe names, homonyms, private chats and display open: written as **Q75** (« À confirmer ») and carried into docs/01-06 during planning; keep in the PR.

**Approach:** Extend the 5.5 module and `MentionTextarea` to group participants. The server checks the participant, stores the mention with the reply, and the send job rebuilds the entities from the stored rows, so a retry sends the same ones.

## Boundaries & Constraints

**Always:**
- **INV-1:** list and submit need the `reply` policy and the perimeter.
- **INV-2:** the send job reads `telegram` mentions of outgoing replies only.
- **INV-3:** `pending` until Telegram answers; entities are built before the send is claimed, so an error there never becomes « Envoi incertain ».
- **INV-4:** no text, name or Telegram id in logs, events, broadcasts, history or job payloads; new client parameters are `#[\SensitiveParameter]`.
- A refused reply stores nothing: no message, file, mention or job.
- Sentences exactly as Q65/Q75.

**Never:** `parse_mode`, HTML or Markdown; an entity for a username mention; an invented username; mentions in private chats; an internal notification for a participant; a call to Telegram to list or check members; a schema change; changes to order, throttling, retries or length limits; a different request for a reply without mention.

## I/O & Edge-Case Matrix

Group G: Lova (`lova_tana`), Andry (no username), Zo (left), the bot. Refused = « Ce participant ne fait plus partie du groupe. » under the field, nothing stored.

| ID | Scenario | Input / State | Expected Output / Behavior | Error Handling |
|----|----------|--------------|---------------------------|----------------|
| E05-REQ-31 | Menu | Hery types `@` in a reply to G | Lova and Andry, by name; not Zo, the bot, nor 777000 | none |
| E05-REQ-31 | No menu | private chat; observer without `reply` | prop `[]`; no menu in private | none |
| E05-REQ-31 | Separate lists | switch between tabs | colleagues only in the note, participants only in the reply; drafts kept | none |
| E05-REQ-31 | Homonyms | two « Andry » without username | details differ by Telegram id | none |
| E05-REQ-33 | Username | « Bonjour @lova_tana » | row stored; request without `entities` | none |
| E05-REQ-33 | No username | « Bonjour Andry » | one `text_mention`, offset 8, length 5, Andry's id | none |
| E05-REQ-33 | Unsafe name | names `@lova_tana` (no username), `A⏎B`, blank | inserts `lova_tana`, `A B`, `Participant`; each sent as `text_mention` | none |
| E05-REQ-32 | UTF-16 | spaces, « 👨‍👩‍👧 Merci⏎Andry » | browser trims and shifts; exact offset on the sent text | none |
| E05-REQ-31, 32 | File | photo or document, caption with a newline before Andry | `caption_entities` as a JSON string; offset exact although the browser sent CRLF | none |
| E05-REQ-31 | Topic and quote | reply in a topic, quoting | `message_thread_id`, `reply_parameters` and `entities` together | none |
| E05-REQ-34 | Not mentionable | Zo; the bot; participant of another group; unknown id; one bad among good; private chat | refused | 302 with error |
| E05-REQ-34 | Malformed | string, missing key, negative offset, length 0, 20-digit id | refused, no 500 | same |
| E05-REQ-34 | Too many | 21; 20 | « Mentionnez 20 participants au plus. »; accepted | same |
| E05-REQ-34 | Wrong position | shifted offset, altered or glued text, renamed meanwhile | sent as plain text, no row | none |
| E05-REQ-35 | Retry | refusal, then Andry renames himself and leaves, then « Réessayer » | same text and entities; `pending` then « Envoyé » | none |
| E05-REQ-35 | Rate limit or temporary error | 429, then success | same entities on the next call | as today |
| E05-REQ-31 | No mention | key absent, `null`, `[]`; text or file | request identical to today | none |

</intent-contract>

## Bot API facts (official pages, read 2026-12-25)

- `sendMessage.entities` and `sendPhoto`/`sendDocument.caption_entities`: « A JSON-serialized list of special entities […] which can be specified instead of parse_mode ». [sendMessage](https://core.telegram.org/bots/api#sendmessage), [sendPhoto](https://core.telegram.org/bots/api#sendphoto), [sendDocument](https://core.telegram.org/bots/api#senddocument). They are separate parameters from `reply_parameters` and `message_thread_id`; no page forbids combining them.
- [MessageEntity](https://core.telegram.org/bots/api#messageentity): `mention` is `@username`; `text_mention` is « for users without usernames » and carries `user`. `offset` and `length` are in UTF-16 code units: an emoji outside the BMP counts 2 ([entity length](https://core.telegram.org/api/entities#entity-length)).
- `@username` is detected by Telegram's servers ([autogenerated entities](https://core.telegram.org/api/entities#autogenerated-entities)): we send nothing for it.
- Delivery limit, stated for mentions by id: « Unless the user is a member of the chat where they were mentioned, these mentions are only guaranteed to work if the user has contacted the bot in private in the past or has sent a callback query to the bot […] ». [Formatting options](https://core.telegram.org/bots/api#formatting-options). Hence present members only.
- [User](https://core.telegram.org/bots/api#user) requires `id`, `is_bot` and `first_name`: send all three.
- **Not documented:** what Telegram does with an entity it cannot honour (dropped or 400), and whether the person is alerted. Checked by hand only.

## Code Map

- `app/Domain/Mentions/*`, `app/Http/Requests/Concerns/ValidatesMentions.php` -- 5.5 rules to generalise.
- `ReplyRequest`, `ReplyController::store`, `ReplyToConversation` -- check and store.
- `SendNextReply`, `TelegramClient::{sendMessage,sendPhoto,sendDocument,sendFile}` -- send.
- `ConversationController::show` -- optional prop, beside `mentionables`.
- Front: `lib/mentions.ts`, `MentionTextarea.vue`, `ReplyComposer.vue`, `MessageBubble.vue`, and the props passed through `pages/conversations/Index.vue` and `ConversationThread.vue`.
- Traps:
  - **With a file, Inertia sends `FormData`**, which turns integers into strings: accept strings of 1 to 15 digits here. The note rule (integers only) does not change. Array keys are indexed by default in Inertia 3.11 (`form.forceIndicesArrayFormatInFormData`): do not turn that off, or PHP splits each mention.
  - `FormData` turns `\n` into `\r\n`, which shifts every position. When `mentions` is not empty, replace `\r\n` by `\n` in the content before validation; otherwise leave it as today.
  - In multipart, an array value is read by Laravel as a part definition: `json_encode` as for `reply_parameters`.
  - `tests/Arch/MentionsTest.php` forbids the word « mention » in `SendNextReply` and a second `MentionTextarea`: replace both with the rules under Acceptance. Keep its other checks; the module still names neither `TelegramClient` nor conversations.
  - `MentionText` compares with `@{name}`: a participant without username has no `@`.

## Tasks & Acceptance

**Execution:**
- [x] docs/07 Q75 and (Q75) in docs/01-06 -- written during planning; keep in the PR.
- [x] `app/Domain/Mentions/{MentionText,MentionedColleague}.php` -- compare with the full expected text, for an account or a participant; internal behaviour unchanged.
- [x] `app/Domain/Mentions/Queries/MentionableParticipants.php`, `ParticipantToken.php` -- who, and which text -- E05-REQ-31/33/34.
- [x] `app/Domain/Mentions/Actions/RecordMentions.php` (`onReply`, no event), `TelegramEntities.php` -- store, rebuild -- E05-REQ-31/33/35.
- [x] `ValidatesMentions`, `ReplyRequest`, `ReplyController`, `ReplyToConversation` -- E05-REQ-32/34.
- [x] `SendNextReply`, `TelegramClient` -- `array $entities = []` as last parameter, key absent when empty -- E05-REQ-31/35.
- [x] `ConversationController` -- optional prop `groupMembers` -- E05-REQ-31.
- [x] Front files above -- per « Client » -- E05-REQ-31/33.
- [x] `arch-spine-sav.md` -- arrow `Mentions --> Telegram`.
- [x] Tests: `tests/Feature/Mentions/{ReplyMentionTest,MentionableParticipantsTest,SendMentionTest}.php`, `tests/Unit/Mentions/TelegramEntitiesTest.php`, `TelegramClientTest`, `resources/js/lib/mentions.test.ts` -- one test per matrix row, plus the story « Verify » as one test. The file case posts string values and CRLF, as a browser does. Shared helpers in `tests/Pest.php`.

**Acceptance Criteria:**
- E05-REQ-31: the prop shall be absent from an ordinary visit, and `[]` for a private chat or without the `reply` right.
- E05-REQ-33: no `text_mention` text shall start with `@`, and no username mention shall produce an entity.
- INV-2: `SendNextReply` shall obtain entities only from `TelegramEntities`, which shall ignore any row that is not `telegram`; a reply sent after a note with a mention shall carry no entity.
- E05-REQ-31: in `ReplyComposer.vue`, the reply field shall receive `groupMembers` only and the note field `mentionables` only.
- INV-3: IF building the entities throws, THEN `send_attempted_at` shall still be empty.
- INV-4: a distinctive name, text and Telegram id shall be absent from logs, history, broadcasts and job payloads, on success and on refusal.
- INV-6: WHEN `vendor/bin/pest` runs, the existing send tests shall pass with their expected requests unedited.

## Implementation Notes

## Plan Change Log

## Review Triage Log

| Finding | Severity | Decision |
|---|---|---|
| An `@` left before a display name can alert another account | medium | patched: absorbed on insertion, refused if typed afterwards (Q75) |
| Reply text could reach a logged trace | low | patched: `#[\SensitiveParameter]` |

## Design Notes

**Server**
- `MentionableParticipants` takes the `TelegramChat`: `telegram_chat_members` with `left_at` null, participant not a bot and not 777000, group or supergroup only. One method lists by name, one resolves at most 20 local ids. The browser sends `[{participant_id, offset, length}]` with our local id; the Telegram id is read by the server.
- `ParticipantToken`: `@{username}` when known, otherwise the cleaned name (Q75 §2). The list returns `{id, name, token, detail}`, so the browser never builds the text.
- Position: the browser trims and shifts as in 5.5, because `TrimStrings` hides the original text from the server. The server re-measures in UTF-16 and keeps a mention only if the text there matches.
- `TelegramEntities(content, mentions)`: takes the UTF-16 slice of each `telegram` row. A slice starting with `@` is a username, no entity. Otherwise `{type: 'text_mention', offset, length, user: {id, is_bot: false, first_name: slice}}`. No new column, and no reading of the current name, so a retry is identical.
- Order in `SendNextReply`: load, build entities, open the file, claim, call.

**Client**
- `Mentionable` gains an optional `token` (default `@{name}`); drafts carry `id` and `token`; each form maps `id` to `user_id` or `participant_id` at submit. The filter matches name or token.
- `MentionTextarea` receives the prop name to reload, the list title and the counting sentence. In a private chat the reply keeps the plain `Textarea`.
- The reply form sends `trimLikeServer(content)` and `mentions` only when it has mentions; otherwise its payload is unchanged. Show `errors.mentions` under the field with the 5.5 ARIA links.
- `MessageBubble`: `MentionedText` also for outgoing replies.

**Risks**
1. **Wrong person alerted:** local id checked against this chat, `@` removed from names, homonyms told apart. Residual: a username given up since the last update and taken by someone else; it is refreshed at each message.
2. **Shifted position with a file:** two browser effects (strings, CRLF) that a JSON test would miss; hence a multipart test and a manual one.
3. **Members never seen are not proposed** (Q75 §1); the agent can still type `@username`, which Telegram recognises.
4. **Telegram refuses the entity:** the reply fails with the usual reason, and a retry fails the same way.
5. Q65 and Q75 are unconfirmed: rules live in `MentionableParticipants` and `ParticipantToken`.
6. `queue-telegram` must be restarted after deployment, or entities are not sent.

## Verification

**Commands:**
- `docker compose exec app vendor/bin/pest tests/Feature/Mentions tests/Feature/Telegram tests/Feature/Conversations`, then each new file alone -- expected: green.
- `docker compose exec app vendor/bin/pest` and `docker compose exec app npm test` -- expected: green.
- `docker compose exec app vendor/bin/pint --test`, `… vendor/bin/phpstan analyse --no-progress`, `… npx eslint .`, `… npx vue-tsc --noEmit`, `… npm run build` -- expected: clean.

**Manual checks (test group, Q07; never in automated tests):**
- `docker compose restart queue-telegram`, then mention a member with a username and one without: both are clickable, open the right profile and alert the person.
- Same with a photo whose caption has an emoji and a newline before the name.
- Mention someone in a group with topics while quoting a message.
- Keyboard, `Échap`, `Ctrl+Entrée`, light theme and small screen; a private chat shows no menu.

## Auto Run Result

Status: built. Participant mentions in group replies, by username or `text_mention` entity.

- Fixed on the way (5.5): a mention at the start of a line following a word was dropped (`MentionText`).
- Review: quick (Opus), 1 medium and 1 low, both patched.
- Verification: pint, phpstan, eslint, vue-tsc and npm run build clean; npm test 200; full Pest on PostgreSQL 1988 passed (12493 assertions).
- Test group: a reply with an emoji and a photo with a two-line caption, both mentioning a member with a username, accepted by Telegram.
- Owner check (2026-12-25): both messages received on the phone, both mentions clickable.
- Not checked live: member without username (`text_mention`), forum topics, light theme, small screen.
- To confirm: Q65, Q75.
- Deployment: restart queue-telegram.
