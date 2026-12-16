# Linkxtr BioPage — Multi-Runtime Behavioral Specification (`v1.0.0`)

This specification defines the exact database schema, routing & canonical URL rules, handle/theme/block validation, public resolution lifecycle, cache invalidation semantics, CSS custom property contract, pixel & QR composition, and analytics aggregation contracts shared across:

- **`linkxtr/laravel-biopage`** (PHP / Laravel)
- **`linkxtr/linkxtr-biopage`** (Rust)
- **`linkxtr/laravel-biopage-go`** (Go)

All implementations MUST produce identical behavioral outputs and preserve schema compatibility across **SQLite, MySQL, MariaDB, PostgreSQL, and SQL Server**.

---

## 1. Database Schema Specification

Table names are configurable via `table_names` (defaults below). No dialect-specific `ENUM` column types or raw dialect-dependent SQL expressions are used. Foreign keys referencing short-link tables (`link_campaigns`, `links`, `link_pixels`) resolve their table names from `laravel-links` configuration.

### 1.1 `bio_pages`
| Column | Type | Nullable | Default | Index / Constraint |
| :--- | :--- | :--- | :--- | :--- |
| `id` | BigInt unsigned PK (auto-increment) | No | — | Primary Key |
| `uuid` | UUID / Char(36) | No | — | Unique |
| `tenant_id` | String(64) | Yes | `null` | Indexed |
| `owner_type` | String(255) | Yes | `null` | Composite Index (`idx_bio_pages_owner`) |
| `owner_id` | String(64) | Yes | `null` | Composite Index (`idx_bio_pages_owner`) |
| `campaign_id` | BigInt unsigned FK | Yes | `null` | FK → `link_campaigns.id` (`ON DELETE SET NULL`) |
| `handle` | String(64) | No | — | Unique (stored lowercase trimmed) |
| `display_name` | String(150) | No | — | — |
| `bio` | Text | Yes | `null` | — |
| `avatar_url` | Text | Yes | `null` | Validated `http` or `https` URL |
| `seo_title` | String(160) | Yes | `null` | — |
| `seo_description` | String(320) | Yes | `null` | — |
| `theme` | JSON | Yes | `null` | `{ "primary_color": "#rrggbb", "mode": "light\|dark\|system" }` |
| `qr_options` | JSON | Yes | `null` | Optional `laravel-qrcode` styling options |
| `status` | String(20) | No | `'published'` | Indexed (`published`, `draft`, `archived`) |
| `views_count` | BigInt unsigned | No | `0` | Atomically incremented on each view |
| `created_by` | BigInt unsigned | Yes | `null` | Indexed |
| `created_at` / `updated_at` / `deleted_at` | Timestamp | Yes | `null` | Soft Deletes |

### 1.2 `bio_blocks`
| Column | Type | Nullable | Default | Index / Constraint |
| :--- | :--- | :--- | :--- | :--- |
| `id` | BigInt unsigned PK | No | — | Primary Key |
| `uuid` | UUID / Char(36) | No | — | Unique |
| `bio_page_id` | BigInt unsigned FK | No | — | FK → `bio_pages.id` (`ON DELETE CASCADE`); Composite (`idx_bio_blocks_page_sort`) |
| `link_id` | BigInt unsigned FK | Yes | `null` | FK → `links.id` (`ON DELETE SET NULL`) |
| `type` | String(32) | No | — | Indexed (`link`, `social`, `contact`, `heading`, `text`, `divider`, `qr_card`) |
| `label` | String(255) | Yes | `null` | — |
| `url` | Text | Yes | `null` | Validated safe URL scheme |
| `payload` | JSON | Yes | `null` | Strictly validated per `type` |
| `sort_order` | Int unsigned | No | `0` | Composite (`idx_bio_blocks_page_sort` on `(bio_page_id, sort_order)`) |
| `is_active` | Boolean | No | `true` | — |
| `starts_at` | Timestamp | Yes | `null` | Schedule window start (inclusive) |
| `ends_at` | Timestamp | Yes | `null` | Schedule window end (inclusive) |
| `created_at` / `updated_at` | Timestamp | Yes | `null` | — |

### 1.3 `bio_page_pixel` (Pivot)
- `id`, `bio_page_id` (FK → `bio_pages.id` `CASCADE`), `link_pixel_id` (FK → `link_pixels.id` `CASCADE`), `created_at`, `updated_at`.
- Unique index `uq_bio_page_pixel` on `(bio_page_id, link_pixel_id)`.

### 1.4 `bio_page_views`
- `id`, `bio_page_id` (FK → `bio_pages.id` `CASCADE`), `campaign_id` (nullable FK → `link_campaigns.id`, `SET NULL` or `NO ACTION` on SQL Server), `tenant_id` (nullable String(64), indexed).
- `ip_hash` (`Char(64)`), `country_code` (`Char(2)` nullable), `city` (`String(100)` nullable).
- `device_type` (`String(20)` default `'other'`: `desktop`, `mobile`, `tablet`, `bot`, `other`), `os` (`String(50)` nullable), `browser` (`String(50)` nullable).
- `referrer_domain` (`String(255)` nullable), `referrer_url` (`Text` nullable).
- `is_robot` (`Boolean` default `false`), `is_qr_scan` (`Boolean` default `false`).
- `created_at` (`Timestamp` indexed).
- Composite Analytics Indexes:
  - `idx_bp_views_page_time` (`bio_page_id`, `created_at`)
  - `idx_bp_views_page_country` (`bio_page_id`, `country_code`)
  - `idx_bp_views_page_device` (`bio_page_id`, `device_type`)

---

## 2. Handle Normalization, Validation & Reserved Handles

1. **Normalization**: `normalized = lowercase(trim(handle))`.
2. **Format Validation**:
   - Length MUST be between `1` and `64` characters.
   - MUST NOT contain consecutive dots (`..`).
   - MUST match `^[a-z0-9](?:[a-z0-9._-]{0,62}[a-z0-9])?$`.
3. **Reserved Handles**:
   - Checked case-insensitively against configured `reserved_handles`.
   - Default blocklist: `admin`, `api`, `login`, `logout`, `register`, `dashboard`, `up`, `health`, `l`, `filament`, `livewire`, `storage`, `assets`, `favicon.ico`, `robots.txt`, `sitemap.xml`.
   - Any match rejects creation or update with `InvalidHandleException`.

---

## 3. Routing, Prefix Modes & Canonical URL Resolution

1. **Prefix Resolution (`trimmed = trim(prefix ?? '', '/')`)**:
   - `trimmed === '@'` (default): route URI `@{handle}`, public path `@<handle>` (e.g. `/@khaled`).
   - `trimmed === ''`: route URI `{handle}`, public path `<handle>` (e.g. `/khaled`).
   - Any non-empty path prefix (e.g. `'bio'`, `'u'`): route URI `{trimmed}/{handle}`, public path `<trimmed>/<handle>` (e.g. `/bio/khaled`).
   - Route parameter constraint: `[a-zA-Z0-9._\-]+`, route name `laravel-biopage.show`.
2. **Canonical External URL (`publicUrl(page, qr = false)`)**:
   - If `base_url` is non-empty: `rtrim(base_url, '/') . '/' . publicPath(handle)`.
   - Else if `domain` is non-empty: `'https://' . rtrim(domain, '/') . '/' . publicPath(handle)`.
   - Else: application root URL + `'/' . publicPath(handle)`.
   - When `qr === true`: append `{? or &}{rawurlencode(qr_query_param)}={rawurlencode(qr_query_value)}` (default `?src=qr`).

---

## 4. Public Request Lifecycle & Caching

1. **Handle Lookup**: Normalize requested `{handle}` via `lowercase(trim(handle))`.
2. **Cache Lookup**:
   - Key: `{cache_prefix}{handle}` (or `{cache_prefix}{tenant_id}:{handle}` when tenant-scoped).
   - Cache miss loads `bio_pages` (where `deleted_at IS NULL`) with ordered `bio_blocks` (eager-loading `link`) and active `link_pixels` (`is_active = true`).
   - Missing record → **HTTP `404`**.
3. **Status Evaluation**:
   - `status === 'archived'` → **HTTP `410`**.
   - `status !== 'published'` (e.g. `'draft'`) → **HTTP `404`**.
4. **View Attribution**:
   - Compute monthly rotating HMAC-SHA256 `ip_hash` (`base_salt = privacy.ip_hash_salt ?: app.key ?: 'laravel-biopage-default-salt'`, `monthly_salt = base_salt + '-' + YYYY-MM`).
   - Dispatch `ProcessBioPageViewJob` asynchronously (GeoIP via `GeoDetectorContract`, UA via `DeviceDetectorContract`, `is_qr_scan` via `?src=qr`, lowercased `referrer_domain`, atomic `views_count++`).
5. **Active Block Filtering (Read-Time)**:
   - Cache stores all page blocks with `starts_at` / `ends_at` timestamps; read-time evaluation filters `is_active === true` AND (`starts_at === null || starts_at <= now`) AND (`ends_at === null || ends_at >= now`), preserving `sort_order` ascending.
6. **Automatic Cache Invalidation**:
   - Any `BioPage` save/delete/restore (including old handle when renamed), `BioBlock` save/delete, `BioPagePixel` pivot attach/detach/sync, or attached `LinkPixel` save/delete flushes the parent page cache immediately.

---

## 5. Block Types, Payload Contracts & URL Safety

### 5.1 Safe URL Validation
- Rejects empty strings, ASCII control characters (`0x00–0x1F`, `0x7F`), protocol-relative URLs (`//...`), and disallowed schemes (`javascript:`, `data:`, `vbscript:`, `file:`).
- `http` / `https`: must pass URL validation and contain a non-empty host.
- `mailto`: target before `?` must pass email validation.
- `tel` / `sms`: target before `?` must match `^[+0-9().\s-]+$` with `5–20` digits.
- `BioPage.avatar_url`: must be `null`/empty or a safe `http`/`https` URL.

### 5.2 Block Type Rules (`BlockType`)
| Type | `label` | `url` | Strict `payload` Contract |
| :--- | :--- | :--- | :--- |
| `link` | Required (1..255) | Required (`http`, `https`, `mailto`, `tel`, `sms`) | `null` or `{ subtitle?: non-empty string }` |
| `social` | Optional (defaults to `SocialPlatform::label()`) | Required (`http`, `https`, `mailto`, `tel`) | Required `{ platform: SocialPlatform }` (13 values) |
| `contact` | Optional (1..255) | Must be `null` | Required non-empty subset of `{ email, phone, whatsapp, website, location }` |
| `heading` | Required (1..255) | Must be `null` | `null` or `{ subtitle?: non-empty string }` |
| `text` | Optional (1..255) | Must be `null` | Required `{ body: non-empty string }` |
| `divider` | Normalized to `null` | Must be `null` | Must be `null` |
| `qr_card` | Optional (1..255) | Must be `null` | `null` or `{ caption?: non-empty string, size?: int (120..1024) }` |

- `ends_at` MUST NOT be earlier than `starts_at`.
- **Supported `SocialPlatform` cases (13)**: `instagram`, `tiktok`, `youtube`, `x`, `linkedin`, `github`, `facebook`, `snapchat`, `whatsapp`, `telegram`, `website`, `email`, `phone`.

### 5.3 Short-Link Composition (`auto_create_short_links`)
- When `auto_create_short_links = true` (default), adding a `link` block with an `http`/`https` URL and no explicit `link_id` automatically creates a tracked `Link` (`slug: bp-{ulid}`, copying `campaign_id`, `tenant_id`, `owner_type`, `owner_id`, `created_by`, and attached `LinkPixel` IDs).
- Updating a `link` block's `url` or `label` updates the linked `Link` (`destination_url`, `title`) and flushes `laravel-links` cache.
- Syncing pixels or updating `campaign_id`/`tenant_id` on the `BioPage` propagates to all linked block `Link`s.
- Public rendering resolves `link` block `href` to `Links::shortUrl($linkSlug)` when linked, falling back to raw `$block->url`.

---

## 6. Minimal Theme & CSS Custom Property Contract

- `theme` accepts only `{ primary_color, mode }`.
  - `primary_color`: 6-digit hex `#RRGGBB` normalized to lowercase (default `#ff5600`).
  - `mode`: `'light' | 'dark' | 'system'` (default `'system'`).
- Rendered HTML sets `<html data-theme="{mode}">` and defines neutral grayscale surfaces:
  - `--bp-primary`: configured `primary_color`
  - Light defaults: `--bp-bg: #ffffff`, `--bp-surface: #f4f4f5`, `--bp-surface-hover: #e4e4e7`, `--bp-border: #e4e4e7`, `--bp-text: #09090b`, `--bp-muted: #52525b`, `--bp-on-primary: #ffffff`
  - Dark overrides (`[data-theme="dark"]` and `@media (prefers-color-scheme: dark)` under `[data-theme="system"]`): `--bp-bg: #09090b`, `--bp-surface: #18181b`, `--bp-surface-hover: #27272a`, `--bp-border: #27272a`, `--bp-text: #fafafa`, `--bp-muted: #a1a1aa`.
- Retargeting pixels render via `PixelScriptRenderer` (`JSON_HEX_*` escaping; `custom` scripts gated by `laravel-biopage.pixels.allow_custom_scripts`).
- QR codes generate SVG / Base64 SVG Data URIs targeting `publicUrl(page, qr: true)` via `linkxtr/laravel-qrcode`.

---

## 7. Analytics Aggregation Contracts

All analytics methods accept `(BioPage $page, ?CarbonInterface $from = null, ?CarbonInterface $to = null, ?string $tenantId = null)` (plus `?int $limit = 10` on `topReferrers`):

1. **`BioPageAnalyticsSummary`** (`summary`):
   - `{ bioPageId: int, handle: string, totalViews: int, uniqueVisitors: int, qrScans: int, humanViews: int, botViews: int, totalBlockClicks: int, clickThroughRate: float }`
   - `clickThroughRate = totalViews > 0 ? round((totalBlockClicks / totalViews) * 100, 2) : 0.0`.
2. **`DailyBioViewsPoint`** (`viewsPerDay`):
   - `{ date: "YYYY-MM-DD", totalViews: int, uniqueVisitors: int, qrScans: int }` sorted ascending by `date`.
3. **`CountryViewsBreakdownRow`** (`viewsByCountry`):
   - `{ countryCode: string ("UNKNOWN" when null/empty), totalViews: int, uniqueVisitors: int }` sorted by `totalViews DESC`, `countryCode ASC`.
4. **`DeviceViewsBreakdownRow`** (`viewsByDevice`):
   - `{ deviceType: string, totalViews: int, uniqueVisitors: int }` sorted by `totalViews DESC`, `deviceType ASC`.
5. **`ReferrerBreakdownRow`** (`topReferrers`):
   - `{ referrerDomain: string ("DIRECT" when null/empty), totalViews: int, uniqueVisitors: int }` sorted by `totalViews DESC`, `referrerDomain ASC`, limited to `$limit`.
6. **`BlockClickBreakdownRow`** (`blockClickBreakdown`):
   - Includes all blocks where `type === 'link'` or `link_id !== null`, ordered by `sort_order ASC`, `id ASC`:
   - `{ blockId: int, blockUuid: string, type: string, label: ?string, url: ?string, linkId: ?int, linkSlug: ?string, totalClicks: int, uniqueVisitors: int, qrScans: int, ctrPercentage: float }`.
7. **`CountryBlockMatrixRow`** (`countryByBlockMatrix`):
   - Joins `link_clicks` → `links` → `bio_blocks` for the given `BioPage`:
   - `{ countryCode: string ("UNKNOWN" when null/empty), blockId: int, label: ?string, linkSlug: ?string, totalClicks: int, uniqueVisitors: int }` sorted by `totalClicks DESC`, `blockId ASC`, `countryCode ASC`.
