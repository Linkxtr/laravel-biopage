# Changelog

All notable changes to `linkxtr/laravel-biopage` will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.0.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [1.0.0] - 2026-12-16

### Added

- Headless Link-in-Bio engine (`BioPageManager`, `BioPages` facade, `BioPageController`) with configurable routing prefixes (`@`, root `''`, or custom path prefixes), domain constraints, and canonical `base_url` support.
- Cross-DB schema migration (`bio_pages`, `bio_blocks`, `bio_page_pixel`, `bio_page_views`) compatible with SQLite, MySQL, MariaDB, PostgreSQL, and SQL Server.
- Strict handle format & case-insensitive reserved-handle validation, XSS-safe URL scheme validation (`http`, `https`, `mailto`, `tel`, `sms`), and 7 validated block types (`link`, `social`, `contact`, `heading`, `text`, `divider`, `qr_card`).
- Automatic tracked short-link creation & synchronization via `linkxtr/laravel-links` (`auto_create_short_links`), preserving `campaign_id`, retargeting pixels, tenancy, and ownership.
- Scannable SVG & data-URI QR code generation via `linkxtr/laravel-qrcode` with per-page `qr_options` and `?src=qr` attribution.
- Minimal single-primary-color (`--bp-primary`) Light/Dark/System neutral theme with publishable Blade view (`--tag=biopage-views`), 13 bundled inline SVG social icons, and contact action cards.
- Cache-first public payload resolution (`LaravelBioPageCache`) with automatic invalidation across `BioPage`, `BioBlock`, `BioPagePixel`, and `LinkPixel` changes.
- Asynchronous view ingestion (`ProcessBioPageViewJob`) reusing GeoIP/device detectors and monthly rotating HMAC-SHA256 `ip_hash`, plus portable `BioPageAnalytics` (`summary`, `viewsPerDay`, `viewsByCountry`, `viewsByDevice`, `topReferrers`, `blockClickBreakdown`, `countryByBlockMatrix`).
- Shared multi-runtime behavioral specification in `SPEC.md`.
