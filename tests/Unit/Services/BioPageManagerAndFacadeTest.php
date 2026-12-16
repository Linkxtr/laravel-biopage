<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Linkxtr\Biopage\Contracts\BioPageCacheContract;
use Linkxtr\Biopage\Enums\BioPageStatus;
use Linkxtr\Biopage\Enums\BlockType;
use Linkxtr\Biopage\Exceptions\InvalidBlockException;
use Linkxtr\Biopage\Exceptions\InvalidHandleException;
use Linkxtr\Biopage\Facades\BioPages;
use Linkxtr\Biopage\Models\BioBlock;
use Linkxtr\Biopage\Models\BioPage;
use Linkxtr\Biopage\Services\BioBlockLinkSynchronizer;
use Linkxtr\Biopage\Services\BioBlockManager;
use Linkxtr\Biopage\Services\BioPageAnalytics;
use Linkxtr\Biopage\Services\BioPageManager;
use Linkxtr\Biopage\Services\BioPageQrGenerator;
use Linkxtr\Biopage\Services\BioPageResolutionEngine;
use Linkxtr\Links\Contracts\LinkCacheContract;
use Linkxtr\Links\Enums\PixelProvider;
use Linkxtr\Links\Models\Link;
use Linkxtr\Links\Models\LinkCampaign;
use Linkxtr\Links\Models\LinkPixel;
use Tests\Support\FakeOwner;

covers([
    BioPages::class,
    BioPageManager::class,
    BioBlockManager::class,
    BioBlockLinkSynchronizer::class,
]);

test('biopages facade manages page lifecycle, pixel syncing, qr rendering, and resolution', function (): void {
    expect(fn (): BioPage => BioPages::create(['display_name' => 'No Handle']))->toThrow(InvalidHandleException::class);

    $cache = app(BioPageCacheContract::class);
    $linkCache = app(LinkCacheContract::class);
    $owner = FakeOwner::query()->create(['name' => 'Owner']);
    $camp1 = LinkCampaign::factory()->create(['tenant_id' => 't1']);
    $camp2 = LinkCampaign::factory()->create(['tenant_id' => 't2']);
    $pixel1 = LinkPixel::factory()->create(['provider' => PixelProvider::Meta, 'pixel_id' => '111']);
    $pixel2 = LinkPixel::factory()->ga4('G-222')->create();
    $custom = LinkPixel::factory()->custom('<script>window.__bp=1;</script>')->create();

    DB::enableQueryLog();
    DB::flushQueryLog();
    $noPixelPage = BioPages::create(['handle' => 'no-pixels', 'display_name' => 'No Pixels']);
    $queries = array_column(DB::getQueryLog(), 'query');
    DB::disableQueryLog();
    expect(array_filter($queries, static fn (string $q): bool => str_contains($q, 'bio_page_pixel')))->toBeEmpty()
        ->and($noPixelPage->pixels)->toHaveCount(0);

    $page = BioPages::create([
        'handle' => 'Khaled',
        'display_name' => 'Khaled Sadek',
        'tenant_id' => 't1',
        'owner_type' => FakeOwner::class,
        'owner_id' => (string) $owner->id,
        'campaign_id' => $camp1->id,
        'created_by' => 7,
        'theme' => ['primary_color' => '#FF5600', 'mode' => 'dark'],
        'qr_options' => ['size' => 220],
    ], [$pixel1->id]);

    $linkBlock = BioPages::addBlock($page, [
        'type' => BlockType::Link,
        'label' => 'Website',
        'url' => 'http://example.com/site',
    ]);
    $softDeletedLinkBlock = BioPages::addBlock($page, [
        'type' => BlockType::Link,
        'label' => 'Deleted Target',
        'url' => 'https://example.com/temp',
    ]);
    $softDeletedLinkBlock->link?->delete();

    expect($page->handle)->toBe('khaled')
        ->and($page->pixels)->toHaveCount(1)
        ->and($linkBlock->link_id)->not->toBeNull()
        ->and($linkBlock->link?->slug)->toStartWith('bp-')
        ->and(strlen((string) $linkBlock->link?->slug))->toBeGreaterThan(10)
        ->and($linkBlock->link?->campaign_id)->toBe($camp1->id)
        ->and($linkBlock->link?->tenant_id)->toBe('t1')
        ->and($linkBlock->link?->owner_type)->toBe(FakeOwner::class)
        ->and($linkBlock->link?->owner_id)->toBe((string) $owner->id)
        ->and($linkBlock->link?->created_by)->toBe(7)
        ->and($linkBlock->link?->pixels->pluck('id')->all())->toBe([$pixel1->id]);

    $cache->put('khaled', $page->toCachedBioPage());
    $cache->put('t1:khaled', $page->toCachedBioPage());

    $updated = BioPages::update($page, [
        'handle' => 'khaled.v2',
        'campaign_id' => $camp2->id,
    ], [$pixel2->id, $custom->id]);

    $reloadedLink = Link::query()->findOrFail((int) $linkBlock->link_id);
    expect($cache->get('khaled'))->toBeNull()
        ->and($cache->get('t1:khaled'))->toBeNull()
        ->and($updated->handle)->toBe('khaled.v2')
        ->and($updated->pixels->pluck('id')->all())->toBe([$pixel2->id, $custom->id])
        ->and($reloadedLink->campaign_id)->toBe($camp2->id)
        ->and($reloadedLink->pixels->pluck('id')->all())->toBe([$pixel2->id, $custom->id]);

    $updatedTenantOnly = BioPages::update($updated, ['tenant_id' => 't2']);
    expect($reloadedLink->fresh()?->tenant_id)->toBe('t2')
        ->and(BioPages::findByHandle('KHALED.V2', 't2')?->id)->toBe($updatedTenantOnly->id)
        ->and(BioPages::findByHandle('missing', 't2'))->toBeNull();

    $linkCache->put($reloadedLink->slug, $reloadedLink->toCachedLink());
    $linkCache->put('t2:'.$reloadedLink->slug, $reloadedLink->toCachedLink());

    $cache->put('t2:khaled.v2', $updatedTenantOnly->toCachedBioPage());

    Model::preventLazyLoading(true);
    try {
        $synced = BioPages::syncPixels($updatedTenantOnly, [$pixel1->id]);
    } finally {
        Model::preventLazyLoading(false);
    }

    expect($cache->get('t2:khaled.v2'))->toBeNull()
        ->and($linkCache->get($reloadedLink->slug))->toBeNull()
        ->and($linkCache->get('t2:'.$reloadedLink->slug))->toBeNull()
        ->and($synced->pixels->pluck('id')->all())->toBe([$pixel1->id])
        ->and($reloadedLink->fresh()?->pixels->pluck('id')->all())->toBe([$pixel1->id]);

    $pixelConfig = config('laravel-biopage.pixels');
    unset($pixelConfig['allow_custom_scripts']);
    Config::set('laravel-biopage.pixels', $pixelConfig);

    BioPages::syncPixels($synced, [$pixel1->id, $custom->id]);
    expect(BioPages::renderPixels($synced))->toContain('fbq')->not->toContain('__bp')
        ->and(BioPages::renderPixels($synced, allowCustomScripts: true))->toContain('__bp');

    expect(BioPages::draft($synced)->status)->toBe(BioPageStatus::Draft)
        ->and(BioPages::archive($synced)->status)->toBe(BioPageStatus::Archived)
        ->and(BioPages::publish($synced)->status)->toBe(BioPageStatus::Published)
        ->and(BioPages::publicUrl($synced))->toBe('http://localhost/@khaled.v2')
        ->and(BioPages::publicUrl($synced, qr: true))->toBe('http://localhost/@khaled.v2?src=qr')
        ->and(BioPages::qrCodeSvg($synced))->toContain('<svg')->toContain('width="220"')
        ->and(BioPages::qrCodeDataUri($synced))->toStartWith('data:image/svg+xml;base64,')
        ->and(BioPages::analytics())->toBeInstanceOf(BioPageAnalytics::class)
        ->and(BioPages::resolution())->toBeInstanceOf(BioPageResolutionEngine::class);

    $qrGenerator = app(BioPageQrGenerator::class);
    $expectedQrSvg = $qrGenerator->svg(BioPages::publicUrl($synced, qr: true), $synced->qr_options);
    $nonQrSvg = $qrGenerator->svg(BioPages::publicUrl($synced, qr: false), $synced->qr_options);
    $expectedDataUri = $qrGenerator->dataUri(BioPages::publicUrl($synced, qr: true), $synced->qr_options);
    $nonQrDataUri = $qrGenerator->dataUri(BioPages::publicUrl($synced, qr: false), $synced->qr_options);

    expect(BioPages::qrCodeSvg($synced))->toBe($expectedQrSvg)->not->toBe($nonQrSvg)
        ->and(BioPages::qrCodeDataUri($synced))->toBe($expectedDataUri)->not->toBe($nonQrDataUri);

    $unsaved = new BioPage(['handle' => 'unsaved', 'display_name' => 'Unsaved']);
    expect(BioPages::delete($synced))->toBeTrue()
        ->and(BioPages::delete($unsaved))->toBeFalse();

    $sameAttrPage = BioPages::create(['handle' => 'same-attr', 'display_name' => 'Same Name'], [$pixel1->id]);
    $cache->put('same-attr', $sameAttrPage->toCachedBioPage());
    BioPages::syncPixels($sameAttrPage, [$pixel1->id]);
    expect($cache->get('same-attr'))->toBeNull();

    $cache->put('same-attr', $sameAttrPage->toCachedBioPage());
    $updatedSameAttr = BioPages::update($sameAttrPage, ['display_name' => 'Same Name']);
    expect($cache->get('same-attr'))->toBeNull()
        ->and($updatedSameAttr->display_name)->toBe('Same Name');
});

test('biopages block manager updates, reorders, filters active blocks, and respects auto_create_short_links toggle', function (): void {
    $cache = app(BioPageCacheContract::class);
    $page = BioPages::create(['handle' => 'blocks-demo', 'display_name' => 'Blocks Demo']);
    $existingLink = Link::factory()->create(['slug' => 'existing-slug', 'destination_url' => 'https://existing.example.com']);

    $explicitLinkBlock = BioPages::addBlock($page, [
        'type' => 'link',
        'label' => 'Explicit Link',
        'url' => 'https://existing.example.com',
        'link_id' => $existingLink->id,
    ]);
    expect($explicitLinkBlock->link_id)->toBe($existingLink->id)
        ->and($explicitLinkBlock->sort_order)->toBe(0);

    $cache->put('blocks-demo', $page->toCachedBioPage());
    Config::set('laravel-biopage.auto_create_short_links', false);
    $manualBlock = BioPages::addBlock($page, [
        'type' => 'link',
        'label' => 'Manual Link',
        'url' => 'https://manual.example.com',
        'payload' => ['subtitle' => 'Keep me'],
        'starts_at' => now()->subHour(),
        'ends_at' => now()->addHour(),
    ]);
    expect($cache->get('blocks-demo'))->toBeNull();

    $mailtoBlock = BioPages::addBlock($page, [
        'type' => 'link',
        'label' => 'Email Us',
        'url' => 'mailto:hello@example.com',
    ]);
    $heading = BioPages::addBlock($page, [
        'type' => 'heading',
        'label' => 'Section',
    ]);
    $futureBlock = BioPages::addBlock($page, [
        'type' => 'divider',
        'starts_at' => now()->addHour(),
    ]);

    expect($manualBlock->link_id)->toBeNull()
        ->and($manualBlock->sort_order)->toBe(1)
        ->and($mailtoBlock->link_id)->toBeNull()
        ->and($mailtoBlock->sort_order)->toBe(2)
        ->and(BioPages::activeBlocks($page)->pluck('id')->all())->toBe([$explicitLinkBlock->id, $manualBlock->id, $mailtoBlock->id, $heading->id]);

    $manualUpdatedLabelOnly = BioPages::updateBlock($manualBlock, ['label' => 'Still Manual']);
    expect($manualUpdatedLabelOnly->link_id)->toBeNull()
        ->and($manualUpdatedLabelOnly->url)->toBe('https://manual.example.com')
        ->and($manualUpdatedLabelOnly->payload)->toBe(['subtitle' => 'Keep me'])
        ->and($manualUpdatedLabelOnly->starts_at)->not->toBeNull()
        ->and($manualUpdatedLabelOnly->ends_at)->not->toBeNull();

    Config::set('laravel-biopage.auto_create_short_links', true);
    $mailtoWhenEnabled = BioPages::addBlock($page, [
        'type' => 'link',
        'label' => 'Email Enabled',
        'url' => 'mailto:enabled@example.com',
    ]);
    expect($mailtoWhenEnabled->link_id)->toBeNull();

    $bpConfig = config('laravel-biopage');
    unset($bpConfig['auto_create_short_links']);
    Config::set('laravel-biopage', $bpConfig);

    $autoDefaultLink = BioPages::addBlock($page, [
        'type' => 'link',
        'label' => 'Default Auto',
        'url' => 'https://default-auto.example.com',
    ]);
    expect($autoDefaultLink->link_id)->not->toBeNull();

    $socialBlock = BioPages::addBlock($page, [
        'type' => BlockType::Social,
        'url' => 'https://github.com/khaled',
        'payload' => ['platform' => 'github'],
    ]);
    $socialUpdated = BioPages::updateBlock($socialBlock, ['url' => 'https://github.com/linkxtr']);
    expect($socialUpdated->link_id)->toBeNull();

    $upgraded = BioPages::updateBlock($manualUpdatedLabelOnly, ['label' => 'Tracked Now', 'url' => 'https://tracked.example.com']);
    expect($upgraded->link_id)->not->toBeNull()
        ->and($upgraded->link?->destination_url)->toBe('https://tracked.example.com')
        ->and($upgraded->link?->title)->toBe('Tracked Now')
        ->and(fn (): BioBlock => BioPages::updateBlock($manualUpdatedLabelOnly, ['ends_at' => now()->subHours(2)]))->toThrow(InvalidBlockException::class)
        ->and(fn (): BioBlock => BioPages::updateBlock($manualUpdatedLabelOnly, ['starts_at' => now()->addHours(2)]))->toThrow(InvalidBlockException::class);

    $resynced = BioPages::updateBlock($upgraded, ['label' => 'Brand New Title', 'url' => 'http://tracked-v2.example.com']);
    expect($resynced->link?->destination_url)->toBe('http://tracked-v2.example.com')
        ->and($resynced->link?->title)->toBe('Brand New Title');

    app(BioBlockLinkSynchronizer::class)->syncOnBlockUpdate($resynced, ['label' => 'Direct Override', 'url' => 'https://direct-sync.example.com']);
    expect($resynced->link?->fresh()?->destination_url)->toBe('https://direct-sync.example.com')
        ->and($resynced->link?->fresh()?->title)->toBe('Direct Override');

    app(BioBlockLinkSynchronizer::class)->syncOnBlockUpdate($resynced, ['url' => 'https://direct-fallback.example.com']);
    expect($resynced->link?->fresh()?->title)->toBe('Brand New Title');

    $softDeletedTarget = BioPages::addBlock($page, ['type' => 'link', 'label' => 'Soft', 'url' => 'https://soft-del.example.com']);
    $deletedLinkId = $softDeletedTarget->link_id;
    $softDeletedTarget->link?->delete();
    $updatedSoftDeleted = BioPages::updateBlock($softDeletedTarget, ['url' => 'https://still-soft.example.com']);
    expect($updatedSoftDeleted->link_id)->toBe($deletedLinkId);

    $cache->put('blocks-demo', $page->toCachedBioPage());
    $headingUpdated = BioPages::updateBlock($heading, ['label' => 'Updated Section']);
    expect($headingUpdated->label)->toBe('Updated Section')
        ->and($cache->get('blocks-demo'))->toBeNull();

    $cache->put('blocks-demo', $page->toCachedBioPage());
    $reordered = BioPages::reorderBlocks($page, [999999, $heading->id, $manualBlock->id]);
    expect($cache->get('blocks-demo'))->toBeNull()
        ->and($reordered->blocks->pluck('id')->all())->toBe([
            $heading->id,
            $manualBlock->id,
            $explicitLinkBlock->id,
            $mailtoBlock->id,
            $futureBlock->id,
            $mailtoWhenEnabled->id,
            $autoDefaultLink->id,
            $socialBlock->id,
            $softDeletedTarget->id,
        ])
        ->and($reordered->blocks->pluck('sort_order')->all())->toBe([0, 1, 2, 3, 4, 5, 6, 7, 8]);

    $emptyBlocksPage = BioPages::create(['handle' => 'empty-blocks', 'display_name' => 'Empty Blocks']);
    $cache->put('empty-blocks', $emptyBlocksPage->toCachedBioPage());
    BioPages::reorderBlocks($emptyBlocksPage, []);
    expect($cache->get('empty-blocks'))->toBeNull();

    $orphanPage = BioPages::create(['handle' => 'orphan-page', 'display_name' => 'Orphan']);
    $orphanBlock = BioPages::addBlock($orphanPage, ['type' => 'link', 'label' => 'Orphan', 'url' => 'https://orphan.test']);
    $orphanBlock->update(['link_id' => null]);

    $orphanPage->delete();
    $orphanBlock->refresh();
    $updatedOrphan = BioPages::updateBlock($orphanBlock, ['url' => 'https://orphan2.test']);
    expect($updatedOrphan->link_id)->toBeNull();

    $unsavedBlock = new BioBlock(['type' => BlockType::Divider]);
    expect(BioPages::deleteBlock($futureBlock))->toBeTrue()
        ->and(BioPages::deleteBlock($unsavedBlock))->toBeFalse();
});
