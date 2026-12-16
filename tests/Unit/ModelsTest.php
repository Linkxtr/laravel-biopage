<?php

declare(strict_types=1);

use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Support\Facades\Config;
use Linkxtr\Biopage\Contracts\BioPageCacheContract;
use Linkxtr\Biopage\Enums\BioPageStatus;
use Linkxtr\Biopage\Enums\BlockType;
use Linkxtr\Biopage\Models\BioBlock;
use Linkxtr\Biopage\Models\BioPage;
use Linkxtr\Biopage\Models\BioPagePixel;
use Linkxtr\Biopage\Models\BioPageView;
use Linkxtr\Links\Enums\DeviceType;
use Linkxtr\Links\Enums\PixelProvider;
use Linkxtr\Links\Models\Link;
use Linkxtr\Links\Models\LinkCampaign;
use Linkxtr\Links\Models\LinkPixel;
use Tests\Support\FakeOwner;

covers([
    BioPage::class,
    BioBlock::class,
    BioPagePixel::class,
    BioPageView::class,
]);

test('models resolve configured table names, casts, and relationships', function (): void {
    Config::set('laravel-biopage.table_names.bio_pages', 'bio_pages');
    Config::set('laravel-biopage.table_names.bio_blocks', 'bio_blocks');
    Config::set('laravel-biopage.table_names.bio_page_pixel', 'bio_page_pixel');
    Config::set('laravel-biopage.table_names.bio_page_views', 'bio_page_views');

    $owner = FakeOwner::query()->create(['name' => 'Creator']);
    $campaign = LinkCampaign::factory()->create(['tenant_id' => 't1']);

    $page = BioPage::factory()->create([
        'tenant_id' => 't1',
        'owner_type' => FakeOwner::class,
        'owner_id' => (string) $owner->id,
        'campaign_id' => $campaign->id,
        'handle' => '  Khaled.Dev  ',
        'theme' => ['primary_color' => '#112233', 'mode' => 'dark'],
        'qr_options' => ['size' => 320],
        'views_count' => 7,
        'created_by' => 9,
    ])->refresh();

    $link = Link::factory()->create(['slug' => 'my-btn', 'tenant_id' => 't1']);
    $block = BioBlock::factory()->create([
        'bio_page_id' => $page->id,
        'link_id' => $link->id,
        'type' => BlockType::Link,
        'payload' => ['platform' => 'instagram'],
        'sort_order' => 2,
        'is_active' => true,
        'starts_at' => now()->subMinute(),
        'ends_at' => now()->addMinute(),
    ])->refresh();

    $pixel = LinkPixel::factory()->create(['provider' => PixelProvider::Meta, 'pixel_id' => '12345']);
    $page->pixels()->attach($pixel);

    $view = BioPageView::factory()->create([
        'bio_page_id' => $page->id,
        'campaign_id' => $campaign->id,
        'tenant_id' => 't1',
        'device_type' => DeviceType::Mobile,
        'is_robot' => true,
        'is_qr_scan' => true,
        'created_at' => now(),
    ])->refresh();

    /** @var BioPagePixel $pivot */
    $pivot = BioPagePixel::query()->firstOrFail();

    $rawPageCast = new BioPage([
        'campaign_id' => '42',
        'views_count' => '7',
        'created_by' => '9',
    ]);
    $rawBlockCast = new BioBlock([
        'bio_page_id' => '11',
        'link_id' => '22',
        'payload' => ['subtitle' => 'Hi'],
        'sort_order' => '5',
    ]);
    $rawViewCast = new BioPageView([
        'bio_page_id' => '11',
        'campaign_id' => '22',
    ]);

    expect($rawPageCast->campaign_id)->toBeInt()->toBe(42)
        ->and($rawPageCast->views_count)->toBeInt()->toBe(7)
        ->and($rawPageCast->created_by)->toBeInt()->toBe(9)
        ->and($rawBlockCast->bio_page_id)->toBeInt()->toBe(11)
        ->and($rawBlockCast->link_id)->toBeInt()->toBe(22)
        ->and($rawBlockCast->payload)->toBe(['subtitle' => 'Hi'])
        ->and($rawBlockCast->sort_order)->toBeInt()->toBe(5)
        ->and($rawViewCast->bio_page_id)->toBeInt()->toBe(11)
        ->and($rawViewCast->campaign_id)->toBeInt()->toBe(22)
        ->and($page->getTable())->toBe('bio_pages')
        ->and($block->getTable())->toBe('bio_blocks')
        ->and($pivot->getTable())->toBe('bio_page_pixel')
        ->and($view->getTable())->toBe('bio_page_views')
        ->and($page->handle)->toBe('khaled.dev')
        ->and($page->campaign_id)->toBeInt()->toBe($campaign->id)
        ->and($page->theme)->toBe(['primary_color' => '#112233', 'mode' => 'dark'])
        ->and($page->qr_options)->toBe(['size' => 320])
        ->and($page->status)->toBe(BioPageStatus::Published)
        ->and($page->views_count)->toBeInt()->toBe(7)
        ->and($page->created_by)->toBeInt()->toBe(9)
        ->and($block->bio_page_id)->toBeInt()->toBe($page->id)
        ->and($block->link_id)->toBeInt()->toBe($link->id)
        ->and($block->payload)->toBe(['platform' => 'instagram'])
        ->and($block->sort_order)->toBeInt()->toBe(2)
        ->and($block->is_active)->toBeTrue()
        ->and($block->starts_at)->toBeInstanceOf(CarbonInterface::class)
        ->and($block->ends_at)->toBeInstanceOf(CarbonInterface::class)
        ->and($view->bio_page_id)->toBeInt()->toBe($page->id)
        ->and($view->campaign_id)->toBeInt()->toBe($campaign->id)
        ->and($view->device_type)->toBe(DeviceType::Mobile)
        ->and($view->is_robot)->toBeTrue()
        ->and($view->is_qr_scan)->toBeTrue()
        ->and($view->created_at)->toBeInstanceOf(CarbonInterface::class)
        ->and($page->campaign())->toBeInstanceOf(BelongsTo::class)
        ->and($page->blocks())->toBeInstanceOf(HasMany::class)
        ->and($page->pixels())->toBeInstanceOf(BelongsToMany::class)
        ->and($page->views())->toBeInstanceOf(HasMany::class)
        ->and($page->owner())->toBeInstanceOf(MorphTo::class)
        ->and($page->owner?->getKey())->toBe($owner->id)
        ->and($page->campaign?->id)->toBe($campaign->id)
        ->and($page->blocks)->toHaveCount(1)
        ->and($page->pixels)->toHaveCount(1)
        ->and($page->views)->toHaveCount(1)
        ->and($block->bioPage())->toBeInstanceOf(BelongsTo::class)
        ->and($block->link())->toBeInstanceOf(BelongsTo::class)
        ->and($block->bioPage?->id)->toBe($page->id)
        ->and($block->link?->id)->toBe($link->id)
        ->and($pivot->bioPage())->toBeInstanceOf(BelongsTo::class)
        ->and($pivot->pixel())->toBeInstanceOf(BelongsTo::class)
        ->and($pivot->bioPage?->id)->toBe($page->id)
        ->and($pivot->pixel?->id)->toBe($pixel->id)
        ->and($view->bioPage())->toBeInstanceOf(BelongsTo::class)
        ->and($view->campaign())->toBeInstanceOf(BelongsTo::class)
        ->and($view->bioPage->id)->toBe($page->id)
        ->and($view->campaign?->id)->toBe($campaign->id);
});

test('models auto populate defaults, filter scopes, and resolve tenant scope cleanly', function (): void {
    Carbon::setTestNow('2026-12-16 10:00:00');

    $page = BioPage::query()->create([
        'uuid' => '',
        'handle' => 'auto-page',
        'display_name' => 'Auto Page',
        'tenant_id' => 't1',
    ]);
    $draft = BioPage::factory()->draft()->create(['tenant_id' => 't2']);
    $archived = BioPage::factory()->archived()->create(['tenant_id' => 't1']);

    $blockAuto = BioBlock::query()->create([
        'uuid' => '',
        'bio_page_id' => $page->id,
        'type' => BlockType::Heading,
        'label' => 'Active Window',
        'starts_at' => Carbon::now(),
        'ends_at' => Carbon::now(),
    ]);
    BioBlock::factory()->inactive()->create(['bio_page_id' => $page->id]);
    BioBlock::factory()->create(['bio_page_id' => $page->id, 'starts_at' => Carbon::now()->addMinute()]);
    BioBlock::factory()->create(['bio_page_id' => $page->id, 'ends_at' => Carbon::now()->subMinute()]);

    expect($page->getAttributes()['uuid'])->toBeString()->not->toBeEmpty()
        ->and($page->status)->toBe(BioPageStatus::Published)
        ->and($page->views_count)->toBe(0)
        ->and($blockAuto->getAttributes()['uuid'])->toBeString()->not->toBeEmpty()
        ->and($blockAuto->sort_order)->toBe(0)
        ->and($blockAuto->is_active)->toBeTrue()
        ->and(BioPage::query()->published()->pluck('id')->all())->toBe([$page->id])
        ->and(BioPage::query()->forTenant('t1')->pluck('id')->all())->toBe([$page->id, $archived->id])
        ->and(BioPage::query()->forTenant(null)->count())->toBe(3)
        ->and(BioPage::query()->forTenant('')->count())->toBe(3)
        ->and(BioBlock::query()->active()->pluck('id')->all())->toBe([$blockAuto->id]);

    Config::set('laravel-biopage.tenancy.column', 'created_by');
    $intTenantPage = BioPage::factory()->create(['created_by' => 42]);
    $nullTenantPage = BioPage::factory()->create(['created_by' => null]);

    $presetPage = BioPage::query()->create([
        'uuid' => '11111111-1111-1111-1111-111111111111',
        'handle' => 'preset-uuid',
        'display_name' => 'Preset UUID',
    ]);
    $presetBlock = BioBlock::query()->create([
        'uuid' => '22222222-2222-2222-2222-222222222222',
        'bio_page_id' => $presetPage->id,
        'type' => BlockType::Divider,
    ]);

    expect($presetPage->uuid)->toBe('11111111-1111-1111-1111-111111111111')
        ->and($presetBlock->uuid)->toBe('22222222-2222-2222-2222-222222222222')
        ->and($intTenantPage->resolveTenantId())->toBe('42')
        ->and($nullTenantPage->resolveTenantId())->toBeNull()
        ->and(BioPage::query()->forTenant('42')->pluck('id')->all())->toBe([$intTenantPage->id])
        ->and($draft->status)->toBe(BioPageStatus::Draft);

    Carbon::setTestNow();
});

test('page, block, and pixel pivot events invalidate cached bio pages automatically', function (): void {
    $cache = app(BioPageCacheContract::class);

    $page = BioPage::factory()->create(['handle' => 'cache-page', 'tenant_id' => 't1']);
    $block = BioBlock::factory()->create(['bio_page_id' => $page->id]);
    $pixel = LinkPixel::factory()->create();

    $dto = $page->toCachedBioPage();
    $seed = static function () use ($cache, $dto): void {
        $cache->put('cache-page', $dto);
        $cache->put('t1:cache-page', $dto);
    };

    $seed();
    $block->update(['label' => 'Changed']);
    expect($cache->get('cache-page'))->toBeNull()
        ->and($cache->get('t1:cache-page'))->toBeNull();

    $seed();
    $block->delete();
    expect($cache->get('cache-page'))->toBeNull()
        ->and($cache->get('t1:cache-page'))->toBeNull();

    $seed();
    $page->pixels()->attach($pixel);
    expect($cache->get('cache-page'))->toBeNull()
        ->and($cache->get('t1:cache-page'))->toBeNull();

    $seed();
    $page->pixels()->detach($pixel);
    expect($cache->get('cache-page'))->toBeNull()
        ->and($cache->get('t1:cache-page'))->toBeNull();

    $seed();
    $cache->put('renamed-page', $dto);
    $cache->put('t1:renamed-page', $dto);

    $page->update(['handle' => 'renamed-page']);
    expect($cache->get('cache-page'))->toBeNull()
        ->and($cache->get('t1:cache-page'))->toBeNull()
        ->and($cache->get('renamed-page'))->toBeNull()
        ->and($cache->get('t1:renamed-page'))->toBeNull();

    $cache->put('renamed-page', $dto);
    $cache->put('t1:renamed-page', $dto);

    $page->delete();
    expect($cache->get('renamed-page'))->toBeNull()
        ->and($cache->get('t1:renamed-page'))->toBeNull();

    $cache->put('renamed-page', $dto);
    $cache->put('t1:renamed-page', $dto);

    $page->restore();
    expect($cache->get('renamed-page'))->toBeNull()
        ->and($cache->get('t1:renamed-page'))->toBeNull();

    $freshPage = BioPage::factory()->create(['handle' => 'fresh-handle']);
    $freshPage->handle = 'fresh-handle';

    $emptyOriginal = new BioPage(['handle' => 'empty-orig']);
    $emptyOriginal->setRawAttributes(['handle' => ''], sync: true);
    $emptyOriginal->handle = 'empty-orig';

    $spyCache = Mockery::mock(BioPageCacheContract::class);
    $spyCache->shouldReceive('forget')->once()->with('fresh-handle');
    $spyCache->shouldReceive('forget')->once()->with('empty-orig');
    app()->instance(BioPageCacheContract::class, $spyCache);

    $freshPage->flushCache();
    $emptyOriginal->flushCache();
});

test('soft-deleted parent page and deleted short links safely null-guard cache and block DTO resolution', function (): void {
    $page = BioPage::factory()->create(['handle' => 'soft-parent']);
    $link = Link::factory()->create(['slug' => 'gone-link']);
    $block = BioBlock::factory()->create(['bio_page_id' => $page->id, 'link_id' => $link->id]);
    $pixel = LinkPixel::factory()->create();
    $page->pixels()->attach($pixel);

    /** @var BioPagePixel $pivot */
    $pivot = BioPagePixel::query()->where('bio_page_id', $page->id)->firstOrFail();

    $link->delete();
    expect($block->fresh()?->toCachedBioBlock()->linkSlug)->toBeNull();

    $page->delete();
    $block->refresh();
    $pivot->refresh();

    expect($pivot->update(['updated_at' => now()]))->toBeTrue()
        ->and($pivot->delete())->toBe(1)
        ->and($block->update(['label' => 'Orphaned']))->toBeTrue()
        ->and($block->delete())->toBeTrue();
});
