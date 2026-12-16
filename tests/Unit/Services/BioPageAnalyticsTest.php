<?php

declare(strict_types=1);

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Linkxtr\Biopage\DTOs\BioPageAnalyticsSummary;
use Linkxtr\Biopage\DTOs\BlockClickBreakdownRow;
use Linkxtr\Biopage\DTOs\CountryBlockMatrixRow;
use Linkxtr\Biopage\DTOs\CountryViewsBreakdownRow;
use Linkxtr\Biopage\DTOs\DailyBioViewsPoint;
use Linkxtr\Biopage\DTOs\DeviceViewsBreakdownRow;
use Linkxtr\Biopage\DTOs\ReferrerBreakdownRow;
use Linkxtr\Biopage\Enums\BlockType;
use Linkxtr\Biopage\Facades\BioPages;
use Linkxtr\Biopage\Models\BioBlock;
use Linkxtr\Biopage\Models\BioPageView;
use Linkxtr\Biopage\Services\BioPageAnalytics;
use Linkxtr\Biopage\Services\BioPageClickAnalytics;
use Linkxtr\Biopage\Services\BioPageViewAnalytics;
use Linkxtr\Links\Enums\DeviceType;
use Linkxtr\Links\Models\Link;
use Linkxtr\Links\Models\LinkClick;

covers([
    BioPageAnalytics::class,
    BioPageViewAnalytics::class,
    BioPageClickAnalytics::class,
]);

test('analytics computes summary, daily series, country, device, referrers, block breakdown, and country matrix', function (): void {
    $analytics = app(BioPageAnalytics::class);
    $page = BioPages::create(['handle' => 'creator', 'display_name' => 'Creator', 'tenant_id' => 't1']);
    BioPages::addBlock($page, ['type' => BlockType::Divider]);

    $empty = $analytics->summary($page);
    expect($empty)->toEqual(new BioPageAnalyticsSummary($page->id, 'creator', 0, 0, 0, 0, 0, 0, 0.0))
        ->and($analytics->blockClickBreakdown($page))->toBeEmpty();

    $block1 = BioPages::addBlock($page, ['type' => BlockType::Link, 'label' => 'Shop', 'url' => 'https://shop.example.com']);
    $block2 = BioPages::addBlock($page, ['type' => BlockType::Link, 'label' => 'Docs', 'url' => 'https://docs.example.com']);
    Config::set('laravel-biopage.auto_create_short_links', false);
    $unlinkedBlock = BioPages::addBlock($page, ['type' => BlockType::Link, 'label' => 'Direct', 'url' => 'https://direct.example.com']);
    Config::set('laravel-biopage.auto_create_short_links', true);

    $socialLink = Link::factory()->create(['slug' => 'social-slug', 'tenant_id' => 't1']);
    $socialBlockWithLink = BioBlock::factory()->social('github', 'https://github.com/linkxtr')->create([
        'bio_page_id' => $page->id,
        'link_id' => $socialLink->id,
        'sort_order' => 10,
    ]);

    $day0 = CarbonImmutable::parse('2026-12-14 23:00:00');
    $day1 = CarbonImmutable::parse('2026-12-15 10:00:00');
    $day2 = CarbonImmutable::parse('2026-12-16 14:00:00');

    BioPageView::factory()->create(['bio_page_id' => $page->id, 'tenant_id' => 't1', 'ip_hash' => str_repeat('1', 64), 'country_code' => 'US', 'device_type' => DeviceType::Mobile, 'referrer_domain' => 'instagram.com', 'is_qr_scan' => false, 'is_robot' => false, 'created_at' => $day0]);
    BioPageView::factory()->create(['bio_page_id' => $page->id, 'tenant_id' => 't1', 'ip_hash' => str_repeat('1', 64), 'country_code' => 'US', 'device_type' => DeviceType::Mobile, 'referrer_domain' => 'instagram.com', 'is_qr_scan' => true, 'is_robot' => false, 'created_at' => $day1]);
    BioPageView::factory()->create(['bio_page_id' => $page->id, 'tenant_id' => 't1', 'ip_hash' => str_repeat('2', 64), 'country_code' => 'EG', 'device_type' => DeviceType::Desktop, 'referrer_domain' => null, 'is_qr_scan' => true, 'is_robot' => false, 'created_at' => $day1->addHour()]);
    BioPageView::factory()->create(['bio_page_id' => $page->id, 'tenant_id' => 't1', 'ip_hash' => str_repeat('3', 64), 'country_code' => null, 'device_type' => DeviceType::Bot, 'referrer_domain' => '', 'is_qr_scan' => true, 'is_robot' => true, 'created_at' => $day2]);
    BioPageView::factory()->create(['bio_page_id' => $page->id, 'tenant_id' => 't2', 'ip_hash' => str_repeat('9', 64), 'country_code' => 'DE', 'device_type' => DeviceType::Tablet, 'referrer_domain' => 'x.com', 'is_qr_scan' => false, 'is_robot' => false, 'created_at' => $day1]);

    LinkClick::factory()->create(['link_id' => (int) $block1->link_id, 'tenant_id' => 't1', 'ip_hash' => str_repeat('1', 64), 'country_code' => 'US', 'is_qr_scan' => true, 'created_at' => $day1]);
    LinkClick::factory()->create(['link_id' => (int) $block1->link_id, 'tenant_id' => 't1', 'ip_hash' => str_repeat('2', 64), 'country_code' => 'US', 'is_qr_scan' => false, 'created_at' => $day1]);
    LinkClick::factory()->create(['link_id' => (int) $block2->link_id, 'tenant_id' => 't1', 'ip_hash' => str_repeat('3', 64), 'country_code' => null, 'is_qr_scan' => false, 'created_at' => $day2]);
    LinkClick::factory()->create(['link_id' => $socialLink->id, 'tenant_id' => 't1', 'ip_hash' => str_repeat('4', 64), 'country_code' => 'EG', 'is_qr_scan' => false, 'created_at' => $day2]);
    LinkClick::factory()->create(['link_id' => (int) $block2->link_id, 'tenant_id' => 't2', 'ip_hash' => str_repeat('9', 64), 'country_code' => 'DE', 'is_qr_scan' => false, 'created_at' => $day1]);

    $summary = $analytics->summary($page, tenantId: 't1');
    expect($summary)->toEqual(new BioPageAnalyticsSummary($page->id, 'creator', 4, 3, 3, 3, 1, 4, 100.0));

    $oneViewSummary = $analytics->summary($page, from: $day0->startOfDay(), to: $day0->endOfDay(), tenantId: 't1');
    expect($oneViewSummary)->toEqual(new BioPageAnalyticsSummary($page->id, 'creator', 1, 1, 0, 1, 0, 0, 0.0));

    $decimalCtrSummary = $analytics->summary($page, from: $day0->startOfDay(), to: $day1->endOfDay(), tenantId: 't1');
    expect($decimalCtrSummary->clickThroughRate)->toBe(66.67);

    $daily = $analytics->viewsPerDay($page, from: $day1->startOfDay(), to: $day2->endOfDay(), tenantId: 't1');
    expect($daily)->toHaveCount(2)
        ->and($daily[0])->toEqual(new DailyBioViewsPoint('2026-12-15', 2, 2, 2))
        ->and($daily[1])->toEqual(new DailyBioViewsPoint('2026-12-16', 1, 1, 1));

    $countries = $analytics->viewsByCountry($page, tenantId: 't1');
    expect($countries)->toHaveCount(3)
        ->and($countries[0])->toEqual(new CountryViewsBreakdownRow('US', 2, 1))
        ->and($countries[1])->toEqual(new CountryViewsBreakdownRow('UNKNOWN', 1, 1))
        ->and($countries[2])->toEqual(new CountryViewsBreakdownRow('EG', 1, 1));

    Config::set('laravel-biopage.tenancy.column', 'country_code');
    expect($analytics->viewsByCountry($page, tenantId: 'US'))->toHaveCount(1)
        ->and($analytics->viewsByCountry($page, tenantId: ''))->toHaveCount(4);
    Config::set('laravel-biopage.tenancy.column', '');

    $devices = $analytics->viewsByDevice($page, from: $day1->startOfDay(), to: $day1->endOfDay(), tenantId: 't1');
    expect($devices)->toHaveCount(2)
        ->and($devices[0])->toEqual(new DeviceViewsBreakdownRow('desktop', 1, 1))
        ->and($devices[1])->toEqual(new DeviceViewsBreakdownRow('mobile', 1, 1));

    $referrers = $analytics->topReferrers($page, tenantId: 't1', limit: 2);
    expect($referrers)->toHaveCount(2)
        ->and($referrers[0])->toEqual(new ReferrerBreakdownRow('instagram.com', 2, 1))
        ->and($referrers[1])->toEqual(new ReferrerBreakdownRow('DIRECT', 1, 1));

    Model::preventLazyLoading(true);
    try {
        $blocks = $analytics->blockClickBreakdown($page, from: $day0->startOfDay(), to: $day1->endOfDay(), tenantId: 't1');
    } finally {
        Model::preventLazyLoading(false);
    }

    expect($blocks)->toHaveCount(4)
        ->and($blocks[0])->toEqual(new BlockClickBreakdownRow($block1->id, $block1->uuid, 'link', 'Shop', 'https://shop.example.com', $block1->link_id, $block1->link?->slug, 2, 2, 1, 66.67))
        ->and($blocks[1])->toEqual(new BlockClickBreakdownRow($block2->id, $block2->uuid, 'link', 'Docs', 'https://docs.example.com', $block2->link_id, $block2->link?->slug, 0, 0, 0, 0.0))
        ->and($blocks[2])->toEqual(new BlockClickBreakdownRow($unlinkedBlock->id, $unlinkedBlock->uuid, 'link', 'Direct', 'https://direct.example.com', null, null, 0, 0, 0, 0.0))
        ->and($blocks[3])->toEqual(new BlockClickBreakdownRow($socialBlockWithLink->id, $socialBlockWithLink->uuid, 'social', 'Github', 'https://github.com/linkxtr', $socialLink->id, 'social-slug', 0, 0, 0, 0.0));

    $oneViewBlocks = $analytics->blockClickBreakdown($page, from: $day2->startOfDay(), to: $day2->endOfDay(), tenantId: 't1');
    expect($oneViewBlocks[1]->ctrPercentage)->toBe(100.0)
        ->and($oneViewBlocks[1]->qrScans)->toBe(0);

    $block2->link?->delete();
    $deletedLinkBlocks = $analytics->blockClickBreakdown($page, tenantId: 't1');
    expect($deletedLinkBlocks[1]->linkSlug)->toBeNull();

    $matrix = $analytics->countryByBlockMatrix($page, tenantId: 't1');
    expect($matrix)->toHaveCount(3)
        ->and($matrix[0])->toEqual(new CountryBlockMatrixRow('US', $block1->id, 'Shop', $block1->link?->slug, 2, 2))
        ->and($matrix[1])->toEqual(new CountryBlockMatrixRow('UNKNOWN', $block2->id, 'Docs', $block2->link?->slug, 1, 1));

    Config::set('laravel-links.tenancy.column', '');
    $filteredMatrix = $analytics->countryByBlockMatrix($page, from: $day1->startOfDay(), to: $day1->endOfDay(), tenantId: 't1');
    expect($filteredMatrix)->toHaveCount(1)
        ->and($filteredMatrix[0]->countryCode)->toBe('US');

    expect($analytics->countryByBlockMatrix($page, tenantId: ''))->toHaveCount(4);
});

test('analytics handles zero-link query short-circuits, boundary ctr, date ranges, and empty click countries', function (): void {
    $analytics = app(BioPageAnalytics::class);
    $noLinksPage = BioPages::create(['handle' => 'no-links-analytics', 'display_name' => 'No Links']);
    BioPages::addBlock($noLinksPage, ['type' => BlockType::Divider]);
    Config::set('laravel-biopage.auto_create_short_links', false);
    BioPages::addBlock($noLinksPage, ['type' => BlockType::Link, 'label' => 'Manual', 'url' => 'https://manual.test']);
    Config::set('laravel-biopage.auto_create_short_links', true);

    DB::enableQueryLog();
    DB::flushQueryLog();
    $noLinksSummary = $analytics->summary($noLinksPage);
    $noLinksBreakdown = $analytics->blockClickBreakdown($noLinksPage);
    $queries = array_column(DB::getQueryLog(), 'query');
    DB::disableQueryLog();

    expect($noLinksSummary->totalBlockClicks)->toBe(0)
        ->and($noLinksBreakdown)->toHaveCount(1)
        ->and($noLinksBreakdown[0]->totalClicks)->toBe(0)
        ->and(array_filter($queries, static fn (string $q): bool => str_contains($q, 'link_clicks')))->toBeEmpty();

    $page = BioPages::create(['handle' => 'edge-analytics', 'display_name' => 'Edge', 'tenant_id' => 't1']);
    $btn = BioPages::addBlock($page, ['type' => BlockType::Link, 'label' => 'Btn', 'url' => 'https://btn.test']);

    $before = CarbonImmutable::parse('2026-12-10 08:00:00');
    $inRange = CarbonImmutable::parse('2026-12-11 08:00:00');

    LinkClick::factory()->create(['link_id' => (int) $btn->link_id, 'tenant_id' => 't1', 'ip_hash' => str_repeat('a', 64), 'country_code' => 'US', 'is_qr_scan' => false, 'created_at' => $before]);
    LinkClick::factory()->create(['link_id' => (int) $btn->link_id, 'tenant_id' => 't1', 'ip_hash' => str_repeat('b', 64), 'country_code' => '', 'is_qr_scan' => false, 'created_at' => $inRange]);

    expect($analytics->summary($page, from: $inRange->startOfDay(), to: $inRange->endOfDay(), tenantId: 't1')->clickThroughRate)->toBe(0.0)
        ->and($analytics->blockClickBreakdown($page, from: $inRange->startOfDay(), to: $inRange->endOfDay(), tenantId: 't1')[0]->ctrPercentage)->toBe(0.0);

    BioPageView::factory()->create(['bio_page_id' => $page->id, 'tenant_id' => 't1', 'ip_hash' => str_repeat('1', 64), 'is_qr_scan' => false, 'created_at' => $before]);
    expect($analytics->summary($page, from: $before->startOfDay(), to: $before->endOfDay(), tenantId: 't1')->clickThroughRate)->toBe(100.0);

    BioPageView::factory()->create(['bio_page_id' => $page->id, 'tenant_id' => 't1', 'ip_hash' => str_repeat('1', 64), 'is_qr_scan' => false, 'created_at' => $inRange]);
    BioPageView::factory()->create(['bio_page_id' => $page->id, 'tenant_id' => 't1', 'ip_hash' => str_repeat('2', 64), 'is_qr_scan' => false, 'created_at' => $inRange->addHour()]);
    BioPageView::factory()->create(['bio_page_id' => $page->id, 'tenant_id' => 't1', 'ip_hash' => str_repeat('3', 64), 'is_qr_scan' => true, 'created_at' => $inRange->addHours(2)]);

    LinkClick::factory()->create(['link_id' => (int) $btn->link_id, 'tenant_id' => 't1', 'ip_hash' => str_repeat('b', 64), 'country_code' => '', 'is_qr_scan' => true, 'created_at' => $inRange->addMinutes(5)]);
    LinkClick::factory()->create(['link_id' => (int) $btn->link_id, 'tenant_id' => 't1', 'ip_hash' => str_repeat('c', 64), 'country_code' => '', 'is_qr_scan' => true, 'created_at' => $inRange->addMinutes(6)]);

    $rangeSummary = $analytics->summary($page, from: $inRange->startOfDay(), to: $inRange->endOfDay(), tenantId: 't1');
    $rangeBreakdown = $analytics->blockClickBreakdown($page, from: $inRange->startOfDay(), to: $inRange->endOfDay(), tenantId: 't1');
    $daily = $analytics->viewsPerDay($page, tenantId: 't1');
    $matrix = $analytics->countryByBlockMatrix($page, from: $inRange->startOfDay(), to: $inRange->endOfDay(), tenantId: 't1');

    expect($rangeSummary->totalViews)->toBe(3)
        ->and($rangeSummary->totalBlockClicks)->toBe(3)
        ->and($rangeSummary->clickThroughRate)->toBe(100.0)
        ->and($rangeBreakdown[0]->totalClicks)->toBe(3)
        ->and($rangeBreakdown[0]->uniqueVisitors)->toBe(2)
        ->and($rangeBreakdown[0]->qrScans)->toBe(2)
        ->and($rangeBreakdown[0]->ctrPercentage)->toBe(100.0)
        ->and($daily[0])->toEqual(new DailyBioViewsPoint('2026-12-10', 1, 1, 0))
        ->and($daily[1])->toEqual(new DailyBioViewsPoint('2026-12-11', 3, 3, 1))
        ->and($matrix)->toHaveCount(1)
        ->and($matrix[0])->toEqual(new CountryBlockMatrixRow('UNKNOWN', $btn->id, 'Btn', $btn->link?->slug, 3, 2));
});
