<?php

declare(strict_types=1);

namespace Linkxtr\Biopage\Services;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Config;
use Linkxtr\Biopage\Enums\BioPageStatus;
use Linkxtr\Biopage\Models\BioBlock;
use Linkxtr\Biopage\Models\BioPage;
use Linkxtr\Links\DTOs\PixelPayload;
use Linkxtr\Links\Models\LinkPixel;
use Linkxtr\Links\Services\PixelScriptRenderer;

/**
 * Primary headless orchestration API for managing bio pages, blocks, pixels, QR codes, and analytics.
 */
final readonly class BioPageManager
{
    public function __construct(
        private HandleValidator $handleValidator,
        private BioPageAttributeValidator $attributeValidator,
        private BioBlockManager $blockManager,
        private BioBlockLinkSynchronizer $linkSynchronizer,
        private BioPageUrlBuilder $urlBuilder,
        private BioPageQrGenerator $qrGenerator,
        private BioPageResolutionEngine $resolutionEngine,
        private BioPageAnalytics $analyticsService,
        private PixelScriptRenderer $pixelRenderer,
    ) {}

    /**
     * @param  array<string, mixed>  $attributes
     * @param  list<int>  $pixelIds
     */
    public function create(array $attributes, array $pixelIds = []): BioPage
    {
        $normalized = $this->attributeValidator->validate($attributes, requireHandle: true);

        /** @var BioPage $page */
        $page = BioPage::query()->create($normalized);

        if ($pixelIds !== []) {
            $page->pixels()->sync($pixelIds);
        }

        return $page->refresh();
    }

    /**
     * @param  array<string, mixed>  $attributes
     * @param  list<int>|null  $pixelIds
     */
    public function update(BioPage $page, array $attributes, ?array $pixelIds = null): BioPage
    {
        $normalized = $this->attributeValidator->validate($attributes, requireHandle: false);

        $page->update($normalized);

        if ($pixelIds !== null) {
            $page->pixels()->sync($pixelIds);
            $this->linkSynchronizer->syncPagePixels($page, $pixelIds);
        }

        if (array_key_exists('campaign_id', $normalized) || array_key_exists('tenant_id', $normalized)) {
            $this->linkSynchronizer->syncPageMetadata($page);
        }

        return $page->refresh();
    }

    public function publish(BioPage $page): BioPage
    {
        return $this->update($page, ['status' => BioPageStatus::Published]);
    }

    public function draft(BioPage $page): BioPage
    {
        return $this->update($page, ['status' => BioPageStatus::Draft]);
    }

    public function archive(BioPage $page): BioPage
    {
        return $this->update($page, ['status' => BioPageStatus::Archived]);
    }

    public function delete(BioPage $page): bool
    {
        return $page->delete() === true;
    }

    public function findByHandle(string $handle, ?string $tenantId = null): ?BioPage
    {
        $normalized = $this->handleValidator->normalize($handle);
        $query = BioPage::query()->where('handle', $normalized);

        /** @var BioPage|null $page */
        $page = BioPage::applyTenantFilter($query, $tenantId)->first();

        return $page;
    }

    /** @param  list<int>  $pixelIds */
    public function syncPixels(BioPage $page, array $pixelIds): BioPage
    {
        $page->pixels()->sync($pixelIds);
        $this->linkSynchronizer->syncPagePixels($page, $pixelIds);
        $page->flushCache();

        return $page->refresh();
    }

    /** @param  array<string, mixed>  $attributes */
    public function addBlock(BioPage $page, array $attributes): BioBlock
    {
        return $this->blockManager->addBlock($page, $attributes);
    }

    /** @param  array<string, mixed>  $attributes */
    public function updateBlock(BioBlock $block, array $attributes): BioBlock
    {
        return $this->blockManager->updateBlock($block, $attributes);
    }

    public function deleteBlock(BioBlock $block): bool
    {
        return $this->blockManager->deleteBlock($block);
    }

    /** @param  list<int>  $orderedBlockIds */
    public function reorderBlocks(BioPage $page, array $orderedBlockIds): BioPage
    {
        return $this->blockManager->reorderBlocks($page, $orderedBlockIds);
    }

    /** @return Collection<int, BioBlock> */
    public function activeBlocks(BioPage $page): Collection
    {
        return $this->blockManager->activeBlocks($page);
    }

    public function publicUrl(BioPage $page, bool $qr = false): string
    {
        return $this->urlBuilder->publicUrl($page->handle, $qr);
    }

    public function qrCodeSvg(BioPage $page): string
    {
        return $this->qrGenerator->svg($this->publicUrl($page, qr: true), $page->qr_options);
    }

    public function qrCodeDataUri(BioPage $page): string
    {
        return $this->qrGenerator->dataUri($this->publicUrl($page, qr: true), $page->qr_options);
    }

    public function renderPixels(BioPage $page, ?bool $allowCustomScripts = null): string
    {
        $allowCustom = $allowCustomScripts ?? Config::boolean('laravel-biopage.pixels.allow_custom_scripts', false);

        /** @var list<PixelPayload> $payloads */
        $payloads = $page->pixels()
            ->where('is_active', true)
            ->get()
            ->map(static fn (LinkPixel $pixel): PixelPayload => $pixel->toPayload())
            ->values()
            ->all();

        return $this->pixelRenderer->renderAll($payloads, $allowCustom);
    }

    public function analytics(): BioPageAnalytics
    {
        return $this->analyticsService;
    }

    public function resolution(): BioPageResolutionEngine
    {
        return $this->resolutionEngine;
    }
}
