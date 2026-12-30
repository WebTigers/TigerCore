# Driving this Tiger site as an AI agent

Tiger is driven through **one endpoint, `/api`**. Everything a screen in the admin does, it does by
calling `/api`; an agent can make the same calls, with exactly the same permissions as the account it
signs in as. Nothing here gives an agent more than that account has.

This guide is about *driving* the site. To learn how Tiger itself is built — before you write a module,
a theme or any code — read the docs in §6; §7 lists where Tiger lives on the web.

<!-- tiger:start-skill -->

## 1. Discover what you can call

`GET /api/openapi` returns an OpenAPI 3 document listing **every operation your account may call, and
nothing else**. Sign in first (a browser session, or a Bearer token — see §3); without one it returns 404.

Each operation carries:

- `x-tiger-message` — the `{module, service, method}` to send (§2);
- `x-tiger-read-only` — `true` for a read. `false` means it changes data. When in doubt it says `false`;
- `requestBody` — the fields the method takes, with types and which are required;
- `summary` / `description` — what it does.

Read this document once per session instead of guessing method names.

**Then call `system/overview/get` (admin accounts).** One read answers what you'd otherwise piece together
from several calls: the site's name and host, Tiger version, active theme, languages, how many pages,
menus and media items there are, whether MCP and the in-app agent are on, and — when the Coming Soon module
is installed — `holding_page.showing`: whether visitors see the site or the holding page right now.
`comingsoon/settings/get` returns the holding page's own settings.

`environment` holds the site's PHP limits. **Check it before an upload or a module install:**
`environment.upload_limit` is the largest file the site accepts (often only 2 MB on stock PHP),
`environment.low` lists any limit worth raising, and `environment.how_to_raise` says how to raise it on
this site. A request over the limit comes back with `data.reason = "request_too_large"`.

## 2. Make a call

```
POST /api
Content-Type: application/x-www-form-urlencoded
X-Requested-With: XMLHttpRequest

module=cms&service=page&method=datatable&length=10
```

Every response has the same shape:

```json
{ "result": 1, "data": {}, "redirect": null, "form": null,
  "messages": [{ "message": "Saved.", "class": "success", "field": null }] }
```

- `result` — `1` success, `0` failure.
- `form` — per-field validation errors, keyed by field name.
- `messages[].field` — ties a message to a field.

The URL form `POST /api/<module>/<service>/<method>` is equivalent. A write never runs over `GET`.

## 3. Authenticate — prefer a token

**A Bearer token is the clean path for an agent.** From a signed-in session, mint one:

```
POST /api   module=tiger&service=token&method=create
→ data.token = "tgr_…"   (shown ONCE — keep it out of logs and shared documents)
```

Then send `Authorization: Bearer tgr_…` on every call. A token call uses no session and **needs no CSRF
token**. List yours with `tiger/token/all`, revoke with `tiger/token/revoke`.

**With a browser session instead:** a write that validates a form also needs that form's `_csrf` value.
Each form has its own, so a token from one form does not work for another. Ask for the right one instead
of looking for the screen that renders the form:

```
POST /api   module=tiger&service=csrf&method=get&operation=cms/page/save
→ data.token   (send it as _csrf)   data.required = false means this write needs none
```

`data.required = null` means the method doesn't declare which form it validates, so the site can't tell
you; use a Bearer token for that call.

The token is **not single-use**: it stays valid for that form, for every write that uses it, until it times
out (`data.expires_in` seconds) or your session ends. A refused token says which problem it was —
`data.csrf.reason` is `missing` (none issued for that form in this session, or it timed out) or `mismatch`
(you sent another form's token). Either way, get a fresh one with `tiger/csrf/get`. A Bearer token avoids
all of this, which is the main reason to use one.

## 4. Before you change anything

- Prefer reads until you know what you'll change (`x-tiger-read-only: true`).
- If your account may call `backup/backup/run`, take a backup first; `backup/backup/restore` puts it back.
- Go one call at a time rather than in parallel bursts. Errors are `result: 0` with a message — read it.
- A wrong method name returns `data.available`: the methods of that service you may call.

### Getting images and files into the media library

`media/media/upload` takes one multipart file per call, which an agent often can't send. Give the site a
URL instead and it downloads the file itself:

```
POST /api   module=media&service=media&method=fetchUrl&url=https://example.com/cover.jpg
→ data.media   (the same item upload returns: media_id, url, width, height, …)
```

- `urls[]` takes up to 10 at once; the reply is `data.items`, one `{url, result, media | message}` per URL.
- The file must be on the public internet over http(s) on the standard ports. Private, local and cloud-metadata
  addresses are refused, and so is anything over the site's upload size limit.
- The same type allow-list and scanning as an upload apply. A URL with no usable extension is named by what
  it serves (`render.php?id=3` that returns a PNG is stored as `render.png`).
- Fetching the same file twice returns the existing item with `data.existing = true`, so a retry is safe.
- Use `media_id` (or `data.media.url`) when you place the image on a page.

**Folders.** `folder=assets/img` on `upload` or `fetchUrl` puts the item in a library folder (default: the
root). `media/media/datatable` with `folder` lists one folder (`/` = the root) and always returns
`data.folders`, the library's folders with their item counts. To reorganise:

- `media/media/move` `media_ids[]=…&folder=archive` — move items (up to 500; all or nothing).
- `media/media/moveFolder` `from=site/img&to=assets/images` — move or rename a folder with everything under
  it; `to=` (empty) lifts its contents to the root.

A folder is only a label: moving never changes a file's URL, so pages that already use it keep working.

**A whole site's files at once — a zip.** Add `expand=1` to `upload` (a zip file) or `fetchUrl` (a single
`url` that serves a zip). Every file in the zip is stored the same way, in `<folder>/<its folder in the zip>`:

```
POST /api   module=media&service=media&method=fetchUrl&url=https://example.com/site.zip&expand=1&folder=site
→ data.items[]   { path: "img/hero.jpg", result: 1, media: { media_id, url, folder: "site/img", … }, existing }
  data.stored / data.existing / data.failed
```

`data.items` maps each path in the zip to the library item it became, so you can rewrite relative
references (`img/hero.jpg` → `media.url`). Each file succeeds or fails on its own; hidden files and
`__MACOSX/` are skipped, and a zip inside the zip is stored as a file, not unpacked. A zip with too many
files or too much content is refused whole.

### Public forms — a contact form and an email signup

Two forms are built in, so a site never needs a hand-built mail script. Each is a normal `/api` call that a
visitor who isn't signed in may make; they are **not** under "form" or "contact" in `/api/openapi`, so look
for them by these names:

| Form | Call | Fields |
|---|---|---|
| **Contact form** (`mailform`) — a visitor's message is emailed to the site owner | `mailform/mailform/send` | `name`, `email`, `message` (required); `subject`, `subscribe=1`, `form` (a label for the inbox) |
| **Email signup** (`newsletter`) — a double opt-in subscriber | `newsletter/subscribe/subscribe` | `email` (required); `name`, `source` |

- **On a page, use the shortcode:** `[mailform]` and `[newsletter_form]` draw a ready form. A theme with its own
  markup can post the same field names to `/api` instead.
- **Who receives a contact message is a site setting, never a field.** An admin sets it with
  `mailform/mailform/saveSettings` (`recipient`); `getSettings` reads it. Until one is set, `send` refuses and the
  shortcode draws nothing. The visitor's address becomes the email's Reply-To.
- **Anti-bot fields:** send `_hp` empty (a filled honeypot is accepted and silently dropped) and, from a rendered
  form, `_t` = the Unix time it was drawn (a submit under a few seconds later is refused). Omit `_t` when there is
  no form. Neither call needs a CSRF token; reCAPTCHA applies when the site has it on.
- **`result: 0` on `send` means the message was not emailed** — show the visitor the message and keep their text.
  It is still saved in the owner's inbox (`mailform/mailform/datatable`, admin).
- `/api/openapi` lists these to a guest only when the site has public discovery on; signed in, you see them
  alongside everything else your account may call.

## 5. Code, files and themes — TigerForge and Scout

Writing code or module files, and reading the codebase, are **not** `/api` operations. They are the agent
tools **Scout** (read: inventory, tree, file, grep, the module guides) and **TigerForge** (write a module
file, scaffold a module). Two ways to reach them:

1. **The in-app AI Agent** — Admin → Settings → AI Agent. It needs an AI provider key; once connected it
   runs inside the admin with your account's permissions.
2. **MCP** at `/mcp` — for an external agent. An admin switches it on and mints a token (Admin → Settings →
   MCP Server). Scout and TigerForge appear as the tools `agent__scout__*` and `agent__forge__*` when the
   token's scope includes the `agent` module; they need the superadmin role (scaffolding a module needs
   developer). `agent__scout__guide` returns the platform's coding conventions — read it before writing code.

MCP's `tools/list` is the same catalog as `/api/openapi`, plus those agent tools. An MCP token may make 600
calls an hour.
