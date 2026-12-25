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
- Every significant site change must review and update `/privacy`, including its effective date. Do this especially when forms, cookies, storage, analytics, embeds, or third-party services change. Turning OTRadio back on is one of those changes: restore its privacy section (on-device caption, speed, and position storage, and media loaded from `pub-a3eee908554d4a948d807c160caa454e.r2.dev`) and update the effective date. The steps are in the README’s OTRadio section.

## SEO

- Each page has its own title, meta description, canonical URL, and Open Graph tags.
- Add structured data when the page is a real entity (the company on the homepage, a `WebPage` for a standalone document).
- Add every new public URL to `sitemap.xml`. Keep `robots.txt` valid, allow public pages, and point it at the sitemap.
- Keep pages fast: small CSS and images, no unused frameworks, and a stable layout so Core Web Vitals stay healthy.
- Follow current indexing guidance from Google, Bing, DuckDuckGo, and Brave: crawlable HTML, unique titles and descriptions, accurate canonicals, and no doorway or hidden-text tricks.

## Arcade

UDLR games now live on udlr.games. Keep every 301 in `.htaccess`, `router.php`, and `arcade/crash-cars/.htaccess`: `/arcade/` and the live games go to `https://udlr.games/`, Alpha games and `early.php` go to `https://udlr.games/alpha/`, `/arcade/migrate/` goes to `https://udlr.games/`, `/admin/ideas.php` goes to `https://udlr.games/admin/ideas/`, and `/admin/feedback.php` goes to `https://udlr.games/admin/feedback/`. Do not remove those redirects.

The retired tylilo.com scores API, migrate page, idea and feedback file helpers, and leftover ideas/feedback pages are gone from this repo. Older scores, idea images, feedback attachments, and admin records may still sit in private HostM storage (`tylilo-data/` or `data/`, plus `idea-images/` and `feedback-files/`). The FTP deploy excludes `data/`, `feedback-files/`, `idea-images/`, `admin.sqlite`, and `admin.json`, and it does not wipe unrelated files already on the server. Cleaning leftover UDLR data on HostM is a separate step.

The homepage still links to `/arcade/` from the tile between About and Contact. The footer does too. Those links follow the 301.

## Roadmap

`/admin/roadmap.php` is the shared planning list for Ryan, permitted team members, and the assistant. Access is the `roadmap` permission (Workspace group on the Users page, off by default; the owner always has it). Items have a title, notes (escaped; the admin markdown subset), area (the owner edits the list), status (`idea`, `planned`, `in_progress`, `waiting_ryan`, `done`), priority (`high`, `medium`, `low`), an optional target date (`YYYY-MM-DD`), an owner, an Up Next position (`rank`, 1 = next), a **Ready to do next** checkbox (`ready`), an archived flag, created/updated times (shown in ET), who changed them, and a short history. There is **one roadmap**: production's `roadmap.json` in the private data directory. The preview admin Roadmap page, its dashboard card, and the preview `/api/roadmap.php` read and write that live list through `https://tylilo.com/api/roadmap.php`, server to server, with the `ROADMAP_API_TOKEN` already in preview private storage (it never reaches the browser). Preview changes keep CSRF on the preview side and are recorded on tylilo.com as `<username> (preview)` (sent in `X-Roadmap-Actor`). If tylilo.com cannot be reached, the preview shows an error and never falls back to local data. The preview's old `roadmap.json` is archived as `roadmap-retired-<UTC time>.json` on first use. So reading the roadmap from either site gives the same items, including Ready ticks. Production starts empty and the owner can add the starter list once. Every create, edit, status change, archive, reorder, ready change, and delete is in the Activity log (`roadmap-create`, `roadmap-edit`, `roadmap-status`, `roadmap-archive`, `roadmap-reorder`, `roadmap-ready`, `roadmap-delete`).

The list shows one compact row per item (drag handle, Up Next position, title, status, priority, owner, Ready checkbox, Edit); Edit opens the full item. The Active view sorts by Up Next order by default. Rows reorder by dragging the handle or with the Move up and Move down buttons (keyboard and no-JavaScript friendly, announced in a live region); the order saves through the CSRF-protected `reorder` and `move` actions. New items go to the bottom. Reordering a filtered list only swaps the slots of the items shown. Only the owner and members with the `roadmap` permission can reorder or tick Ready.

### Ready to do next (rules for the assistant)

- The assistant may work on a roadmap item only when **Ready to do next** is checked, and folds it into whatever update is already happening. It must never act on the Up Next order alone: the order is planning, not permission.
- When it starts a ready item it sets the status to In progress. When the item is finished it sets Done and clears Ready.
- Merges to production still follow the usual approval rules (Ryan's OK in his own words), but Ryan ticking Ready on an item counts as his go-ahead for that item.

`/api/roadmap.php` is the assistant's JSON API over the same storage. It needs the token from the `ROADMAP_API_TOKEN` repository secret, which deploy writes to `roadmap-api.php` in private storage (production paths from `deploy.yml`, preview paths only from `deploy-preview.yml`). With no token, or one under 32 characters, every request gets 503. Send `Authorization: Bearer <token>`, or `X-Roadmap-Token: <token>` on the preview, where `Authorization` carries the site password. The compare is constant-time. Ten bad tokens from one address in 10 minutes block it for the rest of the window (429), and writes are capped at 120 per 10 minutes.

- `GET /api/roadmap.php` lists items. Optional `view` (`active`, `done`, `archived`, `all`; default `all`), `status`, `area`, `owner`, `ready=1` (only items ticked Ready to do next), `sort` (`rank` for Up Next order, the default, so `sort=rank`; `priority`, `target`, `updated`, `created`, `title`). Items include `rank` and `ready`. `GET ?id=N` returns one item. GET never writes: write parameters get 405.
- `POST` with a JSON object creates an item (`title` required). `POST` with `"id"`, or `PATCH`/`PUT ?id=N`, updates only the fields sent; `"archived": true` archives, `"ready": true|false` sets Ready to do next, and `"rank": N` moves the item to Up Next position N (past the end means last; new items go to the bottom). `"if_updated_at"` refuses a stale update with 409.
- `DELETE ?id=N`, or `POST {"action":"delete","id":N}`, deletes.
- `POST {"action":"reorder","ids":[...]}` saves a new Up Next order for those items (their slots only); `POST {"action":"areas","areas":[...]}` replaces the area list.
- Changes are recorded as `Assistant (API)` in the item and the Activity log. Do not put prices, costs, or secrets in roadmap items.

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
