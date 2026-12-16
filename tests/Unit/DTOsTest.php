<?php

declare(strict_types=1);

use Carbon\Carbon;
use Linkxtr\Biopage\DTOs\BioPageAnalyticsSummary;
use Linkxtr\Biopage\DTOs\BlockClickBreakdownRow;
use Linkxtr\Biopage\DTOs\CachedBioBlock;
use Linkxtr\Biopage\DTOs\CachedBioPage;
use Linkxtr\Biopage\DTOs\CountryBlockMatrixRow;
use Linkxtr\Biopage\DTOs\CountryViewsBreakdownRow;
use Linkxtr\Biopage\DTOs\DailyBioViewsPoint;
use Linkxtr\Biopage\DTOs\DeviceViewsBreakdownRow;
use Linkxtr\Biopage\DTOs\ReferrerBreakdownRow;
use Linkxtr\Biopage\Enums\BioPageStatus;
use Linkxtr\Biopage\Enums\BlockType;
use Linkxtr\Links\DTOs\PixelPayload;
use Linkxtr\Links\Enums\PixelProvider;

covers([
    CachedBioBlock::class,
    CachedBioPage::class,
    BioPageAnalyticsSummary::class,
    DailyBioViewsPoint::class,
    CountryViewsBreakdownRow::class,
    DeviceViewsBreakdownRow::class,
    ReferrerBreakdownRow::class,
    BlockClickBreakdownRow::class,
    CountryBlockMatrixRow::class,
]);

test('cached bio block checks active state and exact scheduling boundaries', function (): void {
    Carbon::setTestNow('2026-12-16 12:00:00');
    $now = Carbon::now()->getTimestamp();

    $inactive = new CachedBioBlock(1, 'u1', BlockType::Link, 'A', 'https://a.test', null, [], 0, false, null, null);
    $futureStart = new CachedBioBlock(2, 'u2', BlockType::Link, 'B', 'https://b.test', null, [], 1, true, $now + 1, null);
    $exactStart = new CachedBioBlock(3, 'u3', BlockType::Link, 'C', 'https://c.test', null, [], 2, true, $now, null);
    $pastEnd = new CachedBioBlock(4, 'u4', BlockType::Link, 'D', 'https://d.test', null, [], 3, true, null, $now - 1);
    $exactEnd = new CachedBioBlock(5, 'u5', BlockType::Link, 'E', 'https://e.test', null, [], 4, true, $now - 10, $now);
    $unbounded = new CachedBioBlock(6, 'u6', BlockType::Divider, null, null, null, [], 5, true, null, null);

    expect($inactive->isCurrentlyActive())->toBeFalse()
        ->and($futureStart->isCurrentlyActive())->toBeFalse()
        ->and($exactStart->isCurrentlyActive())->toBeTrue()
        ->and($pastEnd->isCurrentlyActive())->toBeFalse()
        ->and($exactEnd->isCurrentlyActive())->toBeTrue()
        ->and($unbounded->isCurrentlyActive($now))->toBeTrue();

    Carbon::setTestNow();
});

test('cached bio page exposes status helpers, active block filtering, and pixels', function (): void {
    $now = 1_797_422_400;
    $activeBlock = new CachedBioBlock(1, 'u1', BlockType::Link, 'Live', 'https://a.test', 'bp-1', [], 0, true, $now - 10, $now + 10);
    $inactiveBlock = new CachedBioBlock(2, 'u2', BlockType::Link, 'Hidden', 'https://b.test', null, [], 1, false, null, null);
    $pixel = new PixelPayload(1, 'Meta', PixelProvider::Meta, '123');

    $published = new CachedBioPage(
        id: 1,
        uuid: 'uuid-1',
        handle: 'khaled',
        displayName: 'Khaled',
        bio: 'Builder',
        avatarUrl: 'https://cdn.example.com/a.png',
        seoTitle: 'Khaled Links',
        seoDescription: 'Official links',
        theme: ['primary_color' => '#ff5600', 'mode' => 'dark'],
        qrOptions: ['size' => 300],
        status: BioPageStatus::Published->value,
        campaignId: 10,
        tenantId: 't1',
        blocks: [$inactiveBlock, $activeBlock],
        pixels: [$pixel],
    );

    $archived = new CachedBioPage(2, 'uuid-2', 'old', 'Old', null, null, null, null, ['primary_color' => '#ff5600', 'mode' => 'system'], null, BioPageStatus::Archived->value, null, null);
    $draft = new CachedBioPage(3, 'uuid-3', 'wip', 'WIP', null, null, null, null, ['primary_color' => '#ff5600', 'mode' => 'light'], null, BioPageStatus::Draft->value, null, null);

    $filtered = $published->activeBlocks($now);
    expect($published->isPublished())->toBeTrue()
        ->and($published->isArchived())->toBeFalse()
        ->and(array_keys($filtered))->toBe([0])
        ->and($filtered[0]->id)->toBe(1)
        ->and($published->hasPixels())->toBeTrue()
        ->and($archived->isArchived())->toBeTrue()
        ->and($archived->isPublished())->toBeFalse()
        ->and($archived->hasPixels())->toBeFalse()
        ->and($draft->isPublished())->toBeFalse()
        ->and($draft->isArchived())->toBeFalse();
});

test('analytics DTOs retain exact typed constructor values', function (): void {
    $summary = new BioPageAnalyticsSummary(1, 'khaled', 100, 80, 15, 95, 5, 42, 42.0);
    $daily = new DailyBioViewsPoint('2026-12-16', 20, 15, 4);
    $country = new CountryViewsBreakdownRow('EG', 12, 10);
    $device = new DeviceViewsBreakdownRow('mobile', 18, 14);
    $referrer = new ReferrerBreakdownRow('instagram.com', 25, 21);
    $blockRow = new BlockClickBreakdownRow(3, 'b-uuid', 'link', 'Book Call', 'https://cal.com', 9, 'bp-9', 14, 12, 2, 14.0);
    $matrix = new CountryBlockMatrixRow('US', 3, 'Book Call', 'bp-9', 8, 7);

    expect($summary->bioPageId)->toBe(1)
        ->and($summary->handle)->toBe('khaled')
        ->and($summary->totalViews)->toBe(100)
        ->and($summary->uniqueVisitors)->toBe(80)
        ->and($summary->qrScans)->toBe(15)
        ->and($summary->humanViews)->toBe(95)
        ->and($summary->botViews)->toBe(5)
        ->and($summary->totalBlockClicks)->toBe(42)
        ->and($summary->clickThroughRate)->toBe(42.0)
        ->and($daily->date)->toBe('2026-12-16')
        ->and($daily->totalViews)->toBe(20)
        ->and($daily->uniqueVisitors)->toBe(15)
        ->and($daily->qrScans)->toBe(4)
        ->and($country->countryCode)->toBe('EG')
        ->and($country->totalViews)->toBe(12)
        ->and($country->uniqueVisitors)->toBe(10)
        ->and($device->deviceType)->toBe('mobile')
        ->and($device->totalViews)->toBe(18)
        ->and($device->uniqueVisitors)->toBe(14)
        ->and($referrer->referrerDomain)->toBe('instagram.com')
        ->and($referrer->totalViews)->toBe(25)
        ->and($referrer->uniqueVisitors)->toBe(21)
        ->and($blockRow->blockId)->toBe(3)
        ->and($blockRow->blockUuid)->toBe('b-uuid')
        ->and($blockRow->type)->toBe('link')
        ->and($blockRow->label)->toBe('Book Call')
        ->and($blockRow->url)->toBe('https://cal.com')
        ->and($blockRow->linkId)->toBe(9)
        ->and($blockRow->linkSlug)->toBe('bp-9')
        ->and($blockRow->totalClicks)->toBe(14)
        ->and($blockRow->uniqueVisitors)->toBe(12)
        ->and($blockRow->qrScans)->toBe(2)
        ->and($blockRow->ctrPercentage)->toBe(14.0)
        ->and($matrix->countryCode)->toBe('US')
        ->and($matrix->blockId)->toBe(3)
        ->and($matrix->label)->toBe('Book Call')
        ->and($matrix->linkSlug)->toBe('bp-9')
        ->and($matrix->totalClicks)->toBe(8)
        ->and($matrix->uniqueVisitors)->toBe(7);
});
