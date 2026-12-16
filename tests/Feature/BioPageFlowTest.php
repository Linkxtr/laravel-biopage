<?php

declare(strict_types=1);

use Carbon\Carbon;
use Illuminate\Routing\RouteCollection;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Linkxtr\Biopage\BioPageServiceProvider;
use Linkxtr\Biopage\Enums\BlockType;
use Linkxtr\Biopage\Facades\BioPages;
use Linkxtr\Biopage\Http\Controllers\BioPageController;
use Linkxtr\Biopage\Jobs\ProcessBioPageViewJob;
use Linkxtr\Biopage\Models\BioPageView;
use Linkxtr\Links\Enums\PixelProvider;
use Linkxtr\Links\Models\LinkPixel;

covers([BioPageController::class]);

test('missing and draft handles return 404 and archived handles return 410', function (): void {
    $this->get('/@missing-user')->assertNotFound();

    BioPages::create(['handle' => 'draft-user', 'display_name' => 'Draft', 'status' => 'draft']);
    $this->get('/@draft-user')->assertNotFound();

    BioPages::create(['handle' => 'archived-user', 'display_name' => 'Archived', 'status' => 'archived']);
    $this->get('/@archived-user')->assertStatus(410);
});

test('published bio page renders all 7 blocks, theme css vars, pixels, and tracks view into short-link click funnel', function (): void {
    Config::set('laravel-biopage.pixels.allow_custom_scripts', false);

    $meta = LinkPixel::factory()->create(['provider' => PixelProvider::Meta, 'pixel_id' => '555666']);
    $custom = LinkPixel::factory()->custom('<script>window.__blockedCustom=1;</script>')->create();

    $page = BioPages::create([
        'handle' => 'khaled',
        'display_name' => 'Khaled Sadek',
        'bio' => 'Building Linkxtr open source tools.',
        'avatar_url' => 'https://cdn.example.com/khaled.jpg',
        'theme' => ['primary_color' => '#10b981', 'mode' => 'dark'],
    ], [$meta->id, $custom->id]);

    $linkBlock = BioPages::addBlock($page, [
        'type' => BlockType::Link,
        'label' => 'Launch Offer',
        'url' => 'https://example.com/offer',
        'payload' => ['subtitle' => 'Limited drop'],
    ]);
    BioPages::addBlock($page, ['type' => BlockType::Social, 'url' => 'https://github.com/khaled-sadek', 'payload' => ['platform' => 'github']]);
    BioPages::addBlock($page, ['type' => BlockType::Contact, 'label' => 'Contact', 'payload' => ['email' => 'hi@example.com', 'location' => 'Cairo']]);
    BioPages::addBlock($page, ['type' => BlockType::Heading, 'label' => 'About', 'payload' => ['subtitle' => 'More info']]);
    BioPages::addBlock($page, ['type' => BlockType::Text, 'label' => 'Bio Note', 'payload' => ['body' => 'Open source creator']]);
    BioPages::addBlock($page, ['type' => BlockType::Divider]);
    BioPages::addBlock($page, ['type' => BlockType::QrCard, 'label' => 'Share', 'payload' => ['caption' => 'Scan QR', 'size' => 180]]);

    $response = $this->withHeaders([
        'User-Agent' => 'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/537.36 Chrome/120.0.0.0',
        'Referer' => 'https://x.com/khaled',
        'CF-IPCountry' => 'EG',
        'CF-IPCity' => 'Cairo',
    ])->get('/@Khaled?src=qr');

    $response->assertOk()
        ->assertSee('data-theme="dark"', false)
        ->assertSee('--bp-primary: #10b981;', false)
        ->assertSee('Khaled Sadek')
        ->assertSee('@khaled')
        ->assertSee('https://cdn.example.com/khaled.jpg', false)
        ->assertSee('/l/'.$linkBlock->link?->slug, false)
        ->assertSee('Launch Offer')
        ->assertSee('Limited drop')
        ->assertSee('GitHub')
        ->assertSee('mailto:hi@example.com', false)
        ->assertSee('Cairo')
        ->assertSee('About')
        ->assertSee('Open source creator')
        ->assertSee('<hr class="bp-divider">', false)
        ->assertSee('Scan QR')
        ->assertSee('fbq(\'init\', "555666")', false)
        ->assertDontSee('window.__blockedCustom', false);

    $this->withHeaders([
        'CF-IPCountry' => 'EG',
    ])->get('/l/'.$linkBlock->link?->slug)->assertOk();

    $view = BioPageView::query()->firstOrFail();
    $summary = BioPages::analytics()->summary($page);
    $breakdown = BioPages::analytics()->blockClickBreakdown($page);
    $matrix = BioPages::analytics()->countryByBlockMatrix($page);

    expect($view->country_code)->toBe('EG')
        ->and($view->is_qr_scan)->toBeTrue()
        ->and($view->referrer_domain)->toBe('x.com')
        ->and($summary->totalViews)->toBe(1)
        ->and($summary->totalBlockClicks)->toBe(1)
        ->and($summary->clickThroughRate)->toBe(100.0)
        ->and($breakdown)->toHaveCount(1)
        ->and($breakdown[0]->totalClicks)->toBe(1)
        ->and($matrix)->toHaveCount(1)
        ->and($matrix[0]->countryCode)->toBe('EG');
});

test('routing supports root empty prefix and custom bio prefix modes', function (string $prefix, string $expectedPath): void {
    Config::set('laravel-biopage.prefix', $prefix);
    Route::setRoutes(new RouteCollection);
    (new BioPageServiceProvider(app()))->boot();
    Route::getRoutes()->refreshNameLookups();

    BioPages::create(['handle' => 'alex', 'display_name' => 'Alex']);

    $this->get($expectedPath)
        ->assertOk()
        ->assertSee('Alex');
})->with([
    '@ prefix' => ['@', '/@alex'],
    'root empty prefix' => ['', '/alex'],
    'custom bio prefix' => ['bio', '/bio/alex'],
]);

test('view tracking job respects custom queue connection, queue name, and empty fallbacks', function (): void {
    Carbon::setTestNow('2026-12-16 14:00:00');
    Queue::fake();

    Config::set('laravel-biopage.queue.connection', 'sync');
    Config::set('laravel-biopage.queue.name', 'biopage-views');

    $page = BioPages::create(['handle' => 'queued', 'display_name' => 'Queued Page']);

    $this->withHeaders(['User-Agent' => 'Agent/1.0'])
        ->withServerVariables(['REMOTE_ADDR' => '203.0.113.9'])
        ->get('/@queued')
        ->assertOk();

    Queue::assertPushedOn('biopage-views', ProcessBioPageViewJob::class, static fn (ProcessBioPageViewJob $job): bool => $job->connection === 'sync'
        && $job->payload['bio_page_id'] === $page->id
        && $job->payload['handle'] === 'queued'
        && $job->payload['user_agent'] === 'Agent/1.0');

    Config::set('laravel-biopage.queue.connection', '');
    Config::set('laravel-biopage.queue.name', '');

    $this->withoutMiddleware()
        ->get('/@queued')
        ->assertOk();

    Queue::assertPushed(ProcessBioPageViewJob::class, static fn (ProcessBioPageViewJob $job): bool => $job->connection === null
        && $job->queue === null);

    Carbon::setTestNow();
});

test('migration down drops all four biopage tables cleanly', function (): void {
    $migration = require __DIR__.'/../../database/migrations/create_laravel_biopage_tables.php.stub';
    $migration->down();

    expect(Schema::hasTable('bio_page_views'))->toBeFalse()
        ->and(Schema::hasTable('bio_page_pixel'))->toBeFalse()
        ->and(Schema::hasTable('bio_blocks'))->toBeFalse()
        ->and(Schema::hasTable('bio_pages'))->toBeFalse();
});
