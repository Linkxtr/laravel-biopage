<?php

declare(strict_types=1);

return [
    /*
     * Whether the package should automatically register the public bio page routes.
     */
    'routes_enabled' => env('LARAVEL_BIOPAGE_ROUTES_ENABLED', true),

    /*
     * The URL prefix used for resolving public bio page URLs.
     * - '@' (default) resolves at /@{handle}
     * - '' or null resolves at /{handle}
     * - 'bio' or 'u' resolves at /bio/{handle} or /u/{handle}
     */
    'prefix' => env('LARAVEL_BIOPAGE_PREFIX', '@'),

    /*
     * Optional dedicated domain or subdomain constraint on the route group.
     * When null, bio pages are bound to the default application domain.
     */
    'domain' => env('LARAVEL_BIOPAGE_DOMAIN'),

    /*
     * Optional external base URL used by BioPages::publicUrl() and QR codes
     * regardless of local APP_URL (e.g. https://bio.example.com).
     */
    'base_url' => env('LARAVEL_BIOPAGE_BASE_URL'),

    /*
     * Route middleware applied to public bio page routes.
     */
    'middleware' => ['web'],

    /*
     * Handles blocked from registration (checked case-insensitively).
     */
    'reserved_handles' => [
        'admin',
        'api',
        'login',
        'logout',
        'register',
        'dashboard',
        'up',
        'health',
        'l',
        'filament',
        'livewire',
        'storage',
        'assets',
        'favicon.ico',
        'robots.txt',
        'sitemap.xml',
    ],

    /*
     * Automatically create and sync tracked short links via linkxtr/laravel-links
     * when adding or updating link blocks.
     */
    'auto_create_short_links' => (bool) env('LARAVEL_BIOPAGE_AUTO_CREATE_SHORT_LINKS', true),

    /*
     * Optional multi-tenancy and polymorphic owner configuration.
     */
    'tenancy' => [
        'column' => env('LARAVEL_BIOPAGE_TENANCY_COLUMN'),
        'owner_enabled' => (bool) env('LARAVEL_BIOPAGE_OWNER_ENABLED', false),
    ],

    /*
     * Minimal default theme configuration (1 primary color + light/dark neutral surfaces).
     */
    'theme' => [
        'primary_color' => env('LARAVEL_BIOPAGE_PRIMARY_COLOR', '#ff5600'),
        'mode' => env('LARAVEL_BIOPAGE_MODE', 'system'),
    ],

    /*
     * Default QR code styling options passed to linkxtr/laravel-qrcode.
     */
    'qr' => [
        'size' => (int) env('LARAVEL_BIOPAGE_QR_SIZE', 280),
        'margin' => (int) env('LARAVEL_BIOPAGE_QR_MARGIN', 2),
        'error_correction' => env('LARAVEL_BIOPAGE_QR_ERROR_CORRECTION', 'M'),
        'style' => env('LARAVEL_BIOPAGE_QR_STYLE', 'square'),
        'eye_style' => env('LARAVEL_BIOPAGE_QR_EYE_STYLE', 'square'),
        'color' => env('LARAVEL_BIOPAGE_QR_COLOR'),
        'background_color' => env('LARAVEL_BIOPAGE_QR_BACKGROUND_COLOR', '#ffffff'),
    ],

    /*
     * Retargeting pixel rendering configuration.
     */
    'pixels' => [
        'allow_custom_scripts' => (bool) env('LARAVEL_BIOPAGE_ALLOW_CUSTOM_SCRIPTS', false),
    ],

    /*
     * Cache configuration for low-latency public bio page resolution.
     */
    'cache' => [
        'enabled' => (bool) env('LARAVEL_BIOPAGE_CACHE_ENABLED', true),
        'store' => env('LARAVEL_BIOPAGE_CACHE_STORE'),
        'prefix' => env('LARAVEL_BIOPAGE_CACHE_PREFIX', 'laravel-biopage:handle:'),
        'ttl_seconds' => (int) env('LARAVEL_BIOPAGE_CACHE_TTL', 86400),
    ],

    /*
     * Query parameter attribution for QR code scans.
     */
    'tracking' => [
        'qr_query_param' => env('LARAVEL_BIOPAGE_QR_QUERY_PARAM', 'src'),
        'qr_query_value' => env('LARAVEL_BIOPAGE_QR_QUERY_VALUE', 'qr'),
    ],

    /*
     * Privacy configuration for irreversible visitor IP hashing.
     */
    'privacy' => [
        'ip_hash_salt' => env('LARAVEL_BIOPAGE_IP_HASH_SALT'),
    ],

    /*
     * Queue configuration for asynchronous bio page view ingestion.
     */
    'queue' => [
        'connection' => env('LARAVEL_BIOPAGE_QUEUE_CONNECTION'),
        'name' => env('LARAVEL_BIOPAGE_QUEUE_NAME'),
    ],

    /*
     * Configurable database table names.
     */
    'table_names' => [
        'bio_pages' => 'bio_pages',
        'bio_blocks' => 'bio_blocks',
        'bio_page_pixel' => 'bio_page_pixel',
        'bio_page_views' => 'bio_page_views',
    ],
];
