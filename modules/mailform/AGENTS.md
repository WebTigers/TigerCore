# AGENTS.md — working on the `mailform` module

> **Step 0 — check core before you build.** Before writing any mechanism, grep
> [`../../CAPABILITIES.md`](../../CAPABILITIES.md). Core probably already has it.

Module-specific layer; for platform conventions read the root **AGENTS.md**.

> Free, first-party **public contact form** ("mailform", TIGER-583). A visitor's message is STORED, then
> EMAILED to the site owner's address with the visitor as Reply-To. The sibling public form is
> `modules/newsletter` (email signups); this module hands an optional "also subscribe me" tick to it.

## The rules (do not blur them)

- **The recipient is a server setting, never input.** `tiger.mailform.recipient`, per site
  (`Tiger_Model_Config::settingScope()` to write, `siteValue()` to read on the public path). No posted field
  may choose, add to, or copy the recipient — that is what keeps the form from being a spam relay. There is
  no "send me a copy".
- **Header-safe.** Name and subject are collapsed to one line before they reach a mail header.
- **Never a silent failure.** No recipient → the shortcode renders nothing and `send` refuses
  (`mailform.error.unavailable`). Transport failure → `result=0` (`mailform.error.not_sent`) and the stored
  row says `mail_status=failed`. The message is always stored first.
- **Anti-bot** mirrors newsletter/comment: honeypot `_hp` (a hit is ACCEPTED and dropped — same reply as a
  real send), too-fast `_t` gate, per-IP rate limit, reCAPTCHA element. CSRF is off for `send` by design
  (cache-served public page) — see `Mailform_Form_Send`.
- **Consent belongs to newsletter.** "Also subscribe me" calls `Newsletter_Service_Optin` (pending + the
  confirmation email). Mailform never records consent and never adds a confirmed subscriber.

## Where things live

- `models/Message.php` — `Mailform_Model_Message` (table `mailform_message`, migration 0070).
- `services/Mailform.php` — the `/api` surface: `send` (guest) + `datatable` / `setStatus` / `delete` /
  `getSettings` / `saveSettings` (admin, own org).
- `services/Render.php` — the `[mailform]` shortcode's server-rendered form (in-process, not `/api`).
- `forms/` — `Send` (public, no CSRF); `Write` (shared admin salt) → `Settings`, `Message`.
- `controllers/AdminController.php` + `views/scripts/admin/index.phtml` + `assets/js/mailform.admin.js` — the inbox.
- `assets/js/mailform.form.js` — the public form (clears fields only on success).

## Posting your own markup

`POST /api` `module=mailform&service=mailform&method=send` with `name`, `email`, `message` (required),
`subject`, `subscribe=1`, `form` (a label), `_hp` (empty), `_t` (render time). Documented for agents in
`core/docs/api-guide.md` → "Public forms".
