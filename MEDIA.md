# Tiger — Media Module (design)

The media subsystem: one `media` table of file metadata, pluggable storage adapters
(filesystem / S3 / GCS / Azure), an upload pipeline with optional virus + AI scanning,
generated variants (thumbnails, PDF/video previews), and an admin **Media Library** that
doubles as a reusable **picker** for other modules. Read this before touching
`library/Tiger/Media/*` or `modules/media/*`.

Reference apps: **JARVIS2** (Tiger-based) — pdf.js for client-side PDF preview, AWS
Rekognition moderation (`PDFContentModerator`), S3+CloudFront storage, thumbnails-as-JSON.
This generalizes those into Core with a storage-adapter abstraction.

---

## 1. The engine/feature split (like the CMS)

- **Engine → `library/Tiger/*` (platform, `@api`):** `Tiger_Model_Media` (the store),
  `Tiger_Media_Storage_*` (adapters + factory), `Tiger_Media_Image` (variants),
  `Tiger_Media_Scanner_*` (virus/AI hooks). Reusable by any app/module, no routes.
- **Feature → `modules/media/*`:** the admin Library UI + the `/api` service
  (`Media_Service_Media`: upload / list / delete / update), the private-file streamer
  controller, ACL, views. Themes/modules consume the engine via the model + a view helper.

## 2. Schema — `media` (migration 0018)

One row per stored file. Tenant- and locale-scoped like `page`.

| Column | Purpose |
|---|---|
| `media_id` | UUID v7 PK |
| `org_id` | tenant scope (`''` = global; tenant wins), same axis as `page`/`config` |
| `locale` | language tag (`en`), for localized assets / captions; `''` = language-neutral |
| `disk` | which configured storage disk holds it (`local`, `s3`, …) |
| `storage_key` | adapter-relative, tenant-namespaced key: `<org_id>/<kind-folder>/<rand>.<ext>` (e.g. `3f2504e0-…/images/ab12….jpg`); the adapter adds the `public/`\|`private/` root. Keyed by the **immutable** org_id (a slug can be renamed → orphaned files); `_shared` for no-org uploads |
| `visibility` | `public` \| `private` |
| `kind` | derived category: `image` \| `document` \| `pdf` \| `video` \| `audio` \| `archive` \| `other` (drives filtering + which variant pipeline runs) |
| `mime_type`, `extension`, `file_size` | as uploaded (bytes) |
| `checksum` | sha256 of the bytes (dedupe / integrity) |
| `width`, `height`, `duration` | image dims / media duration (nullable) |
| `filename` | original upload name (display + download) |
| `folder` | the library folder the item lives in (`assets/img`), `''` = the root — a label on the row, not a storage path (migration 0069, §4b) |
| `title`, `caption`, `alt_text` | editorial + accessibility (portfolio labels, `<img alt>`) |
| `variants` | JSON map of generated derivatives: `{thumbnail:{key,w,h},small:{…},…,pdf_preview:{key}}` |
| `scan_status` | `pending` \| `skipped` \| `clean` \| `infected` \| `rejected` \| `in_review` \| `approved` |
| `scan_meta` | JSON: ClamAV signature, AI scores/labels, async job/review id |
| `sort_order` | manual ordering within a portfolio/collection |
| *standard* | `status`, `deleted`, `created_by`, `updated_by`, `created_at`, `updated_at` |

Indexes: `(org_id, kind, status, deleted)` (library filters), `(checksum)` (dedupe),
`(scan_status)` (moderation queue), `(org_id, folder, deleted)` (folders), FULLTEXT `(filename, title, caption)` (search).

## 3. Storage adapters — `Tiger_Media_Storage_*`

`Tiger_Media_Storage_Interface`:

```
put($key, $sourcePathOrStream, $visibility, $mime): void
get($key): string                       // bytes
stream($key): resource                  // for large files
delete($key): void
exists($key): bool
size($key): int
url($key, $visibility, $ttl = null): string   // public: direct/CDN; private: signed or a
                                              // route to the streamer controller
```

Config (`media.disks.*`, default `media.default_disk`): each disk names an adapter +
settings. `Tiger_Media_Storage::disk($name)` is the factory.

- **`Tiger_Media_Storage_Filesystem`** (built first, no deps). Public files live under the
  docroot (`public/_media/…`, a symlink to a storage root) → direct URL. Private files live
  **outside** the docroot and are served only through the ACL-checked streamer
  (`/media/file/<id>`).
- **`Tiger_Media_Storage_S3`** — real once `aws/aws-sdk-php` is installed (public = CloudFront/
  object URL; private = presigned GET). Absent the SDK, a SigV4 REST fallback is possible
  (cf. the SES SMTP signer) but not the first cut.
- **`Tiger_Media_Storage_Gcs` / `_Azure`** — interface-scaffolded with a clear TODO block for
  an AI/human to fill in against their SDKs; not wired until needed.

## 4. Upload pipeline (`Media_Service_Media::upload`)

Drag-drop posts one multipart file per request (per-file XHR **progress**); the service:

1. **Validate** — size cap + MIME allowlist (`media.max_upload`, `media.allow.*`), derive `kind`.
2. **Virus scan** *(optional, `media.scan.clamav`)* — `Tiger_Media_Scanner_ClamAv`. Infected →
   reject with a message, nothing stored. **Use the clamd *daemon* (`clamdscan`), not standalone
   `clamscan`** — the scanner tries `clamdscan --fdpass` first and only falls back to `clamscan`.
   Measured on the dev box: cold `clamscan` reloads the ~108 MB signature DB every call (**~17 s**,
   ~1 GB transient — unusable for uploads); with clamd resident the same scan through the real
   scanner class is **~13–22 ms**. clamd holds the DB resident (~960 MB RSS), so **daemon scanning
   needs a ≥4 GB host** (t3.medium+), not a 2 GB box. Ops: the php-fpm user (`apache`) must be in
   clamd's socket group (`virusgroup` on AL2023) to traverse `/run/clamd.scan` and reach the
   socket, and `--fdpass` hands clamd the open fd so it can read the upload tmp file regardless of
   owner. Off by default; enable only where clamd is provisioned.
3. **AI image review** *(optional, `media.scan.image`)* — `Tiger_Media_Scanner_Rekognition`
   (`DetectModerationLabels`); below threshold → store, else reject with a message.
4. **Store** via the disk adapter → compute checksum → **insert the `media` row**.
5. **Variants** — images: `Tiger_Media_Image` (GD) makes thumbnail/small/medium/large; PDFs get
   their preview **client-side via pdf.js** (no server PDF tooling), with an optional server
   poster later; video posters need ffmpeg (later).
6. **Video AI review** *(optional, `media.scan.video`)* — store **private**, `scan_status =
   in_review`, submit `StartContentModeration` (async); an SNS→**webhook** (`/media/callback`)
   flips to `approved`/`rejected` and unlocks visibility.

Scanners share `Tiger_Media_Scanner_Interface`; all default **off** (build the hooks now, plug
scanners in per deploy).

## 4a. Fetch from a URL (`Media_Service_Media::fetchUrl`, TIGER-579)

The agent path into the library. An agent driving a browser, or holding only a Bearer token, usually can't
send a multipart file, so `fetchUrl` takes `url` (or `urls[]`, up to 10) and the server downloads it, then
hands the temp file to the **same** pipeline as `upload` (`_ingest`: size cap, allow-list, MIME sniff,
scanning, storage key, row, variants). The download is `Tiger_Media_Fetch`:

- http/https on ports 80/443 only; no credentials in the URL.
- **Every** resolved address must be public unicast — loopback, RFC 1918, link-local (incl. 169.254.169.254),
  CGNAT, unique-local (incl. `fd00:ec2::254`), multicast, reserved, documentation, and the IPv4 carried in a
  mapped/compatible/NAT64 v6 address are refused.
- The connection is pinned to the checked address (`CURLOPT_RESOLVE`), so a DNS change between check and
  connect can't redirect it; environment proxies are disabled.
- Redirects are followed by hand, each re-checked, at most 5.
- `media.max_upload` is enforced on a declared `Content-Length` and again while streaming.
- 10 s connect / 60 s total timeouts.

A URL whose name has no allowed extension is renamed from the sniffed MIME type; the same bytes already in
the org's library return that row (`existing: true`). `Media_Form_Fetch` carries the media write CSRF salt.

## 4b. Folders + unpacking a zip (TIGER-581)

**Folders are a column, not a table.** `media.folder` holds the directory part of an item's library path
(`assets/img`; `''` = the root); the name stays in `filename`. A folder exists because rows carry it, the way
an object store treats key prefixes, so there is nothing to create or delete. `Tiger_Model_Media::normalizeFolder`
is the one normaliser: `/`-separated (backslashes count), leading/trailing/doubled slashes and `.` dropped,
names trimmed; `..`, control characters, invalid UTF-8, a name over 100 characters, more than 20 levels or over
255 bytes are refused (`media.error.folder`). The folder is only a label — the stored file's key
(`<org>/<kind>/<base>.<ext>`) never contains it, so moving an item (`update` with `folder`) touches one row.

- `upload` and `fetchUrl` take `folder`; `update` takes `folder` to move an item.
- `move` (`media_ids[]`, `folder`) moves up to 500 items at once, all or nothing — an unknown, static or
  out-of-scope id moves none. `moveFolder` (`from`, `to`) moves a folder and every folder beneath it
  (`site/img/icons` → `<to>/icons`); `to=''` lifts the contents to the root. Only items the caller's library
  lists move, and every destination is checked before anything changes. Neither touches a stored file or URL.
- The Library screen: a folder filter + breadcrumb, row/tile checkboxes, **Move to…** (a folder field with the
  existing folders suggested), **Rename folder** for the open folder, a Folder field in Edit, and uploads land
  in the folder being viewed.
- `datatable` takes `folder` (`/` = the root) and always returns `data.folders` — every folder with its direct
  item count (`Tiger_Model_Media::folders`). Module-shipped media have no folder and drop out of a filtered grid.

**Unpacking.** `upload` with `expand=1` (the uploaded file is a zip), or `fetchUrl` with `expand=1` and a single
`url` that serves a zip, stores every file in the archive instead of the archive. `Tiger_Media_Zip` takes each
file out into its own temp file — **never** extracting by the stored path, so a `../` entry cannot write
anywhere (its folder is refused and the file reported) — and each goes through `_storeFile`: naming by sniffed
type, the org's duplicate check, then `_ingest` into `<folder>/<its folder in the zip>`. A duplicate returns the
existing item, which keeps the folder it was first stored in.

- Refused whole, before anything is stored: not a zip (`zip_invalid`), more than `media.zip.max_entries` files
  (default 1000, `zip_too_many`), or more than `media.zip.max_bytes` declared (default 1 GiB, `zip_too_large`).
- While streaming, each file is cut off at `media.max_upload` and the running total at `media.zip.max_bytes` —
  the declared sizes are the archive author's claim, so they are never trusted alone.
- Skipped silently: directories, `__MACOSX/`, and hidden files or folders. A zip inside the zip is stored as a
  file (if `zip` is allowed), never unpacked.
- The reply is `{items: [{path, result, media | message, existing}], stored, existing, failed}`; when nothing is
  stored it is `media.error.zip_none` with the same items.
- The archive itself is held to the normal upload limits (PHP's for `upload`, `media.max_upload` for
  `fetchUrl`); its `zip` type need not be on the allow-list to be unpacked.

`upload` now validates `Media_Form_Upload` (the media write CSRF salt), so a session upload sends `_csrf`; the
Library and the picker do.

## 5. UI — the Media Library + picker

- **Two views over the same `/api` data:** a **DataTables** list (thumbnail + filename +
  kind + size + scan badge) and a **vanilla CSS-grid Portfolio** (no Isotope — its
  GPL/commercial license clashes with Tiger's permissive stance; plain CSS Grid does the job
  zero-dep) with a shared search + type filter, a size selector (thumbnail / small / medium /
  large) that swaps tile size + variant, image click → **TigerLightbox** gallery, and (P3
  remaining) PDFs rendering a pdf.js first-page preview — a **file-type icon until it paints**.
- **Reusable picker:** the same grid embeds in a modal so any module (CMS page editor, a
  gallery field) can select existing media or upload new — returning `media_id`(s).
- **Drag-drop uploader** with a per-file progress list, then the new tiles stream into the grid.

## 5a. Static (module-shipped) media — discovered, never inserted

Any **active** module (a theme, but also a plugin/app/code module) can ship images it wants surfaced in
the Media Library — a vendor theme's demo photos, a module's illustration set. These are **read-only files
the module owns**, so they are **discovered live, never written to the `media` table** (the same
files-are-the-source-of-truth model as theme forkables and code snippets).

- **Manifest — `media.json`** at the module root: `{ "imageDir": "images", "match": ["demo-*"], "images":
  [ "images/hero.webp", { "file":"images/team.webp", "title":"…", "alt":"…" } ] }`. `imageDir` sweeps every
  image under `assets/<dir>` (recursive); `match` (fnmatch globs) curates that sweep so chrome — favicons,
  avatars, sprites — stays out; `images` is an always-included explicit list. Paths are relative to the
  module's `assets/` (the dir the public symlink points at).
- **Discovery — `Tiger_Media_Manifest`** (`library/Tiger/Media/`). `entries()` reads the `media.json` of
  every module **not** in `Tiger_Model_Module::inactiveSlugs()`, resolving each file's public URL from the
  module's asset base (a theme's `assetBase` symlink `/_crafto`, else `/_modules/<slug>`) — and only if that
  symlink exists. `file(id)` resolves a static id (`static:<slug>:<relpath>`) back to an absolute path,
  traversal-guarded **and** required to be declared in the manifest (a copy can't reach an arbitrary asset).
- **One feed, two roles.** `Media_Service_Media::datatable()` **merges** the static entries ahead of the
  managed rows (a two-segment page slice), so they appear read-only in **both** the Manager grid and the
  reusable picker — badged by their origin module, with a **Copy to Library** control instead of Edit/Delete.
- **Copy — `copyToLibrary()`.** A deliberate, one-click action (never automatic on select) copies the bytes
  into managed storage + an ordinary `media` row the admin then owns. **Idempotent by `checksum`** — the same
  bytes already copied by the org return the existing row, no duplicate. Afterward the static entry and its
  managed copy **both** show — two genuinely different things (a module file vs. your durable copy).
- **Lifecycle is automatic and lossless — why there's no migration and no activate/deactivate hook.** Because
  static entries are discovered from *active* modules: **activating** a module makes its media appear (no
  write); **deactivating** it makes the static entries vanish (no delete); and anything **copied** is a real
  `media` row discovery never touches, so copies persist. No marker column, nothing to find-and-delete.

## 6. Serving & security

Public files: adapter `url()` (direct / CDN). Private files: `MediaController::fileAction`
(`/media/file/<id>`) checks org scope + ACL, then streams from the adapter (or 302s to a
short-lived presigned URL for S3). `scan_status = in_review` keeps a video private until the
webhook approves it.

## 7. Phasing

1. **Foundation** — schema, `media.*` config, `Tiger_Model_Media`, storage interface +
   filesystem adapter + factory, the `media` module (upload / list / delete) + a working
   drag-drop uploader and a DataTables library. *(box prep: raise upload limits, install
   `php-gd`, create the storage roots + public symlink.)*
2. **Image variants** — `Tiger_Media_Image` (GD) thumbnail/small/medium/large on upload.
3. **Portfolio UI** — Portfolio grid (vanilla CSS grid, MIT-clean), size selector, fullsize modal, pdf.js preview, the picker.
4. **Scanning** — `Tiger_Media_Scanner_*`: ClamAV, Rekognition image, then async video +
   the SNS webhook + the moderation queue.
5. **Cloud storage** — ✅ **S3 adapter** (`Tiger_Media_Storage_S3`): one bucket, `visibility`
   selects a key prefix (`public_prefix`/`private_prefix`) so a bucket policy exposes only the
   public prefix; public → direct CDN/S3 URL, private → short-lived **presigned** GET (or stream
   via the app when `presign_ttl=0`). Creds via the default AWS chain (IAM role) or `key`+`secret`;
   `endpoint`+`use_path_style` for S3-compatible (MinIO/Spaces/R2). Needs `aws/aws-sdk-php`
   (composer *suggest*; adapter guards on absence). Verified end-to-end against live S3.
   ✅ **GCS** (`Tiger_Media_Storage_Gcs`, `google/cloud-storage`) — same public/private-prefix
   model; private = V4 signed URLs (needs a service-account `key_file`). ✅ **Azure**
   (`Tiger_Media_Storage_Azure`, `microsoft/azure-storage-blob`) — Azure's public access is
   *container*-level, so either two containers (`public_container`+`private_container`) or one
   `container` + prefixes; private = short-lived SAS URLs. All three share the interface + the
   SDK-optional guard. GCS/Azure verified offline (URL/key mapping, traversal guard, and real
   V4/SAS signing); live round-trips pending cloud accounts.

## 8. Recent additions & documentation notes (as of 2026-07-14)

The Library UI was substantially rebuilt after §4–§6 were written. When we write the user/admin
docs for the Media Manager, cover the following — and reconcile the **stale** lines flagged below.

**Filename obfuscation (NEW — the big one).** A per-org, per-visibility setting controls how uploads
are named in storage + URLs. `Obfuscate = Yes` → a fully random storage key (nothing about the
original name leaks). `Obfuscate = No` → a **slugified original filename + short random suffix**
(readable/SEO URL, still collision-safe), e.g. `annual-report-a1b2c3d4.pdf`. **Defaults: public
readable, private obfuscated.** Resolution: org config → global config → built-in default. It applies
to **new uploads only** (existing files keep their names — deliberate; no "you changed my filename").
- Config keys: `tiger.media.obfuscate.public|private` (`'1'|'0'`), stored org-scoped (`SCOPE_ORG`, else
  global) — config-discipline, no settings table.
- Single source of truth = static helpers on `Tiger_Model_Media`: `obfuscateEnabled($vis,$org)`,
  `storageBase($original,$obf)`, `slugify()`, `settingScope($org)`, `obfuscateDefault($vis)`.
- **Download name follows it too:** `Content-Disposition` uses `Tiger_Model_Media::downloadName($media)`
  — obfuscated files download under their random stored name, readable files under the original. The
  ground truth is the **storage-key pattern** (`isObfuscatedKey()`: a bare 32-hex basename), NOT the
  live setting, so it never drifts if the setting is changed later. (Public files are served directly
  by the web server, so their download name is already the key basename in the URL.)
- Admin screen: **Media → Settings** (`/media/admin/settings`, `Media_AdminController` +
  `Media_Form_Settings` + `Media_Service_Settings`), registered in the Settings tree; built per ADMIN.md.
- **STALE:** §2's `filename` row ("original (display + download)") — download now follows obfuscation.
  §2's `storage_key` example (`<rand>.<ext>`) is now one of two shapes (random OR `slug-<8hex>`).

**Upload rebuilt on TigerUpload (supersedes §4's per-request framing + §5's "per-file progress list").**
Uploads now run through the **TigerUpload** engine (own public repo `WebTigers/TigerUpload`, vendored at
`themes/puma/assets/vendor/tiger-upload/`; see [[tigerupload-component]]). It's a headless pub/sub
engine: one upload broadcasts to **N subscribers**. The Library wires **three**: (1) the List view
renders temp `<tr>`s with a thumbnail + progress bar; (2) the Portfolio renders temp tiles with a
progress overlay; (3) a coordinator toasts errors and reloads each view to the server-canonical rows on
batch end. Full-page drop (anywhere on the page, overlay), scoped drop, and click-to-browse all feed the
one engine. The dynamic `visibility` field and the async **client-generated thumbnail** ride the engine's
`prepare(item, fd)` hook. (The old dedicated dropzone box was removed — full-page drop covers it.)

**Portfolio = CSS-columns MASONRY (supersedes §5 "CSS-grid" square tiles).** Fixed column width (the
size selector drives `--tile`), **natural image heights** (`height:auto`, no crop). Icon/pdf tiles stay
square. Note: CSS columns fill **column-major** (an accepted trade for zero-JS auto-reflow); Muuri is
vendored if we ever want row-major.

**Table columns:** Thumbnail (200px; image contained in a 180×180 box, bigger side wins, centered) ·
File · Type · Size · **Dimensions** (W×H from the row) · Visibility · Actions. The built-in DataTables
search is disabled (`layout:{topEnd:null}`) — the shared search header drives filtering. (DataTables is
**2.3.4**; the search element is `div.dt-search`, not the 1.x `.dataTables_filter`.)

**Row/tile actions + the Edit modal.** One **shared Edit modal** (both views), prefilled from the row's
`data-*` attrs: **Title, Caption, Alt text, Visibility** — the *only* user-editable fields
(`Media_Service_Media::update` whitelist). **Caption is the description** (there is no separate
description or tags/keywords field — a likely doc FAQ). The modal has an in-footer red **Delete**
(gated by `can_delete`). List Actions: **Open · Copy URL · Edit · Delete** (one-click convenience);
Portfolio tiles: a hover **Edit** pencil (delete via the modal). **Copy URL** copies the file's absolute
URL (clipboard API + execCommand fallback) with a small themed "Copied!" popper. Both delete paths share
one `deleteMedia()` helper.

**Doc-worthy gotchas to include:** storage keys are always tenant-isolated by the **immutable** org_id;
public vs private serving paths differ (web-server-direct vs the ACL streamer); `scan_status=in_review`
holds a video private until the moderation webhook; editable metadata is only the four fields above.

Progress lives in the task list; this doc is the map.
