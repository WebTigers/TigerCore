# Changelog

All notable changes to **Tiger Core** (`webtigers/tiger-core`). Format follows
[Keep a Changelog](https://keepachangelog.com/); this project uses [SemVer](https://semver.org/)
— while `0.x`, the public API (`@api`) may still shift between minor versions.

## [Unreleased]

## [1.88.1] — 2026-12-31

### Fixed — the article editor's Post settings save
- The blog editor's **Post settings** drawer sat outside the editor's form, so none of its fields were sent on
  save: status, publish date, language, categories, tags, excerpt, comments, SEO title, meta description,
  canonical and slug. Publishing didn't stick, and each save blanked the excerpt and SEO fields. The drawer is
  now inside the form, and a test checks that every field the editor renders submits with it.

## [1.88.0] — 2026-12-30

### Added — a "PHP limits" dashboard card on every site (TIGER-586)
- The admin dashboard lists the PHP limits a site owner can adjust: largest file and request, memory, script and
  input time, form fields, files per request. Low values are flagged, with how to raise them on this site (the
  control panel's PHP configuration on TigerHosting, else php.ini / `.user.ini`).
- `system/overview/get` returns the same numbers as `environment`, and `/api/guide` tells agents to check it
  before an upload or a module install. New `@api` class `Tiger_Environment`.

### Fixed — an upload that is too large says so
- A request over `post_max_size`, which PHP discards before Tiger sees it, used to come back as "No module was
  specified". It now names the upload's size, the site's limit and how to raise it
  (`data.reason = request_too_large`).
- A file over `upload_max_filesize` (modules, media, agent files, avatars, org logos, backup restore) reports
  the site's limit and how to raise it, instead of a bare "upload failed".
- Modules › Add refuses a zip over the site's limit before sending it, with the same message (#468).

## [1.87.1] — 2026-12-28

### Fixed — a failed module install says why
- Installing a module or theme (upload, repo URL, or licensed) no longer answers every failure with "Install
  failed — please try again." It shows the installer's reason — e.g. *Install failed: Package has no valid
  module.json or theme.json at its root.* — and logs `module.install.failed` with the source and reason. An
  unexpected PHP error gets a generic message pointing at the system log, so no internals reach the screen (#466).

### Docs — the package layout the installer accepts
- MODULE_VENDORS.md §0 (modules and themes alike): the manifest sits at the ZIP root or in a folder directly
  under it; the module installs at `application/modules/<slug>`, and a theme's slug is `theme-` + its bare
  `key`; only `assets/` is published, with the URL to link each kind of file. THEMES.md §8 points to it.

## [1.87.0] — 2026-12-18

### Added — TigerPASS from the command line
- `Tiger_License_Pass::activate()` and `Tiger_License_Pass::install()`: activate a TigerPASS key and install a
  TigerPASS module under it, as library calls. "Activate TigerPASS" in the Module Manager now runs `activate()`,
  so the screen and the CLI behave the same. A caller that got the key from another authority (a hosting control
  plane setting up a customer's site) names that authority and the site; both are kept with the key.
- `tiger pass:activate` reads the key from STDIN (never the command line) and takes `--domain=`, `--authority=`
  and `--public_key=`. `tiger pass:install <slug>...` installs TigerPASS modules in the order given (TIGER-584).

## [1.86.0] — 2026-12-18

### Added — pasted embed lines survive the page builder
- `Tiger_Cms_Renderer::registerEmbed()`: a module registers the third-party `<script src>` line an author copies
  from another service (Slider Revolution Anywhere, …) and the shortcode it stands for. The builder drops every
  `<script>` because it is a safe format, so a pasted embed line used to disappear without a word; now it becomes
  the shortcode — on paste, in the browser, and again on save for any client posting the raw line. A script no
  rule claims is still stripped.

### Changed
- The builder's `saveDesign` and `saveBlock` post their markup through the `*_b64` shim, like the page editor,
  so a WAF in front of `/api` doesn't refuse a design.

## [1.85.0] — 2026-12-17

### Added — a "Filter menu" box in the admin sidebar
- Type to narrow the admin menu, sublinks included: a parent that matches shows all its sublinks, otherwise
  a parent shows (opened) with only its matching ones — "payment" gives Billing › Payments. Matches are
  highlighted, case- and accent-insensitive. Escape or the clear button puts the menu back exactly as it was;
  Enter opens the first match and the arrow keys walk the results. Client-side only, no request. Drag-to-reorder
  pauses while a filter is active.

## [1.84.0] — 2026-12-17

### Added — a TigerHosting card on every install's dashboard
- `System_Widget_Hosting` (id `hosting.account`, admins only). A site hosted on TigerHosting links to its
  control panel; any other site gets "No hosting yet?" and a link to the hosting plans. On the TigerHosting
  control plane the hosting module's own customer card keeps the id.

### Fixed
- The dashboard repacks when a widget changes height on its own. A grown card (the registration error, say)
  no longer overlaps the card below it.
- Site registration always failed with "The Tiger network is unreachable": the registry's firewall refuses a
  request with no User-Agent, and the call sent none. It now identifies itself as `Tiger_Register/<version>`.

## [1.83.1] — 2026-12-16

### Fixed — agents could not find the ready-made public forms (TIGER-583)
- `mailform` and `newsletter` now carry a `module.json` description, so CAPABILITIES.md lists them as the
  ready-made **contact form** and **email signup / subscribe form**, under the words an agent searches for.
- AGENTS.md's reference-consumer table no longer sends a contact or signup form to `modules/signup` to be
  built from scratch: it names `[mailform]` / `[newsletter_form]` and their guest endpoints first.

## [1.83.0] — 2026-12-16

### Added — a contact form (TIGER-583)
- **New core module `mailform`**: a public contact form. **`mailform/mailform/send`** (guest) stores the message,
  then emails it to the site owner with the visitor as Reply-To. The recipient is a per-site setting
  (`tiger.mailform.recipient`, `saveSettings` / `getSettings`), never a form field — no posted value can choose,
  add to or copy the recipient, and name/subject are collapsed to one line before reaching a header.
- Never a silent failure: no recipient → `send` refuses and the `[mailform]` shortcode draws nothing; a failed
  send → `result=0` and the stored message is marked *Not emailed*.
- Anti-bot like newsletter/comment: honeypot `_hp` (accepted and dropped), too-fast `_t`, a per-address rate
  limit, and the reCAPTCHA form element.
- "Also subscribe me" (`subscribe=1`) hands the address to the newsletter's double opt-in.
- **Admin › Contact Form**: the recipient setting and an inbox (expand a message, reply, mark handled, delete),
  with a sidebar badge for new messages. Migration **0070** (`mailform_message`). Six locales.
- **`Newsletter_Service_Optin`**: the newsletter's store-pending-and-email step, now shared by its own
  `subscribe` and by mailform (in-process only, not an `/api` operation). Subscribe behaves as before.
- The MCP scope picker offers `newsletter` and `mailform`.

### Docs
- `/api/guide` gains **"Public forms"** naming both forms, their calls and fields — agents searching
  `/api/openapi` for "form" or "contact" found neither.

## [1.82.0] — 2026-12-16

### Added — moving files between folders (TIGER-581)
- **`media/media/move`** (`media_ids[]`, `folder`): move up to 500 items to a folder, all or nothing.
- **`media/media/moveFolder`** (`from`, `to`): move or rename a folder with every folder beneath it; `to=''`
  lifts its contents to the root. Destinations are validated before anything changes.
- `Tiger_Model_Media::moveItems` / `folderTree`; `Media_Form_Move` / `Media_Form_MoveFolder` (media write CSRF).
- **Media Library screen:** a folder filter and breadcrumb, checkboxes on rows and tiles, **Move to…** and
  **Rename folder**, a Folder field in the Edit modal, and uploads go into the folder being viewed. A move only
  relabels the item; its file and URL never change.

## [1.81.0] — 2026-12-16

### Added — library folders and unpacking a zip (TIGER-581)
- **`media.folder`** (migration 0069): every media item has a library folder (`assets/img`; `''` = the root, where
  every existing item stays). A column, not a table — folders are the paths rows carry.
  `Tiger_Model_Media::normalizeFolder` / `joinFolder` / `folders`.
- `upload` and `fetchUrl` take `folder`; `update` takes `folder` to move an item; `datatable` filters by `folder`
  (`/` = the root) and returns `data.folders` (each folder with its item count).
- **Unpack a zip into the library:** `upload` with `expand=1`, or `fetchUrl` with `expand=1` and one `url`. Each
  file goes through the normal pipeline into `<folder>/<its folder in the zip>`; the reply maps each path in the
  zip to the item it became. **`Tiger_Media_Zip`** streams each entry into a temp file (never extracts by path),
  skips hidden files and `__MACOSX/`, doesn't unpack nested zips, and caps file count (`media.zip.max_entries`,
  1000), total size (`media.zip.max_bytes`, 1 GiB) and each file (`media.max_upload`) while streaming.

### Changed
- `media/media/upload` validates the new `Media_Form_Upload`, so a session caller sends the media write `_csrf`
  token like every other media write (a Bearer caller is unaffected). The Library and the media picker send it.

## [1.80.0] — 2026-12-16

### Added — getting files in without a file upload (TIGER-579)
- **`media/media/fetchUrl`** (admin, same ACL as upload): the server downloads `url` — or `urls[]`, up to 10 — into
  the media library through the same pipeline as `upload` (size cap, type allow-list, MIME sniff, scanning, the
  org's storage key, variants) and returns the same `media` item. For an agent in a browser or on a Bearer token,
  which can't send a multipart file. Retry-safe: the same bytes already in the org's library come back with
  `existing: true`. A URL with no allowed extension is named by its sniffed type. CSRF via the new
  `Media_Form_Fetch` (the media write salt).
- **`Tiger_Media_Fetch`** — the guarded downloader: http/https on ports 80/443 only; every resolved address must be
  public (loopback, private, link-local and the cloud metadata service, CGNAT, unique-local, and IPv4 inside a
  mapped/NAT64 IPv6 address are refused); the connection is pinned to the checked address; redirects re-checked
  each hop, at most 5; the size cap enforced on `Content-Length` and while streaming; connect and total timeouts.
- `/api/guide` and MEDIA.md describe the URL path for images.

### Changed
- `Media_Service_Media::upload` now runs through the shared `_ingest()` store pipeline. No behaviour change.

## [1.79.1] — 2026-12-15

### Fixed
- `tiger/csrf/get` answered "not required" for a method that validates a form but doesn't name it with
  `@apiRequest` (found on dev: `desk/portal/submit`). It now answers `required: null`, `reason: undeclared`;
  `none`/`datatable` methods answer `required: false`, `reason: no_form`. New
  `Tiger_OpenApi_Generator::requestDeclaration()` (TIGER-580).
- Two core calls declared `@apiRequest none` but check a form's token (`profile/sms/remove`, `system/sites/checkSeats`),
  so `tiger/csrf/get` would have said no token was needed.

### Added
- **`@apiCsrf <FormClass>`** docblock tag: the form whose `_csrf` a call checks when that isn't its `@apiRequest`
  form (a token-only call). Read by `tiger/csrf/get` through the new `Tiger_OpenApi_Generator::csrfForm()`; not part
  of the body schema. A unit test now fails when a core method validates a form it doesn't name.

## [1.79.0] — 2026-12-15

### Added — orienting an agent (TIGER-578, TIGER-580)
- **`system/overview/get`** (admin+, read-only) — the first call for an agent on a site it doesn't know: site name
  and host, Tiger version, active theme, locales, page/menu/media counts in the caller's org scope, and whether MCP
  and the in-app agent are on. Modules add sections through the new **`Tiger_Overview`** registry; ComingSoon 1.5.0
  adds `holding_page`, so the overview says whether visitors see the site or the holding page. New model finders
  `Tiger_Model_Page::countByStatus()`, `Tiger_Model_Menu::countLive()`, `Tiger_Model_Media::countByKind()`.
- **`tiger/csrf/get`** with `operation=<module/service/method>` — returns the `_csrf` token of the form that
  operation validates (its `@apiRequest`), armed in the session as rendering the form would. Only for an operation
  the caller may call; a Bearer caller is told none is needed. New `Tiger_OpenApi_Generator::requestForm()`.
- `/api/guide` says to call the overview first, and explains CSRF tokens accurately: one per form, **reusable**
  until it times out — not single-use.

### Changed
- **A refused CSRF token says which problem it was.** The session held no token for that form (`core.api.error.csrf`,
  as before) or the caller sent a different form's token (new `core.api.error.csrf_mismatch` — it used to say
  "expired" too). The response carries `data.csrf` = `{reason: missing|mismatch, form, get}` so an agent knows where
  to get the right token.

## [1.78.1] — 2026-12-14

### Fixed
- The start skill's description no longer repeats "install before working" in `/llms.txt` and `/api/guide` §0 (TIGER-576).

## [1.78.0] — 2026-12-14

### Fixed — agent cold start (TIGER-576)
- **`/robots.txt` now allows `/api/guide`, `/api/openapi` and `/api/docs`** ahead of `Disallow: /api`. `/llms.txt`
  sends agents to those three, and an agent that honours robots.txt was declining all of them. Allowing them
  grants nothing: each endpoint keeps its own sign-in check. New config `tiger.seo.robots.allow[]` (empty = none).

### Added
- **A skill to install first.** `core/docs/agent-docs.json` names a `start_skill` (`tiger-authoring` in
  WebTigers/Skills). `/api/guide` opens with a new §0 telling an agent that can install Agent Skills to install it;
  `/llms.txt`, `/api/docs` (`start_skill`), `/.well-known/api-catalog` and the MCP `initialize` instructions name it too.
  New `Tiger_Api_Docs::startSkill()` and `startSkillMarkdown()`.

## [1.77.0] — 2026-12-14

### Added — how Tiger is built, for agents (TIGER-575)
- **`GET /api/docs`** — a JSON index of the platform docs (AGENTS, ARCHITECTURE, CAPABILITIES, WEBSERVICES …),
  each active module's AGENTS.md, the reading order, Tiger's docs sites and every public WebTigers GitHub repo.
  **`GET /api/docs/<NAME>.md`** serves one doc as markdown. Same gate as `/api/openapi`: any signed-in caller;
  a guest only with `tiger.api.discovery`. Only docs listed in `core/docs/agent-docs.json` are served.
- `/api/guide` gains §6 "How Tiger is built" (reading order, local and GitHub links at this release's tag) and
  §7 "Tiger on the web". `/.well-known/api-catalog`, the OpenAPI `externalDocs`, `/llms.txt` and the MCP
  `initialize` instructions point at them too.
- New `@api` class `Tiger_Api_Docs`.

## [1.76.0] — 2026-12-14

### Added — API discovery for agents (TIGER-574)
- `GET /api/openapi` for any signed-in caller (session or Bearer), clipped to that caller's role; each operation
  carries `x-tiger-message` and `x-tiger-read-only`. `GET /api/guide`, `GET /.well-known/api-catalog` (RFC 9727),
  RFC 8631 `<head>` links on admin pages, an `## API` section in `/llms.txt`, and error hints (`data.catalog`,
  `data.available`) on an empty or wrong `/api` call.

### Security
- With `tiger.api.discovery` on, `/api/openapi` listed every operation to guests; a guest now sees only what a guest
  may call.

## [1.75.0] — 2026-12-14

### Added — set-password prompt (TIGER-573)
- A signed-in user with no password sees a card on admin pages asking them to set one ("Not now" holds for the
  browser session). Users whose password belongs to an external credential provider are never prompted.

## [1.74.0] — 2026-12-13

### Added — the route manager (`/admin/routes`, TIGER-569)
- One list of every URL the site answers to: named routes (platform, core/app `routes.ini`, module `routes.ini`,
  module code), pretty aliases, every controller page the default route reaches, every public content page from
  the sitemap registry, and the CMS fallback — each with its source and, for named routes, its match order.
  Filter by source, search by path (a typed leading slash matches; paths that start with the search come first).
- **Test a URL** — which route answers a path and what it opens, without changing anything.
- **Add a route** (admin+) — a path pointed at a controller action. It only answers a URL no existing page
  handles, so it can't take over a page. Remove it from its row.
- **Override a shipped route** (superadmin+) — new path, new target, priority, or off — and **Revert** it.
  Stored in the global config tier (`tiger.routing.route.<name>.*` / `tiger.routing.override.<name>.*`); a value
  set back to what shipped is cleared, never pinned.
- **A switch on every route** that can change: an admin switches the routes added here, a superadmin also
  switches shipped ones. The first thing to reach for when a route breaks something.
- **Guardrails** — the platform's own routes and anything under `/api`, `/auth`, `/admin`, `/login`, `/logout`
  are locked; a new path can't start with a variable or `*`; a target must be a real controller action; every
  write can be previewed for clashing routes and is logged. **Recovery:** `tiger.routing.db = 0` in `local.ini`
  (file tier only) ignores every route saved from the screen.
- New `@api` classes: `Tiger_Routing_Table`; `Tiger_Model_Config::iniValue()` reads the file tier alone.

## [1.73.0] — 2026-11-25

### Added — analytics dashboard remembers its view; one day charts by hour
- The range and filters are remembered per browser (localStorage), so the dashboard opens the way it was left.
  A drilled day isn't remembered; a remembered choice the provider can't honour falls back quietly.
- A one-day window (Today, Yesterday, a custom single day, or a day clicked on the chart) charts by hour with
  Matomo (`VisitTime.getVisitInformationPerServerTime`, site timezone; today stops at the current hour). Matomo
  keeps no per-hour page views, so the second line reads **Actions** in that view. The report carries
  `granularity: day|hour`.
- A chart with one or two points shows its dots instead of an empty line.

## [1.72.2] — 2026-11-24

### Fixed — analytics dashboard polish (found driving it on prod)
- The date-range picker showed "Today" while the dashboard showed the last 28 days: PHP turned the numeric preset
  keys into integers, so the default was never marked selected.
- The first load waited for the filter options before asking for the report; both now go out together (~1s faster).
- The summary line now states the window's dates.

## [1.72.1] — 2026-11-24

### Fixed — the analytics device filter listed choices that couldn't filter
- Matomo returns every device type it knows, with zero visits too, and multi-word types come back form-encoded
  (`car+browser`), which the filter then refused. Choices are now decoded and limited to what the window actually
  has, for devices, countries and campaigns alike. Found by running 1.72.0 read-only against prod's Matomo.

## [1.72.0] — 2026-11-24

### Added — analytics dashboard: date ranges, filters and drill-downs
- **Date ranges:** Today, Yesterday, Last 7 / 28 / 90 days, This month, Last month, This year, Last 12 months, or a
  custom start–end. The report takes `start`/`end` (clamped to today, swapped if reversed, at most two years).
- **Filters** for the whole dashboard (tiles, chart, tables): campaign, channel (direct, search, websites, social,
  campaigns), device and country. On Matomo they become one ANDed segment; every value is checked and URL-encoded,
  so a filter value can never add a clause of its own.
- **Drill-downs:** a campaign → its keywords (for the Facebook-group links: which group), a channel → its sources,
  a top page → its daily views and the channels its visitors came from, a day on the chart → the dashboard for that
  day. A campaign or channel drill can become a filter with "Show only this".
- New `Analytics_Service_Reports::breakdown` and `::options`; `report` takes `start`, `end` and the filters. The
  Matomo report also returns `channels` and `campaigns`, and top pages carry their `url`.
- Providers declare what they can do (`capabilities()`), and the dashboard hides what a provider can't: Google
  Analytics keeps its rolling-day presets; custom dates, filters and drill-downs show only where supported.

## [1.71.0] — 2026-11-24

### Added — a site-wide default colour mode
- `tiger.ui.mode` (`browser` | `light` | `dark`, default `browser`) sets what a visitor sees before they pick a mode
  with the switcher. Their own choice (the `tiger_theme` cookie) still wins. Unset or unknown is `browser`, so
  existing sites look the same.
- `Tiger_Theme::defaultMode()` and `::modePreference()` are the one place the mode is decided: the PUMA public,
  admin and auth layouts and the theme switcher read them, and `<html data-tiger-mode>` hands the default to
  `theme-init.js` / `tiger.prefs.js` for the first paint.
- The key sits under `tiger.ui`, not `tiger.theme`, which must stay a scalar (the active theme's key).

## [1.70.0] — 2026-11-24

### Added — add and edit users in a modal, with their org memberships
- The Users list's **Add user** button and each row's edit button open one tabbed modal: **Details** (email,
  username, language, time zone), **Sign-in & status** (status, password, a **Deleted** switch) and
  **Memberships** (every org the user belongs to, with a role each; add an org, change a role, remove one).
  The separate `/access/user/edit` page is retired; its URL redirects to the list and opens the modal.
- An admin could create a user but not place them in an org, so the account belonged to no org and held no role.
  `Access_Service_User::save` now takes `memberships` (`[{org_id, role}]`) and writes the user and the
  memberships in one transaction. A new user must start in at least one org.
- A role is grantable only by someone who may manage that tier (`Tiger_Access_ManageRole`), so an admin can't
  hand out `superadmin`. The modal offers only grantable roles (`options`); the org picker searches the orgs
  the caller can see (`orgSearch`). `get` returns one user, deleted or not, with their memberships.
- Leave the password blank when adding a user and they're emailed a link to choose their own
  (`Tiger_Service_Authentication::sendWelcome`, a 72-hour link through the existing reset screen).
- The status filter gains **Deleted**, so a soft-deleted user can be opened and restored with the switch.
  A deleted user still holds their email and username; adding a new user with either says to restore instead.

### Changed
- An edit that doesn't send `memberships` (an API caller changing just an email) leaves them as they are.
- An admin can't delete or suspend themselves, or change their own memberships, from the modal.
- `Tiger_Model_OrgUser::assign()` reactivates a removed membership instead of inserting a second row:
  `org_user`'s unique key also covers soft-deleted rows.

## [1.69.2] — 2026-11-22

### Fixed — the agent side panel and the schedule control duplicated `id="_csrf"` too
- The same defect 1.69.1 fixed for the sidebar: both render their own CSRF token, and every `Tiger_Form` token
  renders as `id="_csrf"`, so on a page with a form of its own the id repeated.
- The agent panel's token is now `id="tiger-agent-csrf"` (one per page). The schedule control can appear several
  times on a page, so each render gets a unique `id="tiger-schedule-csrf-<random>"`. `tiger.agent.js` and
  `tiger.schedule.js` read their token by name inside their own container, so nothing that uses them changes.

## [1.69.1] — 2026-11-22

### Fixed — the admin sidebar duplicated the page form's `id="_csrf"`
- Since 1.63.0 (TIGER-528) the admin side navigation carries its own CSRF token for saving the menu order. Every
  `Tiger_Form` token renders as `id="_csrf"`, so any admin page with a form of its own (the CMS page editor, for
  one) had two elements with that id — invalid HTML, and a trap for a script that looks the token up by id.
- The sidebar's token now renders as `id="tiger-nav-csrf"`. `tiger.admin-nav.js` already finds it by name inside
  `.tiger-nav-wrap`, so nothing that reads it changes.

## [1.69.0] — 2026-11-19

### Fixed — MCP `tools/list` advertised calls the token can't make (TIGER-498)
- A read-only MCP token listed every write tool (`blog__post__save`, `blog__post__delete` …) and only learned
  "This token is read-only." when it called one. TIGERMCP §4 promises discovery == authorization.
- The MCP controller now decides a token's policy — module scope, read-only, the resource fence, and the agent
  Scout/Forge gate — in ONE method (`_tokenDeny`), used by both `tools/call` (refuse) and `tools/list` (don't
  list). `Tiger_Mcp_Server::handle()` takes an optional `$permits` filter for that.

### Fixed — two-word services were missing from the agent/MCP catalog and unreachable by their API name (TIGER-531)
- `Profile_Service_OrgAddress`, `OrgContact` and `OrgLogo` never appeared as MCP tools: the catalog, `/api` and
  the agent Forge rebuilt the class as `ucfirst($service)`, so `orgaddress` became `Profile_Service_Orgaddress`,
  an ACL resource that doesn't exist (and a file a case-sensitive filesystem doesn't have).
- New `Tiger_Service_Locator::className($module, $service)` returns the real class: the `ucfirst` name when it is
  the declared class (no file scan), else the class declared by the module's own `services/` file whose name
  matches case-insensitively. It never looks outside that one module.

## [1.68.2] — 2026-11-18

### Fixed — a string missing in the active language showed as its raw key (TIGER-539)
- The translator now falls back to the default language (English) for any key the active language lacks, using
  Zend_Translate's `route` option, before it gives up and returns the key. A partially translated language reads in
  English where it has no string, instead of showing `module.some.key`.
- Found on the Quenya joke locale, which ships strings only for the home page view: every other screen a visitor or
  admin opened in `qya` was raw keys. Quenya and Klingon still render their home page; everything else reads in English.
- Needs TigerZF 1.32.3: ZF1 cut any 3-letter language with no region (`tlh`, `qya`) to `''` during lookup, which lost
  its fallback route.

## [1.68.1] — 2026-11-17

### Fixed — an update switched deactivated modules back on
- Updating a module (the Module Manager, or the unattended auto-update pass) recorded it with `active = 1`, so a
  module the admin had deactivated came back on with its next update. Found when an auto-update re-activated a
  deactivated ComingSoon and walled a whole site. `Tiger_Module_Installer` now marks an update `keep_active`, and
  `Tiger_Model_Module::install()` keeps the module's on/off state for it. A first install, or an explicit reinstall,
  still activates.

## [1.68.0] — 2026-11-17

### Added — modules can't install colliding database tables (TIGER-444)
- **`Tiger_Module_TableGuard`**, run by the installer on the staged package BEFORE anything is placed, refuses with a
  named reason instead of a raw SQL failure halfway through a migration:
  - **`E_TABLE_COLLISION`** — a table one of the module's pending migrations would create already exists (core, the
    app, or another module). Every module, first-party included. Migrations the ledger already applied are skipped,
    so an update re-shipping them is fine.
  - **`E_TABLE_PREFIX`** — a third-party module must declare a **branded** table prefix in `configs/module.ini`
    (`tables.prefix = "paysoft_"`): well-formed, not generic or reserved (`user_`, `mail_`, `tiger_`…), not
    overlapping another installed module's prefix, and used by every table its migrations create. The platform's
    first-party modules keep plain names, as core does.
  - Table names are read from the migration files as text; nothing runs until the checks pass.
- **`MODULE_VENDORS.md`** — the vendor rulebook: branded prefixes, multi-tenant awareness (even on a single-tenant
  install), and the review checklist. Linked from AGENTS.md and SELLING.md.

## [1.67.0] — 2026-11-17

### Added — "Update now" for theme content (TIGER-455)
- Theme content published to the remote source reached a server only on the 15-minute `theme.content_fetch` tick,
  so a just-published edit looked broken for up to a quarter hour. **Settings → Theme content** (`/system/themecontent`)
  shows what this server holds — the source, the manifest's publish stamp, when it was last fetched, the file count,
  any last error — and an **Update now** button that runs the same fetch on this server immediately, reporting files
  checked / updated / removed and the publish stamp (an optional "re-download every file"). Listed in Settings only
  where a remote source is configured; with none, the screen says so and the button is disabled.
- `System_Service_Themecontent` (`status`, `fetch`), admin+, one ACL rule per method; `fetch` validates
  `System_Form_ThemeContent` (CSRF). The screen renders status from the LOCAL manifest — a page render never fetches.
- **`tiger theme:content-fetch [--force]`** — the same fetch from the CLI, so a deploy or firstboot serves current
  theme content on its first request instead of its first tick.

## [1.66.1] — 2026-11-17

### Changed — loading a skill no longer pulls every bundled file into context (TIGER-532)
- Verified on a real install, `read.skill` on ui-ux-pro-max returned ~117KB (≈30k tokens of the org's own budget)
  because the skill ships its CSV dataset. A load now returns the `SKILL.md` plus a **list** of the files the
  skill ships (path + size); the agent reads one file only when the SKILL.md points to it, with the same call plus
  `file` (`read.skill {skill, file}` in-app, `agent__skills__load {skill, file}` over MCP). A file must be in that
  list exactly, so a path can't leave the skill's folder.

## [1.66.0] — 2026-11-17

### Added — installed skills now reach both agents (TIGER-532)
- **The progressive-disclosure loader, for real.** TIGERSKILLS.md said it had shipped; nothing read the active
  skills into any agent. Now one function serves both: `Tiger_Agent_Skills::menu()` (the org's active skills, one
  line each) and `load($key)` (that skill's `SKILL.md` plus the files it ships, as text).
  - **In-app agent:** a `SKILLS` block in the system prompt + a new Scout read, `read.skill`.
  - **MCP:** the menu is appended to the `initialize` instructions, and `agent__skills__load {skill}` loads one
    (listed only when the org has active skills, keys as an enum, read-only).
- **Know-how, not capability:** any role may load a skill, and over MCP it needs no `agent` token scope (a
  read-only token may use it). Whatever a skill asks for still runs through the caller's own ACL.
- **Only installed AND active skills** appear or load; anything else is refused. Bundled files come back as text
  — nothing in the loader includes, evaluates or executes a file — and binary files are skipped.

### Changed
- **The active-skills list is per organization** (Beau's call): each org curates which installed skills its agents
  use; an org that never chose inherits the install-wide list, and one that switched everything off gets none.
  `active()`/`isActive()`/`setActive()` take an optional org; the Skills admin toggles the admin's own org.
  Installing stays install-wide.

### Fixed
- Over MCP, every `agent__*` tool was routed to the Scout/Forge runner, so the real `/api` ops on the agent module
  (`agent__skills__installed`, …) were listed for an agent-scoped admin token but refused as "unknown agent tool".
  Only Scout/Forge take that path now.

## [1.65.2] — 2026-11-17

### Fixed — the `/cms` page scrolled sideways on a phone
- The hero badge ("Tiger CMS · the modern WordPress alternative") is a Bootstrap `.badge`, which never
  wraps, and it carried an inline `font-size:1.6em` — so on a 390px screen it was ~730px wide and the
  whole page scrolled horizontally. It now wraps (`text-wrap`) and takes its size from `fs-5` instead of
  an inline style.

## [1.65.1] — 2026-11-17

### Fixed — the TigerPASS key never handed back to the site that bought it (TIGER-524)
- The Module Manager's **Get My Key** opened the checkout as a plain new tab with `rel="noopener"` and no
  product, so the checkout had no `window.opener` to post the key to and the buyer had to copy and paste it.
  It now opens the checkout as a popup that keeps the opener, with `?product=tigerpass&origin=<site>`, and
  listens for `{tiger_license_key}` from the checkout's own origin only (MARKETPLACE.md §6); the key fills in
  and activates exactly as if pasted. A blocked popup falls back to the link; pasting still works.

## [1.65.0] — 2026-11-17

### Added (TIGER-525)
- **Server-side analytics events — `Tiger_Analytics::track($orgId, $name, $params)`.** The analytics registry
  could only report; it can now send. Every provider that implements the new optional
  `Tiger_Analytics_Tracker_Interface` and can track the org receives the event: **GA4** via the Measurement
  Protocol (the measurement id + a new, encrypted "Measurement Protocol API secret" field in Analytics settings)
  and **Matomo** via its tracking API (URL + site id; with the org's token the visitor IP is passed too, in the
  POST body). No provider = a no-op. Fail-soft, 2-second timeout, a named User-Agent, no redirects. The visitor id
  is GA's own `_ga` id when present, else a hash of IP + user agent — never the raw IP. Reporting-only adapters
  are untouched.
- **`Tiger_RateLimit`** — a small fixed-window limiter for public endpoints: `hit($name, $key, $max, $window)`.
  File-backed under `var/cache/ratelimit` (no cache server, shared-host safe), keys hashed (no raw IP on disk),
  per box, and fail-open on any storage fault.

## [1.64.0] — 2026-11-17

### Added — two `/api` declarations (TIGER-529)
- **`@apiExclude`** marks a public service method that is in-process PHP (often called by another module), not
  an `/api` operation. The dispatcher refuses a message naming it like an unknown action, and OpenAPI, MCP
  `tools/list` and the agent catalog no longer list it — such methods used to appear as tools that TypeErrored.
  `Tiger_Service_Service::isApiExcluded()`.
- **`@apiParam file <name>`** declares a multipart upload. OpenAPI gets a `multipart/form-data` body
  (`format: binary`); MCP `tools/list` leaves the operation out, since no MCP client can send a file
  (`Tiger_OpenApi_Generator::takesFile()`). Media upload, agent file attach, avatar, org logo and module upload
  now declare their file part instead of `none` + prose.

### Fixed (TIGER-529)
- **ally:** `scanModule` read the module to scan from `module` — over `/api` that is the routing field (always
  `ally`), so no caller could scan another module. It is now `target_module`, declared.
- **signup:** `verifyEmail` takes positional args and is called in-process by the emailed link's controller, but
  its guest ACL grant advertised it as an `/api` op that could only fail. The grant is gone.
- **Native browser dialogs → TigerModal** across core's admin JS: access org/user delete, agent delete, backup
  delete, blog delete/restore/link prompt/media-picker notice, cms delete/restore/customize errors, code
  delete/restore/toggle errors, media delete + storage migration, profile address/contact delete, module-manager
  notices, and the page builder's "name this block" prompt (the builder document now loads `tiger.modal.js`).
- **A refused delete says why.** The access, blog, cms, code, media and profile grids reloaded silently after a
  refused delete; they now show the service's message.

## [1.63.0] — 2026-11-17

### Security — every browser write is CSRF-protected (TIGER-528)
Many `/api` writes validated their input by hand, with no `Tiger_Form` — so the browser (session-cookie) path
carried no CSRF token, and any page on the internet could make a signed-in admin's browser call them. Each now
validates through a form, each screen renders ONE token (forms on a screen share a salt), and the screen's JS sends
it on every call. Bearer / MCP calls are stateless and unaffected. Existing error keys are kept.
- **system:** dashboard layout + widget prefs, sidebar sort, site delete, apply updates, all 16 Module Manager
  writes (activate, deactivate, auto-update, delete, TigerPASS on/off/nag, sources, install, upload, vendors,
  licensed install), Send test mail (it sent real mail with the stored credentials), and Settings now declares every
  field it saves (location, cookies, signup tabs).
- **access** org/user delete · **analytics** settings declares every field · **backup** run/remove/restore/settings
  and the upload-restore controller (a cross-site multipart POST could restore the install) · **blog** delete/restore.
- **agent:** admin agents delete, mode, MCP connections save/remove/test, skills install/toggle/remove.
- **cms:** menu delete/deleteMenu/reorder/import/revert, page fork/delete/restore, the visual builder's design + block
  saves; the menu builder's item form had CSRF switched off — it is back on.
- **code:** activate/deactivate/delete/restore (and `_toggle` now asks the ACL about the real privilege).
- **profile:** avatar + org-logo upload/remove, address/contact deletes, SMS request/verify/remove — off a
  hand-rolled `_validCsrf()` that failed open on any exception (removed).
- **git, media (incl. storage credentials), message, translations, mcp settings/tokens, email template reset,
  schedule, sms settings + test, register verify/resend.**
- Bugs found on the way: the agent settings page's own save could never pass CSRF (two salts); the message compose
  page rendered no token, so Send failed in the browser; the register widget's token was never stored in the session.
- Left alone on purpose: reads; in-process seams; webhooks; guest token-in-link endpoints (newsletter confirm /
  unsubscribe); `media/upload` (its callers live in other modules — follow-up).

## [1.62.2] — 2026-11-17

### Changed — "Get My Key" tells the checkout which site the key is for
- A TigerPASS key binds to one domain. The Add Module screen's "Get My Key" link now carries the install's
  origin (`?origin=https://your-site`), so the seller's checkout fills in the site and locks it instead of
  asking. Bought from a marketplace page, with no install behind the buyer, the checkout asks for the domain.
  MARKETPLACE.md §6 documents both.

## [1.62.1] — 2026-11-16

### Fixed — a licensed (TigerPASS) module was never offered an update
- The updater found a module's newest version by reading its GitHub tags. A licensed module's repo is
  private, so a buyer's install can't read it, and a module installed through the authority has no repository
  on its row at all — so it was skipped, and the Updates screen never listed it. It now takes the newest version
  from the authority's signed verify verdict (`latest_version`), which the authority fills with the newest
  signed release (TigerLicense 1.2.0). Applying the update already went through the authority. An authority that
  reports no version falls back to the GitHub check, as before.

## [1.62.0] — 2026-11-16

### Added — every `/api` operation tells a client what it takes
- **Form-less methods can declare their input.** Beside `@apiRequest <FormClass>`, a method's docblock may say
  `@apiRequest datatable` (the DataTables request), `@apiRequest none`, or one
  `@apiParam <type> <name> [required] [description]` line per parameter (`<type>` a JSON type or an enum
  `string(a|b)`), on its own or on top of a form. It becomes the MCP tool's `inputSchema` and the OpenAPI
  request body. Before, 55 of the 61 tools an MCP client listed on a real install were a blank object.
- **Every core operation now declares its input**, and `OperationsDeclareInputTest` fails the build on one that
  doesn't. `Tiger_OpenApi_Generator::untyped()` reports undeclared operations so a module's suite can make the
  same check.

### Fixed — a token scoped to a module saw none of its tools
- MCP filtered a token's modules **after** the in-app agent's 160-operation prompt cap, and the catalog walks
  modules alphabetically, so a module past the cutoff (search, shop, …) listed nothing even on a token scoped
  to it. `Tiger_Agent_Tools::catalog()` takes the module scope and an optional cap; MCP applies the scope first
  and lists without a cap. The in-app agent's prompt stays capped.

### Docs
- TIGERMCP.md §3 described a Bearer as required on every `/mcp` request. With no Bearer the request is a guest
  (or the same-origin session), exactly as at `/api`; an invalid Bearer is a 401. The doc now says so.
- AGENTS.md "Services" and WEBSERVICES.md §9 document the declaration; TIGERMCP.md §4 covers it, the uncapped
  scoped catalog, and `configs/mcp-scope.ini` as how a module joins the token scope picker.

## [1.61.5] — 2026-11-16

### Fixed — saving a page or article over `/api` or MCP without every field
- **A page save that left out `locale` failed with only "Something went wrong."** The editor always posts
  `type`, `format`, `status` and `locale`; an agent calling `cms/page/save` over MCP may not. ZF1's
  `isValid()` hands a missing element `null` (overriding the default the form declares), and the null hit
  the `NOT NULL` column. `cms/page/save` now fills an omitted field before validating: a new page takes the
  form's default (`page`, `html`, `draft`, `en`); an update keeps the row's current value, so leaving out
  `status` never turns a published page back into a draft.
- **An article saved without `locale` was stored with an empty one** — a row no locale-scoped read finds.
  `blog/post/save` fills an omitted `status` and `locale` by the same rule.
- **A failed save now reaches the log.** Production shows the caller a generic message, and both catches
  logged nothing, so the cause was lost. They now write `cms.page.save_failed` / `blog.post.save_failed`
  with the error through `Tiger_Log`.

## [1.61.4] — 2026-11-16

### Fixed — Add Module cards: real headings, named buttons, aligned layout
- **Headings in order.** Card titles were `<h6>` straight under the page `<h1>` (used for bold, not structure),
  and the section titles ("Browse the directory", "Marketplaces", …) weren't headings at all. Now page `h1`
  → section `h2` → card `h3`, styled exactly as before (`.h6`).
- **The card heading is just the name.** The type / price / sponsored badges sat inside it, so it read
  "TigerSSL Apps free"; they now sit beside it.
- **Buttons say which module.** Every card's "View more" / "Get TigerPASS" carries an accessible name with the
  module ("View more about TigerSSL"), instead of sixteen identical labels in a screen reader's list.
- **Cards line up.** A card with no logo, or a logo that fails to load, keeps a neutral tile in its place, so
  its text no longer jumps to the left edge.
- Each card carries `data-slug`, a stable handle for tests and agents that doesn't depend on markup.

### Fixed — installing modules from the Add Module screen
- **TigerPASS modules installed through the wrong path.** For a module the install's TigerPASS covers,
  "View more → Install" called the plain repo-URL installer with an empty repo and failed with "That doesn't
  look like a GitHub repository URL." It now installs through the license authority (`installLicensed`, the
  signed path), using the install's activated TigerPASS key server-side; the key never reaches the browser.
- **A second confirmation never appeared.** `TigerModal` reuses one dialog, and a confirm opened from
  another confirm's answer arrived while the first was still closing: Bootstrap ignored it, and the first
  dialog's close answered the second as "cancel." Any two-step confirm (install → trust this vendor) stopped
  silently after step one. The second dialog now waits for the first to close. New `tests/js/tiger.modal.test.js`.
- **"View more" failed on a theme with no `requires`.** The detail view builds such a theme's manifest with
  an empty object for `requires`, and the compatibility check indexed it as an array, which throws. Every
  Directory theme without a `requires` block (Grey Mist) showed "Something went wrong." It's read either way now.

## [1.61.3] — 2026-11-16

### Fixed — the WebTigers marketplace source pointed at a moved address
- `Tiger_Module_Registry::DEFAULT_MARKETPLACE` is now `https://marketplace.webtigers.com/marketplace/feed`.
  The marketplace moved to its own host, and the old `https://webtigers.com/marketplace/feed` answers a
  301 to that host's HTML home page — which the registry read as an empty catalog, so the paid
  (TigerPASS) shelf vanished from every install still on the default. An install that set
  `tiger.modules.marketplace` explicitly is unaffected.

## [1.61.2] — 2026-11-16

### Fixed — WCAG 2.2 AA contrast in the Bengal skin (TIGER-516)
- **Muted text** (`--bs-secondary`, `.text-secondary`) was one colour in both modes: 4.27:1 on the light
  ground and 3.8:1 on the dark one. Now `#716557` light / `#938473` dark, ≥ 4.6:1 on every ground.
- **Orange as text** (links, `.text-primary`, `.link-primary`) was 3.95–4.22:1 on the cream grounds; light
  mode now uses `#ac4810` for text while `#c65312` stays the fill colour (white on it is 4.5:1). Bootstrap's
  hardcoded blue `.link-primary` hover now stays in the brand.
- **White on the dark-mode orange** (`.btn-primary` where a theme fills it with the skin orange, and
  `.text-bg-primary` badges) was 2.75:1; the label is now the near-black ground (7:1).
- Inline code `#c0491a` → `#b14318` (4.36 → ≥ 4.65:1).
- The `/cms` comparison table: an empty header cell is now a `<td>`, and the scrolling wrapper is a
  focusable, named region so a keyboard can scroll it on a phone.

## [1.61.1] — 2026-11-16

### Fixed
- **Matomo reporting was refused by edge WAFs.** The Matomo adapter's API requests sent no `User-Agent`,
  and the AWS managed Common Rule Set (`NoUserAgent_HEADER`) answers those with 403 — so a Matomo behind
  such a WAF looked like a bad token. The adapter now names itself (`Tiger_Analytics/<version>`), like
  core's other outbound clients; its curl options are exposed as `Tiger_Analytics_Adapter_Matomo::curlOptions()`.

## [1.61.0] — 2026-11-16

### Added — choose your analytics provider (Google Analytics or Matomo)
The Analytics screen and the dashboard's Traffic widget assumed Google Analytics. An org now chooses the
provider it reports from, and sets that one up.
- **`Tiger_Analytics`** — a provider-agnostic reporting registry (the `Tiger_Location` name → adapter
  pattern). Adapters implement `Tiger_Analytics_Adapter_Interface` — `isConfigured($orgId)`,
  `report($orgId, $period)`, `test($orgId)` — and never throw. `report()` returns ONE normalized shape for
  every provider: `totals {visits, visitors, pageviews, bounce_rate, avg_time}` (null when a provider
  does not report a metric), a daily `series [{date, visitors, pageviews}]`, `top_pages [{label, hits}]`,
  `top_referrers [{label, visits}]`, or `{error, code}`. Register more with `Tiger_Analytics::register()`.
- **`ga` adapter** wraps the existing GA4 reporting (`Tiger_Google_Analytics` — same calls, same cache,
  same reconnect signal); `Tiger_Google_Analytics::forOrg($orgId, $fn)` runs it for a named org.
- **`matomo` adapter** reads Matomo's Reporting API: one `API.getBulkRequest` POST to `<url>/index.php`
  with `token_auth` in the POST body (never the URL), 5-second timeout. New org-scoped, encrypted
  **`tiger.matomo.token_auth_enc`**, org-level only.
- **`tiger.analytics.provider`** (org-scoped): `''` | `ga` | `matomo`. Unset resolves automatically — an
  org with GA connected stays on GA, else Matomo with a token, else none — so existing installs keep
  working with no clicks. Switching never deletes the other provider's settings. Tracking TAGS are
  unchanged and independent: each module's tag keeps its own enabled flag.
- **Admin flow** (`/analytics/admin`): step 1 "Choose your analytics provider" (a card per provider, the
  current one marked); step 2 that provider's setup — GA's existing form + Connect, or Matomo's URL, site
  ID, write-only API token, tracking-tag switch and **Test connection**. Matomo is set up in ONE place:
  the panel renders the matomo module's own form (a shared partial) and posts to its own service;
  `/matomo/admin` redirects there. `Analytics_Service_Analytics::saveProvider`,
  `Analytics_Service_Reports::report`, and `Reports::test` with `provider=` — all admin ACL, CSRF-checked
  (the provider choice shares the screen's analytics token).
- **The Traffic widget** (`analytics.traffic`, same id — dashboards keep their layout) and the analytics
  dashboard render from the chosen provider; with none they say "Choose an analytics provider" and link
  to the setup screen; a provider error shows its message with a link to fix it. The widget's script is
  now an asset (`analytics.widget.js`) — no inline `<script>`/`style`. `Analytics_Widget_Traffic`
  (`Analytics_Widget_Ga` remains as a deprecated alias).

### Changed — analytics credentials are org-level only
- The GA refresh token and BYO client secret (`tiger.analytics.oauth.refresh_token_enc`,
  `.client_secret_enc`) follow the 1.60 rule for keys: only the install's own org may read the
  install-wide tier. Another org no longer inherits the install's Google grant (it could report on the
  install's property, and Disconnect could revoke it). A single-tenant install is unaffected.

## [1.60.0] — 2026-11-16

### Changed — AI keys are org-level only; translations per org; git is install-level (TIGER-511)
Most installs are single-tenant, but modules must be safe multi-tenant. Three surfaces still reached
across orgs.
- **AI agent keys belong to ONE org, with no fallback.** An org resolves only its own agent — its default
  registry row, else its own `tiger.agent.*` config rows. It no longer falls back to a platform agent
  (`agent.org_id = ''`) or to the install-wide `tiger.agent.*` config, so an org that never connected an AI
  account no longer silently spends the install's key: it has no agent, and AI features degrade as they
  already did with none configured. The install's own org may still read the install-wide tier (the
  global row, else the ini) — those settings are its own. `Tiger_Model_Agent::defaultForOrg()` drops the
  `''` fallback; `Tiger_Agent::default()/get()/all()/apiKey()` answer for the signed-in org only (none
  with no org).
- **Agent settings write at the caller's org.** `Agent_Service_Settings::save()/mode()` write at
  `Tiger_Model_Config::settingScope($org)` (the auto-mode ceiling is per org too, inheriting the
  install-wide value); `Agent_Service_Agents` and `Agent_Service_Mcp` refuse a caller with no org instead
  of writing a platform row.
- **Outbound MCP connections are org-scoped** (they hold encrypted tokens): `Tiger_Agent_Mcp` reads and
  writes the org's `option` row (every method takes an optional `$orgId`, default the signed-in org), and
  the tool-list cache is per org.
- **The AI comment-spam checker uses the SITE org's own agent** (`Tiger_Comment_Spam::agentAvailable($orgId)`);
  the admin toggle checks the caller's org.
- **Translation overrides are per org with a global fallback.** The Translations screen shows and edits
  the caller's org tier, showing the install-wide value as **Inherited**; saving the inherited value or
  a blank drops the org's override. The request translator folds the global tier, then the SITE org's
  (the host's tenant, else the install org) — public strings are the site's whoever is viewing — and an
  admin screen re-folds to the caller's org when it differs (a no-op on a single-site install).
- **TigerGit is install-level.** Every `Git_Service_*` method and the Git admin screen refuse any org but
  the install's own (the screen is a 404); the sidebar item is `install_only`. Connections and pins stay
  the install org's.

### Added
- `Tiger_Agent::forOrg($orgId)` (TIGER-513) — an org's own default agent resolved for a NAMED org
  (`provider`, `model`, decrypted `api_key`, `enabled`/`connected`/`available`), or null when it has none;
  no fallback of any kind. For background jobs that loop over orgs and public paths acting for the site's
  org. Plus `Tiger_Agent::isAvailableForOrg($orgId)`.
- `Tiger_Model_Config::orgOwnValue($orgId, $key, $default)` — one org's own row only (no global, no ini).
- `Tiger_Model_Org::isInstallOrg($orgId)`; `installOrgId()` with no argument now reads the configured
  `tiger.site.org_id` itself (install-wide tiers only).
- `Tiger_Git::orgMayUse($orgId)`; an `install_only` flag on `Tiger_Admin_Nav` items (register() or
  `navigation.ini`).
- `Tiger_I18n_Overrides` — the per-org override fold (`forLocale`, `fold`, `refold`, `requestOrgId`,
  `adminOrgId`).

### Migration
- **0068_agent_org_scope** (data, idempotent, never overwrites): platform agents (`org_id = ''`) move to
  the install org (a moved default is demoted if the install org already has one); global
  `tiger.agent.{enabled,provider,model,api_key_enc,mode_max}` rows become the install org's rows unless
  it already has its own, and the global rows are retired; the global outbound-MCP connections option
  moves the same way. A single-tenant install keeps working unchanged. **Multi-site caveat:** install-wide
  agent data can't be attributed to the site it served, so it all lands on the install org — every other
  org must connect its own AI account (an operator re-enters a shared key per org if that is wanted).
  Global translation overrides are NOT moved — they remain every org's inherited fallback.

## [1.59.0] — 2026-11-15

### Changed — per-site settings are org-scoped (TIGER-511)
Every install has an org, and a per-site setting saved by one org's admin no longer lands in the global
tier where it reached every other org. Each screen below now WRITES at the caller's org and shows that
same tier (its own value, else the install-wide one); public paths and per-request plugins read the SITE
org (the host's tenant, else the install org), so a visitor signed in to another org still sees this
site's value. Existing global rows keep resolving as every org's fallback — nothing to migrate.
- **Site Identity** (name, tagline, description, logo, favicon, share image, social links), **CMS
  settings** (site name, home page, generator meta), **SEO social cards**, **Google Analytics** (tag
  settings, property, connect mode, BYO client, stored refresh token), **Matomo**, **email template
  overrides** (the editor ignores a client-sent `scope`), the **AI comment-spam switch**, the
  **public-signup kill switch** (`option` tier), and in **System settings** the reCAPTCHA keys/options,
  the cookie-consent banner, and the mail **From** identity. Session TTLs, the mail transport/provider/
  SMTP + API credentials and the location providers stay install-wide; the System screen now badges each
  card "This site" or "Whole install".
- GA's OAuth client is org-scoped too: broker mode stores no client on the install (WebTigers' one broker
  client lives in the TigerOAuth Lambda), and a BYO client is the org's own, written from the same
  org-admin screen — so a global write would let one org repoint another's reporting.
- Readers moved to the site org: the layout's `siteName` + generator meta, the favicon, every SEO head /
  schema / llms.txt value, the analytics + Matomo tags, the reCAPTCHA widget + verify, the consent gate +
  banner, the home page, the blog feed title, the spam check, the signup gate, and a `Tiger_Mail` send that
  names no org (its template override, From and site name).

### Added
- `Tiger_Model_Config::siteValue($key, $default)` (site org row → global → ini), `orgValue($orgId, $key,
  $default)`, `currentValue()`, `currentOrgId()` (the caller's org, else the site org) and
  `settingScope($orgId = null)` (where a per-org setting is written); rows are cached per request and the
  cache is dropped on `set()`/`forget()`. `setIniBase()` records the ini tier at boot.
- `Tiger_Model_Option::getForOrg($orgId, $key)` — the org's value, else the global one.
- An optional `$orgId` on `Tiger_Recaptcha` getters/`settings()`/`saveSettings()`, `Tiger_Consent::mode()`/
  `honorGpc()`/`settings()`/`saveSettings()`, `Tiger_Mail::settings()`/`saveSettings()`,
  `Tiger_Google_Analytics::saveMode()`/`saveOauthConfig()` and `Tiger_Comment_Spam::agentEnabled()`.
- `Tiger_Model_Org::setSiteOrgId(null)` clears the per-request cache.
- `Tiger_Acl_Acl::roleIsAllowed()` (a fail-closed check for a role you were handed) and
  `Tiger_Acl_Acl::isAvailable()`.

### Changed — role lists become ACL capabilities (TIGER-511)
- The post-login landing and the session TTL tier are ACL capabilities (`Tiger_Admin_Home`/`enter`,
  `Tiger_Session_Privileged`/`short_ttl`, both granted at admin) instead of hardcoded role lists. Access is
  unchanged for the stock roles; apps can grant either to custom roles in `acl.ini`.
- If the ACL isn't available when a session is written, an authenticated session gets the SHORTER TTL tier.

### Security (TIGER-511)
- Backup download, restore (from history or an upload) and including secrets are now **superadmin**
  (`Tiger_Backup_Data`). Admin keeps the screen, creating backups without secrets, deleting, and the schedule
  settings; an admin settings save never flips the stored secrets switch.
- Org-scoped MCP tokens re-check the owner's ACTIVE membership in the token's org on every request and take
  the role from it. Tokens whose role is app-wide (holds `Tiger_Tenancy_AllOrgs`) are refused at mint and per
  request.
- The TIGER-335 guard test now fails the build on a role-name list anywhere in `library/`, `core/` or
  `modules/`.

## [1.58.0] — 2026-11-15

### Security (TIGER-511)
- **An `admin` could take over a `superadmin`/`developer` account.** `Access_Service_User::save` updated any
  user and set their password outright, so an admin could re-password a superadmin and sign in as them
  (superadmin reaches the Code Area = PHP execution). New capability **`Tiger_Access_ManageRole`** whose
  privilege is the TARGET's role (core acl.ini: admin → user/manager/supermanager/admin; superadmin adds
  superadmin; developer holds `*`). Save, password-set and delete check it against EVERY membership the
  target holds; the Users grid hides the controls on rows the caller can't manage. The base service gains
  `_mayManageRole($role)` / `_mayManageUser($userId)` — the gate for any code that GRANTS a role too.
- **The comment read gate never blocked.** `Comment_Service_Comment::_mayRead` read a `Tiger_Acl` registry
  key that is never set and answered true; it now asks `_isAllowed()` and fails closed. The built-in `page`
  and `blog.post` subjects report a new `visible` flag (published, schedule arrived, owned by the site org or
  the shared tier), and a thread is refused for read and post on a draft or another org's content.
  `Tiger_Comment::resolve()` returns `visible` (defaults to `exists` for providers that don't set it).
- **CMS menu writes by id crossed orgs.** `Cms_Service_Menu::save`/`delete` acted on a `menu_id` alone; the
  row (and a new item's parent) must now be in the caller's scoped org. `Tiger_Model_Menu::deleteItem()`
  takes the org (signature change) and its subtree walk never leaves it; new `Tiger_Model_Menu::itemInOrg()`.
- **Site search returned other orgs' public media.** The `/api` search and `/search` page now pass the site
  org; `Tiger_Model_Media::search()` constrains to `org_id IN (site, '')` and decides private visibility from
  the authenticated org, not a role name.
- **Newsletter subscribers leaked across orgs.** Subscribe stamps the site org (guests used to get `''`), and
  reads use the org alone (every org used to read the `''` tier, so every org's audience held every guest).
  Migration **0067** moves legacy `''` rows to the install org — exact on a single-site install; on a
  multi-site install those rows can't be attributed and land in the install org too.
- **Analytics/Matomo staff exclusion was a role list.** Now the capability
  `Tiger_Analytics_ExcludeFromTracking` (`exclude`, granted at manager) via the new
  `Tiger_Acl_Acl::identityIsAllowed()` — the capability check for non-service code. The TIGER-335 guard test
  now also scans module plugins and catches an `in_array($role, [...])` role list.

## [1.57.0] — 2026-11-15

### Added
- **Per-domain TigerPASS seats for a multi-domain install (TIGER-505).** One Tiger serving several sites
  needs one seat per apex domain (subdomains are their own site unless the license includes them), and every
  seat comes from the main domain's license — the main domain is the single payer. `Tiger_License_Seats`
  claims a seat with the main key for each active `site_domain` that lacks one (after a domain is added in
  System › Sites, from a daily `system.license_seats` job, and from a **Check seats** button), stores each as
  one more option-tier license record (`tiger.license.__tigerpass__@<apex>`), and verifies it for its own
  domain on the Checker's cached cadence. `Tiger_License_Authority::claim()` is the signed client call.
- **Coverage, never a lockout.** System › Sites shows a TigerPASS column ("Covered" / "Not covered — add a
  seat"), the Module Manager's TigerPASS tab shows "N of M domains covered", and an admin working on an
  uncovered domain sees a key notice in the header. Public visitors see nothing; the update gate stays on the
  main key alone, so a missing or lapsed seat never blocks an update or disables anything.
- `Tiger_Admin_Header` items take an optional `visible` callable (a notice that only renders on some requests).
- `Tiger_Model_SiteDomain::activeHosts()`.

## [1.54.5] — 2026-11-14

### Fixed
- **A license check could bind to the wrong domain on a multi-domain Tiger.** A module license is cached once
  per install, but each check sent the host of whatever request triggered it. Activating or updating from a
  tenant domain could bind the key to that tenant, and checks from the main domain then lapsed the whole
  install (no module updates). `Tiger_License_Checker` now pins the domain the license was activated on and
  every check sends it; a license stored before this pins on its first check from a real host (TIGER-316).

## [1.54.4] — 2026-11-13

### Fixed
- **Theme page titles were double-encoded.** A `tiger:page` hint lives in HTML, so its text is written
  HTML-encoded (`&amp;`, `&#039;`); the head helpers escape on output, so a title like
  "Developers &amp; Open Source" reached the browser as `&amp;amp;`. `PageController::themeContentAction`
  now decodes the hint's `title` and `description` once before handing them on.

## [1.54.3] — 2026-11-13

### Changed
- **No more "beta" wording anywhere Tiger describes itself.** The `/cms` landing page dropped the "Beta"
  badge on the cPanel install card and the `--stability=beta` flag from its `composer create-project`
  command; `UPDATING.md` gives the plain stable command; `ROADMAP-1.0.md` now records that 1.0 shipped
  (2026-08-24) instead of reading as an open pre-launch plan; `TIGERAGENT.md` states the agent is shipped.
  Version-constraint examples in `DEPENDENCIES.md` and the module generator's `dependency.ini` template use
  current stable versions.

## [1.54.2] — 2026-11-12

### Security
- **Every comment write now carries a CSRF token** (TIGER-494). `edit`, `delete` and `moderate` on
  `Comment_Service_Comment`, and `Comment_Service_Settings::save`, had no form and so no CSRF check: any page could make
  a signed-in user edit or delete their comments, or a moderator approve/spam comments or flip the AI spam toggle.
  Each now validates a form (`Comment_Form_Edit|Delete|Moderate|Settings`); `edit` is a partial update and seeds
  `_csrf` + `comment_id` before `isValidPartial()` so an omitted token is still refused. All comment forms share one
  CSRF salt (`Comment_Form_Write`), so a page needs one token. The moderation screen renders it and
  `comment.admin.js` posts it; the reader thread posts the token from `list()` on delete too.

## [1.54.1] — 2026-11-12

### Fixed
- **Add Module logos no longer 404 for a listing without an explicit `ref`** (TIGER-126).
  `Tiger_Module_Registry::_resolveImages()` resolved repo-relative media against `ref ?? version ?? main`. Repos tag
  with a leading "v", so a bare version (`1.2.0`) named no tag and every image 404'd. Media now resolves against the
  listing's explicit `ref`, else `main` (what the repo README renders from).

## [1.54.0] — 2026-11-12

### Fixed
- **The Module Manager can update licensed (TigerPASS) modules** (TIGER-496). The updater sent every module without
  its own update provider to `installFromUrl` — an unsigned download the installer refuses for a `licensed`
  manifest — so no paid module could ever be updated from the Module Manager. A licensed module now updates only
  through its authority (`installFromAuthority`: entitlement check, signed download, signature verified before
  extract). No license on the install → the update is refused and nothing is fetched.

### Added
- `Tiger_License_Pass` — which license a licensed module installs and updates under: the install's activated
  TigerPASS key for a TigerPASS-shelf module (one subscription covers the shelf), else the module's own license,
  else none. Also the install's domain for a domain-bound license (request host, else `tiger.site.url`, for CLI runs).
- `System_Service_Modules::installLicensed` uses the activated TigerPASS key when no key is typed for a TigerPASS
  module. TigerPASS never stands in for another vendor's license.

## [1.53.5] — 2026-11-12

### Fixed
- **Posting from the `[comments]` thread works.** `Comment_Form_Comment` carries a CSRF token, but the page
  script builds the form itself and never sent one, so every browser post was refused as "security token
  expired". `Comment_Service_Comment::list()` now returns `csrf` (armed in the session, reused if one is live, and
  never baked into the possibly cached page HTML), and the script posts it with every comment and reply.

## [1.53.4] — 2026-11-12

### Fixed
- **Comments switched on in the `config` table now actually turn on.** `Comment_Bootstrap` read
  `tiger.comment.enabled` while module bootstraps run — before the application bootstrap folds the `config`
  table into the config — so it only ever saw the ini value. An install that enabled comments the usual way got
  no subjects, no `[comments]`/`[reviews]`/`[stars]`/`[rating_summary]` shortcodes, no spam checker and no admin
  item. Registration moved to `Comment_Plugin_Register`, a front-controller plugin that reads the flag per
  request after the full bootstrap. Off still registers nothing.
- **The newsletter form and the comment thread no longer show raw i18n keys** in a locale the module has no
  strings for. Their translate helpers now fall back to English before the key (active locale → `en` → key), the
  same order `Register_Widget_Registration` uses.

## [1.53.3] — 2026-11-12

### Security
- **reCAPTCHA on the guest newsletter and comment forms.** Both accept anonymous posts and the newsletter emails
  whatever address it is given, yet neither carried reCAPTCHA. `Newsletter_Form_Subscribe` and the guest branch
  of `Comment_Form_Comment` now declare the `recaptcha` element (actions `newsletter_subscribe` and `comment_post`);
  a pass-through when reCAPTCHA is off. The `[newsletter_form]` markup renders the widget inside its form.

### Fixed
- **The `[comments]` / `[reviews]` thread now works on a page.** The shortcode rendered an empty mount point and
  nothing loaded `tiger.comments.js`, so no one could read or post a thread. The shell now loads the script and
  carries its strings (`data-strings`), and the script falls back to plain DOM when the theme does not load
  `TigerButton`/`TigerDOM` (a public theme need not).
- **A guest could never post a comment.** The server requires a guest's name and email; the client never sent
  them. `Comment_Service_Comment::list()` now returns `guest` and `canPost`, and the client renders the guest
  fields (or a sign-in note when guests are not allowed).

## [1.53.2] — 2026-11-12

### Security
- **The media SNS callback (`POST /media/callback`) now authenticates every message** (TIGER-295). It accepted any
  anonymous POST and, for a `SubscriptionConfirmation`, requested whatever `SubscribeURL` the body named — on every
  install, whether or not video moderation was configured. Now the endpoint answers 404 unless `media.scan.video` is on
  and `media.scan.video_sns_topic` is set; a message must name that topic and carry a valid SNS signature; and a
  subscription is confirmed only at an `sns.<region>.amazonaws.com` URL.

### Added
- `Tiger_Sns` — verifies an Amazon SNS HTTP(S) message (signature versions 1 and 2, certificate only from an SNS
  host) and confirms a subscription only at an SNS URL. Reusable by any SNS receiver.
- Config `media.scan.video_sns_topic` (default empty).

## [1.53.1] — 2026-11-12

### Fixed
- **`/sitemap.xml` now lists the active theme's content pages** (TIGER-491). It only listed CMS page rows, so a
  site whose pages ship in its theme's `content/` (served by `Tiger_Controller_Plugin_ThemeContent`) had none of
  them in its sitemap or `/llms.txt`. A new `site-pages` provider (`Tiger_Theme::sitemapPages()`) adds every page
  the theme serves at its own URL, leaving out layout/partial skeletons, locale variants and `index`. A page opts
  out with `sitemap="no"` in its `tiger:page` hint (THEMES.md). A CMS row at the same URL keeps its entry.
- `Tiger_Sitemap::grouped()` lists a URL once across all groups, as `collect()` already did, so `/llms.txt` no
  longer repeats a page that two providers both list.

## [1.53.0] — 2026-11-11

### Changed
- **Every table now carries the standard columns** (`status`, `deleted`, `created_by`, `updated_by`,
  `created_at`, `updated_at`), as AGENTS.md has always said domain tables should. Eleven tables were missing some:
  `module`, `code_version`, `page_version`, `schedule_run`, `login`, `password_history`, `page_redirect`,
  `page_taxonomy`, `session`, the git module's `git_operation_log` and the agent module's `agent_attachment`
  (migrations 0058–0066 and one each in the git and agent modules). Every new column has a default, so existing rows and queries behave as before; where a table is
  written outside `Tiger_Model_Table`, the database keeps the timestamps. Append-only logs stay append-only —
  their `status`/`deleted` hold their defaults.
- The migration ledger (`tiger_migration`) gains the same columns: new installs create it with them, and an
  existing ledger is upgraded in place when the migrator first opens it (its name is configurable, so no
  migration could name it).

### Added
- A schema test that fails when any migrated table is missing a standard column.

## [1.52.1] — 2026-11-10

### Fixed
- **Opening a second page no longer invalidates the first page's CSRF token** (TIGER-481). Every render of a
  form overwrote its salt's session token, so with two tabs (or two forms sharing a salt) only the newest
  page could submit — the older one failed with "security token expired" immediately. A render now reuses the
  salt's live token, so every open page stays valid until the timeout. Expired, forged and other-salt tokens
  are still refused.
- A submit that arrives after its CSRF token expired no longer raises a PHP 8.5 deprecation: with no token
  in the session the validator now expects a random value (fails closed, and never matches an empty `_csrf`)
  instead of `null`.

### Changed
- Docs: `Tiger_Form` / `AGENTS.md` spell out the `isValidPartial()` pattern — seed `_csrf` into the params
  before validating a partial update, or the token is never checked.

## [1.52.0] — 2026-11-10

### Fixed
- **Migrations that share a version number no longer shadow each other** (TIGER-477). Versions are one
  namespace across core, the app and every module, but `tiger_migration` was keyed by version alone — so when
  two independently written modules picked the same number, the second migration was silently treated as
  applied and its schema was never created. The ledger is now keyed by `(version, name)` (an existing ledger is
  upgraded in place on the next `migrate`), both files run, and an install that already skipped one gets it on
  its next `migrate`. A migration file renamed after it ran (same version, new name) still counts as applied,
  as long as no migration file on the install still declares the old name.

### Added
- `Tiger_Db_Migrator::duplicates()` — every version declared by more than one migration file, without touching
  the database. `migrate:status` now flags shared versions.

### Changed
- `Tiger_Db_Migrator::migrate()`, `rollback()` and `status()` key a SHARED version as `<version>_<name>` (unique
  versions keep their plain version key); `status()` entries now also carry `version`.

## [1.51.0] — 2026-11-09

### Added
- **`Tiger_Mcp_Scope`** (TIGER-470) — an MCP token **scope registry**: the set of "scope offers" the Connect
  screen draws from, and the resolver that turns a chosen set into a concrete token policy. Two offer shapes —
  a **module** offer (grants a module, keeps the owner's role) and an exclusive **role profile** (a named ACL
  role the token acts AS, an optional resource fence, forced read-only). Any module **contributes** an offer
  via `configs/mcp-scope.ini` or `Tiger_Mcp_Scope::register()` with **no change to the core `mcp` module**, and
  the offer is skipped when the module is deactivated — so it lives and dies with the module, like the ACL role
  it names.
- **Resource-scoped MCP tokens** — `Tiger_Mcp_Token` gains an optional `resources` fence
  (`{service: [methods]}`) enforced by `denyReason` as a second, role-independent axis on top of the module
  allow-list and read-only flag.

### Changed
- **MCP tokens can be minted as a least-privilege ROLE** (TIGER-470) — a profile token dispatches *as* its
  role (not just org-scoped tokens), via `Mcp_ServerController::_effectiveIdentity`. A token's non-inherited
  role only ever comes from a profile the minter was ACL-authorized to mint, so it can never escalate; plain
  tokens still track their owner's live role. The mint screen now **derives** its offerable set from the
  registry (ACL-filtered) instead of a hardcoded list, and **refuses an empty selection** rather than silently
  widening a token to the default module set.

## [1.48.0] — 2026-11-01

### Added
- **`Tiger_MicroId`** (TIGER-430) — a reusable receipt/order/ticket number codec: a base-36 alphaID over a
  dot-stripped microsecond timestamp, with configurable dash grouping for readability and a lossless
  round-trip. Minted at checkout as a human-friendly order number (UNIQUE + retry; the UUID stays the PK).
  Consumed by TigerShop order numbers and the future ticketing system — one core util, reused.
- **ACL §1a role-scope enforcement in code** (TIGER-410) — "reach every org" is now a capability
  (`Tiger_Service_Service::RESOURCE_ALL_ORGS` / `Tiger_Tenancy_AllOrgs`, granted at `admin`), decided in one
  place (`_orgScope()`); Media + blog taxonomy converted to it. A role WITHOUT the capability stays scoped to
  its own org (the tenant wall), pinned by `OrgScopeTest`.

### Changed
- **The module preview is authenticated, not just the install** (#377) — the Module Manager's preview path
  now carries the same authenticated-source credentials as install, so previewing a private/company module
  works the same way installing it does.

## [1.46.0] — 2026-10-30

### Added
- **`provides` is carried through module discovery** — `Tiger_Module_Discovery::all()` now returns the
  manifest's `provides` block on each row, alongside the `requires` / `compat` / `conflict` passthroughs
  it already carried. `provides` is the counterpart to `requires`: where `requires` declares a
  dependency, `provides` declares what a module **contributes** to another module's surface, as
  `{<what>: <path relative to the module dir>}`. Core assigns no meaning to the keys — the consuming
  module decides what it accepts and resolves the path.

  This closes a gap that failed **silently**. The field was already valid in the manifest schema and
  modules were already declaring it, but the scan dropped it, so a consumer's
  `isset($row['provides']['…'])` simply never matched and every contributing module was skipped with no
  error anywhere. It presented as a content problem rather than a missing field. TigerDocs'
  `provides.content` manual — a content-only module supplying the platform manual — hit exactly this.

## [1.45.0] — 2026-10-28

### Added
- **SMS has its own brand setting** (TIGER-376) — `tiger.sms.brand`, on Admin → Settings → SMS, read
  through the new `Tiger_Sms::brand()`. This is the name text messages are sent under, and it is
  carrier-facing rather than decorative: it signs every message body (*"Acme verification code:
  123456"*), it names the brand in the opt-in disclosure a subscriber consents to, and a US A2P
  registration — 10DLC or toll-free — is reviewed against it. A consent screen or a message body that
  names a different company than the registered brand is one of the most common reasons a registration
  is refused.

### Changed
- **The SMS sender identity no longer rides on the marketing site's name.** Three message bodies were
  branded from `tiger.site.name`: the 2FA verification code, the passwordless SMS sign-in code, and the
  consent disclosure. Those are different things — the site name is the public-facing *product*, the SMS
  brand is the *company* a subscriber agreed to hear from and a carrier approved — and conflating them
  means an install whose site is named for its product texts the wrong name and submits a registration
  that does not match what it actually sends. All three now read `Tiger_Sms::brand()`.

  `tiger.site.name` remains the **last-resort fallback**, because for most installs the two are the same
  company and a message signed with the wrong name still beats one signed with nothing — but it is a
  bridge, not the design, so nothing breaks on upgrade and no enrolled user loses 2FA. The settings
  screen says so out loud: while no brand is set it warns which name is going out and that it was
  borrowed, which is the one failure mode an operator cannot see from the outside.
  `Tiger_Sms::brandIsSet()` is what makes that honest rather than silent.
- `Profile_Service_Sms::_siteName()` and `Tiger_Service_Authentication::_siteName()` are gone; both were
  only ever branding an SMS. `Tiger_Mail` keeps its own — email branding legitimately follows the site.

## [1.44.0] — 2026-10-28

### Fixed
- **`Tiger_View_Helper_LegalLinks` could only see legal pages in the CMS, so theme-shipped ones read
  as absent.** The slug chain is `real controller → published CMS page row → theme
  content/<slug>.phtml → 404`, but the helper resolved `tiger.footer.*_url` and then looked only for
  a **published `page` row**. A site that ships `/privacy` and `/terms` as theme content — which is
  where they belong, since a theme update should carry them — got no footer legal links at all: the
  exact failure the helper was added to prevent (1.6.1 / TIGER-119, after prod ran seven weeks with
  a published privacy policy nothing linked to), one tier further down. It now falls through to
  `Tiger_Theme::contentFile()`, fail-soft and memoized as before, so a theme-shipped legal page
  counts as live with no config set.

### Added
- **The SMS opt-in disclosure is now carrier-complete** (TIGER-376). US carriers check seven elements
  in a consent control; `/profile` → Security carried three. The checkbox gains the program/brand
  name, a link to the Terms, a link to the Privacy Policy, and a message-frequency disclosure,
  alongside the "message and data rates may apply", STOP and HELP it already had. A registration
  submitted without all seven is the most common rejection, so this is the gate on leaving the AWS
  SMS sandbox — not cosmetics.
- **The brand in that sentence is configuration, not copy.** `profile.sms.consent_label` takes the
  site name as `%1$s` and `Profile_Service_Sms::consentLabel()` fills it from `tiger.site.name`. Core
  ships to every install, so a hardcoded brand in a language file would be wrong on every install but
  the one it was written for — and an opt-in naming the wrong company is precisely what a carrier
  refuses. An install that has not set the config falls back to the neutral default.
- **`profile.sms.*` is translated** — es, pt, fr, de, hi and the tlh stub. The block had been 34 keys
  behind `en`, so the Phone & SMS panel shipped English-only to every locale, consent sentence
  included. **STOP, HELP and START stay in English in every locale**, because the carrier network
  matches those keywords and not their translations; each language file carries a comment saying so,
  since translating them is the plausible-looking edit that would silently break opt-out.

### Changed
- **The SMS consent audit record is now built from the same source as the label it records.**
  `sms_consent.consent_text` is the legal record of what a user agreed to, and it was a fixed
  `const CONSENT_TEXT` while the control rendered a separate translated string — two sources for one
  sentence, free to diverge at the next copy edit, and the divergence invisible until someone
  disputed a consent. `Profile_Service_Sms::consentLabel($html)` is now the single builder: `true`
  returns the markup for the checkbox, `false` the plain text with the two URLs spelled out, which is
  what gets stored. `CONSENT_TEXT` is gone; callers use `consentLabel()`.

## [1.43.1] — 2026-10-28

### Fixed
- **A session cookie whose id failed the current charset 500'd every cookied request site-wide**
  (TIGER-404). ZF1 `Zend_Session::start()` validates the presented id with `_checkId()` (a pattern
  built from `session.sid_bits_per_character`) *before* its already-started early-return, and on a
  mismatch calls `setId()`, which throws "session already started" once `SID` is defined — so the
  first namespace construction after boot (the Authorization plugin reading the identity) faulted,
  uncaught, into a 500. Returning visitors carrying a cookie minted under a different `sid_bits`
  charset (e.g. after an instance/AMI refresh) were affected; new and cookieless visitors were not.
  Fixed with `Tiger_Application_Bootstrap::dropInvalidSessionId()`, which drops a charset-mismatched
  session cookie before `start()` so the visitor gets a clean guest session instead of a fatal.

## [1.43.0] — 2026-10-24

### Fixed
- **A page asset registered from inside a partial was silently discarded** (found while doing TIGER-384).
  `Zend_View_Helper_Partial` renders against a `clone` of the view, and ZF1 binds a helper to a view only
  the first time *that* view instantiates it — so a `$this->pageScript()` whose first call happened inside
  a partial wrote the layout slot on a throwaway clone, and the tag never reached the page. The JS simply
  never loaded, behind a 200. **`profile.sms.js` had been registered that way since it shipped**, so the
  Phone & SMS card on `/profile` had no behavior at all. The slot is now written on every distinct view in
  play (the bound one and the MVC view the layout renders against), with per-request static dedupe so the
  pair cannot double-emit — new `Tiger_View_Helper_PageAsset_Abstract` carries the shared mechanics. The
  channel is still the `pageScripts` / `pageHead` view var, deliberately: every theme layout already
  echoing those — including themes shipped outside this repo — keeps working with no change.
- **`Tiger_Uuid::timeOf()` returned an int on a whole second.** PHP's `/` yields an int when it divides
  exactly, so a v7 timestamp with no millisecond remainder broke the declared `@return float` about one
  call in a thousand. It failed a CI leg once and passed on the retry, which is the worst kind of coverage;
  pinned with a deterministic test alongside the probabilistic one.

### Changed
- **Every view's JavaScript and CSS now lives in a registered asset file** (TIGER-384). A `.phtml` owns
  markup; behavior is a JS asset and styling is the skin's job. The `pageScript()`/`pageStyle()` seam for
  that already existed and was unit-tested — and the tree still carried ~5,400 lines of inline JavaScript
  across 47 views, because nothing failed when someone typed `<script>`. **52 views converted:** each
  inline block became a real asset file, and each hand-written `<script src>` / `<link rel="stylesheet">`
  became a registration. Server values that used to be interpolated into the blob now ride a `data-*`
  attribute, and localized strings go through the `$this->i18n()` carrier (`Tiger.t`) — so a page ships
  only the strings its own JS uses, as translated values under generic aliases, never the key taxonomy.
  Nothing about any screen's behavior changes; the markup, the `/api` calls and the strings are the same.
  **Thirteen bundled modules gain an `assets/` directory for the first time** (`access`, `agent`, `ally`,
  `backup`, `blog`, `cms`, `code`, `identity`, `mcp`, `media`, `register`, `signup`, `translations`), so
  they need their `public/_modules/<slug>` link published — `Tiger_Module_Installer::publishAllAssets()`
  already runs from `tiger migrate`, `Tiger_Update_Core` and `tiger link:assets`, so a normal update
  covers it.
- **The house rule is enforced rather than documented.** `AGENTS.md` gained the "Views: a `.phtml` owns
  MARKUP" section the `pageScript()`/`pageStyle()` docblocks had been pointing at — it had never actually
  existed, which is a fair part of why the tree drifted. Three structural exemptions are named and are not
  matters of taste: an email template (mail clients drop `<link>`), a view that *is* the document (a
  full-screen surface whose controller disabled the layout, so there is no slot to register into), and a
  JSON-LD `<script type="application/ld+json">` (data rather than behavior, and inline by spec).

### Added
- **A CI guard for the view rule** (`tests/Unit/View/ViewOwnsMarkupTest.php`). Fails on a
  `<script>`/`<style>`/stylesheet-`<link>` in any view script, and mutation-tests its own matcher — a
  validator that only ever passes proves nothing. Matching runs on PHP-stripped source, so a `<script>`
  inside a preg pattern or a comment is not mistaken for markup.
- **The CI `javascript` job now syntax-checks every shipped browser asset** (84 files), not just the
  theme's. A parse error in a module asset kills a screen's JS silently behind a 200 — the same failure
  mode as the three TigerImage studio bugs that shipped green.
- `tests/ui/bin/paradigm-scan.php` reports a view's own `<script src>` and `<link rel="stylesheet">` as the
  same violation (the view emitted a tag), stops matching `<script>` inside PHP code or comments, exempts a
  view that is the whole document, and follows `pageScript()` when deciding whether a form has an AJAX
  handler — so a conforming screen no longer reads as a native-submit form.

## [1.42.0] — 2026-10-24

### Fixed
- **A dead password-reset link now says so BEFORE you choose a password** (TIGER-387). An expired,
  already-used or malformed reset link used to render an ordinary "Set a new password" screen: the user
  picked a password, typed it twice, submitted — and only then learned the link was dead. The refusal was
  always correct and safe; it arrived after the work instead of before it, and the people who hit it are
  the ones already locked out. `AuthController::resetAction` now checks the token on GET and renders a
  dead-link card with a one-click **Request a new link**. New
  `Tiger_Service_Authentication::resetTokenIsLive()` is a READ-ONLY peek — it never consumes the challenge
  and never costs an attempt, so it is safe at render time; it checks the challenge, not the code (a code
  cannot be verified without spending an attempt, and the challenge id is an opaque v4 UUID the link holder
  already has). `resetPassword()` still re-checks at submit, because a token can expire in between. Three
  new i18n keys in all six shipped locales.

### Changed
- **The Updates history is a real grid, fetched from `/api`** (TIGER-383). It was the one admin screen
  still server-rendering list data, against the client/server contract (WEBSERVICES.md §5) — and behind the
  consistency point was a real gap: the screen could only ever show the newest 15 runs, so older history
  was unreachable, unsearchable and unpageable. Converted to the house DataTables pattern:
  `Tiger_Model_UpdateHistory::datatable()` owns the query (search / sort / paging / counts, so no predicate
  is built in a service), `System_Service_Updates::datatable()` returns the standard envelope with
  STRUCTURED rows only, and the controller renders the shell with `useDataTables`. The per-run step log
  became a DataTables child row and rides with the row payload, so expanding it costs no round trip.
  `System_Service_Updates::history()` is kept — it is the plain read an API/MCP caller wants without
  DataTables semantics, and `history` is a READ_VERB, so a read-only token can reach it.

### Added
- **Functional UI test harness** (`tests/ui/`, TIGER-386). Three layers, each answering a different
  question: `bin/paradigm-scan.php` checks the client/server contract statically across every view script
  in milliseconds; `bin/auth-probe.php` exercises the auth surface's AJAX/JSON contract with no browser
  (CI-able); `scenarios/auth.json` drives a real browser through sign-in, failed sign-in, reset and
  sign-out. The scan's first run over 108 views found **zero page-POST violations** — the paradigm holds —
  and the two defects above. Dev-only by construction: both probes refuse a production base URL and
  negative-path scenarios use `@example.invalid` identifiers so a run can never trip a real account's
  lockout. A check that could not actually run reports GATED, never PASS.

## [1.41.0] — 2026-10-24

### Added
- **Personal access tokens can expire + rotate** (TIGER-378). `user_credential.expires_at` (migration
  `0057`, additive/nullable — `NULL` = never expires, so every existing token is unchanged):
  `Tiger_Model_UserCredential::createToken($userId, ?int $ttlSeconds)` mints with an optional TTL;
  `verifyTokenCredential()` refuses an expired token exactly like a revoked one; `tokensFor()` surfaces the
  expiry; `rotateToken()` mints a fresh token overlap-safe; `purgeExpiredTokens()` + the daily
  `core.auth.purge_expired_tokens` job sweep expired rows. Closes the long-lived-machine-token gap so a
  leaked access token self-heals instead of living until a human revokes it.

### Security
- **CI guard against plaintext through `Tiger_Secret::resolve()`** (TIGER-382). A token-based unit guard
  forbids handing a bare plaintext literal to `Tiger_Secret::resolve()` (which would pass it through
  unchanged) — a string literal must be a recognized provider reference (`ssm:`/`env:`/`file:`/`enc:`/…);
  variables and concatenations (the runtime-config path) are unaffected. Mutation-tested.

## [1.40.0] — 2026-10-23

### Added
- **SMS opt-in + phone-as-login-identifier (profile Security → "Phone & SMS")** (TIGER-376). A
  self-service, carrier-compliant (TCPA / 10DLC) double opt-in: a person adds a mobile number + ticks a
  consent box → a 6-digit code is texted (via `Tiger_Sms`) → entering it marks the number **verified** and
  writes an auditable consent record. A verified number becomes a **unique login identifier** (log in by
  phone → OTP/magic link) and an alert target.
  - **Engine** — migration `0055` (`sms_consent` — the TCPA/10DLC consent + suppression ledger: who/when/
    IP/scopes/the exact language shown, one active row per user, revived on re-consent) + `Tiger_Model_SmsConsent`
    (`record`, `isSuppressed`, STOP/START `optOutByPhone`/`optInByPhone`, `removeForUser`). Migration `0056`
    adds a **global** active-only unique on a verified `sms` factor's number (an `IF(...)` generated column +
    UNIQUE, the migration-0053 convention), so one verified number maps to exactly one account — the guarantee
    `Tiger_Model_User::findByIdentifier()` (which already resolves a verified `sms` factor → its user) needs.
  - **Passwordless login by phone** — `Tiger_Service_Authentication::requestLoginCodeSms()` /
    `verifyLoginCodeSms()` (the long-spec'd SMS twin of the email code login), reusing the channel-agnostic
    `_completeCodeLogin`; silent for an unknown or STOP-suppressed number (no enumeration).
  - **UI + consent** — `Profile_Service_Sms` (self-scoped `/api`: `status`/`requestCode`/`verifyCode`/`remove`),
    a "Phone & SMS" card on the profile Security tab (intl-tel-input, house primitives, external
    `profile.sms.js`, full `en` i18n, deny-by-default ACL). STOP/HELP/START suppression wires through the
    existing `Tiger_Sms::onInbound` seam (`Sms_Bootstrap`) into the consent ledger.

### Fixed
- **`$this->asset('js/x.js', '<module>')` now resolves module assets** (`Tiger_View_Helper_Asset`).
  The helper ignored a second argument, so the intuitive "name the module" form passed a *relative*
  path straight through — the file 404'd and the JS silently never loaded (a recurring footgun). The
  second arg is now the module slug and resolves against `/_modules/<slug>/…`, fixing the `email` and
  `sms` admin views (whose JS wasn't loading) with no change to them. The `/_modules/<slug>/…` form
  still works. Guarded by new `AssetTest` cases.

## [1.39.0] — 2026-10-23

### Added
- **Authorable transactional email templates (`modules/email` + `Tiger_Model_EmailTemplate`)** (TIGER-267).
  A DB-override tier over `Tiger_Mail`'s file-based template engine — the same live-override pattern as
  Config/Translation (file = base, an active DB row = the override, last wins), scoped by `org_id`
  (`''` = global default, else per-tenant). Owners/agents author a subject + HTML body with `{{var}}`
  placeholders from an admin screen; no code change, no deploy.
  - **Engine** — migration `0054` (`email_template`, plain `UNIQUE(org_id, template_key)` because
    `store()` revives soft-deleted rows rather than freeing the key); `Tiger_Model_EmailTemplate`
    (`resolve` org-wins-over-global, `byKey`, upsert-with-revive `store`, soft-delete `reset`);
    `Tiger_Mail` gains a registered-template registry (`registerTemplate`/`registeredTemplates`),
    `forOrg()`, `{{var}}` substitution, a `template()` that prefers an authored row over the `.phtml`
    (fail-safe fallback to the file on any error), and a `renderTemplate()` preview (incl. unsaved drafts).
  - **Admin** — `/email/admin`: a DataTables list (Default vs Customized) + an editor with a variable
    palette and a live iframe preview. Every `/api` method `_isAllowed`-guarded; admin-gated ACL
    deny-by-default; house primitives only (no browser dialogs); full `en` i18n. The 5 core emails
    (`reset`, `otp`, `verify`, `register-verify`, `backup`) are registered with their real variables.

## [1.38.0] — 2026-10-21

### Added
- **TigerGit (`modules/git` + `Tiger_Git_*`) — first-class git/GitHub for a Tiger install** (TIGER-334).
  Version a custom module in a private repo, cut a release through QA, and receive approved updates —
  with no local machine, no terminal, and (on shared hosting with `exec` disabled) no git binary. No
  other module talks to GitHub directly.
  - **Two interchangeable transports behind one interface** (`Tiger_Git_Transport_Interface`): a
    `ShellTransport` (the `git` binary via `proc_open`, host-agnostic) and an `ApiTransport` that commits
    through the GitHub Git Data API with **no `.git` directory** — blob → tree → commit → fast-forward
    ref — the path that makes shared hosting work. `Tiger_Git_Environment` detects which the host can use.
  - **`Tiger_Git_Provider_GitHub`** composes them: it picks the working transport per connection and
    routes the provider-API operations (releases, archives) to the API even on a shell connection. The
    provider/transport split (`Tiger_Git_Provider_Interface`) keeps the door open for other hosts.
  - **The no-`.git` reconciler** — `status` / `diff` / `pull` / `switchBranch` over the API, using a
    `.tiger-git/head` merge-base marker so an exec-disabled host can tell local edits from the remote
    advancing; `pull` fast-forwards while preserving non-conflicting local work.
  - **Write-only credentials** (`Tiger_Git_Credential`, encrypted at rest; a single `resolve()` read
    path for transports), an **active-only-unique** data model so reconnect-after-disconnect never
    collides, and an append-only operation log.
  - **`/api` services** — `Git_Service_Repo` (connect / status / recheck / list / log / disconnect),
    `Git_Service_Release` (tag / submit / decide / list; tag + submit are owner-only via the
    `Tiger_Git::RESOURCE_RELEASE` capability, not a role compare), and `Git_Service_Update` (check /
    apply / setPolicy / rollback — an update only ever installs an **approved** release at its exact
    tag). An admin dashboard at `/git/admin`, and the whole surface is runnable over **MCP** (the git
    tools reflect into `tools/list`; `git` is in the curated default token set).

## [1.37.0] — 2026-10-21

### Removed
- **The role comparers are gone** (TIGER-335/358) — `Tiger_Service_Service::_isAdmin()` /
  `_isAtLeastAdmin()` and `Tiger_Message::isAtLeastAdmin()` (+ the dead `Tiger_Message::ADMIN_ROLE`) are
  **deleted**. Every one of the ~160 call sites across 21 modules was migrated to the privilege
  primitives `_isAllowed($privilege)` / `_roleIsAllowed($role, $privilege)` in the preceding releases;
  no code calls a role comparer any more. Authorization is decided only through `Zend_Acl::isAllowed()`.

### Added / Changed
- **Guest grants are privilege-scoped, never blanket** (TIGER-357) — scoped the remaining blanket
  `guest` service grants to their actual public methods: `Signup_Service_Signup` (create/verifyEmail),
  `Tiger_Service_Validate` (field), `Tiger_Service_Location` (suggest/reverse/ip), `Search_Service_Search`
  (query). No service hands `guest` a resource-level (any-method) allow.
- **Structural guards** (`tests/Unit/Acl/AuthorizationGuardTest`) — the build now fails if a role-string
  comparison (`_isAdmin`/`_isAtLeastAdmin`/`inheritsRole`/`=== 'admin'` …) reappears in any `/api`
  service, or if any `acl.ini` grants `guest` a blanket service resource. Both are mutation-tested (the
  detector is proven to catch the exact defect it forbids). Docs (`AGENTS.md`, `WEBSERVICES.md`) updated
  to the primitive.

## [1.36.0] — 2026-10-21

### Changed
- **TIGER-335 migration (batch 5)** — migrated the `_isAtLeastAdmin()` call sites (the worst-defect form)
  in **comment** (TIGER-343) and **newsletter** (TIGER-344). Comment's "is a moderator" checks (edit/
  delete-another's, the edit-window bypass, the moderate + datatable gates) now ask the **moderation
  capability** `_isAllowed('moderate')` instead of `inheritsRole('admin')`; newsletter's admin gates ask
  `_isAllowed('<method>')`. Behavior-preserving — `moderate`/`datatable`/the Audience grants resolve to
  the same admin-and-inheriting-roles set the old helper matched. Updated the acl.ini comments that cited
  the removed helper. After this, no non-test code calls `_isAtLeastAdmin()`.

## [1.35.0] — 2026-10-21

### Changed
- **TIGER-335 migration (batch 4)** — `_isAdmin()` → `_isAllowed('<method>')` across seven modules whose
  admin services are wildcard-privilege grants: **sms** (TIGER-352), **seo** (TIGER-353), **mcp**
  (TIGER-348), **register** (TIGER-347, incl. the `_isAdmin('Register_AdminController')` cross-resource
  form), **media** (TIGER-341), **blog** (TIGER-342), **cms** (TIGER-337). Behavior-preserving.
  **Audit note:** these modules' `guest` grants were confirmed to sit on genuinely public *controllers*
  (sms inbound webhook, seo sitemap/robots/llms, mcp server, register verify, blog/cms index) — **not**
  on the admin services carrying the in-method checks, so there was no F5 hole here (no acl.ini change).

## [1.34.0] — 2026-10-21

### Changed
- **TIGER-335 migration (batch 3)** — `_isAdmin()` → `_isAllowed('<method>')` across **system**
  (TIGER-336, 8 services incl. the Modules superadmin surface + the Sites datatable flag) and **agent**
  (TIGER-338, incl. `_isAllowed('send', Tiger_Agent::RESOURCE_CHAT)`). Behavior-preserving; all services
  are wildcard-privilege grants to their role (admin/superadmin/manager).

## [1.33.0] — 2026-10-21

### Changed
- **TIGER-335 migration (batch 2)** — `_isAdmin()` → `_isAllowed('<method>')` in five more
  blanket-granted modules: **analytics** (TIGER-354), **code** (TIGER-345, incl. the datatable
  `can_edit`/`can_delete` privilege flags), **translations** (TIGER-346), **profile** (TIGER-340, the
  admin `Org*` services), **access** (TIGER-339, incl. the User/Org datatable flags). Behavior-preserving;
  no `acl.ini` changes (each service is a wildcard-privilege grant to its role).

## [1.32.0] — 2026-10-21

### Changed
- **TIGER-335 migration (batch 1 of the per-module sweep)** — replaced the deprecated resource-level
  `_isAdmin()` guards with privilege-scoped `_isAllowed('<method>')` in five admin-only modules:
  **identity** (TIGER-356), **matomo** (TIGER-355), **schedule** (TIGER-351), **backup** (TIGER-349),
  **ally** (TIGER-350). Behavior-preserving (each service is granted to `admin` at the resource, so the
  wildcard grant covers every method privilege); the in-method guard stays as defense-in-depth for any
  in-process caller, now expressed without a role comparer. The deprecated comparers are removed in a
  later release once every module is migrated (TIGER-358).

## [1.31.0] — 2026-10-21

### Added
- **Show-password eye on the account Security (change-password) screen** (TIGER-361) — the new-password
  and confirm fields now carry the same eyeball toggle as the login/signup screens. Markup only
  (`tiger.password-strength.js` is already loaded there); the inputs use `.input-group.has-validation`
  so convenience-validation feedback still renders. Reuses `core.auth.show_password`.

## [1.30.0] — 2026-10-21

### Added
- **Show-password eyeball toggle on every login + signup screen** (TIGER-360). The sign-in password
  field now has a show/hide eye button, and the same control is present on the password-reset (new +
  confirm), lock-screen, and signup fields. Reuses the existing global `[data-tiger-pw-toggle]` handler
  (`tiger.password-strength.js`, already loaded on the auth layout) — markup only, no new JS. New i18n
  key `core.auth.show_password` across all seven core locales.

### Changed
- **A signed-in user who hits a page above their role is now redirected to their own dashboard, not
  walled with a themed 403** (TIGER-359). `Tiger_Controller_Plugin_Authorization::_deny()` now, for an
  authenticated-but-forbidden caller, **logs the attempt** (`Tiger_Log::warn('acl.denied', …)`,
  auto-enriched with user/org/role) and redirects to `Tiger_Service_Authentication::homeFor()` — the
  back office (`/admin`) for an admin-class role, else the account surface (`/account`). A loop guard
  falls back to the themed 403 only when the forbidden resource *is* the caller's own dashboard. Guests
  still go to `/auth/login` and a locked screen still goes to `/auth/lock`, unchanged.

### Added
- **`Tiger_Service_Authentication::homeFor($identity)`** — the one authority for an identity's
  post-login landing (dashboard), shared by the login flow (`AuthController`) and the authorization
  gate, so "where does this person belong" is answered the same way everywhere.

## [1.28.0] — 2026-10-21

### Added
- **One authorization primitive — `_isAllowed()` / `_roleIsAllowed()`** on `Tiger_Service_Service`
  (TIGER-335). Access is decided by `Zend_Acl::isAllowed()` with a **required, first** `$privilege`
  argument, so a resource-level ("any privilege") check — the TIGER-114/F5 anonymous-access footgun —
  can no longer be written by accident. `_isAllowed($privilege, $resource = null)` asks about the
  caller; `_roleIsAllowed($role, $privilege, $resource = null)` asks about any role (a third party's,
  e.g. "may the member I'm about to act on compose?"). Both fail **closed**, and neither compares a
  role string — "who is admin-class" is expressed as ACL grants + inheritance, per ARCHITECTURE §8.
- **`Tiger_Message::maySend($role)`** + the `Tiger_Message_Compose` capability resource — the
  reference conversion (TIGER-335): the compose/notify/block questions are now a privilege on a
  capability resource granted to `admin` (rename-safe via inheritance), never `inheritsRole()` as a
  seniority test. `modules/message/configs/acl.ini` enumerates the service's methods **per privilege**
  (no blanket resource-level grant), the pattern every other module follows next.

### Deprecated
- **`Tiger_Service_Service::_isAdmin()` / `_isAtLeastAdmin()` and `Tiger_Message::isAtLeastAdmin()`**
  (TIGER-335). Still functional through this release's deprecation window; replaced by the primitive
  above and removed in a later release once every module's call sites are migrated (the TIGER-335
  subtasks). Do not add new calls — see root `AGENTS.md` § Authorization for the four-point convention.

### Fixed
- **Self-update is now atomic + permission-safe** (`Tiger_Update_Composer`). A web-driven core update
  that failed part-way (Composer could not delete a vendor file the web user didn't own) previously left
  `vendor/webtigers/tiger-core` half-removed → a fatal on autoload → the whole site 500'd. Now: a **deep
  writability preflight** walks the vendor tree and aborts cleanly *before* any change if the web user
  can't replace it (naming the offending dir + a fix command); the target package is **staged aside** as a
  rollback point before Composer runs (so Composer does a clean fresh install with nothing to delete); and
  on any failure — or a "success" that left the package missing/incomplete — the previous version is
  **restored**, so a failed update never breaks the site. (TIGER-225.)
## [1.21.0] — 2026-10-10

### Added

- **Per-module auto-update — the WordPress "Enable auto-updates" toggle.** Opt-in and OFF by default: an
  admin flips a switch per module on the Modules screen, and the daily update job then applies new versions
  for those (and only those) unattended, leaving every other module manual. `Tiger_Update_AutoUpdate` stores
  the opt-in set as one site-wide option (a slug list, like WP's `auto_update_plugins`);
  `System_Service_Modules::autoUpdate()` toggles it; `System_Service_Updates::runScheduledAutoUpdates()` is the
  headless, best-effort apply the scheduler calls. Channel-agnostic — a module updated over GitHub, a provider,
  or any route opts in the same way.

- **A module may own its own update channel — `Tiger_Update_Provider`.** A neutral register() seam (like
  `Tiger_Audience`/`Tiger_Search`): a module registers a provider for its slug with a `check()` (detection)
  and an `apply()` (install), and the Updates screen then lists and applies it exactly like a GitHub- or
  Packagist-managed module — same descriptor (`method: 'provider'`), same apply result. `Tiger_Update_Checker`
  consults a registered provider before the Git path (so even a repo-less row still lists), and
  `System_Service_Updates` dispatches apply to it. Lets a module be distributed behind its own authority /
  signed-artifact feed without teaching open-source core where those bytes come from — detection and apply are
  fail-safe (a broken provider never flags a phantom update or bubbles an exception).

## [1.20.1] — 2026-10-09

### Fixed

- **Private module repos now install, not just detect.** `Tiger_Module_Github::tarballUrl()` returned
  GitHub's web archive URL (`github.com/<org>/<repo>/archive/<ref>.tar.gz`), which 404s for a PRIVATE
  repo even with a valid bearer token — so an authenticated module source could *detect* an update but
  fail to *apply* it. It now uses the API tarball endpoint (`api.github.com/repos/<org>/<repo>/tarball/<ref>`),
  which honours the token and redirects to a signed codeload URL, and works for public repos too. The
  licensed/authority install path is unaffected (it mints its own signed URL).

## [1.20.0] — 2026-10-08

### Added

- **Authenticated module sources (private registries).** A module source may now carry a credential, so
  the Module Manager can read and install from a PRIVATE registry/repo it is authorized for — not just
  public ones. A source names the GitHub `org` its credential covers and an `auth` **reference** (a
  credential type plus the config key, `ref`, that holds the secret); the raw secret is never stored on
  the source, so it cannot leak through `toArray()`, a settings UI, or a diagnostics dump.
  `Tiger_Module_Github` gains an org-scoped auth resolver (`setAuthResolver()`) plus a testable transport
  seam, and the registry wires the resolver from the configured authenticated sources — so update
  detection (`Tiger_Update_Checker`) and one-click install (`Tiger_Module_Installer`) both work for an
  authorized private repo. With no authenticated source configured, everything stays public exactly as
  before, and no shipped-default source is ever authenticated.

## [1.19.1] — 2026-10-07

### Fixed

- **Scheduler cron line runs from a pasted crontab (#328).** `Schedule_Service_Schedule::cronCommand()`
  emitted `php <root>/vendor/bin/tiger schedule:run`, but `bin/tiger` resolves the app root from the
  working directory, so a pasted line failed with "run this from a Tiger app root." It now `cd`s into the
  app root first.
- **CMS home-page picker lists only ACTIVATED themes (#325).** A theme shipped as a module that is
  deactivated no longer appears in the home-page picker — you can't serve a page from a theme that's off.
  Plain `themes/<name>` themes have no module to deactivate and stay available.

## [1.19.0] — 2026-10-01

### Changed

- **Active-only UNIQUE indexes on `user.email` + `user.username` — soft-delete now frees the value
  (TIGER-274).** A plain `UNIQUE(col)` spans soft-deleted (`deleted=1`) rows, so soft-deleting a user
  never freed their email/username and a re-signup with that address collided on the index. Migration
  `0053` moves each unique index onto a generated `<col>_active = IF(deleted=0, col, NULL)` column —
  MySQL/MariaDB allow multiple NULLs in a unique index, so soft-deleted rows drop out and the value is
  reusable, while live rows stay unique. The real `email`/`username` columns are untouched and the
  finders already filter `deleted=0`, so there is no behavioral change for live rows. This is the
  platform-wide convention for every unique + soft-deletable column (TIGER-274).

## [1.18.1] — 2026-09-27

### Fixed

- **CMS home-page picker (TigerPathbox) now shows the full list on open, including the active theme.**
  On focus the control was sending its current label ("— Built-in landing page —") as the search query,
  so opening it filtered every other option out — an active theme's home never appeared. It now searches
  with an empty query while the box still shows the committed label (full list), filters only once you
  type, and selects the text on focus so typing replaces it. The discovery service was already correct.
- **CMS Settings: the "Advanced search" toggle sits beside the home-page combobox** (its help text moved
  to a tooltip) for a tidier row.

## [1.18.0] — 2026-09-26

### Changed

- **Bare core ships a neutral, blank home — WebTigers marketing removed from tiger-core (TIGER-230).**
  A fresh install with no theme now renders an empty home in the active layout, not WebTigers'
  marketing site. Removed from core: the built-in home body (now deliberately blank), every marketing
  view (`/vibe`, `/agency`, `/get-tiger`, `/how-it-works`, `/features`, `/creators`, `/developers`,
  `/hosting`, `/saas-vs-sias`, `/tech-stack` + all locales), their route aliases, `IndexController`'s
  marketing actions, `themes/puma/assets/marketing.css`, and the PUMA public header's Solutions/Why-Tiger
  mega-menus (nav is now Docs + GitHub). `IndexController`'s home-resolution chain is unchanged, so a
  site still gets `/` from ComingSoon, an admin-chosen CMS page/path, or a theme that ships
  `content/index.phtml`. The WebTigers marketing now lives in the private **TigerMarketing** theme.

### Added

- **The pluggable password factor is now read *and* write.** `Tiger_Auth_Credential_Adapter_Abstract`
  gains `canSetPassword($user)` + `setPassword($user, $newPassword)`, and a new write seam
  `Tiger_Service_Authentication::setPasswordFor($userId, $newPassword)` routes **every** password
  write — self-service change (`Profile_Service_Security`), forgot-password
  (`Authentication::resetPassword`), and admin reset (`Access_Service_User`) — through the same
  provider decision `login()`/`unlock()` already use. So when a credential provider owns a user
  (e.g. TigerServer's system credential), changing or resetting their password rewrites **that**
  authority (the OS password — one password for the web login and SSH), not an ignored DB row.
  Defaults are unchanged for the ~all installs with no provider: no provider → the DB
  `user_credential` path exactly as before. A provider that owns a user but is read-only
  (`canSetPassword` false — an external IdP) is left untouched and the write is refused rather than
  silently landing in the superseded DB credential.

### Changed

- **Updates screen shows the installed TigerCore version.** The screen reported "up to date" but never
  said *which* version you're on. It now shows `Tiger_Version::VERSION` in the header ("Currently running
  TigerCore x.y.z", always visible) and names it on the up-to-date card ("TigerCore x.y.z — the latest
  release"). No change to the update checker.

## [1.16.0] — 2026-09-26

### Added

- **Multiple active themes + an opt-in default (#311/#312).** "Active" (a module flag, many allowed) is
  decoupled from the **default site theme** (`tiger.theme`). Activating a theme no longer silently
  switches the site; a "Make [name] the default theme" checkbox is the only thing that sets `tiger.theme`,
  and the Modules screen notices/labels the default. `Tiger_Theme::activate($slug, $makeDefault)`.
- **CMS home page: a searchable path selector over ANY valid path (#313/#314).** The home-page field is a
  reusable **`tiger.pathbox.js`** "pick or type" combobox over a new admin-only discovery service
  (`Cms_Service_Paths`): built-in landing, published CMS pages, each installed theme's home, and module
  home prefixes, with an **Advanced Search** toggle for every theme page — and it always accepts a
  free-typed path. **Any installed theme's page can serve at `/`** (default theme or not) via a stored
  `@theme:<key>[:<slug>]` value that `IndexController` forwards to `PageController::themeContentAction`
  (which honors a `theme_content_theme` param, setting that theme active for the request). New
  `Tiger_Theme::inventory()`/`dirForKey()`/`assetBaseForKey()`/`pagesForKey()` (all four bootstrap theme
  locations) and `Tiger_Model_Page::publishedSummaries()` (bounded, small-column pick-list finder).
- **Auth: a config-selected, pluggable password-factor provider (#315, TIGER-242 core seam).**
  `Tiger_Auth_Credential` (registry + `tiger.auth.credential.provider`, default `db` = unchanged) +
  `Tiger_Auth_Credential_Adapter_Abstract` — the same provider-agnostic pattern as `Tiger_Location`/
  `Tiger_Mail`/`Tiger_Log`. A deployment can point the password factor at another authority (e.g.
  TigerServer verifying an account owner against the OS/system credential) as a provider chain (the
  adapter owns only the users it `appliesTo()`; everyone else falls back to the DB). Only the password
  factor moves — TOTP/2FA, brute-force lockout, login audit and session issuance are unchanged. Wired
  into `Tiger_Service_Authentication::login()` + `unlock()`.

## [1.15.0] — 2026-09-23

### Added

- **Modules: manifest-driven `protected` (always-on) flag.** A module that declares `"protected": true`
  in its `module.json` can be installed and updated but **never deactivated** in the Module manager —
  beyond the hardcoded core set (`default`/`system`/`access`) — for an install that must not run without
  it (e.g. TigerPanel inside a hosted account). `Tiger_Module_Discovery` surfaces the flag; the Modules
  screen marks the row protected and `System_Service_Modules` refuses to deactivate it.

## [1.14.0] — 2026-09-23

### Added

- **Multi-site — host → org resolver.** One Tiger install can serve many public sites, one per org,
  resolved by the request Host. A `site_domain` mapping (`Tiger_Model_SiteDomain`, migration 0052) binds
  a hostname to a tenant; the bootstrap (`_initSiteOrg`) resolves the request Host early and pins the site
  org, so CMS pages/redirects (PageDispatch) **and** the org-scoped config tier (theme, skin, home page,
  settings) all resolve to that tenant for the whole request. Exact-host match (lowercased, port
  stripped); a site's `www` and apex are separate rows. Unmapped hosts and single-site installs are
  unaffected (no site org resolved → global config, exactly as before). (TIGER-215)
- **Multi-site — Sites admin (the host → org writer).** A **Sites** screen (Settings › Sites) +
  `System_Service_Sites` (`/api`: datatable / save / delete) to map hostnames to the org whose site they
  serve — the writer for the resolver above. A host is unique install-wide (apex + `www` are separate
  entries); the org must exist. `Tiger_Model_SiteDomain` gains `datatable()` + `hostTaken()`. Admin+;
  TigerServer/TigerPanel drive the same `/api`. (TIGER-215)

## [1.13.4] — 2026-09-22

### Changed

- **Admin nav "prime band"** — a module-registered top-level item with `order < 10` now renders
  **right under Dashboard** (before the core Content/Users/Modules block) instead of down in the
  module block; everything at `order >= 10` is unchanged. Lets a signature feature that owns the
  surface (e.g. TigerServer on a hosting box) sit at position 2 without hardcoding it in core.

## [1.13.3] — 2026-09-22

### Added

- **Module-contributed nav dropdowns** — `Tiger_Admin_Nav::register()` now accepts an item with a
  `children` array and no `href` (a toggle), so a module can add a top-level sidebar **dropdown**
  the way the core Settings/Modules groups do — not just a single leaf link. `items()` carries the
  `children` through to the recursive sidebar render, and only when there are children (a leaf never
  gains a stray `children` key). Unlocks the TigerServer module's "TigerServer" dropdown.

## [1.13.2] — 2026-09-22

### Changed

- **ACL Simulator moved under Settings** — the read-only "why am I locked out?" diagnostic
  (`/system/acl`) was a top-level sidebar item; it's a tool, not a destination, so it now registers
  as a **Settings** sub-item (`Tiger_Admin_Settings`) instead of a top-level nav item
  (`Tiger_Admin_Nav`). Superadmin+, ACL-gated in the menu as before.

## [1.13.1] — 2026-09-22

### Fixed

- **Admin nav 1:1 with module activation** (TIGER-194) — the admin sidebar's hardcoded core items
  (Articles→`/blog`, Media→`/media`, Code→`/code`) were ACL-gated but not module-activation-gated, so a
  deactivated `blog`/`media`/`code` module kept its sidebar item even though its routes 404'd (the ACL
  check fails open for an unregistered resource). Each module-backed default item now carries its owning
  `module` slug and is skipped when that slug is in `Tiger_Model_Module::inactiveSlugs()` — mirroring
  `Tiger_Admin_Nav::discover()`. `module off ⇒ its sidebar item is gone`, for every bundled module.

## [1.13.0] — 2026-09-20

### Added

- **Newsletter module** (TIGER-79) — a free first-party `modules/newsletter`: consent-first subscriber
  collection (`subscribe` stores *pending*, its own double-opt-in token/email), a `[newsletter_form]`
  shortcode, and a `Tiger_Audience` segment (`newsletter:confirmed`) that feeds TigerList. It owns
  collection, not consent policy or sending.
- **Messages fly-out** (TIGER-129) — the admin-header messages icon opens a latest-20 preview panel
  (title + 2-line preview + archive) before the full management page, via a generic, declarative
  `Tiger_Admin_Header` `flyout` seam (no header fork, no inline JS/CSS).
- **Agent Scout + Forge over MCP** (TIGER-168) — `agent__scout__{inventory,tree,file,grep,guide}` and
  `agent__forge__{file,module}` on the MCP surface, opt-in on the token's `agent` scope and gated by the
  same ACL the executors enforce (inventory admin+, reads/`file` superadmin+, `module` developer). An
  external agent can scaffold + iterate a module in place instead of re-uploading a zip. `read.guide` now
  points at TIGERAGENT/TIGERMCP/TIGERSKILLS.
- **Per-content-page SEO for theme pages** (TIGER-170) — `Seo_Service_Head::forValues()` feeds a theme
  `content/*.phtml` page's `tiger:page` hint into the head registry, plus a `tiger.seo.theme.<slug>.*`
  config tier (live override of the hint). The theme head contract is documented (THEMES.md §8c).

### Changed

- **Module Manager UX** (TIGER-172) — busy state on mutating actions; native `confirm()`/`alert()`
  replaced with `TigerModal`/`TigerDOM`.
- **Module re-upload is explicit** (TIGER-169) — a strictly-newer upload updates in place; the same or an
  older version is refused with a named, recoverable reason instead of a silent no-op / generic failure.
- **MCP `tools/list` discovery is locked to the caller's real authority** (TIGER-142) — admin-only comment
  methods (moderate/delete/datatable) are no longer advertised to guests; regression-guarded on the MCP
  HTTP surface.
- **Password policy runs in live validation** (TIGER-150) — reuse-prevention + minimum length now fire on
  blur (convenience validation), not only at submit.
- **GA reporting surfaces the broker's `reconnect_required`** (TIGER-115) — an expired/revoked connection
  shows an actionable "reconnect" state with a link, instead of a generic no-data.
- **cPanel TLS runbook** (TIGER-143/145) — `www.<subdomain>` coverage after a subdomain install, and
  trusting the served certificate over the SSL/TLS Status page's expiry (CPANEL.md §3/§8).

### Fixed

- **Test determinism** (TIGER-104) — `UnitTestCase` no longer inherits a leaked process-global default
  `Zend_Db` adapter, so `RegistryTest`/`DependencyTest` pass in a full-suite run, not only in isolation.

## [1.12.3] — 2026-09-19

### Changed

- **Update history columns reordered + the log is an icon.** The history table now reads
  **Item | Kind | Date | Version | Result | Log** (Item leads; "When"→"Date", "Outcome"→"Result"), and
  the per-row "log" text link is a document icon under a proper **Log** column header. All headers are
  translation keys populated in every locale (`col_date`/`col_result`/`col_log` added,
  `col_when`/`col_outcome` retired).

## [1.12.2] — 2026-09-19

### Changed

- **Update history: the type is its own column.** The 1.12.1 skill badge sat inline next to the name,
  so only skill rows carried a badge and the table read unevenly. The history table now has a **Kind**
  column with a consistent badge on every row — *platform* (core), *module*, or *skill* — instead of a
  lone inline badge. New i18n keys `system.updates.col_kind` + `system.updates.badge_module` in all locales.

## [1.12.1] — 2026-09-19

### Fixed

- **The Updates screen now labels a skill as a skill.** A pending skill update rendered with the 🎓
  icon but no type label, so at a glance it read like a module (and its `abc1234 → def5678` content
  digests looked like odd versions). Both the pending list and the update history now carry a **skill**
  badge (mirroring core's *platform* badge), and the history row uses the graduation-cap icon for
  skills instead of the module puzzle-piece. New i18n key `system.updates.badge_skill` in all locales.

## [1.12.0] — 2026-09-19

### Added

- **Installed agent Skills are now tracked by the updater.** `Tiger_Update_Checker` gained a `skills()`
  arm that joins `all()`, so the Modules ▸ Updates screen and the menu badge now cover skills alongside
  core and modules, and `System_Service_Updates` can update one (a re-install pull). A skill has **no
  version** — the Agent Skills format is `name` + `description` only — so staleness is **content-addressed**:
  the git-blob-sha digest of the installed files (`Tiger_Agent_Skills::localDigest`) versus the same digest
  of the repo's current tree (`treeDigest`, from one cached git-trees call per repo). Because the local
  blob id is recomputed the same way git does, it needs **no stored hash and no migration** — skills
  installed before this shipped are tracked as-is. A skill with no trackable upstream is skipped, and an
  unreachable repo never flags an update (fail-safe, like the module check).

## [1.11.3] — 2026-09-19

### Changed

- **TigerAgent gates a "new site" request into three tiers before building.** The agent system prompt
  (`Tiger_Agent_Tools::systemPrompt`) now tells the agent to settle — and ask the user when unclear —
  which of three a "create a new site / theme / redesign" ask is, instead of defaulting to a theme
  module: (1) content on an **existing installed theme** — CMS pages + a `layout` row + a menu + an
  existing skin, via `api` actions, no files (the default, and the only tier a non-superadmin can do);
  (2) a **new theme** (its own layout) for this install — a theme module (needs file/module capability);
  (3) a theme module to **share** — (2) plus a manifest, repo, and marketplace/Directory listing. It
  picks the lowest tier and never makes one module per site/tenant. Baked into the prompt so it holds
  even when the `tiger-design` skill (which carries the full rubric) isn't installed.

## [1.11.2] — 2026-09-18

### Fixed

- **MCP content writes no longer fail with "security token expired."** A `tools/call` over `/mcp` is a
  JSON-RPC dispatch, never a cross-site browser form POST — the endpoint already refuses anything but
  `application/json` (415) and honours a session cookie only same-origin (403) — so it is CSRF-exempt,
  like the in-app agent's Forge and the Bearer-token `/api` path. The Bearer and org-scoped-token paths
  were already flagged stateless inside `ServiceFactory`; the **session-cookie** MCP path was not, so
  `cms__page__save` / `blog__post__save` (services whose `Tiger_Form` carries a CSRF token) were refused
  while the CSRF-less image `generate` went through. `Mcp_ServerController::_dispatchTool()` now marks
  the dispatch CSRF-exempt uniformly. (TigerImage round-4 B1.)
- **Promoted / uploaded media no longer 404 on a split-docroot cPanel host.** The filesystem disk wrote
  PUBLIC files to `APPLICATION_ROOT/public/_media`, but on a split cPanel layout (symlinks off) the
  served docroot is `~/public_html`, populated by a deploy-time copy — so a *runtime* write never reached
  it and every served URL 404'd (while the bytes existed app-side). A relative `public_root` now resolves
  against the **real served docroot**, discovered at runtime from `$_SERVER['DOCUMENT_ROOT']` and validated
  by the published `_tiger` marker (`Tiger_Install::servedPublicRoot()`), falling back to `<app>/public`
  when co-located or off a web request — so existing installs are fixed with no config change. An absolute
  `public_root` remains an explicit operator override. (TigerImage round-4 B2.)

## [1.11.1] — 2026-09-18

### Fixed

- **The Updates badge clears the moment a module update runs.** The menu badge reads `pending.json`
  (`Tiger_Update_Checker::pendingCached()`, never a fetch), but `System_Service_Updates::apply()` only
  wrote that summary *before* installing (while re-resolving the pending index), so it kept the
  pre-apply count until the Updates page was reopened and re-checked. `apply()` now calls the new
  `Tiger_Update_Checker::refreshPending()` after the apply loop: it recomputes from the now-current
  installed versions (the installer bumps the `module` row synchronously) against the warm remote cache
  — no network — so a just-updated module drops off the badge immediately. (A core update still clears
  next request, not in-process: `Tiger_Version::VERSION` is a compiled constant.)

## [1.11.0] — 2026-09-17

### Added

- **Enums in the tool schema** — the Form→schema mapper (`/api/openapi` + MCP `tools/list`) now emits a
  JSON-Schema `enum` from an `InArray` validator (including a `select`'s auto-registered one). So
  `cms__page__save.status` advertises `draft|published|archived`, `type` its four values, an image
  `size` its three, etc. — a client picks a valid value instead of guessing, and an invalid call is
  impossible rather than merely refused. Fail-soft.

### Fixed

- **Clean float JSON regardless of the host php.ini.** A cPanel box was found running
  `serialize_precision = 100`, under which `json_encode(0.04)` emits `0.0400000000000000008326…` — the
  full binary expansion of every float in every `/api` response (money read as noise; a float cap
  compared against a noisy value drifts). `Tiger_Application::boot()` now forces `serialize_precision =
  -1` (PHP's modern default, shortest round-trippable form → `"0.04"`) via a seam-able `tuneRuntime()`.

## [1.10.0] — 2026-09-17

### Added

- **MCP tool annotations** — `tools/list` now carries `readOnlyHint` / `destructiveHint` /
  `idempotentHint` on every tool, derived from the same read/write verb classification the ACL and
  the agent Forge already use (`Tiger_Ajax_ServiceFactory::READ_VERBS`, fail-closed). A client can
  gate on risk mechanically (an automation ceiling that auto-runs reads but pauses on
  `destructiveHint`) instead of pattern-matching the description. `openWorldHint` is left unset (a
  few tools reach a provider; a wrong `false` would over-assert).

### Fixed

- **Comment `tools/list` leak (TIGER-142):** the comment service was a *blanket* guest ACL grant, so
  its admin methods (`moderate`/`datatable`) and owner methods (`edit`/`delete`) were advertised to
  anonymous callers in `/api` + MCP `tools/list`. Execution was already gated in-service
  (`_isAtLeastAdmin()`/ownership) — this closes the discovery leak by privilege-scoping the ACL
  (guest: `list`/`post`; user+: `edit`/`delete`; admin+: `moderate`/`datatable`).
- **Analytics broker default host:** `Tiger_Google_Analytics::DEFAULT_BROKER_BASE` still pointed at
  the retired `connect.webtigers.com` (the broker moved to `oauth.webtigers.com`). Live installs
  carry the config override, but a *fresh* one-click broker install with no override would fail at
  Connect — newly reachable now that the OAuth app is verified/public (TIGER-116).

## [1.9.0] — 2026-09-16

### Added

- **Agent registry (TIGER-151):** the `agent` table + `Tiger_Model_Agent` +
  `Tiger_Agent::default()`/`get()`/`all()`, so TigerAgent can host **multiple** named agents per org
  (each its own persona/provider/model/BYO key), one marked default — the foundation TigerRoundtable
  seats registered agents from. Exact back-compat: an empty registry falls back to the legacy
  `tiger.agent.*` config, so an install that never opens the new UI behaves as the old singleton.
  Adds the `Agent_Service_Agents` CRUD + the multi-agent settings card UI (Add Agent, per-card
  Save/Delete, one default).

## [1.8.3] — 2026-09-16

### Fixed

- **A stale session cookie 500'd the site under the DB session handler too** (1.8.2 covered only the
  files handler). The real cause is broader: cPanel leaves PHP's `session.use_strict_mode` off, so a
  client-supplied unknown session id is accepted as-is — the files handler then reads a foreign,
  unreadable file, and either handler can leave a phantom id that a later `regenerateId()` rejects.
  The bootstrap now enables `session.use_strict_mode` before starting (PHP mints a fresh id for any
  unknown one, the standard defence), keeps the unreadable-files guard as a belt, and retries once
  with a clean id if start still throws — so a returning visitor with any stale cookie is a guest,
  never a 500. Verified on a live cPanel install under both the DB and files handlers (TIGER-138).

## [1.8.2] — 2026-09-16

### Fixed

- **A stale session cookie no longer 500s the site.** With PHP's files handler, a `PHPSESSID` the
  browser still carries can name a file this process cannot read — cPanel's shared session directory
  after an account is deleted and recreated (the file belongs to the old uid, and every returning
  visitor to the domain hits it). `session_start()` failed, and because PHP defines `SID` even on a
  failed start there is no retry through `Zend_Session`. The bootstrap now checks the presented id's
  file first and starts under a fresh id when it exists but is unreadable
  (`Tiger_Application_Bootstrap::dropUnreadableSessionId()`), logging the drop. Found by the second
  outside install round (TIGER-138).

## [1.8.1] — 2026-09-15

Findings from an AI-driven install test of the web installer on a shared cPanel host (TIGER-138).

### Security

- **Comment moderation was open to anyone once comments were enabled.** `Comment_Service_Comment`
  is granted to guests (anyone may post), and its admin-only methods gated on `_isAdmin()` — which
  asks "is this role allowed on this service", true for a guest there. `moderate`, `datatable` and
  deleting/editing someone else's comment now use the new `Tiger_Service_Service::_isAtLeastAdmin()`
  (admin, or a role that inherits admin). The suite's own tests had been moderating as a plain
  `user` and passing. Every other service that uses bare `_isAdmin()` is admin/superadmin-granted,
  where it means what it says.
- **`/mcp` cookie sessions are honoured only from the site's own origin.** A cross-site POST riding
  the admin's cookie (Sec-Fetch-Site not same-origin/none, or a foreign Origin) is 403; a
  non-JSON Content-Type is 415 (closes the text/plain-form CSRF shape). Bearer clients are unaffected.

### Fixed

- **Bearer tokens never reached `/mcp` or `/api` on PHP-FPM hosts.** Apache drops the Authorization
  header for CGI/FastCGI/FPM unless told otherwise, so a valid token degraded silently to the guest
  surface (the headless-agent story was dead on every shared host). The skeleton's `public/.htaccess`
  (1.0.21) now passes it through (`CGIPassAuth On`, with a rewrite-env fallback); Tiger reads the
  header from `HTTP_AUTHORIZATION`, `REDIRECT_HTTP_AUTHORIZATION` and `apache_request_headers()`
  (`Tiger_Ajax_ServiceFactory::authorizationHeader()`, one reader for both endpoints).
- **A Bearer that does not verify is 401** on `/mcp` (`WWW-Authenticate: Bearer`), never a silent
  downgrade to guest — a client with a bad key learns it is bad.
- Comment admin methods answer "not allowed" BEFORE the feature flag, so an outsider is never told
  the feature is off instead.

## [1.8.0] — 2026-09-14

### Added

- **Magic-link login** — `Tiger_Service_Authentication::issueMagicLink($userId)` mints a one-time,
  2-minute, single-use sign-in URL (`/auth/magic/id/<challenge>/t/<token>`; only the token's hash is
  stored, on the existing `auth_challenge` substrate) and `redeemMagicLink()` consumes it into a
  session, audited like any login. Minted only by something that already owns the install — the
  headless installer's `login` verb, a hosting panel's "Log in" button — never by a web request.
  This is what lets TigerWHM's Admin button sign the account holder straight into their site, the
  way WP Toolkit's does.

## [1.7.1] — 2026-09-14

### Fixed

- **An activated theme's assets now reach a split docroot** (found by the first one-click cPanel
  install: Grey Mist rendered unstyled because `/_greymist/*` 404'd). `Tiger_Install::linkPublicAssets()`
  mirrors every `_*` entry Tiger publishes under `<root>/public` — a theme's asset base, a module's own
  publish — into the docroot when the docroot is not `<root>/public`; `Tiger_Theme::activate()` also
  publishes into the request's document root directly. Co-located installs are unchanged.
- **Theme assets on a `symlink()`-disabled host are copied to the theme's asset base** (`public/_greymist`),
  not to `_modules/<slug>` where nothing references them. New `Tiger_Install::publishOne()` is the
  one link-or-copy unit both paths use.

## [1.7.0] — 2026-09-14

**One theme-activation authority, and the headless install path documented.**

### Added

- **`Tiger_Theme::activate($slug)` / `deactivate($slug)`** (TIGER-124). Making a theme active — the
  `tiger.theme` config write plus the `public/<assetBase>` link with the copy fallback — lived only
  inside the Modules admin service, so a non-interactive caller had to re-implement it. It is now a
  library seam the service and the headless installer both call. `ThemeActivateTest` covers the link,
  idempotent re-activation over a stale link, and that deactivating a theme that is not active changes
  nothing.
- **INSTALL.md — Headless install.** The third install path: `tiger-headless` (WebTigers/TigerHeadless),
  the non-interactive authority behind the WHM plugin, Softaculous and any provisioning script.

### Fixed

- **Release tags must be `v<semver>`.** `Tiger_Update_Core::resolveRelease()` fetches
  `/releases/tags/v<version>`, so a bare `1.6.3` tag published a vendored ZIP that neither the admin
  "Update core" button nor the headless `upgrade` verb could find. 1.6.3 and 1.6.4 were re-tagged, and
  the release workflow now refuses a malformed tag before building anything.

## [1.6.4] — 2026-09-14

### Fixed

- **"Continue with Google" busy state no longer breaks the button's layout.** `TigerButton` prepends a
  spinner to buttons without a FontAwesome icon; on the Google button that landed outside the flex
  content wrapper and pushed the label onto a second line while the settings saved. Buttons can now
  name where the spinner goes with `data-tg-busy-host`; the Google button hosts it after its label.
  First tests for `tiger.button.js` (`tests/js/tiger.button.test.js`, in the `javascript` CI job).

## [1.6.3] — 2026-09-14

**Google Analytics connect flow brought in line with Google's OAuth branding and privacy guidelines.**

### Added

- **In-product Google-data notice** on the Analytics settings screen (TIGER-118). Before the connect
  button, the screen now states the single scope requested (`analytics.readonly`), where the data goes
  (rendered in the install's own dashboard — the WebTigers broker never sees or stores report data),
  how long the connection lasts, how to revoke it, and links the privacy policy. Nine new
  `analytics.*` keys in all seven locales.

### Changed

- **"Continue with Google" button follows Google's sign-in branding guidelines** (TIGER-118): the
  supplied four-colour G mark as inline SVG on a neutral button, Roboto with a system fallback, light
  and dark variants, hover/press states — replacing the `btn-primary` with a third-party icon-font
  glyph. The remaining icon-font Google marks on the analytics screens were swapped for neutral icons.

### Fixed

- **Disconnect revokes the Google token** (TIGER-117). `Tiger_Google_Analytics::disconnect()` now
  POSTs the refresh token to Google's revocation endpoint before clearing it locally, so a disconnect
  ends Google's grant instead of only forgetting it on our side. Fail-soft: if Google is unreachable
  the local token is still cleared and the screen reports that the grant should be revoked from the
  Google Account permissions page. `DisconnectRevokeTest` exercises both paths, including a real 200
  from a local HTTP server.

## [1.6.2] — 2026-09-13

**Module assets publish themselves.**

### Fixed

- **Bundled modules' assets are published automatically** (TIGER-123). Core modules are opt-out, so
  nothing ever activated them, and a bundled module with an `assets/` dir had no `public/_modules/<slug>`
  link on a fresh or upgraded install until someone ran `module:activate <slug>` by hand — every one of
  its `<script src>` tags 404'd meanwhile. `Tiger_Module_Installer::publishAllAssets()` now runs from
  `tiger migrate` (the step every deploy already runs), from the web core updater after its migrate
  step, and from `link:assets`. Idempotent: a link already pointing at the right place is left alone,
  and a deactivated module stays unpublished.

- **`linkPublicAssets()` manages the docroot's `_modules` link on the split layout**, so a copy-mode
  host refreshes it on republish like `_tiger` and `_theme`. Skipped on the co-located layout, where
  the docroot *is* `<root>/public` and the link would point at itself. An unmarked `_modules` copy left
  by the pre-TIGER-123 installer is left alone rather than thrown on — a throw there would have broken
  `link:assets` and every core update on those hosts.

## [1.6.1] — 2026-09-13

**Updates you can see coming, and rows that tell you what happened.**

### Added

- **A pending-updates badge on Modules › Updates** (TIGER-112). A red count on the menu item, and on
  the collapsed Modules parent so it is seen before the submenu is opened. It reads a summary the last
  full check wrote — `Tiger_Update_Checker::pendingCached()` — and **never checks for itself**: the
  menu renders on every admin page, and an unreachable GitHub must not hang it. A new daily job,
  `system.update_check`, keeps that summary warm; the summary keeps for two days so a missed run does
  not blank it, and clears after that so a dead scheduler cannot leave a stale number up forever.
  ACL-gated with the item: a role that cannot see Updates is not told there are any.

- **`Tiger_Admin_Nav` items take a `badge`**, as `Tiger_Admin_Header` items do; a parent shows the sum
  of its visible children's. The resolver is shared (`Tiger_Admin_Badge`) and fail-soft.

### Changed

- **The Updates screen settles each row into a readable state after applying** (TIGER-113). Done: the
  checkbox becomes a green check, the Update button is *removed* (a disabled one still reads as
  something to do), the row dims, and the version line shows what is now installed as current.
  Failed: a red mark, and the checkbox and button stay so it can be retried — a failed update that
  looked untouched was indistinguishable from one that had not been tried. Manual advisories are not
  marked done, because they are not. When the last row completes, the all-clear card appears without a
  reload, and the sidebar badge is corrected in place.

- The Updates screen's script moved out of the view into `modules/system/assets/js/system.updates.js`,
  and its inline `style=` attributes into `admin.css` — both house rules. The three row-state strings
  it hardcoded in English are keyed and translated.

## [1.6.0] — 2026-09-13

**In-app messaging: the platform can now tell operators things.**

### Added

- **The `message` module — in-app messaging (TIGER-114).** App → admins is the primary surface and is
  always on: a module that needs to tell an operator something calls `Tiger_Message::toAdmins()` and it
  lands in every admin's inbox with the header bell lit. Person → person is the optional second surface
  and is OFF until `tiger.message.user_to_user = 1` — most sites are not a social network and should not
  silently become one. Inbox / archive / sent, compose with an org-scoped recipient picker, block a sender,
  all on the **/account** surface (every member has an inbox). Seven locales.

  The rules live in the service, not the screen, because `/api` is what an agent drives: org-scoped
  recipients ("unknown", never "forbidden" — existence is private too); admins may always compose, others
  only when enabled; blocks are applied per recipient at send time and are **silent** (the send reports
  success); system messages ignore blocks; you cannot block admin-or-higher **in this org** (role lives
  on `org_user`; seniority from the live ACL chain); read/archive/delete touch only the caller's copy;
  only a recipient or the sender may read — same org is not enough, and an admin cannot read a message
  not addressed to them. Twenty integration tests; ten policy mutations all fail.

- **`Tiger_Admin_Header` items take a `badge`** — an int or, preferably, a callable resolved at render
  after the ACL filter, so a count is computed only for the signed-in user and only for an item they can
  see. Fail-soft: a throwing badge renders nothing rather than a broken header. The hardcoded demo bell
  in the PUMA admin header (a fake "3" and two invented alerts) is gone; the messages module's real bell
  replaced it through the registry.

- **`Tiger_Model_OrgUser::searchMembers()`** — active members of ONE org by name or email, for a recipient
  picker. Scoped on purpose: a picker that completes names across tenants is a directory leak.

- **`tests/Unit/Routing/ModuleRoutesIniShapeTest`** — a module `routes.ini` written as bare `routes.*`
  parses fine, matches nothing and errors nowhere, because the ingester reads
  `resources.router.routes.*`. Now a build failure.

### Changed

- Migrations 0047–0049: `message`, `message_recipient`, `message_block`.

## [1.5.23] — 2026-09-13

### Changed

- Every bundled module's `AGENTS.md` now opens with Step 0: grep `CAPABILITIES.md` before building
  anything. The root `AGENTS.md` had said so since line 18, but a module's file only pointed at it — one
  hop away — and that hop is where it got lost. Docs only; no runtime change.

## [1.5.22] — 2026-09-13

**Numbered placeholders, so translators can reorder — and footer legal links that find their own pages.**

### Changed

- **Strings that take two or more arguments now use numbered placeholders** (`%1$s`, `%2$d`), so a
  translator can reorder them. The whole tree was sequential `%s` — 389 occurrences, zero numbered —
  which locks every language into English word order. That is not a preference: it is a defect that
  surfaces only in the languages nobody on the team reads, and only when a translation needs to say
  "#2 of 3" where English says "3 steps — #2". The single-argument strings (255 of them) are untouched;
  there is nothing to reorder. Nine keys across cms, schedule and system, in every locale.

- **`Tiger.t()` fills numbered placeholders**, and `%%` as a literal percent — matching PHP's `sprintf`,
  which is what `$this->t()` already used server-side. A numbered placeholder used to render literally
  in the browser. Strictly additive; sequential `%s` still fills in order.

### Added

- **`tests/Unit/I18n/PlaceholderTest`** fails the build on a multi-placeholder string that is not
  numbered, on numbering with gaps (`%1$s %3$s` silently drops an argument), and on a locale whose
  placeholder *set* differs from English — by set, not order, since reordering is the point. Verified
  by mutation: each of those three is caught, and a genuinely reordered translation is allowed.

- **`tests/js/tiger.i18n.test.js`** and a `javascript` CI job. `Tiger.t()` is the one function every
  module's JavaScript goes through, and it had no tests at all. Twelve now, including that a missing
  argument leaves the placeholder visible rather than printing "undefined". Seven fail against the
  previous implementation.

- **Footer legal links no longer depend on a config key somebody remembers to set.** Publish a page at
  `privacy` or `terms` and the footer links it; publish nothing and nothing renders, which is what a
  customer install with no legal pages needs. `tiger.footer.privacy_url` / `.terms_url` still override,
  for a site whose policies live on another domain or under different slugs.

  Written because webtigers.com ran seven weeks with a published privacy policy that nothing linked to.
  The pages and the config were separate deploy steps, one happened and the other didn't, and an unset
  config is indistinguishable from "this site deliberately shows no legal links" — no error, no warning,
  nothing a test can catch. It surfaced only because Google's OAuth verification requires the policy to
  be linked from the home page.

  The lookup runs only when the config is unset, is memoized per request, resolves through
  `Tiger_Model_Page::resolveBySlug()` so a draft or an archived page is never linked, and is fail-soft:
  no database means no link, never a 500 in a footer. New `Tiger_View_Helper_LegalLinks`; the PUMA
  footer partial now asks it rather than reading config itself, because a theme has no business
  querying the database.

## [1.5.21] — 2026-09-12

**An identity now says which credential authenticated it.**

### Added

- **`Tiger_Model_UserCredential::verifyTokenCredential()`** returns the matched credential's `credential_id`
  and `prefix` alongside the `user_id`, where `verifyToken()` returned only the user. A scoped MCP token is
  handed to an agent precisely so its reach can be limited — module allow-list, read-only flag, org scoping
  — but any limit attributed to the **token** rather than the user was unenforceable, because
  `identityFromToken()` resolved the credential to a user and then discarded it. By the time a service ran,
  nothing said which key was presented. Concretely: an install-time image-generation token could spend an
  organisation's entire monthly budget, because the org-wide cap was the only ceiling that could exist. The
  same gap blocked per-token rate limits and any audit trail asking "which key did this".

  The **prefix**, never the secret. The prefix is the human-readable handle `/mcp/admin` already displays,
  so an operator can match it to a key they issued; this value travels onto an identity that may be logged,
  cached or returned, and a secret has no business going that far. A test asserts no property of an identity
  contains the token.

- **`credential_id` and `credential_prefix` on the identity**, set by `Tiger_Service_Authentication`. Both are
  **always present** — `null` for a session login rather than absent. "Was this a token?" must be answerable
  by reading a property, not inferred from a missing one; absence-as-signal is what quietly becomes wrong the
  day a third auth path appears.

`verifyToken()` is unchanged for its existing caller and delegates to the new method, so nothing that reads
only a user id needs to change.


## [1.5.20] — 2026-09-12

**Deleting a module now removes the data it owns.**

### Fixed

- **Module purge left `storage/<slug>/` behind.** The delete dialog says the action destroys data and
  cannot be undone; it wasn't true. `purge()` rolled back migrations, hard-deleted scoped config and
  option rows, unpublished assets and removed the module directory — but reached nothing under
  `storage/`, which is the only safe place a module *can* keep user files (an update renames the
  module directory to a backup and then deletes it). A user who typed the confirmation still had
  their files on disk. Purge now removes that tree too.

  Guarded in layers: `_validSlug()` already rejects dots and slashes and purge already refuses any
  non-app module, so a bundled module like `media` can never reach this and `storage/media` is
  unreachable by construction — and `storageDir()` still resolves with `realpath` and re-checks
  containment, because "the caller validated it" is how a recursive delete escapes. A symlink out of
  `storage/` is refused. Removal is best-effort, so failing to delete data cannot leave a module
  half-removed.

### Changed

- **The delete confirmation names what it deletes** — tables and their data, settings, files, and
  anything under `storage/`. Agreeing to remove "the module" is not obviously agreeing to remove
  gigabytes of generated images. Six locales.
- **`ARCHITECTURE.md` §6** documents both module conventions this surfaced: persistent files belong in
  `storage/<slug>/`, and a custom class namespace is declared with `addResourceType()` reusing an
  existing type name (`Widget`, `Adapter`) with class names registered rather than instances.

## [1.5.19] — 2026-09-12

**The image-adapter registry becomes lazy.**

### Changed

- **`registerImageAdapter()` now takes a class name or a factory**, not an instance. Registration
  happens in a module Bootstrap, and a Bootstrap that throws is **fatal during `Resource_Modules`** —
  it takes down every page, not just that module's. Naming a class means nothing has to be loadable
  at registration time, so an autoload-timing problem degrades to "cannot draw" rather than to a dead
  site, and a request that never generates an image never constructs an adapter. An instance is still
  accepted, so 1.5.18 registrations keep working.
- **Resolution never throws.** A class name that does not exist, a factory that fails, or something
  that does not implement the contract all resolve to `null`; `imageProviders()` lists only
  registrations that actually resolve, so a broken one is never advertised as a capability.

## [1.5.18] — 2026-09-11

**The image provider layer becomes a registry.** Core no longer contains image-generation code.

### Changed

- **`Tiger_Agent_Provider_Factory` gained `registerImageAdapter()`**, matching the shape
  `Tiger_Search::register()` and `Tiger_Audience::register()` already use. A capability module
  registers its adapters at bootstrap; core holds the register and nothing else. `canGenerateImages()`
  and `imageProviders()` now answer **from the registry**, so an install with no image module reports
  no capability — which is the honest answer rather than a gap.
- **`Tiger_Agent_Provider_ImageAdapter` gained `supportsModel()`.** The adapter answers for its own
  models, which deleted the static switch of model-name cues from core. Core knew which vendor models
  could draw, so every vendor release was a core edit; that knowledge belongs with the implementation.

### Removed

- **`generateImage()` from the OpenAI and Gemini adapters, and `supportsImageGeneration()` from the
  Factory.** Core was shipping POSTs to `/images/generations` and `:predict` that core never calls, for
  a capability only an optional module uses. The implementations moved to TigerImage as subclasses of
  the core adapters, so transport, auth headers and the BYO key are still shared rather than
  duplicated.

Consumers of the 1.5.17 interface need TigerImage 0.2.0+. No effect on an install that does not
generate images.

## [1.5.17] — 2026-09-11

**Image generation in the provider layer.** The foundation for TigerImage — no behaviour changes for
an install that does not use it.

### Added

- **`Tiger_Agent_Provider_ImageAdapter`** — a sibling interface implemented only by adapters that can
  draw, so "can this adapter generate an image?" is an `instanceof` rather than a method every
  text-only adapter must stub. `complete()` is text-in/text-out; generation is prompt+params → bytes,
  a different shape that has no business being squeezed through it.
- **`Factory::supportsImageGeneration()`**, mirroring `supportsVision()` and deliberately independent
  of it — `gpt-4o` sees and cannot draw, `gpt-image-1` draws and is not a chat model.
  **`canGenerateImages()`** asks both halves and is what callers should use;
  **`imageProviders()`** lists the adapters that can.
- **OpenAI and Gemini** implement it. Base64 is requested rather than a URL, because those URLs
  expire. Gemini's two shapes (`imagen-*` via `:predict`, `gemini-*-image-*` via `:generateContent`)
  are hidden behind the one normalised result, and asking `imagen` for a reference image is refused
  rather than silently dropped.

Verified against the live OpenAI API, not only against stubs.

## [1.5.16] — 2026-09-11

**The install prompt pointed at a URL agents refuse.** Marketing views only — no code, no migrations,
no API changes.

### Fixed

- **`/get-tiger` published a `/tree/` link.** The "paste this into your assistant" prompt pointed at
  `.../Skills/tree/main/skills/tiger-cpanel-install`. GitHub's `robots.txt` carries
  `Disallow: /*/tree/` and `Disallow: /*/raw/` for `User-agent: *`, so a robots-respecting fetcher
  refuses exactly that URL — our most-published instruction named the one form least likely to work.
  `/blob/` is not disallowed, so it now links the file directly. `raw.githubusercontent.com` is no
  better as a default: separate host, blocked by egress allowlists in some clients. All six locales.

## [1.5.15] — 2026-09-11

**A correction on `/get-tiger`.** Marketing views only — no code, no migrations, no API changes.

### Fixed

- **The shared-hosting band claimed an assistant cannot run AutoSSL.** It said the user keeps "the two
  jobs that are yours alone: signing into cPanel, and clicking Run AutoSSL". The second half is wrong —
  once the user is signed in, an assistant working inside that cPanel session can click what they
  could click, and `CPANEL.md`'s access table has always said an authenticated session **can do it**.
  The copy contradicted the runbook it points at. What is true is narrower and is now what the
  footnote says: for security reasons some assistants will not type credentials, so they pause and
  hand the keyboard back. All six locales.

## [1.5.14] — 2026-09-10

**cPanel runbook.** Two gaps in `CPANEL.md`, mirrored from the published `tiger-cpanel-install` skill.
Documentation only — no code, no migrations, no API changes.

### Added

- **Installing beside a site that is already running.** The runbook assumed Tiger owned the account.
  It now covers adding Tiger on a subdomain or a second domain: creating it in the Domains UI (a
  cPanel-session job), the DNS split between a subdomain of an existing zone and a separate domain,
  and the three things that bite. cPanel puts subdomain document roots *inside* `public_html`, so the
  new site is also reachable at `example.com/app/` and the neighbouring site's `.htaccess` sits above
  the new document root — a front-controller catch-all there breaks every *route* while the home page
  keeps working, so verification now fetches a deep route. Database names collide because cPanel
  prefixes by account. Governing rule: never modify the existing site to make room.
- **Tick the wildcard entry when running AutoSSL.** If SSL/TLS Status lists `*.<domain>`, include it.
  A certificate missing a name surfaces as a browser *security warning* rather than a missing
  certificate, so it reads as a broken site. Notes the expected case where a wildcard will not issue
  under HTTP validation.

### Fixed

- **A stale cross-reference** left by the §-reorder in 1.5.13: §9 pointed at "the AutoSSL instruction
  (§6)" after AutoSSL had moved to §3.

## [1.5.13] — 2026-09-10

**Shared-hosting install docs.** The cPanel runbook and the `/get-tiger` page now describe the same
workflow as the published `tiger-cpanel-install` skill. Documentation and marketing views only — no
code, no migrations, no API changes.

### Added

- **A "Vibe coding: shared hosting" band on `/get-tiger`.** Two copy-paste prompts that hand the
  install to an AI assistant: install the `tiger-cpanel-install` skill, then point it at a domain.
  The page states the human boundary up front — signing into cPanel and running AutoSSL stay the
  user's job, because AutoSSL requires an authenticated cPanel session. Added to all six locale
  views (`en/de/es/fr/hi/pt`); prompt text is translated, the skill name and URL stay literal.

### Changed

- **`CPANEL.md` reconciled with the skill.** The runbook opens with a capability table (what a
  user-space PHP process on shared hosting can and cannot do) and orders the work
  account → HTTPS → database → installer → wizard, matching the revised skill. Previously the two
  disagreed about when AutoSSL runs.

## [1.5.12] — 2026-09-10

**Backup and restore safety.** Five defects on paths that either destroy data or claim to have
preserved it. No migrations; no API changes.

### Fixed

- **Restore ran after its safety backup failed (TIGER-83).** `create()` returns a `backup_id` on its
  *error* path too — the catalog row opens before the archive is built — so a non-null id proved
  nothing, and restore read only the id. The installation was overwritten with no recovery point
  behind it. The safety net now either exists or the destructive work does not start.

- **A partial restore overwrote components nobody selected (TIGER-84).** Requesting any file component
  copied the archive's entire `files/` tree, so a media-only restore replaced application code and
  configuration — components the safety backup did not cover, since it covers only what was requested.
  The blast radius was wider than the recovery. Restore is now scoped to the selected components, and
  the component→path mapping is one authority shared by create and restore, which previously had none.

- **Failed writes were reported as success (TIGER-85).** The SQL dumper ignored every `fwrite()` return
  (its own docblock already promised `@throws` on a write failure) and the file copier suppressed every
  `mkdir`/`copy` result, so a full disk produced a truncated archive or a half-restored installation,
  labelled ok. Writes and `fclose` are checked, a truncated dump is unlinked rather than left for
  archiving, and copy failures abort the restore naming the safety backup that holds the previous state.

- **Archives shared filenames (TIGER-86).** Minute resolution meant two backups in one minute shared a
  filename *and* a storage key, so distinct catalog rows pointed at one overwritten archive — and on
  restore the automatic safety backup could land on the very archive being restored and replace it
  before extraction. Names are now second-resolution plus a random suffix.

- **Live dumps had no consistent snapshot (TIGER-87).** The dumper paginated `LIMIT/OFFSET` with no
  snapshot and no `ORDER BY`, so concurrent writes could place a parent and its child in the archive
  from different moments, and rows could be duplicated or skipped across chunks. Now `REPEATABLE READ`
  + `START TRANSACTION WITH CONSISTENT SNAPSHOT` with deterministic primary-key ordering — no locks and
  no shell, so it holds on shared hosting. It covers transactional tables; MyISAM is covered by no
  snapshot, and the dump records which it got. It never opens that transaction inside a caller's, since
  MySQL treats `START TRANSACTION` as an implicit commit.

## [1.5.11] — 2026-09-10

Housekeeping. No behaviour change for an installed site; no migrations, no API changes.

### Changed

- **Services no longer build their own SQL.** Five services were composing predicates onto a model's
  `activeSelect()`, or building a select straight off the adapter, instead of calling a finder. Each now
  calls a named model method and gets a row or rowset back, so the query lives in one place and a caller
  cannot re-derive it differently. Two incidental wins: `Media::copyToLibrary` now does one query instead
  of two (the finder returns the row it previously re-fetched by id), and `Tiger_Model_Page::getByTypes()`
  guards the empty-input case so an empty filter can never degenerate into a full-table read. (TIGER-75)

### Fixed

- **The update-checker test no longer leaks a cache file on every run.** `CheckerTest` tracks the files it
  writes and removes them in `tearDown()`, but `refreshBypassesAWarmCache` never registered its own — and
  because the cache key is randomised per run, each run left a *new* file behind rather than overwriting
  one. Test-only; it never affected a running site.

### Internal

- The AI review workflow's turn cap was raised from 30 to 100, with a 30-minute job timeout as the real
  cost bound. The cap binds on tool calls rather than wall-clock, so it was exhausting on exactly the
  large PRs where review is worth most — and an exhausted run posts nothing, which reads as a clean review.

## [1.5.10] — 2026-09-08

### Security

- **Raised the `paragonie/sodium_compat` floor past the Ed25519 validation advisory.** The constraint
  (`^1.21 || ^2.0`) permitted the versions the 2026-08-18 advisory covers (`>=2,<2.5.1 | <1.24.1`) — a
  misfiring Ed25519 main-subgroup validation gate that lets invalid public keys load. Impact on Tiger is
  low: a host with native `ext-sodium` never runs the polyfill, and the advisory's real bite is
  `crypto_sign_ed25519_pk_to_curve25519`, which Tiger never calls (`Tiger_Crypto_Signature` verifies
  detached signatures). It matters anyway because sodium_compat is a dependency *precisely* so Ed25519
  works on shared cPanel hosts **without** `ext-sodium` — and there the polyfill is the implementation,
  in the code that gates paid module installs. Now `^1.24.1 || ^2.5.1`; resolves clean.

## [1.5.9] — 2026-09-08

**Security release.** Five authorization/credential defects, all reported by an AI code review (Astra /
OpenAI Codex) and each reproduced against real code before fixing.

### Security

- **A stored secret is now bound to the destination it was stored for.** Both "test your connection"
  actions took the DESTINATION from the request and the CREDENTIAL from encrypted storage, with nothing
  tying them together. `mailTest` reused the saved SMTP password against a submitted host/port/username;
  `Tiger_Location::test` overlaid a submitted `endpoint` onto the decrypted config while the saved API
  key survived, and the adapter appends that key to the URL. Either let an admin aim a test at a machine
  they control and receive a credential they cannot otherwise read. A saved secret is now reused only
  when the destination is unchanged. (TIGER-73, TIGER-74)

- **Replacing an MFA factor now clears the same bar as removing one.** `activateTotp()` →
  `replaceTotp()` purges the current authenticator *and every recovery code*, but enrollment required
  nothing while `disableTotp()` correctly demands the current code — so replacement was a way around the
  protection removal enforces. Enrollment now requires the current factor when one exists, and records
  that authorization so activation cannot be reached by an enrollment begun before 2FA was switched on.
  (TIGER-67)

- **`/api` mutations may no longer arrive by GET.** The endpoint is deliberately verb-agnostic, which is
  right for reads, but a state-changing call could ride a plain GET — the one shape `SameSite=Lax` does
  not stop, since Lax blocks cross-site POST while still sending cookies on a top-level GET navigation.
  Services that validate a `Tiger_Form` had its CSRF token; ones that do not had nothing. Classification
  is fail-closed (an unrecognised verb is a write), and `Tiger_Agent_Forge` now consumes the gateway's
  list so the agent's approval gate and the API guard cannot disagree. (TIGER-70)

- **Password-reset secrets no longer reach the error log.** Reset carries its secret in the path, and the
  error controller logged the raw `REQUEST_URI` on any 500 — leaving a still-valid account-recovery
  credential in a destination with broader access and longer retention than the credential store.
  `Tiger_Log::redactUri()` blanks credential-bearing path segments and query values. (TIGER-71)

## [1.5.8] — 2026-09-08

### Fixed

- **The Update button installed from a cache up to 3 hours old.** `System_Service_Updates::apply()`
  built its index from `Tiger_Update_Checker::all()` with no refresh. "Check again" bypasses that
  cache; Update did not — so an operator could click it and silently install a **superseded** release.
  Observed installing 1.5.4 half an hour after 1.5.5 shipped, with the screen showing 1.5.4 and nothing
  looking wrong. Worst case that hands out a release pulled *because* it was bad.

  The check is for display; the update is an action. `apply()` now re-resolves at click time and, when
  the freshly resolved version differs from what was displayed, says so rather than silently
  substituting. (TIGER-68)

### Added

- **Add New in the Modules nav**, linking straight to the install screen — installing something no
  longer means opening Manage first to find the button. The nav matcher also gained an `exact` flag,
  because `/system/modules` is a prefix of `/system/modules/add` and Manage would otherwise light up on
  the Add screen too.

### Changed

- **The smoke suite now fetches what each page REFERENCES, not just the page.** A 200 is not evidence a
  page works: TIGER-72 shipped commercial modules pointing their JavaScript at a path no module
  publishes, so checkout, the billing area and the licence manager were inert while every check stayed
  green. Each page's root-relative `.js`/`.css` references must now all serve.

  Adding it exposed two harness defects, both fixed here: the smoke harness never ran `link:assets`, and
  `ci/router.php` could not serve static files at all (`return false` makes PHP's built-in server
  resolve them against its own docroot, not `public/`). Between them the suite had never served a
  stylesheet or a script while asserting that a release "BOOTS, MIGRATES, and SERVES".

## [1.5.7] — 2026-09-08

**Security release.** Four authorization defects, all reported by an AI code review (Astra / OpenAI
Codex) and each reproduced against real code before fixing. Installs running multiple tenants, or
relying on account suspension, should update.

### Security

- **Suspended accounts and memberships kept authorizing existing sessions.** `activeSelect()` filters
  `deleted` only, so `Tiger_Model_OrgUser::roleOf()` returned a **suspended** membership's role and the
  per-request authorization plugin refreshed the identity from it. The plugin never checked the user at
  all, and `identityFromToken()` used `findById()` — which excludes soft-deleted users but returns
  suspended ones. Password login *did* check status, so enforcement differed by entry point.

  Net effect: suspend an admin and their open session kept admin; suspend a user and their personal
  access token kept working. Now `OrgUser::activeMembership()`/`activeRoleOf()` and
  `User::activeById()` are the single authorities, applied at the session and token entry points, and
  a membership that no longer authorizes **clears the tenant context** rather than merely downgrading
  the role. Fails closed. (TIGER-61, TIGER-62)

- **An admin could reach another tenant's media.** `Tiger_Model_Media::datatable()` had no org filter,
  so the admin Media Library enumerated every tenant's rows — including private serving URLs, which is
  how a caller learned a foreign `media_id`. `update()` and `delete()` then acted on any id, and
  `delete()` destroys the stored bytes before the soft delete. Listing is now tenant-scoped and both
  mutations require ownership. (TIGER-64)

- **MCP token revocation cleared another user's policy.** `Mcp_Service_Settings::revokeToken()` called
  the owner-scoped `UserCredential::revokeToken()` but ignored its boolean result, then cleared the
  token's MCP policy unconditionally — `clearConfig()` has no owner predicate — and reported success
  either way. Naming a credential you did not own left it correctly un-revoked while wiping its policy
  back to the permissive defaults (`DEFAULT_MODULES`, `read_only=false`, `org_scoped=false`). That
  silently **widens** somebody else's live token rather than denying it. Revocation is now gated on the
  owner-scoped result. (TIGER-66)

- **CMS menu mutations trusted a caller-supplied `org_id`.** All six (`save`, `delete`, `deleteMenu`,
  `reorder`, `importFromTheme`, `revertToTheme`) acted on whatever org the payload named, so an admin
  in one tenant could edit or delete another's menus. They now accept only the global scope or the
  caller's own tenant. (TIGER-65)

  Menus remain global by design (`MenuController` pins the editor to `''`), so **any tenant admin can
  still edit global menus** — unchanged here, because restricting that to a platform-operator
  capability is a product decision rather than a security fix.

### Fixed

- **A core self-update applies bundled module migrations.** The self-update hand-rolled its own scan of
  `tiger-core/migrations` only, so migrations shipped inside bundled core modules never ran: the code
  arrived, its tables did not. It now uses `Tiger_Module_Installer::migrationPaths()`, the same single
  authority the CLI and both installers use. (TIGER-57)

## [1.5.6] — 2026-09-08

### Fixed

- **The one-click update rolled back even with 1.5.5's fix.** The vendor rename is atomic on disk;
  PHP is not. With `opcache.validate_timestamps=1` and `revalidate_freq=2`, workers keep executing the
  **previous bytecode** for up to two seconds after the swap. The health probe fires within one
  second, so it reaches a worker still running the *old* `Application.php` — which has no nonce bridge
  — reads the maintenance `503` it was supposed to be admitted past, and rolls back a good update.

  Beyond the probe, this means real visitors could execute a **mix of old and new code** for a second
  or two after any swap.

  `opcache_reset()` now runs immediately after the swap (best effort — absent when OPcache is off and
  restricted by `opcache.restrict_api` on many shared hosts, so it reports rather than throws), and a
  **failed** health probe is retried 3× at 2s intervals to cover the hosts where it cannot. A healthy
  or inconclusive reading is still taken immediately, so a good update is never slowed, and a
  genuinely broken build still fails after every retry. (TIGER-60)

  **Known limit:** the updater that runs an update is the *old* one, so an install on ≤ 1.5.5 cannot
  self-update onto this fix — it needs one manual bump, after which self-update works.

## [1.5.5] — 2026-09-08

### Fixed

- **The one-click core update always rolled back.** It downloaded, verified, staged and swapped
  correctly, then reverted — because the post-swap health probe was measuring Tiger's own maintenance
  page. The swap runs behind a `503`, `_httpHealth()` treats `>= 500` as unhealthy, and the probe ran
  before maintenance was lifted, so a perfectly good build was rolled back every time.

  It went unseen because the probe returns *inconclusive* (which passes) whenever it cannot reach the
  site — no `HTTP_HOST`, no curl, blocked loopback. Every update on our own boxes was `composer update`
  from a shell. It failed precisely on shared hosting, where "one click, no shell" is the whole point
  of that screen.

  `_maintenance()` now mints a per-update nonce into the flag; the probe presents it as
  `X-Tiger-Update-Probe`; and the maintenance page admits that one request to a real dispatch.
  Visitors still get `503`; the probe gets a genuine answer about whether the new code boots.

  Includes a **legacy bridge**: the updater that runs an update is the *old* one being replaced, so
  existing installs send no nonce and would be permanently unable to self-update to this very fix. A
  nonce-less flag plus the older updater's distinctive probe User-Agent is admitted — narrow by
  construction, and it closes itself once an install is nonce-capable. (TIGER-60)

## [1.5.4] — 2026-09-08

### Added

- **A SITE link above the admin navigation.** There was no way to get from the control panel to the
  public site — you retyped the URL or dug out a bookmark, every session. The sidebar now opens with a
  `SITE` heading, a globe, the configured site name, and an external-link icon, pointing at `/` in a
  new tab (`rel="noopener"`) so you keep your place in admin. Showing the *name* matters on a
  multi-tenant or white-labelled install: you can see which site you are about to open.

  Deliberately **not** a registered `Tiger_Admin_Nav` item — it is the way *out* to the front end, not
  an admin section, so it cannot be reordered, ACL-filtered, or pushed down the list by a module. It
  adds no CSS, reusing the classes that already handle the collapsed rail, and the `/account` surface
  inherits it from the shared shell. (TIGER-59)

### Changed

- **`/get-tiger` option 02 has an actual download button.** The TigerInstall card promised "a one-click
  setup on any standard LAMP host — no shell, no Composer, no DevOps" and then offered no link and no
  file; the only copyable thing on the page was the Composer command in option 03, which is precisely
  the path that does *not* work for the audience option 02 is written for. It now links to the
  `releases/latest` installer **zip** (added in all six locale views).

## [1.5.3] — 2026-09-07

### Fixed

- **Tiger now installs on MySQL.** Migration `0041_json_to_longtext` selected `TABLE_NAME` from
  `information_schema.CHECK_CONSTRAINTS` — a column MariaDB exposes and **MySQL does not**. On MySQL
  that is a hard `1054 Unknown column 'TABLE_NAME'`, so the migration threw and the install died at
  "Database setup failed". Since cPanel ships either engine, this made roughly half of shared hosting
  uninstallable; every install to date happened to be MariaDB, which is why it went unseen.

  The sweep now joins through `information_schema.TABLE_CONSTRAINTS`, which carries `TABLE_NAME` on
  both engines. On MySQL it correctly finds nothing — MySQL's `JSON` is a real native type with no
  implicit `CHECK(json_valid(col))`, so only MariaDB ever has one to drop — but it must still *run*.

  Verified on MySQL 8.0.46 and MariaDB 12.3.2, and the full migration set (47 migrations, 40 tables,
  bundled module migrations included) was applied against a scratch MySQL 8 database to confirm this
  was the only incompatibility.

## [1.5.2] — 2026-09-07

### Fixed

- **Tiger now installs on hosts that block `symlink()`.** `Tiger_Install::linkPublicAssets()` threw
  when `symlink()` was unavailable, so the one-file web installer died at "wiring assets" and left an
  installed-but-unstyled site. `symlink` sits in `disable_functions` on a great deal of hardened
  shared/cPanel hosting — the exact market that installer exists for — so this was not an edge case.
  It now falls back to a recursive copy, matching what `Tiger_Module_Installer::_publishAssets()` has
  always done for module assets.

  The requirements screen also called `symlink()` optional and claimed "a copy fallback is used
  otherwise". There was no such fallback; now there is, and the text says what actually happens.

### Added

- **`Tiger_Install::assetsAreCopied()` / `republishAssets()`** — copy mode is not equivalent to a
  symlink. A link points into `vendor/`, so an update is picked up for free; a copy is a snapshot.
  Left alone, a copy-mode install would serve the previous version's CSS and JS forever after an
  update, silently, with new PHP behind it. `republishAssets()` refreshes it and is a no-op on a
  symlinked install, so callers need no branching.

### Changed

- **`Tiger_Update_Core` re-publishes assets after the vendor swap** — fail-soft, so a healthy update
  is never reported as failed over files that can simply be re-created.
- **`Tiger_Backup` excludes published asset directories** (they are derived from `vendor/`, and on a
  copy-mode host would bloat every backup), and **`restore()` re-publishes them**, so that exclusion
  can never leave a restored site without assets. Both key off a marker file written at publish time,
  so a directory the user created is never touched.

## [1.5.1] — 2026-09-07

### Changed

- **The marketplace endpoint now ships as a default.** `Tiger_Module_Registry::DEFAULT_MARKETPLACE`
  points the `webtigers` live-API source at `https://webtigers.com/marketplace/feed`. Previously
  `tiger.modules.marketplace` was unset, so that source was inert and a fresh install saw only the
  free Directory — the commercial layer was invisible until an operator found and set a config key.

  This mirrors how the Directory has always worked (a class constant, overridable by config), so the
  two shipped sources are symmetrical. **A default is not a dependency:** set
  `tiger.modules.marketplace` to a different URL to use another marketplace, or to **`''`** to switch
  the commercial layer off entirely and keep only the free Directory. `marketplaceUrl()`
  distinguishes "never configured" from "explicitly emptied" so an operator's opt-out is never
  silently undone.

## [1.5.0] — 2026-08-29

### Added

- **Comments, ratings & reviews** — the last WordPress-parity platform gap, as a core module that is
  **off by default** (`tiger.comment.enabled`). Design of record: [COMMENTS.md](COMMENTS.md).

  The organising decision is that **a review IS a comment with a rating**: one `comment` table with a
  nullable `rating`, so a blog comment, a product review, a star with no words and a vendor's reply
  are one primitive with one moderation queue, one spam path and one admin screen.

  - **Attaches to anything** through a subject-provider registry (`Tiger_Comment::registerSubject`,
    modeled on the `Tiger_Search` / `Tiger_Audience` seams). A provider supplies the title/link, the
    **subject's own ACL resource** — so a thread can never expose content the caller can't see —
    whether stars apply at all, the reply depth, and optionally an entitlement gate. Core ships
    providers for `page` and `blog.post`; everything else opts in.
  - **`Tiger_Model_CommentAggregate`** — a denormalized per-subject rollup, recomputed inside the
    same transaction as the write, so a card can never quote a number the thread doesn't support. A
    grid of 60 cards reads 60 rows, not 60 `AVG()` queries.
  - **`Tiger_View_Helper_Stars`** — 5 stars with **half-star display** of averages (input is whole
    stars; halves come from averaging, not a picker), `role="img"` with a real `aria-label` and the
    numeric value as text, because a row of glyphs is not an accessible rating.
  - **Verified reviewers** — a provider may declare an entitlement check, so a review from someone
    who actually bought the thing is badged. The licence authority, an order or a membership grant
    answers it.
  - **Moderation** — hold-then-approve by default, an admin queue, per-user and per-IP rate limits, a
    honeypot and a time-trap, one rating per person per subject, and no reviewing your own listing.
    Pending and spam rows never move a public average.
  - **Nested replies**, three levels by default (`tiger.comment.threading`, per-subject override).
    The depth limit is published to the client, so the Reply affordance disappears at the limit
    rather than failing on submit.
  - **Shortcodes + helpers** — `[comments]` / `[reviews]`, `[stars]`, `[rating_summary]`, plus
    `$this->stars()` for a theme that would rather not go through a shortcode.

- **AI spam checking** (`Tiger_Comment_Spam`) — a checker registry with the in-platform agent as its
  first implementation; an Akismet-style module registers into the same seam. Offered in the admin
  **only when an agent is actually connected**, and the settings service refuses to store an enabled
  flag without one — a stored flag with no agent looks like a working filter and silently isn't.
  With no agent it is a silent no-op plus a `Tiger_Log` line.

  A verdict may only ever **tighten**: `spam` routes a comment to the spam bin, while ham, unknown, a
  timeout, a missing agent and a broken checker all leave the install's moderation posture untouched.
  Nothing a checker says can publish something that wasn't going to be published — which is what
  makes it safe to hand attacker-controlled text to a language model. Prompt injection is mitigated
  (the body is delimited and framed as data; only the two literal answers are accepted; anything else
  fails open) but not eliminated, and the poster is never told they were classified.

### Migrations

- `0045_create_comment` and `0046_create_comment_aggregate`. Both additive; run `tiger migrate`.

## [1.4.1] — 2026-08-29

### Fixed

- **Every PHP 8.5 deprecation is gone, fixed at the source rather than suppressed.** The suite had
  been reporting 15 and tolerating them, so new ones could accumulate unnoticed — and one class is
  not cosmetic: **implicitly nullable parameters become a fatal in PHP 9**.
  - *Implicit nullable params* — `array $Block = null` → `?array $Block = null` in the vendored
    Parsedown (2 signatures; `?array` is exactly what the implicit form meant, so behaviour is
    identical). Recorded in a `LOCAL MODIFICATIONS` header so a re-vendor can't silently drop it.
    The matching `Zend_View::renderString()` fix shipped as **TigerZF v1.32.2**, and this release
    raises the floor to `^1.32.2` so consumers get it.
  - *`curl_close()`* — a no-op since PHP 8.0, deprecated in 8.5. Removed at **all 12** call sites,
    not just the one the tests reached; each read `curl_getinfo`/`curl_error` before the call, so
    removal is behaviour-preserving.
  - *`imagedestroy()`* — same, removed from `Tiger_Media_Image`; memory is released at exactly the
    points it always was.
  - *`ReflectionProperty/Method::setAccessible()`* — a no-op since PHP 8.1. Removed from 9 test
    sites **and** from `Tiger_Application_Bootstrap`, production code the suite never exercised.

### Changed

- **`failOnDeprecation` is now on** in `phpunit.xml`: a new deprecation fails the build by exit
  code instead of being printed and ignored. Verified in both directions — reintroducing a fixed
  signature exits 1, restoring it exits 0.
- Minimum `webtigers/tigerzf` raised to `^1.32.2`.

## [1.4.0] — 2026-08-29

### Added

- **`Tiger_Module_Longform`** (`@api`) — the one component that resolves a module listing's
  long-form "plugin page" copy and renders it safely. Two surfaces show that copy — the Module
  Manager's **View more** and a marketplace's own listing page — and until now they rendered it
  two different ways with two different safety policies, so a listing could look safe in one and
  not the other.

  Resolution order is `readme` inline (a paid/PASS module's repo is **private**, so its
  marketplace serves the review copy in its feed), then `body` as an alias, then a public repo's
  `tiger_md` URL — https-only, 256 KB capped, cached on disk for an hour.

### Changed

- **The untrusted-markdown path is materially safer.** `System_Service_Modules::inspect()` and
  `_inspectMarketplace()` previously ran `Tiger_Cms_Renderer::renderBody($md, 'markdown')` and
  then regex-stripped active content from the *result*. That path renders through the shared
  `Parsedown::instance()` with markup **allowed** and then runs the `[shortcode]` pass — correct
  for a trusted CMS author, wrong for a file written by whoever published the module, since it
  emits their markup *and* lets them invoke this install's shortcodes. Both call sites now use
  `Tiger_Module_Longform`, which escapes inline HTML **at parse time** (safe-mode Parsedown, on
  its own instance so the CMS singleton is untouched) and filters dangerous URL schemes. Escaping
  at parse time is strictly stronger than stripping tags afterwards.

### Fixed

- **A paid listing's "View more" showed only its one-line description.**
  `_inspectMarketplace()` reads `$listing['readme']`, but no producer ever emitted that field, so
  the contract had never fired. With a marketplace now declaring it, the Module Manager renders
  the seller's real copy.

### Removed

- `System_Service_Modules::_scrub()` — the post-hoc HTML scrubber, removed with its last caller.

## [1.3.1] — 2026-08-28

### Fixed
- **Solid primary buttons ignored the active skin.** Bootstrap 5.3 bakes the stock blue (`#0d6efd`)
  into *both* primary button variants' component vars, so a skin swapping `--bs-primary` restyled
  neither. `default.css` already rebound `.btn-outline-primary` to `var(--bs-primary)` — with a
  comment describing exactly this trap — but `.btn-primary` never got the same treatment. Any screen
  showing the two side by side drew one skin-coloured and one Bootstrap blue: orange-vs-blue under
  bengal and tabby, navy-vs-blue under jaguar. It survived because two skins hid it — puma's primary
  is already blue-ish, and cheetah carries its own hardcoded solid rule.
- Both variants now follow the token. Hover/active darken via `color-mix`, each preceded by a plain
  `var()` fallback, so a browser without `color-mix` degrades to a flat skin-coloured hover rather
  than back to blue.
- The explanatory comment sits with the rules it documents again — a later `.cell-emphasis` addition
  had been inserted between them, leaving it above the wrong block.

## [1.3.0] — 2026-08-27

### Added
- **The home page can be a module page, or any path.** The selector listed published CMS pages and
  nothing else, so an install whose front door should be `/marketplace`, `/docs` or a storefront had
  no way to say so — the only workaround was rebuilding that page as a CMS page and keeping the two
  in sync forever. `tiger.site.home_page` now holds a CMS `page_id` (unchanged), a **path** beginning
  with `/`, or `''` for the built-in landing. Existing values are page_ids, so this is backward
  compatible by construction.
- The path is **forwarded, never redirected** — the content has to be served *at* `/` or it isn't the
  home page, it's a signpost pointing away from it. Resolution mirrors
  `Tiger_Controller_Plugin_RouteOverride`: a module's public page is usually a registered pretty
  prefix, so the override table is matched first (which is what makes `/marketplace` work rather than
  only the long canonical path), falling back to a `module/controller/action` parse.
- The dropdown's module list is generated from **`Tiger_Routing_Overrides`** — the registry where a
  module declares its public alias — so it cannot drift from what is actually routable, and a newly
  activated module appears without a code change. A **"custom path"** option takes anything else,
  validated.

### Changed
- The home-page options are now **grouped** (content pages / module pages / custom path).

### Fixed
- An **unresolvable** home-page path falls through to the theme home / built-in landing rather than
  404ing the site's front door — deactivating a module can no longer take the home page down with it.
- A stored path that isn't one of the offered module pages still **round-trips** through the settings
  form, instead of silently resetting the site's home page on the next save.

## [1.2.0] — 2026-08-25

Every transactional email now renders through one shared, branded layout.

### Added
- **A shared email layout** — `Tiger_Mail::template($name, $vars)` renders a content template into
  `layout.phtml`. Tiger had **no** email templates before this: six bodies were hand-concatenated PHP
  strings, and they had drifted badly — password reset and the sign-in code were styled inline, the
  backup report barely, and **signup verification, site registration and the SMTP test were bare
  `<p>` tags**. The signup verification is the first email a new customer ever receives.
- **Template path cascade** — core → app → registered modules → **active theme**. An operator
  rebrands every transactional email by dropping `emails/*.phtml` into their theme, with no code
  change; `Tiger_Mail::addTemplatePath()` lets a third-party module ship its own.
- Templates for all six: `reset`, `otp`, `verify`, `register-verify`, `backup`, `test`.

### Changed
- The layout is built to **email** constraints, deliberately: presentational tables (flex/grid are
  unusable in Outlook's Word renderer), **inline** styles (Gmail strips `<head><style>` in several
  contexts, so the `<style>` block carries only dark mode and small-screen tweaks), 600px, a
  `mso-padding-alt` bulletproof button, and **no remote images** — they're blocked by default and
  would render as a broken box on first open, so the wordmark is live text.
- **The Send-test result is a real message envelope.** It was hand-rolled as styled text, against
  the house rule; it now goes through `TigerDOM.notify` — success outline, check icon, reveal
  animation, click-to-dismiss, and errors that stick until read.
- Email copy is unchanged — this restyles, it does not reword.

### Removed
- The dead `_resetEmailHtml()` / `_otpEmailHtml()` string builders.

### Note
Email copy remains **hardcoded English** across all six, as it was before. Now that the bodies are
templates rather than concatenated strings, keying them for the six locales is a clean follow-up.

## [1.1.0] — 2026-08-25

Outgoing mail becomes configurable, testable, and provider-aware — and the console gains a
password reset. Both came out of the same discovery: an install can be completely unable to send
mail and give no sign of it, because the password-reset flow deliberately reveals nothing.

### Added
- **The Email SMTP settings screen is real** (System → Email SMTP was an "Under construction"
  placeholder). Transport, SMTP host/port/encryption/auth/credentials, and the From identity, saved
  to the `config` tier via `Tiger_Mail::saveSettings()`. Port is range-checked and encryption is
  restricted to STARTTLS/SSL/none, so an unusable value is normalized server-side rather than handed
  to the transport.
- **"Send test" — a live send from the admin screen**, using the values *currently in the form*, so a
  setup is verifiable **without first saving bad config over a working one**. A blank password falls
  back to the stored secret. The transport's own error text is returned verbatim: on a connection
  test, "Could not open socket" or an auth rejection *is* the diagnostic.
- **A provider catalog with API drivers** (`Tiger_Mail_Provider`) — SES, SendGrid, Mailgun, Postmark,
  Resend, Brevo, Mailjet, Google Workspace and Microsoft 365, each listed as an explicit SMTP and/or
  API entry. Choosing one prefills host/port/encryption and reveals only that provider's credential
  fields. The API drivers matter where SMTP simply cannot work: **hosts that firewall outbound
  587/465**, common on shared/cPanel.
- **Amazon SES over the vendored AWS SDK** (`tiger-sdk-aws`, capability-detected). Leave the key and
  secret blank and it uses the instance **IAM role** — mail with *no stored secret at all*, which SES
  SMTP cannot offer.
- **`tiger user:password`** — console password reset, for the two dead ends this release exposed: an
  install that can't deliver mail, and a lone locked-out admin. It writes through the same
  `Tiger_Model_UserCredential::setPassword()` the web reset uses, so the pepper, the history archive
  and reuse-prevention all still apply; `--force` overrides the policy only, never the hashing.

### Changed
- SMTP and provider secrets are **encrypted at rest**; `Tiger_Mail::settings()` returns `has_*` flags
  and never the value, and a blank secret keeps the stored one (editing a host can't wipe credentials).
- An unresolvable API provider (its SDK deactivated) **degrades to sendmail** rather than fataling
  every request that sends mail.

### Fixed
- `mail.from.email` rejected **core's own shipped default**, `no-reply@localhost` — the address
  validator required a DNS-resolvable TLD, so no intranet install could set a local sender.
- Dropped a `curl_close()` call that is deprecated in PHP 8.5, which would have emitted a deprecation
  on every API send.

### Compatibility
A **legacy plaintext `mail.smtp.password` keeps working untouched.** Installs configured before this
screen existed have one, and breaking their outgoing mail on upgrade would be the worst kind of
regression — precisely because it fails silently. Saving from the screen upgrades it to the
encrypted key.

## [1.0.2] — 2026-08-24

### Fixed
- **The admin chrome was still hardcoded English.** The platform ships six locales, but the shared
  PUMA chrome rendered its own labels as literals — so **My Profile**, **Lock Screen**, **Sign Out**,
  **Alerts**, **View all**, **Activity**, the agent aside, the theme/skin/language switchers, the
  consent banner, and the cron + schedule setup screens all stayed English no matter the locale.
  Even `Skip to content` — an accessibility affordance — was untranslated. 93 keys added to
  `themes/puma/languages/*/theme.php`, all six locales at 133 with identical key sets.
- Time-ago strings ("15 minutes ago") became `sprintf` keys rather than baked-in English, and the
  inline-JS `'User'` fallback now reads a translated `data-fallback` attribute.

### Note
Third-party UI labels are deliberately NOT translated: the cron setup walks you through **cPanel's
and Plesk's own English screens**, so control names like *Add New Cron Job* stay verbatim in every
locale — translating them would send people hunting for a button that doesn't exist.

## [1.0.1] — 2026-08-24

### Fixed
- **`Tiger_View_Helper_MediaField` rendered hardcoded English (#183).** "Choose media" and "Clear"
  stayed English in every locale — visible three times over, since the helper now backs Site
  Identity, the CMS page editor and the SEO screen. Translated via a fail-soft lookup (the `t` view
  helper → the registry translator → the English literal), because the helper is also instantiated
  bare, with no view and no translator, in tests. 4 keys x 6 locales.
- **Accessibility, in the same helper:** the preview `<img>` carried `alt=""` although it conveys
  *which* media is selected; it now has real alt text, and the non-image tile gets a `title` plus a
  `visually-hidden` label with an `aria-hidden` icon.

## [1.0.0] — 2026-08-24

**Tiger 1.0.** The framework and the `webtigers/tiger` skeleton both ship as `1.0.0` on Packagist.

### Changed
- **No stability flag needed.** A new app is now `composer create-project webtigers/tiger my-app` —
  the skeleton publishes a stable tag, so the old `--stability=beta` is gone. Status language in
  `FEATURES.md`, `ARCHITECTURE.md` and `llms.txt` updated to match.

## [0.69.0] — 2026-08-24

### Fixed
- **Sharing any non-CMS page showed the wrong image (#180).** The head emitted no `og:*` at
  all for pages without a `page` row, so crawlers scraped the DOM and picked the only `<img>`
  present — the language switcher's Klingon flag. `Seo_Service_Head::forRow()` only ever ran
  for a CMS page or a blog article, leaving the shipped marketing pages (`/agency`, `/vibe`, …)
  and the forwarded homepage with no card.

### Added
- **Page-level Open Graph, editable.** Two new tiers, each filling blanks only so a page's own
  tags always win: `tiger.seo.page.<key>.{title,description,image}` for public view pages, and
  `tiger.site.description` + `tiger.seo.og_image` site-wide. Storage is the existing config
  cascade (`.ini` base + live DB override, per install/org, no deploy) — no new table. An image
  may be a media id (resolved to a real URL + true dimensions) or an absolute URL.
- **Admin → Settings → SEO** — per-page title/description/share image for the shipped marketing
  pages, discovered from the view dir. Blanking a field calls `Config::forget()` so the fallback
  applies again rather than being masked by an empty value.
- **Site Identity** — site description + site-wide share image.
- **CMS page editor** — per-page SEO title + share image (merge keyed on `array_key_exists`, so a
  partial `/api` message can't wipe an authored value).
- All of it is reachable by the in-platform AI agent and over MCP with no extra work:
  `Seo_Service_Social` is an ordinary ACL-gated `/api` service (`seo/social/pages`,
  `seo/social/save`), typed via `@apiRequest`.

### Changed
- OG emission moved to `postDispatch` (page title known, head registry still open), guarded to
  HTML renders so `/api`, `robots.txt`, `sitemap.xml` and `llms.txt` stay clean.
- Repo-path references updated for the `tiger-install` → `TigerInstall` rename. The downloadable
  file stays `tiger-install.php`; old GitHub URLs still resolve.

## [0.68.0] — 2026-08-22

### Added
- **Full Hindi / German / French backend translation (#176).** Populated the `hi`, `de`, and
  `fr` values across `core.php` and all 17 module language files (1,589 keys per locale),
  completing the backend i18n that was paused after `es`/`pt`. Coverage: hi 97% / de 93% /
  fr 92% (remainder = brand/technical tokens correctly left in English). Register: formal-*Sie*
  German, pragmatic dev-French, natural Devanagari Hindi; placeholders, HTML, shortcodes, and
  brand nouns preserved; key sets identical to `en`. Autonomous modules (TigerDocs,
  TigerRoundtable) own their own i18n and are out of scope.

## [0.51.1-beta] — 2026-08-07

### Fixed
- **CSRF token is no longer effectively single-use (#105).** `Zend_Form_Element_Hash` armed the
  token with a 1-hop session expiration, so the first submit consumed it — a submit that failed any
  *other* field's validation then left the corrected resubmit dead with *"your security token
  expired,"* fixable only by a full page refresh (hit on the profile Security / change-password form).
  New `Tiger_Form_Element_Hash` arms the token on its timeout only (matching `Tiger_Form`'s documented
  "not single-use; validates until it times out"), so a failed-then-corrected resubmit works.
- **Change-password form now surfaces its validation (#106).** Field-level validator messages are
  localized — `Tiger_Service_Service::_formErrors` translates each field message the same way
  top-level `messages[]` already were, so a validator's semantic key (e.g. `password.too_short`)
  renders as a real sentence — and the view shows them inline (`.invalid-feedback`) instead of a bare
  red icon. The password **strength meter** now loads on the account-layout profile page (it was
  auth-layout-only). The confirm-mismatch message reads **"Passwords do not match."** (was Zend's
  default), and new/confirm are matched **client-side** before the round trip.

## [0.51.0-beta] — 2026-08-06

### Added
- **CMS authoring: partial editor, Blocks, and content-region layouts (#103).** A partial is editable
  inside its layout's chrome; a **Block** is a detached copy-in fragment (My Blocks palette + Save as
  Block). PUMA ships prebuilt content-region layouts (full-width / sidebars) that compose partials
  inside `<main>`, with the shell's injection points abstracted from CMS users.
- **Theme templates as forkable starters + Modules taxonomy.** Theme layouts/partials surface as
  forkable templates (server-side DataTable); the Modules screen is a DataTable with a Type column +
  taxonomy filter, and an installed module retains the taxonomy it was downloaded under.

## [0.50.0-beta] — 2026-08-04

### Changed
- **Repositioned the default MVC views (the #99 gap).** The built-in home landing
  (`core/views/scripts/index/index.phtml`) and the public footer still carried the old copy —
  `<title>` "a 1-click SaaS platform on TigerZF", the "One platform…" H1, and the footer tagline.
  These render on a **fresh install** (before a CMS home page exists), so a new install's first-run
  screen now leads with *"Stop building apps. Start shipping businesses — the AI-native SaaS platform."*

## [0.49.0-beta] — 2026-08-04

### Changed
- **Repositioned the landing copy from "PHP framework" to outcome-first.** The READMEs, WHY-TIGER, and the
  GitHub repo blurbs now lead with *"Stop building apps. Start shipping businesses — the AI-native SaaS
  platform"* (front-end agnostic, built FOR AI, own it 100%), with the tech demoted below the fold. WHY-TIGER
  gains a **"Structured, not opinionated"** section; adds a top-level **`llms.txt`** (was missing) so agents
  read the outcome pitch first.

### Added
- **Session settings now expose all three idle-TTL tiers + the PHP GC ceiling.** The System → Session &
  Security screen shows the **privileged** (admin/superadmin/developer), **standard-user**, and **guest**
  idle timeouts as separate fields (was: only the standard-user tier, which hid why admins expired sooner),
  each with a live human-readable readout. It also surfaces the **active session store** (database vs PHP
  files) and PHP's **`session.gc_maxlifetime`** — warning, on a file-backed install, when a tier is set above
  the PHP ceiling (which would reap it early no matter the configured value). The DB store's per-row TTL is
  unaffected by `gc_maxlifetime`, and the panel says so.

## [0.48.0-beta] — 2026-08-02

### Added
- **Production TigerPASS defaults in `core.ini`.** A fresh install verifies TigerPASS against the WebTigers
  authority out of the box — `tiger.pass.authority` + a **pinned** `tiger.pass.public_key` (Ed25519), so an
  unsigned or wrong-key verdict is refused. A dev / self-hosted authority overrides both in the config DB
  tier (global scope), no deploy.

### Security
- **TigerPASS activation now requires a positive, signed `valid` verdict from the authority.** Previously
  `activatePass` only refused a definitive `lapsed` and accepted `unknown` (the ongoing nag-never-disable
  fail-open) — so a well-formed but unprovable key (or an authority that couldn't cryptographically prove
  entitlement) could unlock the premium shelf. Activation is now strict: only a reached-home,
  signature-verified `valid` unlocks; `unknown`/`lapsed` are refused and the key is forgotten. (The
  fail-open rule still applies to *ongoing* operation — an already-active install keeps running through an
  authority outage.)

### Changed
- **The "Get TigerPASS" modal is now a lean key modal.** Replaced the two-phase sales pitch (plan cards,
  feature shelf) with a single modal: a **Get My Key →** button that opens the seller's checkout, and a
  paste-your-key field that activates. The pricing + value prop live on the checkout page, not the modal.

## [0.47.0-beta] — 2026-08-02

### Added
- **A dedicated "My Account" menu — the account surface is now first-class.** `/account` gets its own
  sidebar (`Tiger_Account_Nav`) instead of the admin menu filtered down: the menu follows the *surface*,
  not the role, so an admin on `/account` sees their personal-account menu, not the back office. New
  `Tiger_Controller_Account_Action` base — a module parks a user-facing screen ("My Membership", "My
  Licenses") on `/account` by extending it and contributing a `navigation-account.ini` (or
  `Tiger_Account_Nav::register()`), exactly mirroring the admin nav registry. Documented in ADMIN.md.

### Changed
- **The self-service profile screens moved from the admin menu to `/account`.** "Profile" and "My
  Organization" now live on the account surface (the `profile` module contributes them via
  `navigation-account.ini` — the reference example), and the admin **Users**/**Organizations** items go
  straight to the manage-everyone screens (`Access_*`). The split: admin manages *everyone*, the account
  surface manages *yourself*.

## [0.46.0-beta] — 2026-08-02

### Added
- **`/account` — the authenticated non-admin home ("My Account").** A signed-in non-admin (customer/member)
  now lands on their own dashboard — the same ACL-filtered, module-registered widget grid as the admin
  dashboard, in the shared app shell — instead of being bounced to `/admin`. The header/nav "Dashboard"
  control routes by role (admin → `/admin`, everyone else → `/account`); `AccountController` is allowed to any
  authenticated user, while the admin dashboard stays admin+.
- **`$this->pageScript()` / `$this->pageStyle()` view helpers.** Register a page-specific JS/CSS asset from a
  `.phtml` view WITHOUT emitting a `<script>`/`<style>` tag — the helper appends it (cache-busted, deduped) to
  the layout's `pageScripts`/`pageHead` slot, keeping views markup-only. The `admin` + `auth` layouts now echo
  those slots too (the public layout already did).
- **`Tiger_Service_Authentication::establishSession()`.** Programmatic sign-in with no password round-trip —
  for a freshly-created or already-proven account (guest checkout, "just signed up → straight in"), reusing
  the same session-fixation protection as a real login.
- **Add-screen marketplace federation + the TigerPASS funnel.** A multi-source module registry (a `live-api`
  marketplace alongside the git Directory), "connect a marketplace," the TigerPASS acquisition funnel + nag,
  and the AI PR-review workflow.
- **Marketplace-served module detail for private (paid/PASS) modules.** A `live-api` marketplace serves a
  listing's review copy from its own index, so a paid module whose code repo is private still shows a real
  "View more" page — no public repo required.

### Fixed
- **The TigerPASS activation funnel accepts the real UUID license-key format** (the v7 UUID TigerLicense
  mints), not the old placeholder shape.
- **PASS listings show "View more" alongside "Get TigerPASS"** on the Add screen, so a module can be reviewed
  before subscribing.

## [0.45.0-beta] — 2026-07-30

### Added
- **Federation signing keypair in the `register` module.** On registration the module now mints (once) an
  Ed25519 signing keypair: the secret stays install-side (config, never transmitted), and the public half is
  published to the registry's `site/register` so it becomes authoritative when the domain verifies.
  `Register_Service_Status::signingSecret()`/`signingPublic()` expose it so a producer (a marketplace or shop)
  can sign its federation feed entries and a consumer can verify origin metadata integrity across any number of
  re-share hops. Fail-soft: no libsodium → registration just proceeds unsigned. (Completes the buyer-neutral
  half of feed signing; the producer sign/verify + registry public-key custody ship in the respective modules.)

## [0.44.0-beta] — 2026-07-29

### Added
- **Multi-source Module Manager registry.** `Tiger_Module_Registry` grows from a single feed to an **ordered
  list of sources** (`Tiger_Module_Source`), aggregated into the Add screen. Each source is a `git-index`
  (the free, reviewable directory) or a `live-api` (an operator marketplace), both fetched + cached
  independently — a down source is skipped (last-good served), never a hard fail. Modules dedupe by slug
  (lower-priority source wins, later ones enrich/append, each stamped with its `source_id`); taxonomy is
  unioned. Two removable defaults ship: `tiger-vendors` (the git directory) + `webtigers` ("marketplace #0",
  a live-api source, inert until `tiger.modules.marketplace` is set). Admin-declared sources live in the
  config tier (`tiger.modules.sources.<id>.*`), no table. Back-compat: `tiger.modules.registry` still works.
- **Optional site-registration module (`register`).** A first-party, bundled module that offers to register the
  install with a network authority — as a **dashboard widget** the user places / collapses / switches off, not
  a forced prompt. It **disables nothing** and touches no other module; the opt-out is switching the widget off
  or deactivating the module. Verifies **domain control** (the install auto-serves the token at
  `/.well-known/tiger-verify.txt`) + **email** (a magic link); `Register_Service_Status` is a read-only,
  gates-nothing capability other modules can detect.
- **Data-driven Add-screen filters.** The Module Manager's type/category filters render from the registry's
  `taxonomy.json` (folded into `index.json`), so a new module type needs no client code change.
- **Config-driven footer legal links.** Privacy/Terms links in the public footer come from config, surviving
  core updates.

### Changed
- **Retired directory sponsored placement.** The Vendor Registry directory is neutral (its own compiled order);
  promotion is an on-platform concern (a marketplace's points system), never a boost baked into the distributed
  catalog. `sponsored()`/priority merging removed from `Tiger_Module_Registry`.

### Fixed
- **Module deactivation was a silent no-op.** `Tiger_Application_Resource_Modules` read `inactiveSlugs()` (a DB
  query) before the DB adapter was guaranteed up — it threw, the catch swallowed it, and **every** module stayed
  active regardless of the Module Manager. Now bootstraps `db` before the strip. (Deactivation only ever worked
  by luck of resource ordering before this.)

## [0.42.0-beta] — 2026-07-26

### Added
- **Module delete — the "nuclear" option.** The Module Manager can now fully **delete** a non-core addon,
  not just deactivate it. `Tiger_Module_Installer::purge()` rolls back the module's own migrations (dropping
  its tables + data), **hard-deletes its scoped `config`/`option` rows** (its `<slug>.*` namespace, its
  `tiger.routing.override.<slug>.*` alias, and its entries in the `tiger.code.modules` active-set),
  unpublishes assets, drops the install row, and removes files — leaving nothing stranded. Guarded four
  ways behind a DANGER type-to-confirm modal: superadmin-only, **deactivated-first**, a typed-confirmation
  `<vendor>/<name>` token, and a dependency gate (refused while an active module requires it).
- **Module Manager UI.** Filter pills (All | Core | Addon) + a search box, one-line descriptions with a
  smooth more/less toggle, short license tags (BSD-3 | MIT | Commercial), and an `addon` source label;
  `Tiger_Module_Discovery` now falls back to the manifest `vendor` when no `author` is set.
- **Analytics dashboard + Traffic widget.** The in-app GA4 reports dashboard and its admin-dashboard
  Traffic widget render fully — top-line numbers, top pages/channels, and a Chart.js graph with a
  toggle legend and area fills. A new `useChart` view flag ships Chart.js only on pages that draw one.

### Fixed
- **The analytics chart never rendered.** Chart.js was nested inside the admin layout's `useDataTables`
  block, so a chart-only page never loaded it (`window.Chart` undefined). Split into its own `useChart`
  gate, loaded before jQuery/Bootstrap so its UMD build creates the `window.Chart` global.
- **Double search box on `/docs`.** The puma header rendered its built-in `Tiger_Search` launcher alongside
  a feature-filled `tigerHeaderSearch` slot; the built-in search is now a fallback shown only when the slot
  is empty (a feature that fills the slot replaces it).
- **`/backup` was entirely 500'ing** — `Backup_IndexController::_json()` was an incompatible override of the
  base signature (a PHP 8.5 fatal at class load); renamed to `_jsonBody()`.
- **`Signup_Service_Signup::create()`** issued the email-verify challenge after commit, outside the
  try/catch → a fully-committed account could report `result=0`; moved inside the transaction.
- **`Tiger_Model_PasswordHistory::recentForUser()`** ignored its `$limit` (ZF1 `fetchAll(Zend_Db_Select)`
  drops the count argument).

### Testing
- Promoted the PHPUnit harness to `main` and made it **CI-gated** (unit + integration + smoke on PHP
  8.1–8.5). **Coverage is measured in CI at 74.4% lines** with a ratcheting `MIN_COVERAGE` floor. Two
  reusable harnesses landed: the `SavepointAdapter` (a service's own `_transaction()` composes inside the
  per-test rollback) and a `ControllerTestCase` dispatch harness (covers action bodies with view-rendering
  off).

## [0.41.0-beta] — 2026-07-24

### Added
- **Modules own their schema across the lifecycle.** A module's `migrations/` now run on **activate**
  from the CLI too (parity with the admin UI), and `bin/tiger migrate` scans **first-party bundled
  `tiger-core` modules** — not just `application/modules` — via one authority
  (`Tiger_Module_Installer::migrationPaths()`) shared by the installer and the CLI. Fixes bundled-module
  migrations (e.g. `agent_attachment`) being missed by a bare `tiger migrate`. Deactivate leaves schema
  in place (additive-only).
- **Advisory module-compatibility metadata (`Tiger_Module_Compat`).** A module may declare the Tiger
  version range it was *tested* against — `"compat": { "tiger": { "min": …, "max": … } }` (legacy
  `requires.tiger` honored as the min). The Module Manager (rows + the Add-screen preview) shows a
  WordPress-style **"This module has not been tested for Tiger X.Y.Z"** notice — **never a block**; it'll
  most likely still run. The canonical running version is the new **`TIGER_VERSION`** constant
  (= `tiger-core`'s `Tiger_Version::VERSION` — the framework *is* Tiger, so they stay in lockstep).
- **Version-aware inter-module dependencies.** `configs/dependency.ini` `[requires] modules[]` entries
  may carry a constraint (`"billing >=0.5.0-beta"`). Activate surfaces requirements that are absent,
  inactive, **or too old**; deactivate prompts **"required by X, Y — deactivate anyway?"** (the reverse
  edge). Advisory throughout — a notification system, not a resolver; nothing is blocked or auto-installed.

### Changed
- `Tiger_Module_Installer::_checkRequires` no longer hard-blocks on `requires.tiger` (it was dead code —
  `TIGER_VERSION` was never defined); Tiger-version compatibility is now the advisory notice above. PHP
  version stays a hard gate (a genuine fatal).

## [0.40.0-beta] — 2026-07-24

### Added
- **File & image drag-drop for the TigerAgent aside.** Drop a file onto the agent rail (or use the
  paperclip) to attach it to your next message: images ride to a multimodal model as native vision
  input (via 0.36's `supportsVision`), documents (txt/md/csv/json/html/pdf/docx…) are text-extracted and
  folded into the turn, and store-only types (epub/mobi/zip) are handed to the agent to act on — the
  "here's my cover + epub" flow. New `agent/agent/uploadFile` endpoint + `agent_attachment` store (bytes
  on the shared media disk, private prefix, owner-scoped); attachments persist in the user message so
  chips re-render on reload.
- **Scoped dropzone (no window-drop collision).** The aside's drag-drop is bound to the aside element
  and `stopPropagation()`s its drag events, so a file dropped on the agent never also fires a page's own
  window-level drop handler (e.g. the Media library) — the two dropzones coexist unambiguously. When the
  aside is closed it doesn't intercept at all, so pages behave normally.

## [0.39.1-beta] — 2026-07-22

### Added
- **"Why Tiger" in the public nav.** The PUMA public header now leads with a `/why-tiger` link
  (before the Solutions mega-menu), pointing at the Why Tiger marketing page.

## [0.39.0-beta] — 2026-07-22

### Added
- **`WHY-TIGER.md`** — an evaluation brief written agent-to-agent: what Tiger is and does on the axes
  that matter (speed, structure, maintainability, extensibility, scalability, deployability), with the
  implementation language treated as immaterial. Linked from `README.md` and `AGENTS.md` so an agent
  pointed at the repo finds it where it already looks.
- **llms.txt featured-doc link.** `Seo_LlmsController` emits an optional `## For AI agents` link from
  `seo.llms.doc_url` (+ `seo.llms.doc_label`, `seo.llms.doc_desc`). Config-gated — unset ⇒ nothing
  emitted, so a stock/downstream install is unaffected; a platform site can surface its own brief.

### Added
- **Ships a default brand logo** (`themes/puma/assets/img/logo.jpg`, served at `/_theme/img/logo.jpg`), so a
  stock install has an Organization logo for structured data / share cards without uploading one. Point
  `tiger.site.logo` at it (a full URL) or override with your own.
- **Organization + WebSite JSON-LD now carry a `description`** — from `tiger.site.description`, falling back
  to `tiger.site.tagline`. `Seo_Service_Schema` emitted name/url/logo/sameAs but never a site description;
  now the site graph does, so crawlers get a one-line "what this is."

### Changed
- **CMS pages can now override shipped routes.** `Tiger_Controller_Plugin_PageDispatch` no longer only
  fills 404s — a published `page` whose slug matches a request now *wins*, even over a static route such
  as the `/vibe` marketing alias. This lets an admin replace any built-in landing page with real,
  editable, SEO'd CMS content just by giving a page that slug — no code, no route edit. The one guard is
  a reserved blacklist: every registered **module** namespace (`/admin`, `/api`, `/docs`, `/pay`, …) plus
  the core default-module system controllers stay off-limits, so a page can never shadow application
  routes. The reserved set is built per request from the live module list, so newly installed modules are
  protected automatically. The root `/` is unchanged (IndexController still serves the admin-chosen home
  page); unmatched slugs still 301 via `page_redirect` or fall through to a clean 404. Fail-open: a broken
  lookup never takes down routing.

## [0.36.0-beta] — 2026-07-21

### Added
- **Vision (multimodal) input for AI providers.** A `user` turn may now carry
  `images: [{mime, data:<base64>}, …]`; each adapter renders them in its native wire format — Anthropic
  `image` blocks, the OpenAI-compatible `image_url` content parts, and Gemini `inlineData`. Text-only
  turns are byte-identical to before, so this is fully backward-compatible.
  `Tiger_Agent_Provider_Factory::supportsVision($provider, $model)` reports capability — deliberately
  conservative (unknown model ⇒ `false`) so callers degrade to a caption/OCR pass rather than sending an
  image to a text-only model. Consumed by TigerRoundtable to choose native-image vs. caption per room.

### Fixed
- **OpenAI's newer models rejected `max_tokens`.** `Tiger_Agent_Provider_OpenAi` now sends
  `max_completion_tokens` (required by gpt-5 / o-series); the OpenAI-compatible base still defaults to
  `max_tokens` via an overridable `_maxTokensField()`.

## [0.19.0-beta] — 2026-07-17

### Added
- **Marketing pages + Solutions mega-menu.** The shipped marketing surface is now audience-segmented,
  all static (part of every download): a lean new **home** (`/`) that positions Tiger broadly and points
  at three audience paths; **`/vibe`** (the former home, repositioned as the SaaS-startup / vibe-coding
  pitch); and a new **`/agency`** page (one client or a hundred, white-label per tenant). The header's
  first nav item is a static **Solutions mega-menu** — a 2×2 card panel linking to `/cms`, `/agency`,
  `/vibe`, and a placeholder. Pretty routes `/vibe` + `/agency` are static aliases into the core
  `IndexController` (`_initMarketingAliases`).

## [0.18.0-beta] — 2026-07-17

### Added
- **TigerSEO — Article + BreadcrumbList JSON-LD (per-content rich results).** Completes the structured-
  data layer: every CMS page now emits a **BreadcrumbList** (Home → each path segment, the leaf labelled
  with the page's real title, intermediate segments humanized), and every **blog article** emits a
  **BlogPosting** node (headline, description, feature image via the media row, `datePublished`/
  `dateModified`, author as a `Person`, `publisher`→Organization, `isPartOf`→WebSite) alongside its own
  breadcrumb. Emitted as additional `@graph` blocks that cross-reference the site graph by `@id`, on the
  same `tigerJsonLd` head placeholder — the blog hands the schema builder its presented article (it never
  learns "blog"), and CMS pages derive the trail from the request path. Fail-soft; single-segment/home
  pages emit no breadcrumb. Smoke asserts the seeded page carries a valid BreadcrumbList.

## [0.17.0-beta] — 2026-07-17

### Added
- **Site Identity — an admin screen for the site's brand.** A new first-party `identity` module adds a
  **Site Identity** screen (under Settings) that finally surfaces the site **name** + **tagline** for
  editing, plus a **logo** and **favicon** (chosen from the Media Library or uploaded, via the platform
  media picker) and the **social profile URLs**. Everything writes to the config tier (live-override,
  no deploy) — and it's wired to what already consumes it: the **favicon** is emitted into the head
  (`rel="icon"` + `apple-touch-icon`, a single high-res square the browser scales — no derivative
  soup), the **logo** feeds `Organization.logo` and the **socials** feed `Organization.sameAs` in the
  JSON-LD. The screen has its **own ACL resource**, so access is grantable on its own — the seam for
  letting each org's admin manage its own identity in a multi-tenant install. Config is written at
  GLOBAL scope for now (the single site, guest-visible), isolated in one `_scope()` method so the
  future multi-site module can flip it to per-org.

## [0.16.0-beta] — 2026-07-17

### Added
- **TigerSEO — JSON-LD structured data (rich results / sitelinks layer).** Where the head meta/OG tags
  describe one *page*, this describes the *site as an entity*: a single `<script type="application/ld+json">`
  `@graph` carrying **Organization** (brand: name, logo via the media row with real dimensions, social
  `sameAs`), **WebSite** (publisher → Organization; an optional **SearchAction**/sitelinks-searchbox when
  `tiger.seo.schema.search_url` is set), and **SiteNavigationElement** (the primary menu, so Google can map
  site structure → sitelinks). Emitted once per request by `Seo_Service_Schema` into a `tigerJsonLd` head
  placeholder the public layout renders — no core edit, gone when the module is absent. Config-driven
  (`tiger.site.name`/`.logo`, `tiger.seo.social.*`, `tiger.seo.schema.*`) and fail-soft: a missing name,
  logo, or menu just omits that node. `<`/`>` are hex-escaped (`JSON_HEX_TAG`) so a value can never break
  out of the `<script>`. (BreadcrumbList + Article are the next slice.)

## [0.15.0-beta] — 2026-07-17

### Added
- **TigerSEO — sitemap + robots (public-URL mapping).** `/sitemap.xml` and `/robots.txt` are now served
  as **routes** (PHP-layer `Tiger_Routing_Overrides`, never docroot files — a physical file would shadow
  the route under cPanel's real-file-first `.htaccess`). A new core registry **`Tiger_Sitemap`** lets any
  module declare its public (guest) URLs from its Bootstrap — CMS pages and blog articles map themselves
  (each owns its URL form; the resolver never learns content types), and TigerDocs / a marketplace / any
  module registers its own. The registry is core (like `Tiger_Dashboard`), so declaring public URLs never
  depends on the SEO module. `robots.txt` disallows the non-public app paths (`tiger.seo.robots.disallow`,
  per-org config) and points crawlers at the sitemap. Org-scoped, guest-readable, fail-soft. (Per-request
  build for now; a fingerprint cache is the scale follow-up.)
- **TigerSEO — Phase 2 (Open Graph + Twitter).** `Seo_Service_Head` now emits `og:title` / `description` /
  `type` (article vs website) / `url` / `site_name`, `article:published_time`/`modified_time`, and a
  `twitter:card` (large-image when there's an image; Twitter reads the `og:*` for the rest — no
  duplication). **`og:image` is resolved through the `media` row** to a real absolute URL + true
  `og:image:width`/`height`/`type`/`alt`. Source precedence: the page's own `meta.seo.og_image_id`, else —
  for a blog article — its **hero/feature image** (folded in via the resolver's `$overrides` seam), else a
  site-wide fallback (`tiger.seo.og_image`, per-org via config). Fail-soft: an unresolvable image just
  omits the tag. (Also fixed an implicit-nullable `$request` deprecation on PHP 8.4+.)

## [0.14.0-beta] — 2026-07-17

### Changed
- **`org_id` is now stamped on every tenant write, like `created_by`.** `Tiger_Model_Table` auto-stamps
  `org_id` from the current org (`setOrg()`, wired from the authenticated membership in the Authorization
  plugin) on any table that has the column — so content is *owned* instead of left at the empty default,
  with no per-module boilerplate. An explicit `org_id` still wins; system/global writes (no org) keep `''`.
  Fixes CMS pages + blog articles, which never stored `org_id`.
- **Public read dispatch resolves the site org.** `Tiger_Model_Org::siteOrgId()` (configured
  `tiger.site.org_id`, else the founding org) is what page/article dispatch scopes to; `_orgScope('')`
  resolves to it, so a public read finds the site's own content, not just shared `''` rows. The read scope
  stays `[org, '']`, so nothing 404s during the transition. This is the exact seam a future multi-site
  module overrides per request host (`setSiteOrgId()`) — the base stays single-site and dumb.
- Migration `0033` backfills legacy `page.org_id = ''` content to the site org.

### Added
- **TigerSEO — Phase 1 (the head registry).** A new bundled `seo` module makes the data Tiger already
  collects actually reach the `<head>`. Core hygiene: the public PUMA layout now renders through TigerZF's
  own `headTitle`/`headMeta`/`headLink` placeholder containers (previously hardcoded `<title>` + a raw
  `pageHead` echo, with no meta description ever emitted). `Seo_Service_Head` maps a page's unified
  `meta.seo` onto those containers — **title, meta description, robots (`noindex`/`nofollow` only when
  restricted), and canonical (explicit or self-referencing)** — reached by `Seo_Plugin_Head` for CMS pages
  and a `class_exists`-guarded call from the blog article controller. Uninstall the module and the head
  still renders, with less. (OG/Twitter, hreflang, sitemaps, JSON-LD are later phases.)
- **Migrations can run PHP.** `Tiger_Db_Migrator` now executes a `fn($db)` step as well as an SQL string
  (split by type, so a SQL string is never mistaken for a callable) — for DATA migrations SQL can't
  express cleanly.

### Changed
- **Unified page SEO metadata onto `page.meta.seo`.** The CMS wrote a flat `meta.description`; the blog
  already wrote nested `meta.seo`. The CMS now writes `meta.seo.description`, and migration `0032` moves
  existing rows — one shape, not two (no tolerant reader kept around to preserve the split forever).

## [0.13.1-beta] — 2026-07-17

### Fixed
- **Dashboard "Customize" button did nothing.** The dashboard's inline script runs at parse time, but
  Bootstrap's JS loads in the layout footer *after* it — so `new bootstrap.Modal()` was called against an
  undefined `window.bootstrap`, leaving the modal null and the click handler unattached. Now the modal is
  created lazily on first click (when Bootstrap is loaded), matching how every other admin view does it.

## [0.13.0-beta] — 2026-07-17

### Added
- **Customize the dashboard — hide/show widgets per user (WP "Screen Options" style).** A **Customize**
  button (top-right, where the redundant breadcrumb was) opens a modal listing every widget the user can
  see, each with an on/off switch. A hidden widget is **not rendered** (its body does no work) — it stays
  in the page as a lightweight header shell out of the Muuri grid; switching it back on fetches its body
  via `/api` (`System_Service_Dashboard::widgetBody`) and drops the card into the grid **live, no reload**.
  The hidden set persists per-user in the lazy option tier (`tiger.dashboard.prefs`) alongside the
  existing layout. Also **removed the dashboard breadcrumb**.
- **"Refresh directory" button in the Module Manager.** The registry index is cached ~3h, so a newly
  published listing could take that long to appear under Modules → Add New. A refresh control now
  re-fetches the catalog (and the sponsored overlay) on demand — `Tiger_Module_Registry::index()` /
  `search()` / `available()` / `sponsored()` take a `$refresh` flag, threaded through
  `System_Service_Modules::search` (`refresh` param) to the Browse view's button.

## [0.12.1-beta] — 2026-07-17

### Fixed
- **`Tiger_Module_Github`: dropped the deprecated `curl_close()`.** On PHP 8+ the `CurlHandle` is freed
  by GC when the handle leaves scope, so the call was already a no-op — and PHP 8.5 emits `E_DEPRECATED`
  for it. Removing the dead line silences the notice (which the update checker's GitHub fetches were
  tripping) with no behavior change on 8.1–8.5.

## [0.12.0-beta] — 2026-07-17

### Added
- **Update screen — "What's new" per update.** The Updates screen now shows each offered version's
  changelog section beside the version bump. `Tiger_Update_Checker::notes()` fetches the target's
  `CHANGELOG.md` from its repo **at the new release ref** (not the installed copy) and slices out the
  `## [<version>]` section; the controller attaches it to each pending item and the view renders it in a
  collapsible "What's new in x.y.z". Tries the tag first, then the default branch (`main`/`master`) — a
  tag's tree can predate its changelog entry, and the offered version always sits at the top of the
  branch. File-cached by version, fail-soft to version-numbers-only when a repo ships no changelog or the
  section isn't found. One source of truth — the `CHANGELOG.md` every Tiger repo already maintains (no
  separate release-notes file).

## [0.11.1-beta] — 2026-07-16

### Changed
- **Module registry points at the renamed repos** — `Tiger_Module_Registry` now reads its index from
  `WebTigers/TigerVendors` and its sponsored overlay from `WebTigers/TigerSponsors` (both renamed for
  naming consistency, every repo `Tiger*`). Config-overridable via `tiger.modules.registry` /
  `tiger.modules.sponsors`.

## [0.11.0-beta] — 2026-07-16

### Added
- **Location settings screen** (System → Location) — selectable geocoding/IP adapters
  (Nominatim / AWS Location / ip-api) with per-adapter fields, **secrets encrypted at rest**
  (`Tiger_Crypto`), a per-provider+IP APCu cache, and a live "test" button. The `Tiger_Location` facade
  is now admin-configurable with no deploy.
- **Login: most-targeted accounts** — `Tiger_Model_Login::topFailures()` surfaces the accounts taking
  the most failed sign-ins (feeds the security dashboard widget).

### Changed
- Dashboard widget collapse animates via `TigerDOM` (no `d-none` swap); the whole card header is the
  drag handle, with a collapse toggle (security-plugin-style chrome).

## [0.10.0-beta] — 2026-07-16

### Added
- **Dashboard widget platform API.** A module-registered widget registry (`Tiger_Dashboard`) renders on
  an even-column, collapsible **Muuri** drag-drop grid, with each user's layout persisted in the lazy
  scoped **option store** (`Tiger_Model_Option`, migration 0031 — on-demand per-user/entity state, not
  eager config). Modules add a dashboard card from their Bootstrap with no core edit; TigerShield's
  shield card is the first consumer.

## [0.9.0-beta] — 2026-07-16

### Added
- **reCAPTCHA settings screen** (System) — a first-party admin surface over the reCAPTCHA controls, with
  a shared `Tiger_Recaptcha` reader/writer so other screens (e.g. TigerShield) stay in lockstep. The
  site key is public; the secret lives in `local.ini`.

### Fixed
- Release-ZIP CI hardening — `--clobber` the vendored-zip upload, pin the checkout to the tag, strip the
  vendored `.git` from the artifact; the composer update path seeds a safe `gitconfig` so a `vendor/`
  ownership mismatch stays quiet.

## [0.8.1-beta] — 2026-07-16

### Added
- **The Updates screen actually applies the platform update** — Composer where it can run, an atomic
  `vendor/`-ZIP swap where it can't (the no-shell / cPanel path).

### Fixed
- Update backups are kept **out of** `modules/`, and a stray directory can never brick boot.
- `build-app-bundle` strips the vendored `.git` (a source-install artifact).

## [0.8.0-beta] — 2026-07-16

### Added
- **Friendly `/login` + `/logout` aliases** and a signed-out confirmation page.

## [0.7.1-beta] — 2026-07-15

### Added
- **Public `/cms` landing** — positioning Tiger as the modern WordPress alternative, with **two install
  paths**: a one-file cPanel web installer and Composer. The installer downloads as a direct `.zip`
  (no GitHub bounce); ships the web-installer design-of-record + the full-app bundle build script.

### Changed
- **`ext-sodium` is no longer required** — `Tiger_Crypto` bundles `paragonie/sodium_compat`, so
  libsodium-dependent features (encryption at rest, TOTP) run on hosts without the extension.

## [0.7.0-beta] — 2026-07-15

A large release: installable themes, the CMS page builder, the Media Library, the Add-Module directory,
and the Code Area all landed or were rebuilt. See [THEMES.md](THEMES.md), [MEDIA.md](MEDIA.md), and
[CODE.md](CODE.md) for the design-of-record docs.

### Added
- **Installable themes (theme-as-a-module).** A theme shipped as a `theme-<name>` module resolves as the
  active theme (path-based, no build); **file-based theme pages** (`content/*.phtml`) + **builder
  components** with a self-describing `tiger:page` / `tiger:block` hint; per-page layout selection
  (including `layout="none"` for a verbatim page); **context-aware resolution** (admin/auth fall back to
  the base theme so a public theme can never break the back office); and Module-Manager **activation**
  (preview → activate → asset symlink). Home falls back to the active theme's `content/index.phtml`.
- **CMS page builder (GrapesJS).** A Bootstrap 5 block library, live menu blocks, a head/scripts editor,
  a Tiger-palette reskin + uniform block icons, and Image/Video blocks wired to the Media Library. The
  CMS code editor gains CodeMirror `htmlmixed` (color + folding), a resizable pane, a Word-style find
  bar, and a one-click Reformat.
- **Theme templates in the CMS** — surface the active theme's page templates with **fork-on-edit**
  (customize a theme page without touching its file), split across Pages / Theme Templates tabs.
- **Media Library, rebuilt on TigerUpload** — masonry portfolio, wider thumbnails + a Dimensions column,
  a shared Edit modal (title/caption/alt/visibility), Copy-URL, one-click Delete, and full-page
  drag-drop; plus **per-org filename obfuscation** (public/private) with a settings screen.
- **Add-Module directory revamp** — tabs, upload + drag-drop install, a type filter, free/pro badges,
  installed state, Muuri masonry, a full-height hero, a screenshot gallery + lightbox, and self-hosted /
  YouTube / Vimeo video; themes preview + install via the registry (`theme.json`).
- **Code Area + code modules** — discovery recognizes a `code` module (`module.json` + `snippets/`); a
  module-snippet importer keeps files as the source of truth (never copied to the DB); a read-only
  CodeMirror view-source modal.
- **TigerUpload vendored** — a headless upload engine (one upload → N independent renderer subscribers);
  the Add-Module upload and the Media Library both ride it.
- Persisted **update history** + a version-tag CI assert.

### Changed
- **PUMA upgraded to Bootstrap 5.3.8** (readable, non-minified).
- The sponsored-placement overlay moved to its own repo.

### Fixed
- PUMA: headings use `--bs-primary` (not an undefined var); a readable secondary in light mode.

## [0.6.0-beta] — 2026-07-12

The first **vendored release** — this tag ships a pre-resolved `vendor/` ZIP (attached by CI) that
the no-shell core self-updater swaps in atomically.

### Added
- **API discovery (OpenAPI/Swagger).** `Tiger_OpenApi_Generator` reflects `@api` services + Forms into
  an OpenAPI 3 doc; `GET /api/openapi` serves it opt-in (`tiger.api.discovery`). `/api` is verb-agnostic.
- **Stateless `/api` auth.** `Authorization: Bearer tgr_…` (a `personal_access_token` `user_credential`
  factor) authenticates statelessly — same ACL + services, no session/cookie; CSRF skipped in token
  mode. `Tiger_Service_Token` mints/lists/revokes.
- **Module dependency provisioning.** `Tiger_Vendor` (+ `Tiger_Vendor_Environment`) installs a module's
  third-party PHP libs on no-Composer hosts (Composer / pre-resolved bundle / raw tarball → a shared
  `vendor-libs/` autoloading store, one-version-enforced) and front-end `asset` deps into a module.
  See [DEPENDENCIES.md](DEPENDENCIES.md).
- **One-click Updates screen** (`/system/updates`, superadmin) — TigerCore + modules, checkboxes,
  Update All, live step log. Modules self-install (no shell); **core self-update** via an atomic
  `vendor/` swap (`Tiger_Update_Core`: download → verify → swap → health-check → rollback), fed by a
  CI-built vendored release ZIP.
- **ACL Simulator** (`/system/acl`, superadmin) — `Tiger_Acl_Acl::explain()` answers "why am I locked
  out?" with the deciding rule (inheritance-aware) or deny-by-default. See [ACL.md](ACL.md).
- Homepage performance + API marketing sections; `MANIFESTO.md`, `ACL.md`, `DEPENDENCIES.md`.

## [0.5.1-beta] — 2026-07-10

### Security
- **Login responses no longer echo the identity object.** `AuthController::loginAction` /
  `otpAction` returned the full identity (`user_id`, `org_id`, `email`, `username`, `org_name`,
  `role`) in the success JSON, but the client only ever uses `redirect`. Trimmed to
  `{result, redirect}` (+ `twofa`) — least-disclosure: no user/org IDs, email, or role in a
  response body that lands in logs, browser history, and analytics captures. The session identity
  itself is unchanged (`_buildIdentity` still carries what the app needs server-side); a client that
  genuinely wants the current user calls the dedicated whoami, **`GET /auth/me`**.

## [0.5.0-beta] — 2026-07-10

### Changed
- **Docblocks standardized across the whole framework** — every `@api` class and public method now
  carries the reference contract (`@api`/`@internal` on classes; `@param`/`@return`/`@throws` on
  public methods) per the new **"Docblocks — the reference contract"** section in `AGENTS.md`. This
  is the machine-readable source the TigerDocs **reference generator** reads to produce API-reference
  pages, so the docblocks are now a first-class deliverable, not just comments. ~127 files touched
  across `Tiger_*` (library) and `core/` + first-party modules; comment-only, no behavior change.

## [0.4.0-beta] — 2026-07-10

### Added
- **`Tiger_Admin_Nav` — a top-level admin-sidebar nav registry.** Sibling of `Tiger_Admin_Settings`:
  where that adds a page under the **Settings** submenu, this lets a module add a **top-level** item
  to the admin sidebar from its Bootstrap — no core edit, ACL- and activation-gated for free. The
  PUMA `admin-menu` partial merges registered items in ahead of Settings. (First consumer: TigerDocs'
  in-admin **Help** center.)

## [0.3.0-beta] — 2026-07-10

### Added
- **`custom.css` — a theme override playground.** PUMA now ships `themes/puma/assets/custom.css`,
  loaded **last** in every layout (public / auth / admin), after `default.css` + skin + the
  layout-specific CSS — so anything in it wins the cascade. It's the safe place to try style
  overrides before deciding whether they belong in the theme proper; empty it to return to stock.
  Ships with an **experimental GitHub / Primer–flavored** pass on the auth cards (sign-in / lock /
  sign-up) and the docs prose — spacing, padding, margins, underlined H1/H2 — using `--bs-*` vars
  so it stays light/dark + skin aware.

## [0.2.1-beta] — 2026-07-09

### Fixed
- **Dropdown menus could render transparent.** Bootstrap derives `.dropdown-menu` background from
  `--bs-body-bg` with no fallback, so if that variable failed to resolve in a given context the
  menu went `transparent` and page content showed through it (visible on the header theme/lang/skin
  switchers over dark backgrounds). PUMA now sets an explicit, theme-aware opaque background with a
  concrete light/dark fallback.

## [0.2.0-beta] — 2026-07-09

### Added
- **Header regions in the PUMA public header.** The navbar now exposes two named regions a
  feature can fill without editing the theme (via `Zend_View` placeholders — the two-step view
  renders the action script before the layout, so a view script can contribute header chrome):
  - `tigerHeaderSearch` — a **centered search slot**. Empty by default (collapses to nothing);
    TigerDocs fills it with its ⌘K search launcher. Any feature can drop a search trigger here.
  - `tigerHeaderAuth` — the **sign-up / sign-in (or Dashboard) slot**. The theme renders a
    sensible default; a feature may override the whole region.
- **Restructured public navbar** to `[ brand ] [ menu ] [ · search · ] [ switchers ] [ sign up ]
  [ sign in ]`, and added a **Sign up** CTA (→ `/signup`) plus a first-party **Docs** link
  (→ `/docs`).

### Note
- **Versioning during beta.** This is the first **minor** bump (a feature — the header regions).
  Because `^0.1.0-beta` won't accept `0.2.x` (Composer's `0.x` caret locks the minor), the
  skeleton's constraint moves to a beta-line range (`>=0.1.0-beta <1.0.0`) so `composer update`
  keeps working across beta minors — see `webtigers/tiger`.

## [0.1.0-beta.3] — 2026-07-09

### Fixed
- **Language switcher respects `/xx/` URL prefixes.** On a locale-prefixed URL (e.g. `/en/docs`),
  the header switcher (`tiger.prefs.js`) now rewrites the prefix and navigates (`/en/docs` →
  `/es/docs`) — a `/xx/` prefix outranks the cookie (and resets it to match), so setting the cookie
  alone was silently overridden. On non-prefixed URLs it still just sets the cookie and reloads.

## [0.1.0-beta.2] — 2026-07-09

### Added
- **Module assets + deps in the scaffold + lifecycle.** `make:module` now emits optional
  `layouts/`, `assets/`, and `configs/dependency.ini` stubs. On **activate**, a module's `assets/`
  (if present) is symlinked into `public/_modules/<slug>` (`Tiger_Module_Installer::publishAssets`);
  **deactivate** removes it (`unpublishAssets`). **`Tiger_Module_Dependency`** adds lazy, no-boot-cost
  dependency *alerts* (never blocks): activate warns of required modules that aren't active
  (`missing()`), deactivate surfaces modules that depend on this one (`dependents()`) — both read
  `configs/dependency.ini` on demand. Wired into `bin/tiger module:activate|deactivate` and
  `System_Service_Modules`.
- **`bin/tiger link:assets`** + **`Tiger_Install::linkPublicAssets()`** — (re)create the webroot's
  `_theme`/`_tiger` symlinks with absolute targets computed from the app root. The failsafe way to
  wire assets on any host (recreate links, never copy); `--webroot` handles the cPanel split layout
  (`~/public_html` above the app). Idempotent; refuses to clobber a real directory. Reusable by the
  web installer.

## [0.1.0-beta.1] — 2026-07-09

First public **beta** of the Tiger platform Core — the kernel + multi-tenant substrate on
TigerZF (ZF1 for PHP 8.1–8.5). Beta: functional and running, API not yet frozen.

### Platform
- **Entry & bootstrap** — `Tiger_Application` front door (proxy/ALB normalization, path
  constants, `custom.php` hook, guarded dispatch) + `Tiger_Application_Bootstrap` base the app
  extends. Four-tier config cascade (`core.ini` ← `application.ini` ← `local.ini` ← DB).
- **Multi-tenant substrate** — `org` / `user` / `org_user` (membership = tenancy boundary +
  role carrier); auth split into `user_credential` (durable factors) + `auth_challenge`
  (one-time proofs).
- **Webservices (`/api`)** — the TIGER message pattern: one endpoint, routing in the message,
  `Tiger_Ajax_ServiceFactory` → `Module_Service_*`; standard response envelope; DataTables
  server-side processing built in.
- **Authorization** — `Tiger_Acl_Acl`, deny-by-default, role-on-membership, `acl.ini` + DB.
- **Auth & session** — `Tiger_Service_Authentication` (email-or-username identity resolution),
  DB-backed sessions with role-tiered idle TTL, server-authoritative auto-logout.

### Features
- **CMS** — `Tiger_Model_Page` content store (org-scoped, versioned, redirects) +
  `Tiger_Cms_Renderer` (markdown / html / trusted phtml / GrapesJS builder), slug dispatch.
- **Theming** — PUMA (vendored Bootstrap 5, zero-build) + swappable CSS-variable skins;
  theme-as-a-path with core-view fallback.
- **Routing overrides** — `Tiger_Routing_Overrides` + `Tiger_Controller_Plugin_RouteOverride`:
  modules declare pretty public routes (config-tier, admin-overridable) applied at the PHP
  layer — no web-server config (see ROUTING.md).
- **Admin framework** — `Tiger_Controller_Admin_Action` base + the `Tiger_Admin_Settings`
  registry; the house admin-screen template (see ADMIN.md).
- **UI/UX primitives** — vanilla, zero-dep: TigerButton, TigerDOM (reveals + notify/toast),
  TigerValidate (convenience validation), password strength, address autocomplete.
- **Forms** — `Tiger_Form` (array schema, ViewHelper-only, CSRF); convenience validation runs
  the same validators on blur and at submit; `Signup_Form_Signup` is the reference form.
- **Media** — storage-adapter pattern (local / S3, GCS/Azure planned) + scanner hooks.
- **Location** — `Tiger_Location` facade + capability-based adapters (Nominatim / AWS / IpApi);
  `Tiger_I18n_Country` (biased, localized ISO-3166 list).
- **i18n** — owner-prefixed translation keys, language-only locales, DB override tier.

### Tooling
- **`bin/tiger` CLI** — `migrate` / `migrate:status` / `migrate:rollback`, `install:admin` /
  `install:secrets` / `install:storage`, `make:module`, `crypto:rekey`, and the module manager
  (`module:install` / `activate` / `deactivate` / `remove` / `list`).

### Docs
- ARCHITECTURE, FEATURES, WEBSERVICES, ROUTING, ADMIN, AGENTS — the platform documents itself
  in-repo for AI + human contributors.

### Licensing
- **BSD-3-Clause**; Tiger™/WebTigers™ trademarks reserved (see LICENSE / TRADEMARKS.md).

[0.5.1-beta]: https://github.com/WebTigers/TigerCore/releases/tag/v0.5.1-beta
[0.5.0-beta]: https://github.com/WebTigers/TigerCore/releases/tag/v0.5.0-beta
[0.4.0-beta]: https://github.com/WebTigers/TigerCore/releases/tag/v0.4.0-beta
[0.3.0-beta]: https://github.com/WebTigers/TigerCore/releases/tag/v0.3.0-beta
[0.2.1-beta]: https://github.com/WebTigers/TigerCore/releases/tag/v0.2.1-beta
[0.2.0-beta]: https://github.com/WebTigers/TigerCore/releases/tag/v0.2.0-beta
[0.1.0-beta.3]: https://github.com/WebTigers/TigerCore/releases/tag/v0.1.0-beta.3
[0.1.0-beta.2]: https://github.com/WebTigers/TigerCore/releases/tag/v0.1.0-beta.2
[0.1.0-beta.1]: https://github.com/WebTigers/TigerCore/releases/tag/v0.1.0-beta.1
