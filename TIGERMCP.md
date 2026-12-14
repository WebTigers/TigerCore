# Tiger — TigerMCP (Tiger as an MCP server)

How an external AI client — Claude Desktop, Claude Code, Cursor, ChatGPT — drives a Tiger install
through the **Model Context Protocol (MCP)**, over the **same token-authenticated, ACL-gated `/api`
surface** the browser and the in-app agent already use. Read this before building the `/mcp` endpoint,
the tool reflection, or the stdio bridge. For the `/api` model read [WEBSERVICES.md](WEBSERVICES.md); for
the in-app agent read [TIGERAGENT.md](TIGERAGENT.md); for the sibling extension axis read
[TIGERSKILLS.md](TIGERSKILLS.md) (§7 frames Skills vs MCP); for the admin-screen template read
[ADMIN.md](ADMIN.md).

> **Status: ALL FOUR increments BUILT.** The `modules/mcp` core module ships the JSON-RPC
> endpoint (increment 1 — `initialize` / `tools/list` / `tools/call` / `ping`, Bearer auth, `tools/list` from
> `Tiger_Agent_Tools::catalog(role)`, `tools/call` proxied to `/api`) AND the connect experience (increment 3
> — the zero-Node PHP **stdio bridge** `bin/mcp-bridge.php` + the admin **Connect screen** `/mcp/admin`:
> enable toggle, mint/list/revoke tokens, copy-paste `mcpServers` config for npx-`mcp-remote` or the PHP
> bridge, bridge download). Tool arguments are **typed** (increment 2 — `tools/list` `inputSchema` from each
> method's `@apiRequest` Form). Tokens are **scoped** (increment 4 — a module allow-list + read-only + org-
> scoping in the `option` tier, `Tiger_Mcp_Token`), every call is **metered** (soft per-token rate limit) and
> **audited** (`Tiger_Log`), and an org-scoped token dispatches **as the org** (no bound user) via a
> `ServiceFactory` identity override. **OFF by default** (`tiger.mcp.enabled`). This doc is the design-of-
> record. Shape: **inbound**, a **stdio bridge** to **one** endpoint, **`/mcp`**, a **core module OFF by default**.
>
> **The OUTBOUND axis (§9) is now BUILT too** — the in-app agent CONSUMES external MCP servers. Library:
> `Tiger_Agent_Mcp_Client` (remote JSON-RPC HTTP caller — initialize/tools/list/tools/call) + `Tiger_Agent_Mcp`
> (the connections registry in the `option` tier: encrypted tokens, aggregated+cached namespaced tools, an
> ACL role-gate). Agent-core: a new `mcp` action on `Tiger_Agent_Contract` / `Tiger_Agent_Forge` (a WRITE —
> approval-gated + role-gated to admin+, the same ACL as connecting) advertised by `Tiger_Agent_Tools`. Admin:
> `modules/agent` **MCP Connections** screen (`/agent/mcp`, `Agent_Service_Mcp`) — add/edit/remove/test a
> connection; the token never round-trips to the browser.

---

## 0. The one principle

**MCP is a *transport* in front of the existing `/api` — it adds reach, not capability.** An external
client authenticates with a Tiger **personal access token** (`tgr_…`) and calls the *same* services, gated
by the *same* deny-by-default ACL, as that token's identity. There is **no new privilege, no new execution
engine, and no new tool** — an MCP tool call *is* an `/api` call under a different envelope. Everything the
security model already guarantees (ACL, form validation, `validate→transaction`, the reserved-module guard)
applies unchanged. If you're ever tempted to give MCP a bypass (raw SQL, an elevated role, a tool that
isn't an `/api` op), stop — it breaks the one principle and every guarantee below.

The corollary: **capability that genuinely needs new code is a *module*** (which adds an `/api` service
that auto-reflects into an MCP tool), never something bolted onto the MCP layer.

---

## 1. The shape — a core module, off by default, one endpoint + a bridge

- **A first-party core module `modules/mcp`** (BSD-3, ships in tiger-core). **Deactivated / disabled by
  default** — `/mcp` 404s until an admin explicitly turns it on (`tiger.mcp.enabled`, default `0`), exactly
  like `/api/openapi` discovery is opt-in. A shared-host CMS install must not expose an AI-drivable surface
  by accident; a SaaS/automation user turns it on deliberately.
- **ONE HTTP endpoint: `POST /mcp`.** The whole MCP server is this single JSON-RPC endpoint (the current
  **Streamable HTTP** transport — one URL, not the retired HTTP+SSE dual-endpoint shape). No per-tool routes,
  no REST — the `/api` philosophy, one level up.
- **A stdio bridge** for the clients that speak stdio (Claude Desktop/Code, Cursor today). The bridge is a
  tiny local relay: **stdio JSON-RPC ⇄ `POST /mcp`**, carrying the token. Ships as a **zero-Node PHP**
  script (`bin/tiger mcp:bridge`) so a Tiger user needs nothing but PHP; `npx mcp-remote <url>/mcp` is the
  documented Node-world alternative (§6). This keeps the server to one standard endpoint while working with
  every MCP client that exists.

**Why a module, not folded into TigerAgent:** TigerAgent is the *in-app* front-end (user session, user's
creds); TigerMCP is the *external* front-end (scoped token, request-only identity). They're two faces of the
same core (`/api` + ACL). Keeping MCP its own module means it activates/deactivates independently and can't
drag the agent's surface with it.

---

## 2. What's already built (why this is thin)

The three hard parts exist today — MCP is the adapter that fronts them:

| Prereq | Status | Class |
|---|---|---|
| **Stateless token auth to `/api`** | **built** | `Tiger_Service_Token` (mint/list/revoke `tgr_…`, plaintext shown once) + `Tiger_Ajax_ServiceFactory` resolves `Authorization: Bearer <token>` → a stateless identity (never starts a session; invalid token = guest) via `Tiger_Service_Authentication::identityFromToken` |
| **The `/api` message dispatcher** | **built** | `Tiger_Ajax_ServiceFactory` — resolves module/service/method, runs the ACL + form-validate + transaction, returns the standard envelope |
| **Deny-by-default ACL** | **built** | `Tiger_Acl_Acl` — `isAllowed($role, $service, $method)` on every call |
| **Role-filtered tool reflection** | **built** | `Tiger_Agent_Tools::catalog($role)` → `{module: [{service, method, summary}]}`, each op checked with `isAllowed` — *this is `tools/list`* |
| **Argument schema from Forms** | **built** | `Tiger_OpenApi_Generator` maps a method's `Tiger_Form::elements()` → a JSON Schema request body — *this is a tool's `inputSchema`* |

So "an external AI creates content / runs actions in Tiger" is not a new capability — it's the same guarded
services a human (or the in-app agent) uses, reached over MCP.

---

## 3. The `/mcp` endpoint — standard MCP, the tool-calling subset

`POST /mcp` speaks **JSON-RPC 2.0** and implements the MCP lifecycle + tools methods a client expects:

- **`initialize`** — client sends `protocolVersion`, `capabilities`, `clientInfo`; server replies with its
  `protocolVersion`, `capabilities: { tools: { listChanged: false } }`, and `serverInfo { name: "Tiger",
  version }`. Client follows with the `notifications/initialized` notification.
- **`tools/list`** — returns `{ tools: [ { name, description, inputSchema } ] }`, reflected from the token
  identity's role-allowed `/api` surface (§4). Pagination via `cursor` when a big install exceeds one page.
- **`tools/call`** — `{ name, arguments }` → the named `/api` op is dispatched as the token identity (§5);
  the result is returned as MCP `content` blocks.
- **`ping`** — liveness.

**Transport shape (v1):** the simple request/response mode of Streamable HTTP — the client POSTs a JSON-RPC
request, the server returns a single JSON-RPC response. No server-initiated messages are needed for the
tool-calling subset, so **SSE and session resumption are deferred** (the endpoint MAY add an `Mcp-Session-Id`
+ SSE later for notifications/streaming, without changing the tool contract).

**Auth — three cases, resolved the way `/api` resolves them** (`Mcp_ServerController`):

| Request carries | Identity | Surface |
|---|---|---|
| `Authorization: Bearer tgr_…` that verifies | the token's identity | that role's surface, clipped to the token's scope (§4) |
| a Bearer that does **not** verify | none — **401**, `WWW-Authenticate: Bearer` | never a silent fallback to guest |
| **no** Bearer | the same-origin session, else **guest** | the full surface of that role; a session from another origin is refused (403) |

So `/mcp` with no token is not an error: it is a guest, exactly like `POST /api` with no session, and it
lists the guest-allowed operations (signup, a public catalog, comment posting where enabled). It reaches
nothing a browser can't already reach at `/api` — MCP is a transport, not a capability (§0) — and the
endpoint as a whole stays off until `tiger.mcp.enabled` (404 otherwise). The Bearer is the exact header
`ServiceFactory` already understands. (OAuth 2.1, which the MCP HTTP-auth spec prefers for *direct* remote
clients, is deferred — the stdio bridge holds the token and presents the Bearer, so v1 needs no OAuth
dance. See §7.)

---

## 4. `tools/list` — reflect the role-filtered `/api` surface

The tool list *is* `Tiger_Agent_Tools::catalog($role)` where `$role` is the token identity's role,
serialized into MCP tool objects:

- **`name`** = `"<module>__<service>__<method>"` (double-underscore delimited; module/service are
  `[a-zA-Z]`, so `explode('__', $name, 3)` recovers the target unambiguously even when a method name itself
  contains underscores). Within MCP's `[A-Za-z0-9_-]` name charset.
- **`description`** = the method's docblock summary (already in the catalog).
- **`inputSchema`** = what the method's docblock declares, via `Tiger_OpenApi_Generator`:
  - `@apiRequest <FormClass>` → the form's elements (field names, types, `required`, `enum` from `InArray`);
  - `@apiRequest datatable` → the DataTables request (`draw`/`start`/`length`/`search`/`order`);
  - `@apiRequest none` → an empty object (the method takes nothing);
  - `@apiParam <type> <name> [required] [description]` → one parameter, alone or added to any of the above.
    `<type>` is a JSON type, or an enum written `string(draft|published)`.

  Two things are **not** tools: an operation with an `@apiParam file …` (a multipart upload — no MCP client
  can send a file), and a public method tagged `@apiExclude` (in-process PHP, which `/api` refuses too).

  Every operation declares one — `OperationsDeclareInputTest` fails core's build on an undeclared method, and
  each module's suite carries the same check against `Tiger_OpenApi_Generator::untyped()`. An undeclared
  method would get a blank permissive object, which tells a client nothing about what to send.
- **No cap, scope first.** MCP calls `catalog($role, $tokenModules, null)`: the token's module scope is
  applied before anything else and nothing is capped (the 160-op cap is for the in-app agent's prompt). An
  earlier build filtered after the cap, so modules that sort late (search, shop, …) vanished from a token
  scoped to them.
- **A module joins the scope picker by shipping `configs/mcp-scope.ini`** (or `Tiger_Mcp_Scope::register()`).
  The base set covers core's modules only; every sellable module ships its own, so a token can be widened to
  it. Without one, a module's tools are unreachable over a scoped token whatever its role allows.

**Scoped to the token — a curated starter set by default (decided).** A fresh MCP token exposes a **curated
starter set** of tools, not the whole role surface: the mainstream business verbs — **content** (CMS
pages/menus), **media**, **blog**, and, where those modules are present, **commerce** (shop / membership) —
with the admin able to **widen** a token to more of its role's surface explicitly. MCP clients get confused
by 100+ tools, and least-privilege is the right default. The token carries the allow-list (modules/tool
names + a read-only flag). **Discovery == authorization**: `tools/list` can never advertise an op the token
isn't allowed to call, because it's reflected through the same ACL that would deny `tools/call` *and* clipped
to the token's set. This is the property most MCP servers lack.

---

## 5. `tools/call` — proxy to `/api` as the token identity

1. Split `name` → `{module, service, method}`.
2. Dispatch through `Tiger_Ajax_ServiceFactory` **as the token identity** (the same in-process dispatch the
   Forge uses for its `api` action) — the target service's own ACL, form-validate, and `_transaction()` all
   run unchanged. A denied/unknown op returns an MCP error, never a bypass.
3. Map the standard envelope → the MCP result:
   - `result=1` → `{ content: [ { type: "text", text: <JSON of data + messages> } ] }` (structured text the
     model reads; a future revision can emit MCP structured content).
   - `result=0` → `{ content: [...messages...], isError: true }`.
4. **Read vs write is the ACL's job, not a prompt gate.** Unlike the in-app agent (which pauses writes for
   human approval — TIGERAGENT §3), an MCP client is *itself* the human's agent; there's no Tiger UI to
   approve in. So the wall is the **token's scope + the ACL + metering + audit** (§7–8), and a write token is
   a deliberate grant — **no per-write approval webhook (decided):** token scope + audit is the boundary, and
   adding an out-of-band approval step would fight the point of a headless automation surface.

### 5a. The agent surface — Scout (read) + Forge (file-write) over MCP (TIGER-168)

An external client can also drive the in-app agent's own **Scout** (read the code) and **Forge** (write a
module file) — the same objects the aside uses (TIGERAGENT §2a/§2b) — so a superadmin-class automation can run
the *look-then-write* loop headlessly (build a theme module, scaffold a feature) the way a person does in the
aside. These are **not** `/api` ops, so they carry their own names + typed schemas and route to
`Tiger_Agent_Scout`/`Tiger_Agent_Forge` at the dispatch seam instead of the service factory:

| Tool | Runs | Role |
|---|---|---|
| `agent__scout__inventory` | the repo map (modules, snippets, theme dirs, roots) | admin+ |
| `agent__scout__tree` / `__file` / `__grep` / `__guide` | list / read (≤24KB) / search / read an AGENTS.md | superadmin+ |
| `agent__forge__file` | write one file, sandboxed to `application/modules` (never core/`vendor`) | superadmin+ |
| `agent__forge__module` | scaffold a whole app module (Bootstrap + controller + `/api` service + acl + views, à la `make:module`) | developer |

So an external agent scaffolds a module then fills it in with `agent__forge__file` — iterating **in place**,
never building code locally and re-uploading a zip.

It stays inside §0 — reach, not new capability — via three gates, and the **advertise set equals the execute
set** (nothing is listed that a call would refuse):

- **Opt-in scope.** The tools appear only when the token includes the pseudo-module **`agent`** in its
  allow-list. A session / full-surface token qualifies; a curated token does **not**, because
  `Tiger_Mcp_Token::DEFAULT_MODULES` deliberately excludes `agent` — so no ordinary content token ever gains
  filesystem read/write; an admin widens a token to `agent` on purpose.
- **Role.** `tools/list` gates each tool through the very ACL the executors check (`Tiger_Agent_Scout`/
  `inventory`+`read`, `Tiger_Agent_Forge`/`file` at superadmin+, `Tiger_Agent_Forge`/`module` at developer),
  so Scout/Forge are the wall even if a call is forged.
- **Read-only + audit.** The `agent__forge__*` tools are writes, so a read-only token keeps every Scout read
  but is refused the write. There is no approval UI on the MCP path (as in §5), so a Forge write is dispatched
  `approved=true` — the deliberate `agent`+write token scope + the `Tiger_Log` audit line **are** the boundary.

### 5b. Skills — installed know-how for an external agent (TIGER-532)

An external agent uses the site's installed **skills** (TIGERSKILLS.md) the same two-step way the in-app agent
does — a cheap menu up front, one skill's full text on demand — through one shared function
(`Tiger_Agent_Skills::menu()` / `load()`), so the two agents can't drift:

- **The menu rides `initialize`.** The `instructions` field lists the caller's org's **active** skills, one line
  each (`key — name: when to use it`). Clients like Claude Code put server instructions in the model's context,
  so this is the external analog of the system prompt. No active skills → no section.
- **`agent__skills__load {skill, file?, reason?}`** returns the skill's `SKILL.md` and the list of files it ships;
  called again with one listed path as `file`, it returns that file, **as text**.
  Listed in `tools/list` only when the org has active skills, with their keys as an `enum`; read-only.
- **Gated as know-how, not capability:** any role, **no `agent` token scope needed** (unlike Scout/Forge, §5a), and
  a read-only token may load. Whatever a skill describes still runs through the tools this token can call.
- **The org's curation holds:** only a skill **installed and active for the caller's org** is listed or loads; an
  inactive or unknown key is refused (`not_active`). The org is the token's (an org-scoped token acts as its org),
  else the identity's, else the site org.
- **Text only:** a bundled script comes back as text to read — Tiger never runs it, and neither should a client
  without its own review (TIGERSKILLS.md §5). Binary files are skipped.
- A tool rather than MCP `resources`/`prompts`: tools are what every client lets the model call on its own;
  `skill://` resources can be added later for clients that use them.

Metered and audited (`mcp.tools_call` with the skill key) like every other tool call.

---

## 6. The stdio bridge — conform to what the community expects

Most MCP clients launch a **local process** and speak stdio to it. Tiger ships that process so a user
configures Tiger exactly like any other MCP server — the standard `mcpServers` block:

```jsonc
// Claude Desktop / Cursor / Claude Code — claude_desktop_config.json (or equivalent)
{
  "mcpServers": {
    "tiger": {
      "command": "php",
      "args": ["/path/to/tiger/vendor/webtigers/tiger-core/bin/mcp-bridge.php"],
      "env": {
        "TIGER_MCP_URL":   "https://my-site.com/mcp",
        "TIGER_MCP_TOKEN": "tgr_xxxxxxxx"
      }
    }
  }
}
```

`mcp-bridge.php` is a **zero-dependency PHP** stdio↔HTTP relay: read newline-delimited JSON-RPC from stdin →
`POST $TIGER_MCP_URL` with `Authorization: Bearer $TIGER_MCP_TOKEN` → write the JSON-RPC response to stdout.
No Node, no Composer — fits the cPanel/zero-build ethos. **Node-world alternative (documented, not shipped):**
`npx -y mcp-remote https://my-site.com/mcp --header "Authorization: Bearer tgr_…"` — the de-facto community
stdio↔HTTP bridge, pointed at the same one endpoint.

The admin **Connect** screen (§ nav below) shows the ready-to-paste config with the site URL filled in and a
one-click **mint token** — the WordPress-plugin-grade "it just works" setup.

---

## 7. Auth + scoped tokens (the one small addition)

- **The token primitive is built** (`Tiger_Service_Token`): mint from a normal session, plaintext shown
  once, listed by prefix, revocable. It authenticates `/api` (and now `/mcp`) with no session.
- **MCP tokens are ORG-scoped by default (decided).** An MCP token acts **as the org, not a person** — an
  admin of the org mints it, and it resolves to an org-acting identity (an `org_id` + a role + the tool
  scope, no bound `user_id`; actor stamps + audit record the *token*, not an individual). This is the right
  unit for headless automation (it survives the minting admin leaving, and it's honest about "a machine did
  this"). The existing user-owned token stays for a person's own CLI use; MCP defaults to the org token.
- **The addition MCP wants: a *scope* on the token** — the allow-list of modules/tools + a read-only flag
  (§4), so an MCP token is least-privilege (e.g. "content, read+write" or "analytics, read-only")
  independent of the role's full surface. Org-scope + tool-scope are the only genuinely new persistence.
- **OAuth 2.1** (the MCP HTTP-auth direction for direct remote clients) is **deferred**: the stdio bridge
  presents a static Bearer, which covers the v1 clients. When direct-HTTP MCP clients (no bridge) matter, add
  the OAuth authorization-server metadata + flow in front of the same tokens.

### 7a. Role- and resource-scoped tokens + the scope registry (✅ BUILT — TIGER-470)

The mint screen used to offer a **hardcoded** module list and mint every token with the operator's **own
role**, so a least-privilege, role-scoped token (the TigerOps `observer`) was unreachable from the UI. Three
additions fix it, all **additive** and enforcement-unchanged:

- **`Tiger_Mcp_Scope`** — a registry of *scope offers* the mint UI derives from (ACL-filtered to who may mint
  each), replacing the frozen JS list. Two shapes: a **module** offer (grants a module, token keeps the owner
  role) and a **profile** offer (a complete least-privilege identity — a named `role` the token acts AS, an
  optional resource fence, forced read-only). A profile is **exclusive**. A module **contributes** a profile
  with **no core change**: it ships `configs/mcp-scope.ini` (the navigation.ini/menus.ini seam, skipped when
  the module is deactivated) or calls `Tiger_Mcp_Scope::register()`. TigerOps ships `ops.observer`.
- **A token's `role` now drives the ACL for a user-bound token too** — a `profile`-flagged token dispatches
  *as* its role via the same identity-override the org path uses (`ServerController::_effectiveIdentity`); a
  plain token still tracks its owner's live role. A token's non-inherited role only ever comes from a profile
  the minter was ACL-authorized to mint, so it can **never escalate** — `Tiger_Mcp_Scope::resolve()` is the
  gate. "Select nothing" is now **refused**, never widened to a default set (the old footgun).
- **An optional `resources` fence** on the token (`{service: [methods]}`) — a tighter slice than the module
  allow-list, enforced by `Tiger_Mcp_Token::denyReason` as a second, role-independent fence. `observer` rides
  both: the parentless ACL role **and** a `task → report,list` token fence.

---

## 8. Off by default + the guardrails (the load-bearing section)

MCP hands an external, autonomous AI a key to your business. State the posture honestly:

1. **Disabled by default.** `/mcp` 404s unless `tiger.mcp.enabled`. Turning it on is a deliberate admin act.
2. **The ACL is the whole security model (§0).** An MCP token can do exactly what its role+scope allow — no
   more. Deny-by-default, enforced at dispatch, not in a prompt.
3. **Least-privilege tokens (§7)** — scope a token to the smallest surface the job needs; prefer read-only.
4. **Meter the token — the real new risk.** An external agent in a loop can hammer `/api`. Enforce a
   **per-token rate limit + a per-token request/period cap**, 429 past it. (If a tool call reaches the in-app
   *agent*, it burns the org's BYO AI budget — cap that path especially.)
5. **Audit every `tools/call`** — reuse the agent's audit trail (who/token, tool, args, result). "What did
   this token do?" must always be answerable.
6. **Prompt injection is inherited + named.** The external model reads site data that can carry
   instructions; the bound is the same as §0 (worst case = what the token's scope allows), mitigated by
   least-privilege + metering + audit, **not eliminated**. Ship it with that framing, like TIGERAGENT §8 /
   CODE.md §5.

---

## 9. The sibling axis — outbound MCP (✅ BUILT)

The inbound server (§1–§8) is one face; the mirror — **outbound Connections**, where the *in-app* agent
*consumes* an external MCP server's tools — is now built. It reuses the agent's tool-registry seam and the
config-tier + `Tiger_Crypto` patterns; capability is unchanged (an MCP call is a WRITE, gated exactly like
any other agent write). The pieces:

| Class / surface | Role |
|---|---|
| **`Tiger_Agent_Mcp_Client`** (library, `@api`) | the remote HTTP JSON-RPC caller — `listTools()` (initialize → tools/list) + `callTool()` (tools/call → content flattened to text). Fault-tolerant: a down server yields `[]` tools / an error result, never an exception into the loop. The HTTP seam is `static::_post` so it's testable without a network. |
| **`Tiger_Agent_Mcp`** (library, `@api`) | the connections **registry** in the lazy `option` tier (`agent.mcp.connections`) **at the org** — connections hold credentials, so an org lists, uses and edits only its own (TIGER-511; every method takes an optional `$orgId`, default the signed-in org): `save`/`remove`/`forAdmin` (token → a `has_token` flag, never leaked), `enabled`/`connection` (token DECRYPTED via `Tiger_Crypto`), `tools()` (aggregated, connection-namespaced, cached per org to `var/cache/agent-mcp/tools-<md5(org)>.json`, invalidated on save/remove), and `allowedForRole()` (the SAME ACL as `Agent_Service_Mcp` — admin+). A blank token on update KEEPS the existing secret. |
| **`Tiger_Agent_Contract` / `Tiger_Agent_Forge`** | a new **`mcp` action** (`ACTION_MCP`): `{type:"mcp", connection, tool, args, reason}`. It's a WRITE (approval-gated; `autoRank` 0 = auto-runs only in auto/yolo), role-gated in `_mcp()` to `allowedForRole` (denied for a content role), resolves the connection, and calls `Tiger_Agent_Mcp_Client::callTool` — an unknown connection → error, unapproved → proposed (no network). |
| **`Tiger_Agent_Tools`** | conditionally advertises the connected tools in the system prompt (only when the role is allowed AND a connection exists), with the `mcp` action shape. |
| **`modules/agent` — MCP Connections** (`/agent/mcp`) | the admin screen (`Agent_McpController` + `Agent_Service_Mcp`, admin-gated in `acl.ini`, nav-registered under Settings): add/edit/remove/**test** a connection (test = live `tools/list`); the token is write-only from the browser. |

Fixes the shared **Agent → MCP** IA (TIGERSKILLS §6): `MCP ▸ Server/Access` (inbound, §1–§8) and
`MCP ▸ Connections` (outbound, here). **Deferred within outbound:** streaming/SSE to a remote server, an
OAuth client for remote servers that require it, and per-tool (not per-connection) approval granularity.

---

## 10. Rejected alternatives (so we don't relitigate)

| Rejected | Why | Chosen |
|---|---|---|
| A new tool-execution engine for MCP | duplicates `/api` + the ACL; a second thing to secure | MCP = a JSON-RPC front-end that **proxies `/api`** as the token identity |
| Many endpoints / REST-per-tool | endpoint zoo; not the Tiger model | **one** `POST /mcp` (Streamable HTTP), tools reflected |
| On by default | exposes an AI-drivable surface on every install | **off by default** (`tiger.mcp.enabled`) |
| Hand-written tool schemas | drift from the real services | reflect `Tiger_Agent_Tools` + the Form→schema mapper |
| Fold MCP into TigerAgent | couples external reach to the in-app aside; can't toggle independently | its **own core module** `modules/mcp` |
| A bespoke protocol | strands us from the ecosystem | **standard MCP** (JSON-RPC 2.0, stdio + Streamable HTTP) |
| Require Node for the bridge | breaks the zero-build/cPanel ethos | ship a **zero-Node PHP** bridge; `mcp-remote` as an option |
| Human-approval gate on writes (like the aside) | there's no Tiger UI in an external client to approve in | least-privilege token scope + ACL + metering + audit (approval webhook = §12) |

---

## 11. Build order (increments)

1. **The `/mcp` server — ✅ BUILT.** `modules/mcp` (off by default): `Tiger_Mcp` (enable gate + version
   negotiation) + `Tiger_Mcp_Server` (the JSON-RPC engine — `initialize` / `tools/list` / `tools/call` /
   `ping`) + `Mcp_ServerController` (the `/mcp` HTTP surface: Bearer-or-session identity, request/response).
   `tools/list` from `Tiger_Agent_Tools::catalog(role)`; `tools/call` proxied to `/api` via `ServiceFactory`.
   Route ingested from `modules/mcp/configs/routes.ini`; controller public in `acl.ini` (token + per-service
   ACL gate). Verified live: 404 disabled → `initialize` handshake → `tools/list` reflects the role surface.
2. **Tool `inputSchema` — ✅ BUILT.** `Tiger_OpenApi_Generator::schemasByOp()` exposes the Form→JSON-Schema
   mapping keyed by `module/service/method`; `Tiger_Mcp_Server::_toolsList` reflects it into each tool's
   `inputSchema` (fault-tolerant — a permissive object if reflection fails). A method types its arguments by
   declaring `@apiRequest <FormClass>` — or, for a form-less method, `@apiRequest datatable|none` and
   `@apiParam` lines (§4). **Every core operation now declares its input** (1.62.0), guarded by
   `OperationsDeclareInputTest`; the same benefits `/api/openapi`, which uses the same mechanism.
3. **The stdio bridge + Connect screen — ✅ BUILT.** `bin/mcp-bridge.php` (zero-Node PHP stdio↔HTTP relay:
   env `TIGER_MCP_URL`/`TIGER_MCP_TOKEN`, guards the stdout channel, JSON-RPC errors on transport failure) +
   `Mcp_AdminController` `/mcp/admin` (the Connect screen: enable toggle via `Mcp_Service_Settings`, mint/
   list/revoke tokens via the core `Tiger_Service_Token`, ready-to-paste `mcpServers` config for both
   `npx mcp-remote` and the PHP bridge, a `download` action that serves the bridge). Nav-registered under
   Settings; `mcp-remote` documented as the Node alternative.
4. **Scoped tokens + metering — ✅ BUILT.** `Tiger_Mcp_Token` (option-tier, no migration): per-token scope
   (module allow-list + read-only) + org-scoping + a soft rate limit. `Mcp_Service_Settings::mintToken`
   mints WITH a scope (curated default); the Connect screen picks modules / read-only / org. Enforced in
   `Mcp_ServerController`: `tools/list` clipped to the allow-list, `tools/call` refuses an out-of-scope tool
   or a write on a read-only token (`Tiger_Mcp_Token::denyReason`), metered, and audited via `Tiger_Log`. An
   **org-scoped token dispatches AS THE ORG** (user_id=null → system actor) through a new
   `Tiger_Ajax_ServiceFactory($request, $identity)` override. The target service's own ACL still gates every
   call — the token scope is a tighter fence on top. **Every request re-checks the owner** (TIGER-511): the
   owner must still hold an ACTIVE membership in the token's org (removed/suspended → 403), the role comes
   from THAT membership (or the token's profile role), and a role holding `Tiger_Tenancy_AllOrgs` is refused
   — an app-wide role can't be org-scoped, so minting one is refused too. An admin's org token therefore
   needs a narrower role PROFILE.
5. **Outbound Connections — ✅ BUILT (§9).** `Tiger_Agent_Mcp_Client` + `Tiger_Agent_Mcp` (encrypted-token
   registry + cached namespaced tools), the `mcp` Forge action (approval- + role-gated), the system-prompt
   advertisement, and the `/agent/mcp` admin screen (`Agent_Service_Mcp`).
6. **(later) Streamable HTTP niceties** — `Mcp-Session-Id` + SSE for notifications; **OAuth 2.1** for
   direct-HTTP clients (both faces); per-tool outbound approval granularity.

---

## 12. Settled + open

**Settled (Beau, 2026-08-17):**
- **Curated starter set** — a fresh MCP token exposes the mainstream verbs, widenable, not the whole role (§4).
- **Org-scoped tokens** — an MCP token acts as the org, not a person (§7).
- **Tools-only v1** — MCP `resources` (read-only context — CMS pages/docs) and `prompts` are **deferred**;
  v1 is tools-only. (`resources` is a natural early follow-on since the content is already there.)
- **No approval webhook** — token scope + ACL + metering + audit is the write boundary (§5).

**Still open:**
- **Structured results.** Return `/api` `data` as JSON-in-text (simple, works everywhere) vs MCP structured
  content / an output schema (richer, newer). Start with text?
- **Discovery signal — partly settled (TIGER-574).** `/.well-known/api-catalog`, `/llms.txt`, the admin
  `<head>` and `GET /api/guide` now lead an agent to the `/api` catalog, and the guide states whether `/mcp`
  is on. The `initialize` instructions point at the platform docs on GitHub at this release and at
  `/api/docs` (TIGER-575). A dedicated MCP well-known entry (`/.well-known/mcp`) is still open.

---

*This document records decisions and their rationale. If you change a decision, update the "why" here in the
same change.*
