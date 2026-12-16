<?php

declare(strict_types=1);

use Linkxtr\Biopage\Jobs\ProcessBioPageViewJob;
use Linkxtr\Biopage\Models\BioPage;
use Linkxtr\Biopage\Models\BioPageView;
use Linkxtr\Links\Contracts\DeviceDetectorContract;
use Linkxtr\Links\Contracts\GeoDetectorContract;
use Linkxtr\Links\Enums\DeviceType;
use Linkxtr\Links\Models\LinkCampaign;

covers([ProcessBioPageViewJob::class]);

test('process bio page view job resolves geo, device, referrer domain, and increments views_count', function (): void {
    $campaign = LinkCampaign::factory()->create(['tenant_id' => 't1']);
    $page = BioPage::factory()->create(['campaign_id' => $campaign->id, 'tenant_id' => 't1']);

    $job = new ProcessBioPageViewJob([
        'bio_page_id' => $page->id,
        'handle' => $page->handle,
        'campaign_id' => $campaign->id,
        'tenant_id' => 't1',
        'ip_hash' => str_repeat('a', 64),
        'ip_address' => '198.51.100.10',
        'user_agent' => 'Mozilla/5.0 (iPhone; CPU iPhone OS 17_0 like Mac OS X) AppleWebKit/605.1.15 Mobile/15E148 Safari/604.1',
        'headers' => ['CF-IPCountry' => 'EG', 'CF-IPCity' => 'Cairo'],
        'referrer' => 'https://Instagram.COM/p/123',
        'is_qr_scan' => true,
        'viewed_at' => '2026-12-16T12:00:00+00:00',
    ]);

    $job->handle(app(GeoDetectorContract::class), app(DeviceDetectorContract::class));

    $view = BioPageView::query()->firstOrFail();
    expect($view->bio_page_id)->toBe($page->id)
        ->and($view->campaign_id)->toBe($campaign->id)
        ->and($view->tenant_id)->toBe('t1')
        ->and($view->country_code)->toBe('EG')
        ->and($view->city)->toBe('Cairo')
        ->and($view->device_type)->toBe(DeviceType::Mobile)
        ->and($view->os)->toBe('iOS')
        ->and($view->browser)->toBe('Safari')
        ->and($view->referrer_domain)->toBe('instagram.com')
        ->and($view->referrer_url)->toBe('https://Instagram.COM/p/123')
        ->and($view->is_robot)->toBeFalse()
        ->and($view->is_qr_scan)->toBeTrue()
        ->and($page->refresh()->views_count)->toBe(1);

    $nullRefJob = new ProcessBioPageViewJob([
        'bio_page_id' => $page->id,
        'handle' => $page->handle,
        'campaign_id' => null,
        'tenant_id' => null,
        'ip_hash' => str_repeat('b', 64),
        'ip_address' => null,
        'user_agent' => null,
        'headers' => [],
        'referrer' => null,
        'is_qr_scan' => false,
        'viewed_at' => '2026-12-16T12:05:00+00:00',
    ]);

    $nullRefJob->handle(app(GeoDetectorContract::class), app(DeviceDetectorContract::class));

    $secondView = BioPageView::query()->orderByDesc('id')->firstOrFail();
    expect($page->refresh()->views_count)->toBe(2)
        ->and($secondView->device_type)->toBe(DeviceType::Other)
        ->and($secondView->is_robot)->toBeFalse()
        ->and($secondView->referrer_domain)->toBeNull();

    $botJob = new ProcessBioPageViewJob([
        'bio_page_id' => $page->id,
        'handle' => $page->handle,
        'campaign_id' => null,
        'tenant_id' => null,
        'ip_hash' => str_repeat('c', 64),
        'ip_address' => null,
        'user_agent' => 'Googlebot/2.1 (+http://www.google.com/bot.html)',
        'headers' => [],
        'referrer' => null,
        'is_qr_scan' => false,
        'viewed_at' => '2026-12-16T12:10:00+00:00',
    ]);

    $botJob->handle(app(GeoDetectorContract::class), app(DeviceDetectorContract::class));

    $botView = BioPageView::query()->orderByDesc('id')->firstOrFail();
    expect($botView->is_robot)->toBeTrue()
        ->and($page->refresh()->views_count)->toBe(3);
});
