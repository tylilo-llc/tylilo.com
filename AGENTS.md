# Standards for tylilo.com

Every change to this site must meet WCAG 2.2 Level AA and stay easy for search engines to understand. These rules apply to new pages, copy edits, and visual tweaks.

The legal name is written **Tylilo, LLC**, with a comma. Use `TYLILO_LEGAL_NAME` from `config.php` for the footer, meta text, and JSON-LD. When the name is typed out, keep the comma.

## Accessibility

- Use semantic HTML: one `h1`, headings in order, and landmarks for `header`, `main`, and `footer`. Add `nav` when a group of links is navigation.
- The first focusable control is a “Skip to content” link that becomes visible on focus and moves focus to `main#main`.
- Every link, button, input, and theme control shows a clear `:focus-visible` outline in light and dark.
- Text meets 4.5:1 contrast. Large text and UI boundaries, including focus rings and field borders, meet 3:1. Check both themes. Brand navy is `#0A3161`.
- Honor `prefers-reduced-motion`: do not rely on animation, and do not leave transitions running.
- Forms use visible labels tied to inputs, autocomplete, `required`, `aria-invalid`, and errors linked with `aria-describedby`. Success and errors sit in an `aria-live` region. The honeypot stays in the form but is hidden from assistive tech (`aria-hidden`, `tabindex="-1"`, `autocomplete="off"`).
- Images have useful alt text. The theme switch has an accessible name and a pressed state.
- Layout reflows at 320px wide and at 200% zoom without sideways scrolling. Tap targets are at least 24×24 CSS pixels, and 44×44 where the control can grow without breaking the layout.
- `/accessibility` states the WCAG 2.2 AA target and how to report a barrier. Keep that page linked from the footer.
- Admin pages (`/admin/*`) do not show the public footer (Ryan: "the footer in the admin area is uncessary unless it's going to provide info useful to the admin"). They end with one short `footer` line: "Signed in as NAME · Preview site/Live site · Privacy · Accessibility". The client area keeps its own footer (no Arcade).
- The public footer's small "Sign in" link opens the client sign-in at `/client/` (`rel="nofollow"`); signed-in clients see "Your account" there instead. Ryan: "yes and have admin use admin". There is no public link to `/admin/`; admins go to `/admin/` directly.
- Every significant site change must review and update `/privacy`, including its effective date. Do this especially when forms, cookies, storage, analytics, embeds, or third-party services change. Turning OTRadio back on is one of those changes: restore its privacy section (on-device caption, speed, and position storage, and media loaded from `pub-a3eee908554d4a948d807c160caa454e.r2.dev`) and update the effective date. The steps are in the README’s OTRadio section.

## SEO

- Each page has its own title, meta description, canonical URL, and Open Graph tags.
- Add structured data when the page is a real entity (the company on the homepage, a `WebPage` for a standalone document).
- Add every new public URL to `sitemap.xml`. Keep `robots.txt` valid, allow public pages, and point it at the sitemap.
- Keep pages fast: small CSS and images, no unused frameworks, and a stable layout so Core Web Vitals stay healthy.
- Follow current indexing guidance from Google, Bing, DuckDuckGo, and Brave: crawlable HTML, unique titles and descriptions, accurate canonicals, and no doorway or hidden-text tricks.

## Testimonials

The homepage Testimonials section reads `tylilo_testimonials()` in `includes/testimonials.php`. The array is empty until a real quote exists. Each entry is `quote`, `name`, and an optional `role`. Do not add a quote, a name, or a role that was not given to Tylilo, LLC. An empty list, or an entry missing a quote or a name, renders “No testimonials yet.” and no quotation.

## Arcade

Each game is one folder, `/arcade/<slug>/index.html`. The list on `/arcade/` is the `$games` array in `arcade/index.php`: title, one-line description, path, and cover art. Adding a game is one new entry, in the order it should appear, plus `arcade/<slug>/cover-400.webp` and `arcade/<slug>/cover-800.webp`. The tile name is the accessible text, so the artwork stays decorative (`alt=""`).

Every game opens in the same tab. Do not add `target="_blank"`, a new-window hint, or a window icon to a game link. The homepage Arcade tile also opens `/arcade/` in the same tab. Speculation rules prefetch `a.game-tile` and do not prerender those links, so a game’s audio and loop do not start in the background.

Each tile has a Top scores button in the article, after the link, not inside it. It loads `/api/scores.php` and shows that game’s boards. The button’s accessible name includes the game title.

Game files come from their own maintainers. Drop the new `index.html` in unchanged. Do not edit it in this repo. Games may keep settings and high scores in the browser’s local storage and must not load outside resources. When a game stores something new, or starts submitting to the leaderboard, describe it on `/privacy` and update the effective date if the policy text changes.

## Leaderboard API

`/api/scores.php` is the shared leaderboard for game bots. It is same-origin JSON. `GET` is public. `POST` must come from this host: the browser sends `Origin` on a page fetch, and a non-browser bot must send `Origin` or `Referer` whose host matches the request `Host`. There is no cookie and no account. Storage is a SQLite file when PHP has PDO SQLite, otherwise a flocked JSON file. It is written to `tylilo-data/` next to the site root when that directory is outside the web root, or to `data/` inside the site (which `.htaccess` does not serve). The deploy excludes `data/` and `tests/`. Set `TYLILO_DATA_DIR` to move it. Do not commit the data directory. The raw network address is not stored. A HMAC of it is kept for at most 10 minutes of rate-limit history.

Slugs and boards:

| Game | `game` | Boards | Order | Unit | Range | Minimum play |
| --- | --- | --- | --- | --- | --- | --- |
| Solitaire | `solitaire` | `draw-1`, `draw-3` | higher wins | points | 0–20000 | 20 seconds |
| Red Rain | `red-rain` | `easy`, `normal`, `expert`, `insane` | higher wins | points | 0–5000000 | 30 seconds |
| Pop Spiral | `pop-spiral` | `default` | higher wins | points | 0–5000000 | 20 seconds |
| Jungle Rescue | `jungle-rescue` | `easy`, `normal`, `expert` | higher wins | points | 0–5000000 | 20 seconds |
| Jungle Rescue | `jungle-rescue` | `easy-time`, `normal-time`, `expert-time` | lower wins | seconds | 1–7200 | 20 seconds |

Jungle Rescue has one score board and one time board per difficulty (labels `Easy`, `Normal`, `Expert`, `Easy time`, `Normal time`, `Expert time`). A time is a completion time in whole seconds. Pop Spiral, Jungle Rescue, and Red Rain report a level (`'levels' => true` in the game config). Their boards are the ones that show it. Solitaire does not.

Each Jungle Rescue board also has `group` (the difficulty) and `short` (`Score` or `Time`) in the `GET` response. The Arcade groups boards that have `group`: Easy shows Score and Time together, then Normal, then Expert. Boards without `group` (every other game) show one after another as before.

Legacy aliases. A game can list `'aliases' => ['old-board' => 'new-board']` in `tylilo_score_games()`. An alias still accepts `op:start` and `op:submit`, but it is never listed (not in a `GET` without `board`, not in the Arcade, not on the admin pages), and its scores are stored on the target board. Jungle Rescue has two, kept so v2.17 and older keep saving: `default` → `easy` and `time` → `easy-time`. Tokens stay bound to the board that was asked for, so a token from `op:start` with `board:"default"` must be submitted with `board:"default"` (a submit to `easy` with that token is HTTP 400). `op:start` on an alias also returns `"storedAs":"easy"`. `GET ...&board=default` returns the `easy` board. A seed on an alias board is stored on its target. Remove an alias only when no live build still sends it.

One-time migrations. `tylilo_score_migrations()` lists data changes that run once per store, right after the seeds, and are then remembered by id in the same applied list as the seeds (the `seeds` table in SQLite, the `seeds` array in JSON). They work the same on both stores and must be safe on an empty store. `jungle-rescue-difficulty-split-2026-11-21` moved every Jungle Rescue row on `default` to `easy` and on `time` to `easy-time` (those runs had no difficulty recorded), and deleted LOGAN 187100, a cheat-code run, at Ryan’s request on Nov 21, 2026. On Nov 27, 2026 Ryan asked for it back, and `jungle-rescue-restore-logan-187100-2026-11-27` puts LOGAN 187100 on `easy` once.

Read the top scores:

`GET /api/scores.php?game=solitaire&board=draw-1&limit=10`

`board` is optional. Omit it to get every board for that game. `limit` defaults to 10 and is capped at 25. A missing game or board is HTTP 404.

```json
{"ok":true,"game":"solitaire","limit":10,"boards":[{"board":"draw-1","label":"Draw 1","order":"desc","unit":"points","levels":false,"scores":[{"name":"Ada","score":1500,"at":"2026-11-21T12:00:00+00:00","level":null}]}]}
```

`levels` is true only for games that report a level. Every public score includes `level`. It is `null` when the run did not send one. Unlike `version`, `level` is public.

Start a run, once, when the run begins:

`POST /api/scores.php` with `Content-Type: application/json`

```json
{"op":"start","game":"solitaire","board":"draw-1"}
```

```json
{"ok":true,"token":"<signed>","minPlayedMs":20000,"game":"solitaire","board":"draw-1"}
```

The token is `<base64url payload>.<hex hmac-sha256>`. It is tied to that game and board, lasts 6 hours, and works once. `minPlayedMs` is the shortest run this board will accept.

Save the score after the run has lasted at least that long in real time:

```json
{"op":"submit","game":"solitaire","board":"draw-1","name":"Ada","score":1500,"playedMs":45000,"version":"1.1.6","token":"<signed>"}
```

A game that reports levels can send the optional `level` as a JSON whole number from 1 to 999:

```json
{"op":"submit","game":"pop-spiral","board":"default","name":"Ada","score":1500,"playedMs":30000,"version":"0.2.5","level":7,"token":"<signed>"}
```

`level` is optional. Omit it, or send `null` or `""`, and the score is stored with `level` null. A present value must be a JSON integer from 1 to 999. Strings, floats, booleans, `0`, and `1000` are HTTP 400 with `Level must be a whole number from 1 to 999.` The stored value is kept in both the SQLite and JSON stores. Older rows stay null. The public `GET` and the `scores` array in a successful submit include `level`. The Arcade shows `Lv 7` only on boards whose game has `levels` set. The private admin Games page and the leaderboard moderation page show it too.

`version` is optional. Omit it, or send `null` or `""`, and the score is stored with no version. When present it is a string of 1–16 characters from `0-9`, `A-Z`, `a-z`, `.`, `_`, and `-` only. Anything else is HTTP 400. The public `GET`, and the `scores` array in a successful submit, never include `version`. Older rows stay null. The private admin Games page shows it and can clear one board.

`score` and `playedMs` are whole numbers. `playedMs` must be at least `minPlayedMs`, must not be longer than the token’s age plus 15 seconds, and the token itself must already be at least `minPlayedMs` old. `name` is 1–12 characters: letters, numbers, spaces, and `. ' - ! ? ,`. A fixed word list rejects names after a leetspeak fold (`0`→o, `1`→i, `3`→e, `4`→a, `5`→s, `@`→a, `$`→s, symbols removed, repeated letters collapsed). The check is on the whole name and on each word, not on a substring, so ordinary words that merely contain a fragment still pass. If `board` is omitted on submit it defaults to `default`, which Solitaire and Red Rain do not have.

Cheat runs. A submit whose `cheat` field is truthy (`true`, `1`, or a non-empty string other than `"0"`) is HTTP 400 with `Cheat runs are not saved.`, for every game, before any other check. Nothing is stored and the token is not used up. Games should not submit cheat-code runs at all. The flag is a server-side backstop for a game that sends one. Omit `cheat`, or send `false`, for a normal run.

Success is HTTP 200: `{"ok":true,"rank":1,"scores":[...]}` where `scores` is the top 10 for that board and `rank` counts every stored row, not just the top 10. The site keeps the best 100 rows per board. One network can save 5 scores in 10 minutes, across every game. The sixth is HTTP 429.

Other errors are `{"ok":false,"error":"<plain sentence>"}` with HTTP 400 (name, score, token, play time, or a cheat run), 403 (cross-site POST), 404 (unknown game or board), 405 (not GET or POST), 413 (body over 4096 bytes), or 500 (storage failure). `GET` does not require `Origin`.

The homepage links to `/arcade/` from the tile between About and Contact. The footer does too.

## Preview logins

preview.tylilo.com is behind HTTP Basic auth, written by `deploy-preview.yml` into `.htpasswd` on every preview deploy (main and production never get these logins).

- `ryan`: password from the `PREVIEW_PASSWORD` repository secret (required; the deploy stops without it).
- `client`: Ryan's own optional test login, so he can see the preview the way a client would without using `ryan`. It is not for real clients: they get proper Clients accounts, set up the way a client is established manually. Its password comes from the `PREVIEW_CLIENT_PASSWORD` repository secret (at least 12 characters). With the secret missing or empty, the deploy writes no `client` line, so that login does not exist and every `client` attempt gets 401. To turn it off, delete the secret (or empty it) in GitHub, Settings, Secrets and variables, Actions, then re-run "Deploy preview to HostM". To change the password, update the secret and redeploy. Ryan sets this password himself; it never goes in chat or git.
- Basic auth only opens the preview site. It never grants admin access (the preview admin has its own sign-in, and `client` has no admin account) or API access (the roadmap API still needs its token). PHP never trusts the Basic auth user for access; `tylilo_preview_login()` only labels inquiries sent from the preview with which login sent them.
- Each deploy checks that a wrong `client` password gets 401 and, when the client login is on, that it opens the site but not `/admin/` or `/api/roadmap.php`.

## Clients

Version 1 is client logins only (portal pieces are roadmap ideas #18 to #23). It is built and tested on the preview first; production gets it later, with Ryan's OK.

- Admin: Consulting, Clients (`admin/clients.php`). Needs the `clients` permission (off by default for team members; the owner always has it). Add a client by hand, or use "Make a client" on an inquiry or contact (an email that already belongs to a client opens that record). Only the owner can delete a client.
- One client record (the company) with one login account (the main contact) for now; the data keeps them separate so more contacts can be added later. Data lives in `clients.json` in the private data folder (`tylilo_turnstile_dir()`), separate per site. Changes go to the record's history and the Activity log.
- The admin never sets or sees a password. "Email invite" sends a one-time link (7 days) through `tylilo_smtp_send`, and every invite, including "Make invite link only", shows the link once to copy. The client opens `/client/setup.php`, checks name and phone, and picks a username (unique, case-insensitive, 3 to 32 letters, numbers, `.`, `_`, `-`) and a password (12+ characters). Clients sign in at `/client/` with username or email. Reset links last 1 hour. Only hashes of links and session tokens are stored.
- Client sessions are not PHP sessions: cookie `tylilo_client` (HttpOnly, Secure on HTTPS, SameSite=Lax), 2 hours idle, 12 hours at most. Turning sign-in off deletes the sessions and open links at once. Sign-in is limited to 5 failures per name or 10 per address in 15 minutes.
- Preview gate: `/client/` and `/assets/` are exempt from Basic auth (`Satisfy Any` in their `.htaccess`), and so are `privacy.php`, `accessibility.php`, `404.php`, and the favicon files. On preview.tylilo.com a request with no Authorization header and a `tylilo_client` cookie is rewritten to `client/gate.php`, which checks the session on every request and then serves only public pages and static files. It refuses `/admin`, `/api`, private folders, and dotfiles, so a client session never opens the admin or any API. Client accounts have no Arcade access at all (Ryan: the Arcade isn't related to consulting): `/arcade`, everything under it, and `/beta` get a 403 page, and client sessions see no Arcade links (footer, home-screen manifest). The `ryan` and `client` Basic auth logins keep full access. `/admin` still needs Basic auth and the admin sign-in. Off the preview the gate returns 404.
- Client feedback (Ryan: "Until the site goes live allow clients to comment and provide feedback on the site", then "Going forward the admin area will allow clients to provide feedback when turned on by the admin. It will be off by default when the site is live. On for all new clients who are added during the preview phase (an will remain on when switched to live)"). **Per-client setting** "Client can leave feedback": `clients.json` → `clients[].feedback_on` (1/0), changed on the client record in admin (Site feedback card, Clients permission; logged as `client-feedback-on`/`-off` in Activity and client history). New clients get 1 on the preview and 0 on the live site (`tylilo_client_feedback_default()`); on the preview, any record missing the key is saved as 1, so preview clients keep feedback on after launch. Never reset it at launch. **Master switch:** `TYLILO_CLIENT_FEEDBACK_ON` in `includes/client-feedback.php` (default true) closes feedback for everyone. When a client's feedback is off: no "Comment on this page", no Feedback card, and `/client/feedback.php` shows a polite note plus their past items read-only (send/edit/delete refused, 403). Items already sent stay in admin. Signed-in clients with it on get "Comment on this page" in the top bar and `/client/feedback.php` (send with optional attachments, same limits as game feedback; see, edit, and delete only their own). Items live in `clients.json` under `feedback`. Admin: Consulting, Client feedback (`admin/client-feedback.php`, Clients permission), with a per-admin unread badge (menu item, Menu button, Consulting card). Opening an item marks it read; Mark all read; a client edit marks it unread again.
- Client updates (roadmap #25, from client feedback #1: "The site should send emails when significant changes are made to the client area of the site to active clients during the preview process so they can be tested. A changelog accompanying that email would be helpful."). `includes/client-updates.php`, admin `admin/client-updates.php` (Consulting, Clients permission), client page `/client/updates.php` (What's new, linked from the account page). Updates live in `clients.json` under `updates` (title, changelog items, significant, published, sent_to client ids). Saving never emails. Only significant updates can be emailed: the update page shows the email preview, who gets it and who is skipped (and why), and a confirm checkbox plus Send. Clients already emailed an update are skipped on a later send. Recipients: client status Active, sign-in on and set up, `clients[].updates_on` = 1 (admin setting on the client record; new clients 1 on the preview, 0 live; preview records missing it are saved as 1), and `accounts[].updates_optout` != 1 (the client's own switch on What's new; admins cannot override it). Sending is on during the preview; on the live site it stays off until an admin turns it on (`settings.updates_email_live`, button on Client updates). Master switch: `TYLILO_CLIENT_UPDATES_ON`. Mail goes through `tylilo_smtp_send`. Logged: `client-update-create`/`-edit`/`-delete`/`-send` in Activity, `client-update-emailed` in each client's history. Tests use the test router's `TYLILO_SMTP_TEST_SINK` and never send.
- Client area navigation. Ryan: "This page needs better navigation". `tylilo_client_layout()` puts one nav bar (`nav.client-nav`, aria-label "Client account") under the header on every signed-in `/client/` page: Account home, What’s new (badge "N new" for published updates newer than `accounts[].updates_seen_at`, set when the client opens What’s new), Feedback (only when feedback is open for them), Your details (`/client/account.php`: details, password change that keeps this session and signs out others, update email status), Browse the preview site (preview only), and a Sign out button (POST with CSRF). The current page has `aria-current="page"`; subpages show a breadcrumb (Your account › Page) instead of the kicker. The skip link jumps past the nav to `#main`. At 560px and below the nav is a two-column grid of 44px targets. The account home is a welcome card plus a grid of link cards. On public pages a signed-in client sees "Client account: NAME · Back to your account · Comment on this page" at the top. No Arcade links anywhere in the client area.
- Client messages panel (replaced the #104 contact window). Ryan: "The contact on the client page should work more [like] a chat ... For now it will just take messages, but be built to possibly have live chat, ai help, etc in the future." Files: `includes/messages.php` (storage, responders, mail), `includes/messages-panel.php` (markup, rendered from the client footer), `assets/js/messages.js`, `client/messages.php` (JSON endpoint; `/client/` skips preview Basic auth so the signed-out sign-in page works), `admin/messages.php` (Consulting → Messages, Clients permission, unread badge, reply/close/unread, owner delete).
  - Opening: a round launcher fixed bottom-right on /client/ pages has `data-messages-open`; without JS it is a link to `/#contact`. The footer has a plain "Contact" link, styled like Privacy and Accessibility, to `/#contact` (the existing home-page contact form). On client pages the same link has `data-messages-open` so it opens Messages when JS runs (Ryan: "All contact for non-logged in people should use a contact form. All non-logged in contact forms should send to hello@tylilo.com"). Public forms email `TYLILO_CONTACT_EMAIL` (`hello@tylilo.com`); that address is not shown on the site. JS swaps them for buttons and opens a modal `<dialog>` (Esc, backdrop, focus back to the opener, `role="log" aria-live="polite"` conversation). Client pages get `scroll-padding-bottom` and extra footer padding so the launcher never covers the end of the page.
  - Storage: `messages.json` beside clients.json, locked read-modify-write. threads[] = id, key (guest session), client_id, account_id (0 = guest), guest_name, guest_email, channel (`client-panel`), status open|closed, created_at, updated_at, read_by {admin id: time}, messages[] = id, sender client|admin|system|bot, by, text, topic, at. Retention: TYLILO_MESSAGES_KEEP_DAYS (730) after the last message, pruned on every write; deleting a client deletes their threads (`tylilo_messages_delete_for_client` from `tylilo_client_delete`).
  - Checks: CSRF (public session token from `?state=1`) and honeypot always; signed-out senders also give name/email and pass Turnstile (action `contact`) and the contact form's session rate limit; signed-in clients are authenticated, so no Turnstile, limited to TYLILO_MESSAGES_PER_HOUR (20).
  - Each message emails the consulting inbox (`tylilo_send_contact`, with a link to the thread) and sends the ntfy `contact` alert (`tylilo_notify_message`, no message text). An admin reply is stored, shown in the client's panel signed "Tylilo, LLC" (never the admin username) and emailed to the account email or guest email via SMTP.
  - Extension points: `tylilo_messages_responders()` maps a name to fn(thread, message) => [replies => [[sender, text]], notify => bool]; TYLILO_MESSAGES_RESPONDER picks it ('messages-only' now: a system receipt). Add 'live' (presence from admin keepalive, away message outside business hours, shorter poll or SSE) or 'ai' (sender 'bot', hand-off sets notify) there; `tylilo_messages_mode()` tells the panel its subtitle and poll seconds. Transport is polling `client/messages.php?since=ID` every 30 s, only for signed-in clients while the panel is open and the tab visible; guests have no polling (replies go by email). Roadmap ideas for what comes next are #42–#49 (live chat, AI help, attachments, typing/read, reply from phone or email, public-page chat, saved replies, new-reply badge).
- Client updates send section: skipped clients and reasons are listed inline (never collapsed), each with a fix link from `tylilo_client_updates_skip_fix()` (not Active → edit status; sign-in not set up → the record's sign-in card to send or resend the invite; turned off in admin → the Update emails card; no email → edit email; client turned it off and already emailed → text only). When nobody qualifies it says so prominently with that list. The client record's Update emails card shows the same reason and fix.
- Client update autofill. Ryan: "Changes should include an autofill of items since last update email was sent. Listed by short descriptive bulletpoints." Client updates > New update fills Changes (editable, nothing saved) with lines dated after the newest `sent_at`: (1) `includes/client-changelog.php`, (2) roadmap items in area Consulting with status done (title rewritten: "Client portal: X" becomes "New in your account: X", "Public site: X" becomes "New on the site: X", ids dropped, "Discuss/Decide/Check/Research/Test" items skipped), (3) client feedback marked done (`resolved_at`, set by `tylilo_client_feedback_set_resolved`), as a generic line by type and page, never the client's words, and skipped when its roadmap item is already listed. Deduped, oldest first, at most 30. The form notes "Filled from changes since the last update email (date ET)", or that nothing was found. **Every PR that changes something a client can see adds one plain line to `includes/client-changelog.php`**, dated with the merge time in ET; no PR numbers, file names, jargon, or admin-only changes.
- Client sign-in captcha (roadmap #38): Ryan, Nov 29, 2026: do it at launch, not before. The site's existing Turnstile widget (sitekey in `config.php`, `TURNSTILE_SECRET`) already covers the admin sign-in on both hosts, so it can be reused.
- Feedback to roadmap (Ryan: "The info is transfered to the new roadmap item but I finish it before it's official"). On a feedback item, admins with Clients and Roadmap permission get Make a roadmap item: `/admin/roadmap.php?new=1&from_feedback=N` opens the New item form prefilled (title from the text; notes with the kind, page link, client, sent date, attachment count, the text, and a link back to the feedback; area Consulting; status Idea). Nothing is written until Add item. The source link lives in the notes text (`/admin/client-feedback.php?id=N`), so it works through the preview's proxy to production's roadmap API with no change to main; it is put back if edited out. After the create returns, the feedback stores `roadmap_id`/`roadmap_title`/`roadmap_at`/`roadmap_by` and shows On roadmap #N; the edit form shows Came from client feedback #N; both the admin log (`client-feedback-roadmap`) and the client history record it. Attachments are never copied. If the remote reply is uncertain, no link is stored. The form also offers "Also mark this feedback done" (ticked by default; applied only when the item is added, logged `client-feedback-done`), and the confirmation on the feedback offers Mark this feedback done if it is still open (Ryan: "When moving client feedback to roadmap offer to mark it done as well").
- Tests: `tests/clients-test.php` (uses `tests/client-gate-router.php` to imitate the preview's Basic auth and gate).

## Consulting calendar (roadmap #36)

Ryan: "What about just having the site have a consulting calendar for admin and one for clients and it can be subscribed to by google, outlook, apple, etc?" then "Do this and add two-way-sync to the roadmap after it's live". Subscribe-only: the site publishes iCalendar feeds. It never signs in to, reads or writes an outside calendar (two-way sync is its own roadmap item, to do after this is live).

- Files: `includes/calendar.php` (storage, validation, sources, `.ics`, feed links), `includes/calendar-view.php` (month grid, agenda list, subscribe box), `admin/calendar.php` (Consulting → Calendar, Clients permission; month view, `?client=` filter, add/edit/delete events, make or turn off the team link and any client's link), `client/calendar.php` (read-only, the client's own events, their own link), `client/feed.php` (the feed), `assets/js/calendar.js`, `tests/calendar-test.php`.
- Storage: `calendar.json` in the private data dir, locked read-modify-write. `events[]` = id, title, type (session, deadline, milestone, invoice, other), client_id (0 = no client, always team only), all_day, date or start, end_date or duration, location, notes, private, created/updated stamps, seq. `feeds[]` = id, scope (admin per team user, client per client), owner_id, token_hash, created_at, last_fetch_at.
- Time: everything is entered and shown in America/New_York. The feed carries UTC times for timed events and `VALUE=DATE` (exclusive end) for all-day ones, so there is no VTIMEZONE to get wrong. UIDs are stable (a random `cal-…@tylilo.com` stored with each manual event, `auto-<source>-<key>@tylilo.com` for automatic items) and SEQUENCE rises on each edit.
- Feed links: `https://<host>/client/feed.php?t=<48 hex>` plus a `webcal://` twin. The secret is 192 random bits, only its SHA-256 is stored, it is shown once when made, and making a new one replaces the old. Lookups use `hash_equals`; any bad, unknown or revoked token gets the same plain 404. No other credential is in the URL. It lives under `/client/` because that folder skips the preview Basic auth, which calendar apps cannot answer. Headers: `text/calendar`, `X-Robots-Tag: noindex, nofollow, noarchive`, `Cache-Control: private, max-age=300`, `Referrer-Policy: no-referrer`, ETag/304.
- Who sees what: a client feed (and the client page) holds only that client's events that are not marked team only, plus their start date. It never holds another client's data, private events, or prices. The team feed is per team member and respects permissions (inquiry reminders need `inquiries.view`). Clients may make or turn off their own link; admins may do it for any client and for themselves. Disabling a team user or removing the Clients permission makes their feed 404. Deleting a client deletes their events and link.
- Auto-populated sources (`tylilo_cal_sources()` is the list to extend): client start dates (all-day, visible to that client); an inquiry waiting for a reply (team only, last 60 days, shown only with `inquiries.view`); an open message conversation waiting for a reply (team only). The site stores no sessions, deadlines, milestones or invoices today, so the team adds those by hand with the event types. Add a new source function to `tylilo_cal_collect()` when one of those gets real data. Never put prices in an event.
- Privacy: privacy.php has a "Consulting calendar and calendar links" section (id `calendar-feeds`). Update it if events, links or sources change. Help: Calendar topic in `includes/help-content.php`.

## Phone alerts (ntfy)

- Ryan: "use ntfy and provide checkboxes for things I want to be notified about". `includes/notify.php`, admin page `/admin/notifications.php` (Site menu, every admin user). Each user ticks events (stored in private `notify.json`, keyed by admin user id); defaults: client feedback, consulting inquiries, contact messages on; client setup, update-email opt-out, game feedback, roadmap items from someone else, sign-in lockouts (owner only) off. A user only sees events their permissions allow. Saving logs `notify-settings` in Activity; the test button logs `notify-test`.
- Config: GitHub secrets `NTFY_TOPIC` (required to turn alerts on; long and random, because ntfy.sh topics are public by name), optional `NTFY_TOKEN` (Bearer, for a protected topic or self-hosted server), optional `NTFY_SERVER` (https only, default `https://ntfy.sh`). Both deploy workflows write them to private `ntfy.php` (preview data only on preview) and print only `ntfy: on`/`ntfy: off`. No topic writes an empty file, which turns alerts off. Owners get alerts on the site topic; any admin user can enter a personal topic instead.
- Content: event, a number, a business or client name where relevant, and a click link to the admin page on the same host. Never contact details, feedback or message text, or inquiry answers (privacy policy "Admin alerts"). Preview titles start with `[Preview]`.
- Sending: one JSON POST per topic (deduped), queued and sent after the response (`litespeed_finish_request`/`fastcgi_finish_request` when available), 4 s timeout, failures only `error_log` (never the token). Hooks never throw and never run inside a data lock. The actor of an admin action is not alerted about their own action. Tests set `TYLILO_NTFY_TEST_SINK` (honored only with `TYLILO_TEST_LOGIN=1`) and never call ntfy.

## Roadmap

`/admin/roadmap.php` is the shared planning list for Ryan, permitted team members, and the assistant. Access is the `roadmap` permission (Workspace group on the Users page, off by default; the owner always has it). Items have a title, notes (escaped; the admin markdown subset), area (the owner edits the list), status (`idea`, `planned`, `in_progress`, `waiting_ryan`, `done`), priority (`high`, `medium`, `low`), an optional target date (`YYYY-MM-DD`), an owner, an Up Next position (`rank`, 1 = next), a **Ready to do next** checkbox (`ready`), a **Discuss first** checkbox (`discuss_first`), a **Section** (`preview`, `prelaunch`, `live`), optional schedule fields (`schedule_kind` of `none`, `scheduled`, or `recurring`, plus an optional `schedule_date` and `schedule_note`), optional files for review (`files`), an archived flag, created/updated times (shown in ET), who changed them, and a short history. The list is grouped into three sections (Preview, Pre-Launch, and Live). An item stays in its section until Ryan (or someone with roadmap access) moves it; nothing is moved automatically when status changes. Preview holds work while the site is in preview, and done items there are that section's history. Pre-Launch holds work to finish just before launch. Live holds work for once the site is live, including scheduled or recurring tasks. The list page has section tabs, a Section field on add/edit, a Move control on each row, and a labelled Search field that finds items by words in the title or notes (every word must match; the result count is announced to screen readers, and the filter updates as you type when JavaScript is on).

There is **one list of items** (titles, status, Ready, order) in production's `roadmap.json` in the private data directory. The preview admin Roadmap page, its dashboard card, and the preview `/api/roadmap.php` read and write those live fields through `https://tylilo.com/api/roadmap.php`, server to server, with the `ROADMAP_API_TOKEN` already in preview private storage (it never reaches the browser). Preview changes keep CSRF on the preview side and are recorded on tylilo.com as `<username> (preview)` (sent in `X-Roadmap-Actor`). If tylilo.com cannot be reached, the preview shows an error and never falls back to a local copy of the item list. The preview's old `roadmap.json` is archived as `roadmap-retired-<UTC time>.json` on first use. **Do not change the live site** except the future UDLR redirect, and do not merge roadmap API work to `main` while that rule stands. Until launch, section, Discuss first, schedule, and review files are stored only on the preview, in `roadmap-local.json` (keyed by item id) and `roadmap-files/` in the preview private data directory. Existing items default to the Preview section (done items are Preview's history). Those defaults are not rewritten later. Production starts empty and the owner can add the starter list once. Every create, edit, status change, archive, reorder, ready change, section move, and delete is in the Activity log (`roadmap-create`, `roadmap-edit`, `roadmap-status`, `roadmap-archive`, `roadmap-reorder`, `roadmap-ready`, `roadmap-delete`).

When the owner is signed in, an **Add to roadmap** box appears on every PHP page (public and admin). It looks like a compact chat box in the corner. Visitors, clients, and invited members never receive its markup, CSS, or JavaScript, and a public request without a Tylilo session cookie does not start a session, so those pages stay cacheable. Arcade game folders (`/arcade/<slug>/index.html`) are static and unchanged, so they do not get the box. The box is keyboard-operable (native `<dialog>`, Escape closes it, a labelled textarea) and posts to the CSRF-protected, owner-only endpoint `/admin/roadmap-capture.php`, which creates an item in the same roadmap store (title from the text, notes tagged with the source page URL and title, area Site, status Idea). The form includes a Section choice (Preview, Pre-Launch, or Live, default Preview) and two independent checkboxes, Up next (Ready) and Up for discussion (Discuss first), both off by default, matching the roadmap page. Section and Discuss first are stored in the preview overlay until launch. After a successful save, the owner gets a visible confirmation with a link to the new item. On client pages the launcher sits in the bottom-left corner so it does not cover the messages button or the Help links in the footer.

The list shows one compact row per item (drag handle, Up Next position, title, status, priority, owner, Ready and Discuss first badges, Ready checkbox, Edit); Edit opens the full item, including a place to drop files for review. The Active view sorts by Up Next order by default. Rows reorder by dragging the handle or with the Move up and Move down buttons (keyboard and no-JavaScript friendly, announced in a live region); the order saves through the CSRF-protected `reorder` and `move` actions. New items go to the bottom. Reordering a filtered list only swaps the slots of the items shown. Only the owner and members with the `roadmap` permission can reorder or tick Ready.

### Ready to do next (rules for the assistant)

- The assistant may work on a roadmap item only when **Ready to do next** is checked, and folds it into whatever update is already happening. It must never act on the Up Next order alone: the order is planning, not permission.
- When it starts a ready item it sets the status to In progress. When the item is finished it sets Done and clears Ready.
- Merges to production still follow the usual approval rules (Ryan's OK in his own words), but Ryan ticking Ready on an item counts as his go-ahead for that item.

### Discuss first (rules for the assistant)

- When **Discuss first** is ticked, the assistant must not start building, even if **Ready to do next** is also ticked. It first looks across the existing site for where the item fits, what it could break, and whether it suits the site's goals, then discusses that with Ryan and waits for his go-ahead before building.
- After that discussion, clear **Discuss first** only when Ryan says the plan is agreed (or he clears it himself). Then, if Ready is still ticked, it may build.

### Files for review

- Admins with roadmap access can attach files to an item for review (upload, list, download, and remove). Storage is `roadmap-files/` in the private data directory, outside the web root, with directory listing denied, the same way feedback files are stored. Limits: up to 10 files per item, each no larger than the feedback cap (10 MB, or the PHP upload limit if smaller). Allowed types: PNG, JPEG, GIF, WebP, HEIC, MP4, MOV, PDF, TXT, LOG, JSON. Stored names are random; the original name is kept only for display. Files are admin-only and are deleted when the item is deleted, or when an admin removes them. Until launch, preview stores files in its own `roadmap-files/` directory and records metadata in `roadmap-local.json`. They are not written to tylilo.com. At launch they move into the live private data directory with the rest of the overlay (see below).

`/api/roadmap.php` is the assistant's JSON API over the same storage. It needs the token from the `ROADMAP_API_TOKEN` repository secret, which deploy writes to `roadmap-api.php` in private storage (production paths from `deploy.yml`, preview paths only from `deploy-preview.yml`). With no token, or one under 32 characters, every request gets 503. Send `Authorization: Bearer <token>`, or `X-Roadmap-Token: <token>` on the preview, where `Authorization` carries the site password. The compare is constant-time. Ten bad tokens from one address in 10 minutes block it for the rest of the window (429), and writes are capped at 120 per 10 minutes.

Until launch, read and write `section`, `discuss_first`, `schedule_kind`, `schedule_date`, `schedule_note`, and `files` on the **preview** API (`https://preview.tylilo.com/api/roadmap.php`, with `X-Roadmap-Token` and the preview basic auth). The live API still ignores those fields. Title, status, Ready, and order can be changed on either API.

- `GET /api/roadmap.php` lists items. Optional `view` (`active`, `done`, `archived`, `all`; default `all`), `status`, `area`, `owner`, `section` (`preview`, `prelaunch`, `live`; omit for every section), `ready=1` (only items ticked Ready to do next), `discuss_first=1` (only items ticked Discuss first), `q` (words that must appear in the title or notes), `sort` (`rank` for Up Next order, the default, so `sort=rank`; `priority`, `target`, `updated`, `created`, `title`). Items include `rank`, `ready`, `discuss_first`, `section`, `section_label`, `schedule_kind`, `schedule_date`, `schedule_note`, and `files` (metadata only: `id`, `name`, `stored`, `mime`, `size`, `uploaded_at`, `uploaded_at_et`, `uploaded_by`). `GET ?id=N` returns one item. `GET ?id=N&file=STORED` (or `file_id=`) downloads that file (attachment, token required). GET never writes: write parameters get 405.
- `POST` with a JSON object creates an item (`title` required; new items default to the Preview section). `POST` with `"id"`, or `PATCH`/`PUT ?id=N`, updates only the fields sent; `"archived": true` archives, `"ready": true|false` sets Ready to do next, `"discuss_first": true|false` sets Discuss first, `"section": "preview"|"prelaunch"|"live"` moves the item, `"schedule_kind": "none"|"scheduled"|"recurring"` with optional `"schedule_date"` and `"schedule_note"` marks a scheduled or recurring task, and `"rank": N` moves the item to Up Next position N (past the end means last; new items go to the bottom). `"if_updated_at"` refuses a stale update with 409. Do not send `files` in the JSON body; use the upload and remove actions.
- `POST` with `Content-Type: multipart/form-data`, `action=upload`, `id=N`, and `files[]` (or `file`) attaches files to that item.
- `POST {"action":"remove_file","id":N,"file":"…"}` (file id or stored name) removes one file.
- `DELETE ?id=N`, or `POST {"action":"delete","id":N}`, deletes the item and its files.
- `POST {"action":"reorder","ids":[...]}` saves a new Up Next order for those items (their slots only); `POST {"action":"areas","areas":[...]}` replaces the area list.
- Changes are recorded as `Assistant (API)` in the item and the Activity log. Do not put prices, costs, or secrets in roadmap items.

### Launch: promote the preview overlay

When preview becomes the live site (and the site is no longer in remote mode talking to a separate tylilo.com API):

1. Keep `roadmap-local.json` and `roadmap-files/` from the preview private data directory. Copy `roadmap-files/` into the live private data directory if the data directories are not already the same.
2. Run `tylilo_roadmap_promote_local()` (or simply save any roadmap item once). It copies `section`, `discuss_first`, schedule fields, and file metadata from `roadmap-local.json` into the main `roadmap.json`, keyed by item id, then archives the overlay as `roadmap-local-promoted-<UTC time>.json`.
3. After promotion, those fields live on the items themselves. Do not turn remote mode back on.
4. Do not merge a live-API-only change (such as former PR #114) just to store these fields; promotion is the path until Ryan lifts the no-live-changes rule.

## Tools (roadmap #78 admin, #80 clients)

Connected outside tools, such as Google Docs. Admin-only for now, preview-only until Ryan says otherwise. Clients get the same screens later (#80); a client must never reach `/admin/tools.php`, and nothing under `client/` or in a client menu references Tools yet.

- **Flow (same for admin and client, no shortcuts):** Tools starts empty and nothing is pre-seeded. Find a tool under "Add a tool" (search or category), Connect, Google sign-in (OAuth 2.0 code flow with PKCE, `access_type=offline`), then Choose a Doc in Google's picker. Only connected tools show. Disconnect revokes the grant at Google, deletes the stored tokens and attached Docs, and returns to the empty start.
- **One code path:** `includes/tools-page.php` (`tylilo_tools_page`) renders every screen and handles every action. `admin/tools.php` is a thin wrapper that supplies the scope (`admin:<id>`), path, CSRF and layout. The client wrapper (#80) will supply `client:<id>` and `/client/tools.php`. `tests/tools-ui-test.php` fails if the wrapper grows its own flow. Registry and storage: `includes/tools.php`. Google calls: `includes/tools-google.php`.
- **Menu:** the Tools item shows only after that person has at least one connection. Until then the way in is the Site card on admin Home ("Connect a tool") or `/admin/tools.php`.
- **Permission:** `tools` (off by default for invited members; the owner always has it).
- **Scopes:** `drive.file`, `openid`, `email` only. `drive.file` lets the site open only Docs the person picks in Google's picker. The server re-checks a picked id with Drive `files.get` and rebuilds the link from the id; it never trusts a URL or name from the browser.
- **Tokens:** AES-256-GCM, key derived from `TOOLS_ENCRYPTION_KEY` (32+ characters), with the account scope and token kind as authenticated data so a blob cannot be moved to another account. With no key nothing is stored. Changing or losing the key makes stored tokens unreadable: the person disconnects and connects again. Encryption at rest does not protect against someone who can read the whole host (the key file sits on the same host as the data); it protects the data file on its own, backups, and accidental exposure.
- **Secrets (GitHub repo secrets, entered by Ryan, never printed or committed):** `GOOGLE_OAUTH_CLIENT_ID`, `GOOGLE_OAUTH_CLIENT_SECRET`, `GOOGLE_PICKER_API_KEY`, `GOOGLE_PROJECT_NUMBER`, `TOOLS_ENCRYPTION_KEY`. The preview deploy writes `tools-google.php` and `tools-key.php` into preview data only; an unset secret is skipped, never written empty. The page names any missing secret to the owner.
- **Google Cloud setup:** enable the Google Picker API and Google Drive API. OAuth consent screen: External, Testing (Ryan as a test user), privacy policy `https://preview.tylilo.com/privacy`, scopes `.../auth/drive.file`, `openid`, `email`. OAuth client: Web application, authorized JavaScript origin `https://preview.tylilo.com`, authorized redirect URI `https://preview.tylilo.com/admin/tools.php` (later add `https://preview.tylilo.com/client/tools.php`, and for production the tylilo.com equivalents). API key: browser key restricted to HTTP referrer `https://preview.tylilo.com/*` and to the Picker API. The picker needs the project number as the App ID. Testing mode refresh tokens expire after 7 days; publishing the consent screen (verification, needed before clients use it) removes that.
- **Safari and the picker:** Google's picker runs in a docs.google.com frame, so browsers that block third-party cookies (Safari by default) get Google's own "Can't access your Google Account ... allowing cookie access" page. Nothing on our side causes it (the token, App ID, origin, developer key, user gesture, CSP, Referrer-Policy strict-origin-when-cross-origin and absence of COOP were all checked); there is no top-level picker. The Tools page therefore always offers "Other ways to attach a Doc", plain forms that need no cookies: Create a new Doc (Drive `files.create`; drive.file can open files the app created) and Add a Doc by link (checked with `files.get`; since drive.file cannot see Docs it did not pick or create, a link Google will not show is kept as "Link only, not checked by Google" with the typed title). Same code for admin and clients.
- **CSP:** Google's picker origins are allowed on the Tools page only (`includes/bootstrap-lib.php`).
- **Tests:** `php tests/tools-test.php` (registry, encryption, state), `php tests/tools-ui-test.php` (whole flow against `tests/google-mock-router.php`; nothing talks to Google). The real Google sign-in and picker can only be exercised in a browser with real credentials.
- **Privacy policy:** the Connected tools section and summary line were added Dec 4, 2026. Update them again before clients get Tools, and when a tool is added.
- #74 (connect-a-third-party idea) is folded into Tools in the notes only; future tools (#74, #72, #73) go in the registry in `includes/tools.php`.

## OTRadio

The player files in `otradio/` stay in the repo. While `TYLILO_OTRADIO_ENABLED` in `config.php` is `false`, `/otradio/` returns the site 404 page, sends `noindex`, is omitted from `sitemap.xml`, and is not linked from the footer. The script, stylesheet, and fonts under `otradio/` remain available. To publish the player again, set that flag to `true`, add `https://tylilo.com/otradio/` to `sitemap.xml`, and restore the OTRadio section on `/privacy`: on-device caption, speed, and position storage, plus catalog, audio, captions, and artwork loaded from `pub-a3eee908554d4a948d807c160caa454e.r2.dev`. Update the effective date on `/privacy` when you do. The footer link follows the flag.

## Permanent URLs

These files are linked from outside the site (for example Ryan's email signature) and must never be moved, renamed or deleted by a rebuild or redesign:

- `/resources/Tylilo-Logo/Tylilo-Logo-Small.png`: the Tylilo logo, a 192px-wide transparent PNG shown at 96x36 in Ryan's email signature.

## Pre-merge checklist

Run this before asking Ryan to merge:

1. axe or pa11y on each changed page, with no new serious issues.
2. Lighthouse accessibility and SEO on those pages.
3. Keyboard only: tab through the page, use the skip link, the theme switch, and the form.
4. Light theme and dark theme.
5. 200% zoom and a 320px-wide window, with no sideways scroll.
6. If the change affects what the site collects or loads, update `/privacy` and its effective date.

## Type scale (Nov 30, 2026)

Ryan: "the font sizes on the site seem big to me. Can we do something closer to this while providing accessability compliance?" (Capital One help center contact page) and "Yes the footer does feel big". Rules: rem only (body is `1rem`, no px font sizes), body 16px / line-height 1.6, intro text 17px, hero h1 `clamp(2rem, 1.5rem + 2vw, 2.75rem)`, section h2 `clamp(1.5rem, 1.25rem + 1vw, 1.875rem)`, nothing below 0.875rem except all-caps labels and badges at 0.8125rem. Fluid sizes always mix rem with vw so browser zoom still scales them. Footer: 14px regular-weight underlined links, 32px-tall targets, 13px labels.

## Help center

The help center is public, at `/help` (topics, live search) and `/help/<topic>` (one page per topic, one section per article). It explains the client-facing side of the site: sign-in, the account home, Messages, contact, inquiries, Feedback, privacy and accessibility, and troubleshooting. Admin-only features are left out, and so are the Arcade and UDLR (clients have no Arcade access, and UDLR is moving to its own site). Ryan (roadmap #66): "Online searchable help documents that are well categorized and indexed. They provide all information as to what's available on the client facing side of the site. The help documentation needs to be updated with each 10 updates during Preview and with each update when the site is live."

- **Content** is `includes/help-content.php`: topics with a `slug`, `summary`, and `description` (the meta description), each with articles (`id`, `title`, `summary`, `keywords`, hand-written `body`). Write plain language for clients, with no prices, no PR numbers or file names, "Tylilo, LLC" with the comma, and never the word "faceless". `tests/help-test.php` checks these rules, that every link resolves, and that the sitemap lists every topic.
- **Search** runs the same ranking on the server (`includes/help.php`, used when JavaScript is off and for `/help?q=`) and in `assets/js/help.js` (live results). Change one and change the other. A search results page is `noindex`.
- **Adding or renaming a topic:** add it to `help-content.php`, add its URL to `sitemap.xml`, and keep the 404 behavior for unknown slugs. `/help` and the topic pages are exempt from the preview Basic auth (like Privacy) so the client sign-in page can link to them, and the signed-in client gate serves them.
- **Styles** are `assets/css/help.css`, loaded only on help pages. It uses the `html.signal` variables, so light and dark and the type scale carry over.

### Refreshing the help docs (the rule)

An **update** is a PR merged into `preview` that changes the site: its code, copy, design, or behavior. Do not count a PR that only changes tests, docs, CI, or the help refresh itself.

- **During preview:** refresh the help docs once 10 updates have merged since the last refresh. Do it in its own PR, with the changes below.
- **Once the site is live:** refresh the docs with every update that changes what a client can see or use, in that same PR. At launch, change the threshold below to 1.
- **How to follow it:** run `scripts/help-refresh-check.sh`. It reads the two lines below, lists the PRs merged into `preview` after the marker, and says when a refresh is due. Any worker who merges a PR should run it afterwards and start a refresh when it says one is due.
- **A refresh** means: read the client-facing code and `includes/client-changelog.php` for what changed since the marker, edit `includes/help-content.php` to match (add, reword, or remove articles), update `TYLILO_HELP_REVIEWED` in that file, add the new URLs to `sitemap.xml`, add a line to `includes/client-changelog.php`, run `php tests/help-test.php`, and change the marker below to the number of the refresh PR (add the number in a follow-up commit once the PR is open).

Help refresh threshold: 10 updates
Help docs last refreshed: PR #111
