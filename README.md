# Linkxtr Laravel BioPage

[![Latest Version on Packagist](https://img.shields.io/packagist/v/linkxtr/laravel-biopage.svg?style=flat-square)](https://packagist.org/packages/linkxtr/laravel-biopage)
[![PHP Version](https://img.shields.io/packagist/php-v/linkxtr/laravel-biopage.svg?style=flat-square)](https://packagist.org/packages/linkxtr/laravel-biopage)
[![Laravel Version](https://img.shields.io/badge/Laravel-12%20%7C%2013-FF2D20?style=flat-square&logo=laravel)](https://packagist.org/packages/linkxtr/laravel-biopage)
[![Tests](https://img.shields.io/github/actions/workflow/status/Linkxtr/laravel-biopage/tests.yml?branch=main&label=tests&style=flat-square)](https://github.com/Linkxtr/laravel-biopage/actions/workflows/tests.yml)
[![Code Coverage](https://img.shields.io/badge/coverage-100%25-brightgreen?style=flat-square)](https://github.com/Linkxtr/laravel-biopage)
[![PHPStan Level Max](https://img.shields.io/badge/PHPStan-level%20max-blue?style=flat-square)](https://github.com/Linkxtr/laravel-biopage)
[![Plumb score](https://plumbphp.dev/badges/linkxtr/laravel-biopage/composite.svg)](https://plumbphp.dev/packages/linkxtr/laravel-biopage)
[![License](https://img.shields.io/packagist/l/linkxtr/laravel-biopage.svg?style=flat-square)](https://packagist.org/packages/linkxtr/laravel-biopage)

**`linkxtr/laravel-biopage`** gives your Laravel 12 or 13 application **headless, branded Link-in-Bio pages** backed by **tracked short links, scannable QR codes, retargeting pixels, and cross-database funnel analytics** in under 2 minutes.

It pairs directly with [`linkxtr/laravel-links`](https://github.com/Linkxtr/laravel-links) and [`linkxtr/laravel-qrcode`](https://github.com/Linkxtr/laravel-qrcode): every link button on a bio page can automatically route through a tracked short link (`/l/{slug}`), giving you end-to-end view-to-click-to-country conversion funnels without writing glue code or locking yourself into a rigid UI.

---

## Why Use This Instead of Building From Scratch?

Throwing a `bio_pages` table and a Blade loop together takes an afternoon. Making Link-in-Bio pages **fast, XSS-safe, QR-attributed, retargetable, multi-tenant, and funnel-measurable in production** takes weeks of careful engineering.

| Production Challenge | Building From Scratch (DIY) | `linkxtr/laravel-biopage` Out of the Box |
| :--- | :--- | :--- |
| **1. Flexible Public URLs (`/@handle` vs `/handle` vs `/bio/handle`)** | Hardcoded routes break when marketing wants root handles or dedicated domains. | **Configurable `prefix` (`'@'`, `''`, `'bio'`, `'u'`), `domain`, and external `base_url`** with case-insensitive handle normalization and `reserved_handles` protection. |
| **2. View-to-Click Funnel Attribution** | Bio page views and outbound button clicks live in disconnected tables—or clicks aren't tracked at all. | **Auto-synced tracked short links** (`auto_create_short_links = true`) via `linkxtr/laravel-links` preserving `campaign_id`, pixels, tenant, and owner on every `link` block. |
| **3. Retargeting & XSS Safety** | Unvalidated `javascript:` URLs or raw `<script>` tags create stored XSS vulnerabilities on creator profiles. | **Strict `SafeUrlValidator`** blocks `javascript:`/`data:` schemes, plus `PixelScriptRenderer` (`JSON_HEX_*` escaping & opt-in `allow_custom_scripts`) for Meta, TikTok, GA4 & Snapchat. |
| **4. Cache Invalidation & Scheduled Blocks** | Caching the page leaves stale blocks up after edits, pixel toggles, or scheduled `starts_at`/`ends_at` cutoffs. | **Sub-10ms cache-first resolution** (`LaravelBioPageCache`) with automatic observer invalidation across `BioPage`, `BioBlock`, `BioPagePixel`, and `LinkPixel`, plus read-time schedule filtering. |
| **5. Clean Default UI Without Lock-In** | Either forces bloated CSS frameworks or ships unstyled markup you have to build from zero. | **Minimal 1-primary-color (`--bp-primary`) Light/Dark/System neutral theme** with 13 crisp inline SVG social icons + `--tag=biopage-views` publishing for 100% Blade ownership. |
| **6. Print & Offline QR Attribution** | Requires stitching QR libraries manually and guessing which visits came from print cards. | **Built-in `qrCodeSvg()` / `qrCodeDataUri()`** powered by `linkxtr/laravel-qrcode`, `?src=qr` attribution, and embeddable `qr_card` blocks. |
| **7. Privacy & Portable Funnel Analytics** | Raw IP storage creates GDPR liability; dialect-specific SQL breaks across MySQL, PostgreSQL, SQLite, and SQL Server. | **Monthly rotating HMAC-SHA256 `ip_hash`**, async `ProcessBioPageViewJob`, and **7 portable analytics reports** including `blockClickBreakdown()` and `countryByBlockMatrix()`. |

---

## How a Bio Page Visit & Funnel Works

Every request to `/@{handle}` (or `/{handle}` / `/{prefix}/{handle}`) follows the deterministic lifecycle defined in [`SPEC.md`](SPEC.md):

```mermaid
flowchart TD
    A["Request: GET /@{handle}"] --> B["Normalize Handle & Cache Lookup"]
    B -->|Miss| C["Load BioPage + Blocks + Active Pixels"]
    C -->|Not Found| D["HTTP 404"]
    B -->|Hit| E["Evaluate BioPageStatus"]
    C -->|Found & Cached| E
    E -->|Draft| D
    E -->|Archived| F["HTTP 410"]
    E -->|Published| G["Dispatch ProcessBioPageViewJob (GeoIP, UA, Monthly HMAC ip_hash, ?src=qr, views_count++)"]
    G --> H["Filter Active & Scheduled Blocks (starts_at / ends_at)"]
    H --> I["Render Minimal Light/Dark Blade View (--bp-primary + XSS-Safe Pixels + QR Cards)"]
    I -->|Visitor Clicks Link Block| J["Tracked /l/{slug} via linkxtr/laravel-links -> LinkClick + Destination"]
```

---

## Installation

Install the package via Composer (requires **PHP 8.3+** and **Laravel 12 or 13**):

```bash
composer require linkxtr/laravel-biopage
```

Publish the configuration and migrations (make sure `laravel-links` migrations are also published), then migrate:

```bash
php artisan vendor:publish --tag=laravel-links-migrations
php artisan vendor:publish --tag=biopage-config
php artisan vendor:publish --tag=biopage-migrations
php artisan migrate
```

Optionally publish the Blade template (`resources/views/vendor/laravel-biopage/show.blade.php`) to own 100% of the HTML and CSS:

```bash
php artisan vendor:publish --tag=biopage-views
```

*(You can also publish config, views, and migrations together with `--tag=biopage`.)*

---

## Quickstart

Create a branded bio page, attach retargeting pixels, add blocks, and generate its public URL and QR code via `Linkxtr\Biopage\Facades\BioPages`:

```php
use Linkxtr\Biopage\Enums\BlockType;
use Linkxtr\Biopage\Facades\BioPages;
use Linkxtr\Links\Enums\PixelProvider;
use Linkxtr\Links\Models\LinkPixel;

$pixel = LinkPixel::query()->create([
    'name' => 'Creator Meta Pixel',
    'provider' => PixelProvider::Meta,
    'pixel_id' => '123456789012345',
    'is_active' => true,
]);

$page = BioPages::create([
    'handle' => 'khaled',
    'display_name' => 'Khaled Sadek',
    'bio' => 'Building open-source Laravel, Go & Rust tools.',
    'avatar_url' => 'https://cdn.example.com/avatar.jpg',
    'theme' => [
        'primary_color' => '#ff5600',
        'mode' => 'system', // 'light' | 'dark' | 'system'
    ],
], [$pixel->id]);

// Link block automatically creates & syncs a tracked Link (/l/{slug})
$storeBlock = BioPages::addBlock($page, [
    'type' => BlockType::Link,
    'label' => 'Download Laravel BioPage',
    'url' => 'https://github.com/Linkxtr/laravel-biopage',
    'payload' => ['subtitle' => 'Headless Link-in-Bio for Laravel 12 & 13'],
]);

// Canonical URL & QR Code
$url = BioPages::publicUrl($page);           // https://your-app.com/@khaled
$qrUrl = BioPages::publicUrl($page, qr: true); // https://your-app.com/@khaled?src=qr
$qrSvg = BioPages::qrCodeSvg($page);
```

---

## Routing Prefix, Domain & External `base_url`

Configure public URL structure in `config/laravel-biopage.php` or `.env`:

| `prefix` Setting | Registered Route | Example `BioPages::publicUrl($page)` |
| :--- | :--- | :--- |
| `'@'` *(default)* | `GET /@{handle}` | `https://your-app.com/@khaled` |
| `''` or `null` | `GET /{handle}` | `https://your-app.com/khaled` |
| `'bio'` or `'u'` | `GET /bio/{handle}` | `https://your-app.com/bio/khaled` |

Set `base_url` when your bio pages live behind a reverse proxy, CDN, or dedicated marketing domain independently of `APP_URL`:

```dotenv
LARAVEL_BIOPAGE_PREFIX=@
LARAVEL_BIOPAGE_DOMAIN=bio.example.com
LARAVEL_BIOPAGE_BASE_URL=https://bio.example.com
```

Handles are normalized to lowercase, checked against `^[a-z0-9](?:[a-z0-9._-]{0,62}[a-z0-9])?$` (without `..`), and checked case-insensitively against `reserved_handles` (`admin`, `api`, `login`, `l`, `filament`, `livewire`, `favicon.ico`, `robots.txt`, etc.).

---

## Content Blocks Guide

`BioPages::addBlock()` and `BioPages::updateBlock()` validate every block strictly by `BlockType`:

```php
use Linkxtr\Biopage\Enums\BlockType;
use Linkxtr\Biopage\Facades\BioPages;

// 1. Tracked Link Button (auto-creates a Link in laravel-links for http/https URLs)
$b1 = BioPages::addBlock($page, [
    'type' => BlockType::Link,
    'label' => 'Book a Consultation',
    'url' => 'https://cal.example.com/khaled',
    'payload' => ['subtitle' => '30-min architecture review'],
    'starts_at' => now(),
    'ends_at' => now()->addMonth(),
]);

// 2. Social Profile (13 bundled inline SVG icons: instagram, tiktok, youtube, x, linkedin, github, facebook, snapchat, whatsapp, telegram, website, email, phone)
$b2 = BioPages::addBlock($page, [
    'type' => BlockType::Social,
    'url' => 'https://github.com/khaled-sadek',
    'payload' => ['platform' => 'github'],
]);

// 3. Contact Action Card (mailto:, tel:, wa.me, website, location)
$b3 = BioPages::addBlock($page, [
    'type' => BlockType::Contact,
    'label' => 'Direct Contact',
    'payload' => [
        'email' => 'hello@example.com',
        'phone' => '+1 555 234 5678',
        'whatsapp' => '+15552345678',
        'website' => 'https://example.com',
        'location' => 'Cairo, Egypt',
    ],
]);

// 4. Section Heading, Text, Divider & Embedded QR Card
$b4 = BioPages::addBlock($page, ['type' => BlockType::Heading, 'label' => 'Resources']);
$b5 = BioPages::addBlock($page, ['type' => BlockType::Text, 'payload' => ['body' => 'New releases every week.']]);
$b6 = BioPages::addBlock($page, ['type' => BlockType::Divider]);
$b7 = BioPages::addBlock($page, [
    'type' => BlockType::QrCard,
    'label' => 'Share Profile',
    'payload' => ['caption' => 'Scan to open on mobile', 'size' => 220],
]);

// Reorder blocks atomically
BioPages::reorderBlocks($page, [$b4->id, $b1->id, $b2->id, $b3->id, $b5->id, $b6->id, $b7->id]);
```

> **Note**: Unsafe schemes (`javascript:`, `data:`, `vbscript:`) and protocol-relative URLs (`//...`) are rejected across `avatar_url`, `link`, `social`, and `contact` blocks.

---

## Single-Primary-Color Theme & Custom Views

The built-in template uses pure neutral grayscale surfaces (`#ffffff` / `#f4f4f5` in light mode; `#09090b` / `#18181b` in dark mode) accented exclusively by `--bp-primary`:

- `theme.primary_color`: Valid `#RRGGBB` hex color (default `#ff5600`).
- `theme.mode`: `'light'`, `'dark'`, or `'system'` (`prefers-color-scheme: dark` automatic switching).

For full layout customization, publish `show.blade.php`:

```bash
php artisan vendor:publish --tag=biopage-views
```

---

## Funnel & Block Analytics

Query portable, cross-database DTO collections via `BioPages::analytics()`:

```php
use Linkxtr\Biopage\Facades\BioPages;

$from = now()->subDays(30);
$to = now();

$summary = BioPages::analytics()->summary($page, $from, $to);
$daily = BioPages::analytics()->viewsPerDay($page, $from, $to);
$countries = BioPages::analytics()->viewsByCountry($page, $from, $to);
$devices = BioPages::analytics()->viewsByDevice($page, $from, $to);
$referrers = BioPages::analytics()->topReferrers($page, $from, $to, limit: 10);
$blockClicks = BioPages::analytics()->blockClickBreakdown($page, $from, $to);
$matrix = BioPages::analytics()->countryByBlockMatrix($page, $from, $to);
```

### Analytics DTO Reference

| Method | Return DTO | Exact Public Properties |
| :--- | :--- | :--- |
| `summary($page, ...)` | `BioPageAnalyticsSummary` | `int $bioPageId`, `string $handle`, `int $totalViews`, `int $uniqueVisitors`, `int $qrScans`, `int $humanViews`, `int $botViews`, `int $totalBlockClicks`, `float $clickThroughRate` |
| `viewsPerDay($page, ...)` | `DailyBioViewsPoint` | `string $date` (`YYYY-MM-DD`), `int $totalViews`, `int $uniqueVisitors`, `int $qrScans` |
| `viewsByCountry($page, ...)` | `CountryViewsBreakdownRow` | `string $countryCode` (`"UNKNOWN"` when null), `int $totalViews`, `int $uniqueVisitors` |
| `viewsByDevice($page, ...)` | `DeviceViewsBreakdownRow` | `string $deviceType`, `int $totalViews`, `int $uniqueVisitors` |
| `topReferrers($page, ...)` | `ReferrerBreakdownRow` | `string $referrerDomain` (`"DIRECT"` when null), `int $totalViews`, `int $uniqueVisitors` |
| `blockClickBreakdown($page, ...)` | `BlockClickBreakdownRow` | `int $blockId`, `string $blockUuid`, `string $type`, `?string $label`, `?string $url`, `?int $linkId`, `?string $linkSlug`, `int $totalClicks`, `int $uniqueVisitors`, `int $qrScans`, `float $ctrPercentage` |
| `countryByBlockMatrix($page, ...)` | `CountryBlockMatrixRow` | `string $countryCode`, `int $blockId`, `?string $label`, `?string $linkSlug`, `int $totalClicks`, `int $uniqueVisitors` |

---

## Configuration Reference

Published to `config/laravel-biopage.php`:

| Key | Env Variable | Default | Description |
| :--- | :--- | :--- | :--- |
| `routes_enabled` | `LARAVEL_BIOPAGE_ROUTES_ENABLED` | `true` | Auto-registers `GET` public bio page route (`laravel-biopage.show`). |
| `prefix` | `LARAVEL_BIOPAGE_PREFIX` | `'@'` | URL prefix (`'@'`, `''`/`null` for root, or `'bio'`/`'u'`). |
| `domain` | `LARAVEL_BIOPAGE_DOMAIN` | `null` | Optional domain/subdomain constraint on bio routes. |
| `base_url` | `LARAVEL_BIOPAGE_BASE_URL` | `null` | Optional external base URL used by `publicUrl()` and QR codes. |
| `middleware` | — | `['web']` | Middleware stack applied to public bio routes. |
| `reserved_handles` | — | `['admin', 'api', ...]` | Case-insensitive reserved handle blocklist. |
| `auto_create_short_links` | `LARAVEL_BIOPAGE_AUTO_CREATE_SHORT_LINKS` | `true` | Auto-creates & syncs `Link` records for `http`/`https` link blocks. |
| `tenancy.column` | `LARAVEL_BIOPAGE_TENANCY_COLUMN` | `null` | Tenant column name (falls back to `'tenant_id'`). |
| `tenancy.owner_enabled` | `LARAVEL_BIOPAGE_OWNER_ENABLED` | `false` | Enables polymorphic `owner()` relations. |
| `theme.primary_color` | `LARAVEL_BIOPAGE_PRIMARY_COLOR` | `'#ff5600'` | Default `--bp-primary` accent color (`#RRGGBB`). |
| `theme.mode` | `LARAVEL_BIOPAGE_MODE` | `'system'` | Default appearance mode (`'light'`, `'dark'`, `'system'`). |
| `qr.*` | `LARAVEL_BIOPAGE_QR_*` | `280`, `2`, `'M'`, `'square'` | Default QR code options passed to `linkxtr/laravel-qrcode`. |
| `pixels.allow_custom_scripts` | `LARAVEL_BIOPAGE_ALLOW_CUSTOM_SCRIPTS` | `false` | Opt-in gate required to render `PixelProvider::Custom` scripts. |
| `cache.*` | `LARAVEL_BIOPAGE_CACHE_*` | `true`, `86400s` | Cache store, prefix (`'laravel-biopage:handle:'`), and TTL. |
| `tracking.qr_query_param` / `value` | `LARAVEL_BIOPAGE_QR_QUERY_*` | `'src'` / `'qr'` | Query parameter marking a view as `is_qr_scan = true`. |
| `privacy.ip_hash_salt` | `LARAVEL_BIOPAGE_IP_HASH_SALT` | `null` | Base HMAC salt for monthly rotating IP hashes. |
| `queue.connection` / `name` | `LARAVEL_BIOPAGE_QUEUE_*` | `null` | Queue connection and name for `ProcessBioPageViewJob`. |
| `table_names` | — | `bio_pages`, `bio_blocks`, `bio_page_pixel`, `bio_page_views` | Customizable table names across models, migrations, and analytics. |

---

## Quality & Testing

```bash
composer test              # Runs refactor, lint, types, type-coverage, and unit suites
composer test:lint         # Laravel Pint style check
composer test:refactor     # Rector dry-run check
composer test:types        # PHPStan level max analysis
composer test:type-coverage # Pest 100% type coverage check
composer test:unit         # Pest suite with 100% code coverage check
composer mutate            # Pest mutation testing (100% min mutation score)
./vendor/bin/pun check --test
```

---

## Linkxtr Multi-Runtime Ecosystem

- **[`linkxtr/laravel-links`](https://github.com/Linkxtr/laravel-links)** — Headless short links, retargeting pixels & funnel analytics for Laravel
- **[`linkxtr/laravel-qrcode`](https://github.com/Linkxtr/laravel-qrcode)** — Modern QR code generator for Laravel 12 & 13
- **[`SPEC.md`](SPEC.md)** — Shared behavioral specification for `laravel-biopage`, `linkxtr-biopage` (Rust), and `laravel-biopage-go` (Go)

---

## License

The MIT License (MIT). Please see [LICENSE](LICENSE) for more information.
