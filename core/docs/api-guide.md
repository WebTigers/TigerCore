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
Each form has its own, minted when the screen that holds the form is rendered, so a token from one screen
does not work for another form. This is the main reason to use a Bearer token.

## 4. Before you change anything

- Prefer reads until you know what you'll change (`x-tiger-read-only: true`).
- If your account may call `backup/backup/run`, take a backup first; `backup/backup/restore` puts it back.
- Go one call at a time rather than in parallel bursts. Errors are `result: 0` with a message — read it.
- A wrong method name returns `data.available`: the methods of that service you may call.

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
