# Tiger — Capabilities

> **GENERATED** by `bin/build-capabilities.php` from class docblocks — **do not edit by hand**;
> run the generator. This is the agent's FIRST STOP: *"does X already exist, and where?"* Grep it
> before assuming something isn't built. `@api` = stable to build on; `@internal` = may change.
> Grouped by **capability** (across layers), not by directory.

**271 classes** across **33 capabilities** · **28 modules**. Full prose: [FEATURES.md](FEATURES.md) (what) · [ARCHITECTURE.md](ARCHITECTURE.md) (why). Not-yet-built: [BACKLOG.md](BACKLOG.md).

## Capabilities (`library/Tiger`)

### Kernel / bootstrap

- **Tiger_Application** `@api` — Tiger front door.  ·  `library/Tiger/Application.php`
- **Tiger_Application_Bootstrap** `@api` — Tiger's base application bootstrap.  ·  `library/Tiger/Application/Bootstrap.php`
- **Tiger_Application_Resource_Modules** `@api` — module bootstrapping, with an activation gate.  ·  `library/Tiger/Application/Resource/Modules.php`
- **Tiger_Version** `@api` — Tiger platform version.  ·  `library/Tiger/Version.php`

### Authentication

- **Tiger_Auth_Credential** `@api` — the registry + config selector for pluggable password-factor providers.  ·  `library/Tiger/Auth/Credential.php`
- **Tiger_Auth_Credential_Adapter_Abstract** `@api` — a pluggable verifier for the PASSWORD factor.  ·  `library/Tiger/Auth/Credential/Adapter/Abstract.php`
- **Tiger_Auth_PasswordPrompt** `@api` — does the signed-in user still need to set a password?  ·  `library/Tiger/Auth/PasswordPrompt.php`
- **Tiger_Auth_Totp** `@api` — RFC 6238 time-based one-time passwords (the "authenticator app" factor), dependency-free.  ·  `library/Tiger/Auth/Totp.php`
- **Tiger_Model_AuthChallenge** `@api` — AuthChallenge — transient, single-use auth proofs (OTP codes, reset/verify/magic tokens).  ·  `library/Tiger/Model/AuthChallenge.php`
- **Tiger_Model_Login** `@api` — Login — the append-only authentication audit log (see migration 0011).  ·  `library/Tiger/Model/Login.php`
- **Tiger_Model_PasswordHistory** `@api` — PasswordHistory — retained old password hashes (see migration 0012).  ·  `library/Tiger/Model/PasswordHistory.php`
- **Tiger_Model_UserCredential** `@api` — UserCredential — durable authentication factors (1-to-many with user).  ·  `library/Tiger/Model/UserCredential.php`
- **Tiger_Policy_Password** `@api` — the configurable password policy.  ·  `library/Tiger/Policy/Password.php`
- **Tiger_Service_Authentication** `@api` — the AUTHENTICATION kernel service.  ·  `library/Tiger/Service/Authentication.php`
- **Tiger_Service_Token** `@api` — a user manages their own personal access tokens (stateless `/api` credentials).  ·  `library/Tiger/Service/Token.php`
- **Tiger_Validate_Password** `@api` — a form validator that runs the platform password policy.  ·  `library/Tiger/Validate/Password.php`

### Authorization (ACL)

- **Tiger_Acl_Acl** `@api` — the AUTHORIZATION engine (what may you do).  ·  `library/Tiger/Acl/Acl.php`
- **Tiger_Model_AclResource** `@api` — AclResource — runtime resource rows (DB layer).  ·  `library/Tiger/Model/AclResource.php`
- **Tiger_Model_AclRole** `@api` — AclRole — runtime role rows (the DB layer of the role graph).  ·  `library/Tiger/Model/AclRole.php`
- **Tiger_Model_AclRule** `@api` — AclRule — runtime allow/deny rules (DB layer, loaded LAST so DB wins).  ·  `library/Tiger/Model/AclRule.php`

### Identity & tenancy

- **Tiger_Account_Nav** `@api` — the "My Account" sidebar's nav registry (the module hook for USER screens).  ·  `library/Tiger/Account/Nav.php`
- **Tiger_Model_Address** `@api` — Address — a postal location, owner-agnostic.  ·  `library/Tiger/Model/Address.php`
- **Tiger_Model_Contact** `@api` — Contact — a point of contact (phone / email / other), owner-agnostic.  ·  `library/Tiger/Model/Contact.php`
- **Tiger_Model_Org** `@api` — Org — the TENANT.  ·  `library/Tiger/Model/Org.php`
- **Tiger_Model_OrgAddress** `@api` — OrgAddress — the org ↔ address link.  ·  `library/Tiger/Model/OrgAddress.php`
- **Tiger_Model_OrgContact** `@api` — OrgContact — the org ↔ contact link.  ·  `library/Tiger/Model/OrgContact.php`
- **Tiger_Model_OrgUser** `@api` — OrgUser — MEMBERSHIP.  ·  `library/Tiger/Model/OrgUser.php`
- **Tiger_Model_User** `@api` — User — a person / identity.  ·  `library/Tiger/Model/User.php`
- **Tiger_Model_UserAddress** `@api` — UserAddress — the user ↔ address link.  ·  `library/Tiger/Model/UserAddress.php`
- **Tiger_Model_UserContact** `@api` — UserContact — the user ↔ contact link.  ·  `library/Tiger/Model/UserContact.php`
- **Tiger_Profile_Tabs** `@api` — the extensible tab registry behind the self-service profile surfaces.  ·  `library/Tiger/Profile/Tabs.php`
- **Tiger_Profile_Types** `@api` — the configurable contact/address type lists for the profile tabs.  ·  `library/Tiger/Profile/Types.php`

### Crypto & secrets

- **Tiger_Crypto** `@api` — authenticated symmetric encryption for reversible secrets at rest.  ·  `library/Tiger/Crypto.php`
- **Tiger_Crypto_Signature** `@api` — detached Ed25519 signatures for artifact + message integrity.  ·  `library/Tiger/Crypto/Signature.php`
- **Tiger_Security** `@api` — the application PEPPER (a keyed secret mixed into hashes).  ·  `library/Tiger/Security.php`

### Web services (/api)

- **Tiger_Ajax_ServiceFactory** `@api` — the single-gateway /api dispatcher.  ·  `library/Tiger/Ajax/ServiceFactory.php`
- **Tiger_Model_MessageObject** `@api` — one feedback message in the API response envelope.  ·  `library/Tiger/Model/MessageObject.php`
- **Tiger_Model_ResponseObject** `@api` — the standard API response envelope.  ·  `library/Tiger/Model/ResponseObject.php`
- **Tiger_Service_Service** `@api` — abstract base for every /api service.  ·  `library/Tiger/Service/Service.php`
- **Tiger_Service_Validate** `@api` — convenience validation, over /api.  ·  `library/Tiger/Service/Validate.php`

### API discovery (OpenAPI)

- **Tiger_OpenApi_Generator** `@api` — an OpenAPI 3 document from the `/api` service surface.  ·  `library/Tiger/OpenApi/Generator.php`

### CMS / content

- **Tiger_Cms_Renderer** `@api` — turn CMS page/layout/partial content into HTML.  ·  `library/Tiger/Cms/Renderer.php`
- **Tiger_Model_Page** `@api` — Page — the CMS content store (see migration 0014).  ·  `library/Tiger/Model/Page.php`
- **Tiger_Model_PageRedirect** `@api` — PageRedirect — slug-change redirects (see migration 0016).  ·  `library/Tiger/Model/PageRedirect.php`
- **Tiger_Model_PageVersion** `@api` — PageVersion — append-only page history (see migration 0015).  ·  `library/Tiger/Model/PageVersion.php`

### Media

- **Tiger_Media_Fetch** — download a public http(s) URL to a temp file, safely (TIGER-579).  ·  `library/Tiger/Media/Fetch.php`
- **Tiger_Media_Image** `@api` — GD-backed image variant generation (thumbnails / sized copies).  ·  `library/Tiger/Media/Image.php`
- **Tiger_Media_Manifest** `@api` — discover the STATIC media that ACTIVE modules ship.  ·  `library/Tiger/Media/Manifest.php`
- **Tiger_Media_Migrator** `@api` — relocate stored media from one disk (storage adapter) to another.  ·  `library/Tiger/Media/Migrator.php`
- **Tiger_Media_Scan** `@api` — the upload scanning orchestrator.  ·  `library/Tiger/Media/Scan.php`
- **Tiger_Media_Scanner_ClamAv** `@api` — virus scan via ClamAV.  ·  `library/Tiger/Media/Scanner/ClamAv.php`
- **Tiger_Media_Scanner_Interface** `@api` — a pluggable content scanner for uploads.  ·  `library/Tiger/Media/Scanner/Interface.php`
- **Tiger_Media_Scanner_Rekognition** `@api` — AI content moderation via AWS Rekognition.  ·  `library/Tiger/Media/Scanner/Rekognition.php`
- **Tiger_Media_Storage** `@api` — resolves a configured storage disk to its adapter.  ·  `library/Tiger/Media/Storage.php`
- **Tiger_Media_Storage_Azure** `@api` — Azure Blob Storage media storage.  ·  `library/Tiger/Media/Storage/Azure.php`
- **Tiger_Media_Storage_Filesystem** `@api` — local-disk media storage.  ·  `library/Tiger/Media/Storage/Filesystem.php`
- **Tiger_Media_Storage_Gcs** `@api` — Google Cloud Storage media storage.  ·  `library/Tiger/Media/Storage/Gcs.php`
- **Tiger_Media_Storage_Interface** `@api` — the pluggable storage backend for media bytes.  ·  `library/Tiger/Media/Storage/Interface.php`
- **Tiger_Media_Storage_S3** `@api` — Amazon S3 (and S3-compatible) media storage.  ·  `library/Tiger/Media/Storage/S3.php`
- **Tiger_Media_Zip** `@api` — read a zip archive's files one at a time, safely, for the media library (TIGER-581).  ·  `library/Tiger/Media/Zip.php`
- **Tiger_Model_Media** `@api` — Media — the file store's metadata (see migration 0018 + MEDIA.md).  ·  `library/Tiger/Model/Media.php`

### Theming

- **Tiger_Theme** `@api` — read helpers for the ACTIVE theme's on-disk resources.  ·  `library/Tiger/Theme.php`
- **Tiger_Theme_Menus** `@api` — a theme's declared public menus, read from `configs/menus.ini`.  ·  `library/Tiger/Theme/Menus.php`
- **Tiger_Theme_Remote** `@api` — fetch a theme's content pages from a single remote source of truth.  ·  `library/Tiger/Theme/Remote.php`

### Menus

- **Tiger_Menu** `@api` — the render/read facade for custom menus (Tiger_Model_Menu is the store).  ·  `library/Tiger/Menu.php`

### Site search

- **Tiger_Search** `@api` — the pluggable site-search registry.  ·  `library/Tiger/Search.php`

### Custom fields

- **Tiger_Fields** `@api` — the custom-fields registry: declarative field groups that attach to CMS content and store in `page.meta`, versioned and org-cascaded for free (the same seam as `meta.seo.*`).  ·  `library/Tiger/Fields.php`

### Modules, marketplace & updates

- **Tiger_Generator_Module** `@api` — scaffolds a new application module.  ·  `library/Tiger/Generator/Module.php`
- **Tiger_License_Authority** `@api` — the client for a license authority's DOWNLOAD and CLAIM endpoints.  ·  `library/Tiger/License/Authority.php`
- **Tiger_License_Checker** `@api` — the client half of licensing: hold an install's keys, verify them against whichever authority a licensed module declares, and gate auto-update.  ·  `library/Tiger/License/Checker.php`
- **Tiger_License_Pass** `@api` — which license a licensed module installs and updates under, on this install.  ·  `library/Tiger/License/Pass.php`
- **Tiger_License_Seats** `@api` — per-domain TigerPASS seats for an install that serves several domains.  ·  `library/Tiger/License/Seats.php`
- **Tiger_License_Store** `@api` — where an install keeps the licenses it holds (one record per licensed module).  ·  `library/Tiger/License/Store.php`
- **Tiger_License_Store_Option** `@api` — the default license store, backed by the lazy `option` tier.  ·  `library/Tiger/License/Store/Option.php`
- **Tiger_License_Vendor** `@api` — CONNECT + pin a paid module's vendor (its `[owner]/TigerVendor` repo).  ·  `library/Tiger/License/Vendor.php`
- **Tiger_Model_Module** `@api` — the module lifecycle registry (see migration 0023).  ·  `library/Tiger/Model/Module.php`
- **Tiger_Model_ModuleInstallPin** `@api` — a consumer install's version policy + rollback anchor (TIGER-334, 0054).  ·  `library/Tiger/Model/ModuleInstallPin.php`
- **Tiger_Model_ModuleRelease** `@api` — a module release moving through QA (TIGER-334, migration 0054).  ·  `library/Tiger/Model/ModuleRelease.php`
- **Tiger_Model_UpdateHistory** `@api` — the durable log of one-click update runs (table `update_history`).  ·  `library/Tiger/Model/UpdateHistory.php`
- **Tiger_Module_Compat** `@api` — advisory "which Tiger versions was this module tested for?" metadata.  ·  `library/Tiger/Module/Compat.php`
- **Tiger_Module_Dependency** `@api` — lightweight, lazy inter-module dependency alerts.  ·  `library/Tiger/Module/Dependency.php`
- **Tiger_Module_Discovery** `@api` — find the modules present on disk (active or not).  ·  `library/Tiger/Module/Discovery.php`
- **Tiger_Module_Github** `@api` — read GitHub repos over cURL.  ·  `library/Tiger/Module/Github.php`
- **Tiger_Module_Installer** `@api` — install / update / remove modules from public GitHub repos.  ·  `library/Tiger/Module/Installer.php`
- **Tiger_Module_Longform** `@api` — resolves a module listing's LONG-FORM copy and renders it safely.  ·  `library/Tiger/Module/Longform.php`
- **Tiger_Module_Pricing** `@api` — the manifest `pricing` block, normalized.  ·  `library/Tiger/Module/Pricing.php`
- **Tiger_Module_Registry** `@api` — the client for the module catalog, now **multi-source**.  ·  `library/Tiger/Module/Registry.php`
- **Tiger_Module_Source** `@api` — one catalog feed the Module Manager reads.  ·  `library/Tiger/Module/Source.php`
- **Tiger_Module_TableGuard** `@api` — refuse, BEFORE a module is installed, a package whose migrations would create a database table that collides with one already there (TIGER-444).  ·  `library/Tiger/Module/TableGuard.php`
- **Tiger_Update_AutoUpdate** `@api` — per-module auto-update opt-in (the WordPress "Enable auto-updates" toggle).  ·  `library/Tiger/Update/AutoUpdate.php`
- **Tiger_Update_Checker** `@api` — "what has an update?" for the WordPress-simple Updates screen.  ·  `library/Tiger/Update/Checker.php`
- **Tiger_Update_Composer** `@api` — run `composer update <package>` IN-PROCESS, for hosts where Composer genuinely runs (a binary + proc_open/exec not disabled + a writable vendor/ — see Tiger_Vendor_Environment).  ·  `library/Tiger/Update/Composer.php`
- **Tiger_Update_Core** `@api` — no-shell TigerCore self-update via a pre-resolved vendored release ZIP.  ·  `library/Tiger/Update/Core.php`
- **Tiger_Update_Provider** `@api` — a module may own HOW it detects + applies its own updates.  ·  `library/Tiger/Update/Provider.php`
- **Tiger_Vendor** `@api` — provisions a third-party PHP library and makes it autoloadable, on any host.  ·  `library/Tiger/Vendor.php`
- **Tiger_Vendor_Environment** `@api` — reads the host's capability for provisioning third-party libraries.  ·  `library/Tiger/Vendor/Environment.php`

### Install & first-run

- **Tiger_Install** `@api` — first-run bootstrap helpers.  ·  `library/Tiger/Install.php`

### Config, i18n & options

- **Tiger_I18n_Catalog** `@api` — read the SHIPPED translation files as key => value maps.  ·  `library/Tiger/I18n/Catalog.php`
- **Tiger_I18n_Country** `@api` — the country list, localized + biased-sorted.  ·  `library/Tiger/I18n/Country.php`
- **Tiger_I18n_Overrides** `@api` — the DB override tier of i18n, folded per ORG (TIGER-511).  ·  `library/Tiger/I18n/Overrides.php`
- **Tiger_I18n_Timezone** `@api` — the IANA timezone list, enriched for a searchable picker.  ·  `library/Tiger/I18n/Timezone.php`
- **Tiger_Model_Config** `@api` — Config — the runtime config override layer (see migration 0009).  ·  `library/Tiger/Model/Config.php`
- **Tiger_Model_Option** `@api` — Option — the LAZY, on-demand scoped key/value store (see migration 0031).  ·  `library/Tiger/Model/Option.php`
- **Tiger_Model_Translation** `@api` — Translation — live translation overrides (the DB tier of i18n; see migration 0013).  ·  `library/Tiger/Model/Translation.php`

### Mail

- **Tiger_Mail** `@api` — a thin, fluent wrapper over Zend_Mail.  ·  `library/Tiger/Mail.php`
- **Tiger_Mail_Provider** `@api` — the catalog of mail providers the admin can choose from.  ·  `library/Tiger/Mail/Provider.php`
- **Tiger_Mail_Transport_Api** `@api` — base for the HTTPS mail-API drivers (SendGrid, Mailgun, Postmark, Resend, Brevo, Mailjet, SES).  ·  `library/Tiger/Mail/Transport/Api.php`
- **Tiger_Mail_Transport_Brevo** `@api` — send over the Brevo (formerly Sendinblue) transactional API.  ·  `library/Tiger/Mail/Transport/Brevo.php`
- **Tiger_Mail_Transport_Mailgun** `@api` — send over the Mailgun Messages API.  ·  `library/Tiger/Mail/Transport/Mailgun.php`
- **Tiger_Mail_Transport_Mailjet** `@api` — send over the Mailjet Send API v3.1.  ·  `library/Tiger/Mail/Transport/Mailjet.php`
- **Tiger_Mail_Transport_Postmark** `@api` — send over the Postmark Email API.  ·  `library/Tiger/Mail/Transport/Postmark.php`
- **Tiger_Mail_Transport_Resend** `@api` — send over the Resend API.  ·  `library/Tiger/Mail/Transport/Resend.php`
- **Tiger_Mail_Transport_SendGrid** `@api` — send over the SendGrid v3 Mail Send API.  ·  `library/Tiger/Mail/Transport/SendGrid.php`
- **Tiger_Mail_Transport_Ses** `@api` — send over the Amazon SES v2 API using the vendored AWS SDK.  ·  `library/Tiger/Mail/Transport/Ses.php`

### Location

- **Tiger_Location** `@api` — the Location Service facade.  ·  `library/Tiger/Location.php`
- **Tiger_Location_Adapter_Abstract** `@api` — base for Location adapters.  ·  `library/Tiger/Location/Adapter/Abstract.php`
- **Tiger_Location_Adapter_Aws** `@api` — AWS Location Service (Places) adapter.  ·  `library/Tiger/Location/Adapter/Aws.php`
- **Tiger_Location_Adapter_Interface** `@api` — the capability contract every Location provider implements.  ·  `library/Tiger/Location/Adapter/Interface.php`
- **Tiger_Location_Adapter_IpApi** `@api` — approximate location for an IP address (CAP_IP only).  ·  `library/Tiger/Location/Adapter/IpApi.php`
- **Tiger_Location_Adapter_Nominatim** `@api` — OpenStreetMap geocoding (the free/zero-config default).  ·  `library/Tiger/Location/Adapter/Nominatim.php`
- **Tiger_Location_Exception** `@api` — Location service / adapter error (unsupported capability, misconfiguration, provider failure).  ·  `library/Tiger/Location/Exception.php`
- **Tiger_Location_Place** `@api` — the ONE normalized payload every Location adapter returns.  ·  `library/Tiger/Location/Place.php`
- **Tiger_Service_Location** `@api` — the Location Service over /api.  ·  `library/Tiger/Service/Location.php`

### Logging

- **Tiger_Log** `@api` — the platform logging facade.  ·  `library/Tiger/Log.php`

### Sessions

- **Tiger_Session_SaveHandler_DbTable** `@api` — DB-backed PHP session handler.  ·  `library/Tiger/Session/SaveHandler/DbTable.php`

### AI agent

- **Tiger_Agent** `@api` — the TigerAgent facade (config + availability + capability).  ·  `library/Tiger/Agent.php`
- **Tiger_Agent_Contract** `@api` — the request/response contract between the app and the model.  ·  `library/Tiger/Agent/Contract.php`
- **Tiger_Agent_Forge** `@api` — the permission-gated hands of the agent (TIGERAGENT.md §0, §2a, §3).  ·  `library/Tiger/Agent/Forge.php`
- **Tiger_Agent_Loop** `@api` — run an agent turn as a multi-step ReAct loop (TIGERAGENT.md §5).  ·  `library/Tiger/Agent/Loop.php`
- **Tiger_Agent_Mcp** `@api` — the OUTBOUND connections registry: external MCP servers whose tools the in-app agent may call (the mirror of the inbound `/mcp` server; TIGERMCP.md §9).  ·  `library/Tiger/Agent/Mcp.php`
- **Tiger_Agent_Mcp_Client** `@api` — the OUTBOUND MCP client: the in-app agent CONSUMING a remote MCP server's tools (the mirror of the inbound `/mcp` server).  ·  `library/Tiger/Agent/Mcp/Client.php`
- **Tiger_Agent_Provider_Adapter** `@api` — the contract every AI provider adapter implements.  ·  `library/Tiger/Agent/Provider/Adapter.php`
- **Tiger_Agent_Provider_Anthropic** `@api` — the Anthropic Messages API adapter (the reference).  ·  `library/Tiger/Agent/Provider/Anthropic.php`
- **Tiger_Agent_Provider_DeepSeek** `@api` — DeepSeek (OpenAI-compatible; very low cost).  ·  `library/Tiger/Agent/Provider/DeepSeek.php`
- **Tiger_Agent_Provider_Factory** `@api` — resolve a provider adapter (and its default model) by key.  ·  `library/Tiger/Agent/Provider/Factory.php`
- **Tiger_Agent_Provider_Gemini** `@api` — Google Gemini via the Generative Language API (Google AI Studio key).  ·  `library/Tiger/Agent/Provider/Gemini.php`
- **Tiger_Agent_Provider_Grok** `@api` — xAI Grok (OpenAI-compatible).  ·  `library/Tiger/Agent/Provider/Grok.php`
- **Tiger_Agent_Provider_Groq** `@api` — Groq's fast open-model inference (OpenAI-compatible; free tier).  ·  `library/Tiger/Agent/Provider/Groq.php`
- **Tiger_Agent_Provider_ImageAdapter** `@api` — the contract an adapter implements if its provider can DRAW.  ·  `library/Tiger/Agent/Provider/ImageAdapter.php`
- **Tiger_Agent_Provider_Mistral** `@api` — Mistral La Plateforme (OpenAI-compatible; free tier).  ·  `library/Tiger/Agent/Provider/Mistral.php`
- **Tiger_Agent_Provider_OpenAi** `@api` — OpenAI (GPT) via the chat/completions API.  ·  `library/Tiger/Agent/Provider/OpenAi.php`
- **Tiger_Agent_Provider_OpenAiCompatible** `@api` — the base adapter for every provider that speaks the OpenAI `/chat/completions` wire format.  ·  `library/Tiger/Agent/Provider/OpenAiCompatible.php`
- **Tiger_Agent_Provider_OpenRouter** `@api` — OpenRouter: one key, many models (incl.  ·  `library/Tiger/Agent/Provider/OpenRouter.php`
- **Tiger_Agent_Scout** `@api` — the agent's EYES: the read twin of the Forge (TIGERAGENT.md §2b).  ·  `library/Tiger/Agent/Scout.php`
- **Tiger_Agent_Skills** `@api` — the INSTALLED side of skills: pull a chosen skill's files into a local, app-owned store, discover what's installed, toggle each on/off, and remove.  ·  `library/Tiger/Agent/Skills.php`
- **Tiger_Agent_Tools** `@api` — build the model's tool catalog + system prompt from the LIVE, role- filtered /api surface (TIGERAGENT.md §2, §5a).  ·  `library/Tiger/Agent/Tools.php`

### Agent skills

- **Tiger_Skill_Index** `@api` — the internal, searchable skill catalog built by running the source adapters.  ·  `library/Tiger/Skill/Index.php`
- **Tiger_Skill_Source** `@api` — a browse adapter for one supported skill repo (scan + normalize, NOT endorse).  ·  `library/Tiger/Skill/Source.php`
- **Tiger_Skill_Source_Marketplace** `@api` — the adapter for a repo that publishes a machine-readable **`.claude-plugin/marketplace.json`** manifest (the Claude plugin-marketplace standard).  ·  `library/Tiger/Skill/Source/Marketplace.php`
- **Tiger_Skill_Source_SkillsDir** `@api` — the adapter for the common "collection" layout: a repo whose skills live as `<base>/<name>/SKILL.md` folders (e.g.  ·  `library/Tiger/Skill/Source/SkillsDir.php`
- **Tiger_Skill_Source_Url** `@api` — the "paste a GitHub URL" adapter.  ·  `library/Tiger/Skill/Source/Url.php`

### MCP server

- **Tiger_Mcp** `@api` — the facade for the MCP server (Tiger as an MCP server; see TIGERMCP.md).  ·  `library/Tiger/Mcp.php`
- **Tiger_Mcp_Scope** `@api` — the MCP token SCOPE registry: the set of "scope offers" the mint screen draws from, and the resolver that turns a chosen set into a concrete token policy.  ·  `library/Tiger/Mcp/Scope.php`
- **Tiger_Mcp_Server** `@api` — the MCP JSON-RPC 2.0 protocol engine (transport-agnostic; TIGERMCP.md §3-5).  ·  `library/Tiger/Mcp/Server.php`
- **Tiger_Mcp_Token** `@api` — the per-token policy for MCP: scope (module allow-list + read-only), org-scoping, and a soft rate limit.  ·  `library/Tiger/Mcp/Token.php`

### Scheduling

- **Tiger_Model_ScheduleRun** `@api` — ScheduleRun — one execution record of a Tiger_Schedule job (the run log + the "last run" state).  ·  `library/Tiger/Model/ScheduleRun.php`
- **Tiger_Schedule** `@api` — a shared-host-friendly job scheduler.  ·  `library/Tiger/Schedule.php`

### Backup

- **Tiger_Backup** `@api` — create and restore site backups (a downloadable/portable zip).  ·  `library/Tiger/Backup.php`
- **Tiger_Backup_Archive** `@api` — a tiny zip read/write shim that works with or without ext-zip.  ·  `library/Tiger/Backup/Archive.php`
- **Tiger_Backup_Database** `@api` — a portable, shell-free SQL dump + restore over the app's DB adapter.  ·  `library/Tiger/Backup/Database.php`
- **Tiger_Model_Backup** `@api` — the catalog of backup archives (metadata; the bytes live on a disk).  ·  `library/Tiger/Model/Backup.php`

### Code area

- **Tiger_Code_Modules** `@api` — file-based code snippets shipped by installed `code` modules.  ·  `library/Tiger/Code/Modules.php`
- **Tiger_Code_Runtime** `@api` — compile-and-run for Tiger Code's PHP tier.  ·  `library/Tiger/Code/Runtime.php`
- **Tiger_Model_Code** `@api` — the Tiger Code store (executable PHP + client CSS/JS/HTML).  ·  `library/Tiger/Model/Code.php`
- **Tiger_Model_CodeVersion** `@api` — immutable snapshots of `code` rows (see Tiger_Model_Code).  ·  `library/Tiger/Model/CodeVersion.php`

### Audience, analytics & consent

- **Tiger_Audience** `@api` — the registry of email/marketing AUDIENCE segments a module can offer.  ·  `library/Tiger/Audience.php`
- **Tiger_Consent** `@api` — the GDPR cookie-consent gate.  ·  `library/Tiger/Consent.php`
- **Tiger_Google_Analytics** `@api` — a tiny, dependency-free client for the Google Analytics 4 **reporting** side (pulling stats back for the in-app dashboard).  ·  `library/Tiger/Google/Analytics.php`
- **Tiger_Tracking** `@api` — a process-wide registry of the tracking/analytics scripts an install runs.  ·  `library/Tiger/Tracking.php`

### SEO & accessibility

- **Tiger_Ally** `@api` — a nominal accessibility (ADA / WCAG-A) inspector for HTML.  ·  `library/Tiger/Ally.php`
- **Tiger_Sitemap** `@api` — the registry of a site's PUBLIC (guest-reachable) URLs.  ·  `library/Tiger/Sitemap.php`

### Admin shell & dashboard

- **Tiger_Admin_Badge** `@api` — resolve a registry item's `badge` to a count, fail-soft.  ·  `library/Tiger/Admin/Badge.php`
- **Tiger_Admin_Header** `@api` — the registry for action slots in the admin's TOP HEADER BAR.  ·  `library/Tiger/Admin/Header.php`
- **Tiger_Admin_Nav** `@api` — the admin sidebar's TOP-LEVEL nav registry (the module hook).  ·  `library/Tiger/Admin/Nav.php`
- **Tiger_Admin_Settings** `@api` — the admin "Settings" registry (the module hook).  ·  `library/Tiger/Admin/Settings.php`
- **Tiger_Admin_UserMenu** `@api` — the registry for items in the header's USER dropdown (the avatar menu).  ·  `library/Tiger/Admin/UserMenu.php`
- **Tiger_Controller_Account_Action** `@api` — the base for every "My Account" screen (/account surface).  ·  `library/Tiger/Controller/Account/Action.php`
- **Tiger_Controller_Admin_Action** `@api` — the base for every ADMIN-shell controller.  ·  `library/Tiger/Controller/Admin/Action.php`
- **Tiger_Dashboard** `@api` — the admin dashboard widget registry (the module hook).  ·  `library/Tiger/Dashboard.php`

### Forms & views

- **Tiger_Form** `@api` — base class for every Tiger form.  ·  `library/Tiger/Form.php`
- **Tiger_Form_Element_Hash** `@api` — a CSRF token that lives for its full TIMEOUT, not a single request.  ·  `library/Tiger/Form/Element/Hash.php`
- **Tiger_Form_Element_Recaptcha** `@api` — a Google reCAPTCHA field for Tiger_Form.  ·  `library/Tiger/Form/Element/Recaptcha.php`
- **Tiger_Recaptcha** `@api` — the Google reCAPTCHA integration hub (config + server verify).  ·  `library/Tiger/Recaptcha.php`
- **Tiger_Validate_Recaptcha** `@api` — server-side validation of a Google reCAPTCHA response.  ·  `library/Tiger/Validate/Recaptcha.php`
- **Tiger_View_Helper_Asset** `@api` — cache-busting asset URLs.  ·  `library/Tiger/View/Helper/Asset.php`
- **Tiger_View_Helper_CodeInject** `@api` — emit Tiger Code's client tier into the page.  ·  `library/Tiger/View/Helper/CodeInject.php`
- **Tiger_View_Helper_FormRecaptcha** `@api` — renders the Google reCAPTCHA widget.  ·  `library/Tiger/View/Helper/FormRecaptcha.php`
- **Tiger_View_Helper_I18n** `@api` — hand the page's JS ONLY the localized strings it needs, WITHOUT an inline `<script>` blob.  ·  `library/Tiger/View/Helper/I18n.php`
- **Tiger_View_Helper_LegalLinks** `@api` — the footer's privacy/terms links, without anyone having to know a config key exists (TIGER-119).  ·  `library/Tiger/View/Helper/LegalLinks.php`
- **Tiger_View_Helper_LocaleView** `@api` — render the LOCALE variant of a view when one ships, else the default.  ·  `library/Tiger/View/Helper/LocaleView.php`
- **Tiger_View_Helper_MediaField** `@api` — a form field that picks media via TigerMediaPicker.  ·  `library/Tiger/View/Helper/MediaField.php`
- **Tiger_View_Helper_Menu** `@api` — render a custom menu in a view: `<?= $this->menu('primary') ?>`.  ·  `library/Tiger/View/Helper/Menu.php`
- **Tiger_View_Helper_PageAsset_Abstract** `@internal` — the shared slot mechanics behind `pageScript()`/`pageStyle()`.  ·  `library/Tiger/View/Helper/PageAsset/Abstract.php`
- **Tiger_View_Helper_PageField** `@api` — read a custom field value (Tiger_Fields) from a page on the front end.  ·  `library/Tiger/View/Helper/PageField.php`
- **Tiger_View_Helper_PageScript** `@api` — register a page-specific JS file from a view WITHOUT a `<script>` tag.  ·  `library/Tiger/View/Helper/PageScript.php`
- **Tiger_View_Helper_PageStyle** `@api` — register a page-specific stylesheet from a view WITHOUT a `<style>` tag.  ·  `library/Tiger/View/Helper/PageStyle.php`
- **Tiger_View_Helper_Stars** `@api` — render a 1-5 star rating with HALF-STAR precision.  ·  `library/Tiger/View/Helper/Stars.php`
- **Tiger_View_Helper_T** `@api` — translate a semantic key inside a view: `$this->t('cms.page.title')`.  ·  `library/Tiger/View/Helper/T.php`

### Routing & controllers

- **Tiger_Controller_Action** `@api` — project base controller for CONVENIENCES ONLY.  ·  `library/Tiger/Controller/Action.php`
- **Tiger_Controller_Plugin_Authorization** `@api` — the AUTHORIZATION gate.  ·  `library/Tiger/Controller/Plugin/Authorization.php`
- **Tiger_Controller_Plugin_LocalePrefix** `@api` — semantic /xx/ locale URLs + language resolution.  ·  `library/Tiger/Controller/Plugin/LocalePrefix.php`
- **Tiger_Controller_Plugin_PageDispatch** `@api` — let CMS content own the site's public URLs.  ·  `library/Tiger/Controller/Plugin/PageDispatch.php`
- **Tiger_Controller_Plugin_RouteOverride** `@api` — apply declared pretty-route overrides.  ·  `library/Tiger/Controller/Plugin/RouteOverride.php`
- **Tiger_Controller_Plugin_ScheduleTick** `@internal` — the WordPress-style pseudo-cron for Tiger_Schedule.  ·  `library/Tiger/Controller/Plugin/ScheduleTick.php`
- **Tiger_Controller_Plugin_ThemeContent** `@api` — serve a theme's BUNDLED STATIC pages.  ·  `library/Tiger/Controller/Plugin/ThemeContent.php`
- **Tiger_Routing_ModuleRoutes** `@api` — ingests every ACTIVE module's `configs/routes.ini` into the router.  ·  `library/Tiger/Routing/ModuleRoutes.php`
- **Tiger_Routing_Overrides** `@api` — the pretty-route registry (module hook + admin override tier).  ·  `library/Tiger/Routing/Overrides.php`
- **Tiger_Routing_Table** `@api` — every route the install answers to, and the admin's overrides of them (TIGER-569).  ·  `library/Tiger/Routing/Table.php`

### Data layer (base)

- **Tiger_Db_Migrator** `@api` — a tiny, dependency-free schema migration runner.  ·  `library/Tiger/Db/Migrator.php`
- **Tiger_Model_Agent** `@api` — the agent registry table gateway (migration 0050, TIGER-151).  ·  `library/Tiger/Model/Agent.php`
- **Tiger_Model_AgentConversation** `@api` — a TigerAgent chat thread (see migration 0034).  ·  `library/Tiger/Model/AgentConversation.php`
- **Tiger_Model_AgentMessage** `@api` — one message in an agent conversation (see migration 0035).  ·  `library/Tiger/Model/AgentMessage.php`
- **Tiger_Model_AgentRun** `@api` — one turn's execution + control record (see migration 0036).  ·  `library/Tiger/Model/AgentRun.php`
- **Tiger_Model_Comment** `@api` — the one comment/review store (migration 0045).  ·  `library/Tiger/Model/Comment.php`
- **Tiger_Model_CommentAggregate** `@api` — the denormalized per-subject rollup (migration 0046).  ·  `library/Tiger/Model/CommentAggregate.php`
- **Tiger_Model_EmailTemplate** `@api` — EmailTemplate — the DB-override tier for Tiger_Mail's transactional templates (see migration 0054).  ·  `library/Tiger/Model/EmailTemplate.php`
- **Tiger_Model_GitCredential** `@api` — a least-privilege, encrypted-at-rest credential (TIGER-334, migration 0054).  ·  `library/Tiger/Model/GitCredential.php`
- **Tiger_Model_GitOperationLog** `@api` — the append-only git audit trail (TIGER-334, migration 0054).  ·  `library/Tiger/Model/GitOperationLog.php`
- **Tiger_Model_GitRepoConnection** `@api` — a module's connection to its GitHub repo (TIGER-334, migration 0054).  ·  `library/Tiger/Model/GitRepoConnection.php`
- **Tiger_Model_Menu** `@api` — Menu — custom navigation menus (see migration 0017).  ·  `library/Tiger/Model/Menu.php`
- **Tiger_Model_Message** `@api` — the message body store (migration 0047, TIGER-114).  ·  `library/Tiger/Model/Message.php`
- **Tiger_Model_MessageBlock** `@api` — one user muting another, within an org (migration 0049).  ·  `library/Tiger/Model/MessageBlock.php`
- **Tiger_Model_MessageRecipient** `@api` — who received a message, and what they did with it (0048).  ·  `library/Tiger/Model/MessageRecipient.php`
- **Tiger_Model_Session** `@api` — Session — gateway for the DB session store (see migration 0010).  ·  `library/Tiger/Model/Session.php`
- **Tiger_Model_SiteDomain** `@api` — SiteDomain — the host → org map that makes one install serve many sites (see migration 0052).  ·  `library/Tiger/Model/SiteDomain.php`
- **Tiger_Model_SmsConsent** `@api` — SmsConsent — the TCPA / 10DLC consent + suppression record for a user's verified mobile number.  ·  `library/Tiger/Model/SmsConsent.php`
- **Tiger_Model_Table** `@api` — Base table-gateway for Tiger models.  ·  `library/Tiger/Model/Table.php`
- **Tiger_Uuid** `@api` — UUID generation for Tiger primary keys.  ·  `library/Tiger/Uuid.php`

### Other (unmapped — add to $CAPS)

- **Tiger_Analytics** `@api` — the provider-agnostic analytics REPORTING registry.  ·  `library/Tiger/Analytics.php`
- **Tiger_Analytics_Adapter_Abstract** `@api` — base for analytics reporting adapters.  ·  `library/Tiger/Analytics/Adapter/Abstract.php`
- **Tiger_Analytics_Adapter_Ga** `@api` — Google Analytics 4 reporting behind the provider-agnostic registry.  ·  `library/Tiger/Analytics/Adapter/Ga.php`
- **Tiger_Analytics_Adapter_Interface** `@api` — the contract every analytics REPORTING provider implements.  ·  `library/Tiger/Analytics/Adapter/Interface.php`
- **Tiger_Analytics_Adapter_Matomo** `@api` — self-hosted Matomo reporting behind the provider-agnostic registry.  ·  `library/Tiger/Analytics/Adapter/Matomo.php`
- **Tiger_Analytics_Tracker_Interface** `@api` — the optional SEND side of an analytics provider: a server-side event.  ·  `library/Tiger/Analytics/Tracker/Interface.php`
- **Tiger_Api_Docs** `@api` — what an AI agent reads to learn how Tiger is built (TIGER-575).  ·  `library/Tiger/Api/Docs.php`
- **Tiger_Comment** `@api` — the subject registry and policy gate for comments, ratings and reviews.  ·  `library/Tiger/Comment.php`
- **Tiger_Comment_Spam** `@api` — the spam-check registry, and the first checker: the in-platform AI agent.  ·  `library/Tiger/Comment/Spam.php`
- **Tiger_Environment** `@api` — the PHP limits a site owner can adjust, read once, explained in plain words (TIGER-586).  ·  `library/Tiger/Environment.php`
- **Tiger_Git** `@api` — the facade + shared constants for the platform's one git/GitHub layer (TIGER-334).  ·  `library/Tiger/Git.php`
- **Tiger_Git_Credential** `@api` — the write-only credential manager (TIGER-334 / TIGER-365).  ·  `library/Tiger/Git/Credential.php`
- **Tiger_Git_Environment** `@api` — detect which transport this instance can use (TIGER-334).  ·  `library/Tiger/Git/Environment.php`
- **Tiger_Git_Exception** `@api` — a structured, agent-readable, SECRET-FREE git failure (TIGER-334).  ·  `library/Tiger/Git/Exception.php`
- **Tiger_Git_Provider_GitHub** `@api` — the GitHub adapter: WHICH host, composing the two transports (TIGER-334).  ·  `library/Tiger/Git/Provider/GitHub.php`
- **Tiger_Git_Provider_Interface** `@api` — WHICH host a connection talks to (TIGER-334).  ·  `library/Tiger/Git/Provider/Interface.php`
- **Tiger_Git_Transport_Api** `@api` — git operations through the GitHub API, with NO `.git` directory (TIGER-364).  ·  `library/Tiger/Git/Transport/Api.php`
- **Tiger_Git_Transport_Interface** `@api` — HOW a git operation is carried out (TIGER-334).  ·  `library/Tiger/Git/Transport/Interface.php`
- **Tiger_Git_Transport_Shell** `@api` — git operations driven by the `git` binary (TIGER-364).  ·  `library/Tiger/Git/Transport/Shell.php`
- **Tiger_Git_WorkingTree** `@api` — one module's git working tree (TIGER-334).  ·  `library/Tiger/Git/WorkingTree.php`
- **Tiger_Message** `@api` — the platform's way of telling people things (TIGER-114).  ·  `library/Tiger/Message.php`
- **Tiger_MicroId** `@api` — a compact, human-friendly receipt / order / ticket number from a micro timestamp.  ·  `library/Tiger/MicroId.php`
- **Tiger_Overview** `@api` — the registry of facts a module adds to the site overview (`system/overview/get`).  ·  `library/Tiger/Overview.php`
- **Tiger_RateLimit** `@api` — a small fixed-window rate limiter for public endpoints.  ·  `library/Tiger/RateLimit.php`
- **Tiger_Secret** `@api` — provider-neutral resolution of secrets and sensitive config values.  ·  `library/Tiger/Secret.php`
- **Tiger_Secret_Adapter_Chain** `@api` — try several backends in order; the first hit wins.  ·  `library/Tiger/Secret/Adapter/Chain.php`
- **Tiger_Secret_Adapter_Env** `@api` — resolve a secret from an environment variable (the 12-factor backend).  ·  `library/Tiger/Secret/Adapter/Env.php`
- **Tiger_Secret_Adapter_File** `@api` — resolve a secret from a file on disk (the mounted-secret backend).  ·  `library/Tiger/Secret/Adapter/File.php`
- **Tiger_Secret_Adapter_Interface** `@api` — the contract every secret backend implements.  ·  `library/Tiger/Secret/Adapter/Interface.php`
- **Tiger_Secret_Adapter_Local** `@api` — the default backend: an inline ciphertext decrypted by Tiger_Crypto.  ·  `library/Tiger/Secret/Adapter/Local.php`
- **Tiger_Secret_Adapter_SecretsManager** `@api` — AWS Secrets Manager backend (the rotation-managed sibling of SSM).  ·  `library/Tiger/Secret/Adapter/SecretsManager.php`
- **Tiger_Secret_Adapter_Ssm** `@api` — AWS Systems Manager Parameter Store (SecureString) backend.  ·  `library/Tiger/Secret/Adapter/Ssm.php`
- **Tiger_Secret_Writer_Interface** `@api` — the OPTIONAL write side of a secret backend.  ·  `library/Tiger/Secret/Writer/Interface.php`
- **Tiger_Service_Csrf** `@api` — hands an agent the CSRF token a given `/api` write needs (TIGER-580).  ·  `library/Tiger/Service/Csrf.php`
- **Tiger_Service_Locator** `@api` — turn the module + service NAMES a caller sends (`/api`, MCP `tools/call`, the agent Forge, the agent/MCP catalog) into the service's REAL class name, whatever the casing (TIGER-…  ·  `library/Tiger/Service/Locator.php`
- **Tiger_Sms** `@api` — provider-agnostic SMS send, the SMS sibling of Tiger_Mail.  ·  `library/Tiger/Sms.php`
- **Tiger_Sms_Adapter_Abstract** `@api` — the base every SMS provider adapter extends.  ·  `library/Tiger/Sms/Adapter/Abstract.php`
- **Tiger_Sms_Adapter_Plivo** `@api` — the Plivo SMS adapter.  ·  `library/Tiger/Sms/Adapter/Plivo.php`
- **Tiger_Sms_Adapter_Sns** `@api` — the Amazon SNS SMS adapter (native to an AWS-hosted Tiger).  ·  `library/Tiger/Sms/Adapter/Sns.php`
- **Tiger_Sms_Adapter_Telnyx** `@api` — the Telnyx SMS adapter.  ·  `library/Tiger/Sms/Adapter/Telnyx.php`
- **Tiger_Sms_Adapter_Twilio** `@api` — the Twilio SMS adapter (the industry-standard API).  ·  `library/Tiger/Sms/Adapter/Twilio.php`
- **Tiger_Sms_Adapter_Vonage** `@api` — the Vonage (formerly Nexmo) SMS adapter.  ·  `library/Tiger/Sms/Adapter/Vonage.php`
- **Tiger_Sns** `@api` — authenticate an Amazon SNS HTTP(S) delivery before acting on it (TIGER-295).  ·  `library/Tiger/Sns.php`

## Modules (`modules/*` — activatable features)

- **Access** (`access`, plugin)  ·  services: Org, User  ·  `modules/access`
- **Agent** (`agent`, app)  ·  services: Agent, Agents, Mcp, Settings, Skills  ·  `modules/agent`
- **Ally** (`ally`, plugin)  ·  services: Scan  ·  `modules/ally`
- **Analytics** (`analytics`, app)  ·  services: Analytics, Reports  ·  `modules/analytics`
- **Backup** (`backup`, app)  ·  services: Backup  ·  `modules/backup`
- **Blog** (`blog`, app)  ·  services: Post, Taxonomy  ·  `modules/blog`
- **CMS** (`cms`, app)  ·  services: Menu, Page, Paths, Settings  ·  `modules/cms`
- **Code** (`code`, developer)  ·  services: Code  ·  `modules/code`
- **Comments** (`comment`, app)  ·  services: Comment, Render, Settings, Subjects  ·  `modules/comment`
- **Email Templates** (`email`, app)  ·  services: Template  ·  `modules/email`
- **TigerGit** (`git`, app)  ·  services: Base, Release, Repo, Update  ·  `modules/git`
- **Identity** (`identity`, plugin)  ·  services: Identity  ·  `modules/identity`
- **Contact Form** (`mailform`, app) — Ready-made public contact form (mail form): the [mailform] shortcode or a guest POST to mailform/mailform/send stores each message in an admin inbox and emails it to the site's recipient. Honeypot, timing check, rate limit, optional reCAPTCHA and an optional newsletter opt-in. Use this; never build a contact form.  ·  services: Mailform, Render  ·  `modules/mailform`
- **Matomo** (`matomo`, app)  ·  services: Matomo  ·  `modules/matomo`
- **Mcp** (`mcp`, module)  ·  services: Settings  ·  `modules/mcp`
- **Media** (`media`, plugin)  ·  services: Media, Settings  ·  `modules/media`
- **Messages** (`message`, app)  ·  services: Message  ·  `modules/message`
- **Newsletter** (`newsletter`, app) — Ready-made email signup / subscribe form (email collection, mailing-list opt-in): the [newsletter_form] shortcode or a guest POST to newsletter/subscribe/subscribe, with double opt-in, unsubscribe, honeypot, rate limit and optional reCAPTCHA. Use this; never build an email signup form.  ·  services: Audience, Optin, Render, Subscribe  ·  `modules/newsletter`
- **Profile** (`profile`, plugin)  ·  services: Address, Avatar, Base, Contact, Org, OrgAddress, OrgContact, OrgLogo, Security, Sms, User  ·  `modules/profile`
- **Register** (`register`, plugin)  ·  services: Registration, Status  ·  `modules/register`
- **Schedule** (`schedule`, developer)  ·  services: Schedule  ·  `modules/schedule`
- **Search** (`search`, plugin)  ·  services: Search  ·  `modules/search`
- **Secrets** (`secret`, app) — Provider-neutral secrets / key-store resolution (Tiger_Secret) — local-encrypted by default, with SSM / Secrets Manager / env / file / Vault adapters selectable by config.  ·  `modules/secret`
- **SEO** (`seo`, app)  ·  services: Head, Pages, Schema, Social  ·  `modules/seo`
- **Signup** (`signup`, plugin)  ·  services: Signup  ·  `modules/signup`
- **SMS** (`sms`, app)  ·  services: Settings  ·  `modules/sms`
- **System** (`system`, plugin)  ·  services: Acl, Dashboard, Logs, Modules, Nav, Overview, Routes, Settings, Sites, Themecontent, Updates  ·  `modules/system`
- **Translations** (`translations`, app)  ·  services: Translation  ·  `modules/translations`

