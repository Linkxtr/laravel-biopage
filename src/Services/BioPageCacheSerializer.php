<?php

declare(strict_types=1);

namespace Linkxtr\Biopage\Services;

use Linkxtr\Biopage\DTOs\CachedBioBlock;
use Linkxtr\Biopage\DTOs\CachedBioPage;
use Linkxtr\Biopage\Models\BioBlock;
use Linkxtr\Biopage\Models\BioPage;
use Linkxtr\Links\DTOs\PixelPayload;
use Linkxtr\Links\Models\LinkPixel;

/**
 * Serializes Eloquent BioPage models with blocks and pixels into immutable CachedBioPage DTOs.
 */
final readonly class BioPageCacheSerializer
{
    public function __construct(
        private ThemeValidator $themeValidator,
    ) {}

    /**
     * Resolve effective theme properties merged with config defaults.
     *
     * @return array{primary_color: string, mode: string}
     */
    public function resolveTheme(BioPage $page): array
    {
        $defaults = $this->themeValidator->resolveDefaults();
        $color = is_string($page->theme['primary_color'] ?? null)
            ? $page->theme['primary_color']
            : $defaults['primary_color'];

        $mode = is_string($page->theme['mode'] ?? null)
            ? $page->theme['mode']
            : $defaults['mode'];

        return [
            'primary_color' => strtolower($color),
            'mode' => strtolower($mode),
        ];
    }

    /**
     * Serialize a BioPage model into a CachedBioPage DTO.
     */
    public function serialize(BioPage $page): CachedBioPage
    {
        $blocks = $page->relationLoaded('blocks')
            ? $page->blocks
            : $page->blocks()->with('link')->get();

        /** @var list<CachedBioBlock> $cachedBlocks */
        $cachedBlocks = $blocks
            ->values()
            ->map(static fn (BioBlock $block): CachedBioBlock => $block->toCachedBioBlock())
            ->all();

        $activePixels = $page->relationLoaded('pixels')
            ? $page->pixels->filter(static fn (LinkPixel $pixel): bool => $pixel->is_active)
            : $page->pixels()->where('is_active', true)->get();

        /** @var list<PixelPayload> $pixelPayloads */
        $pixelPayloads = $activePixels
            ->values()
            ->map(static fn (LinkPixel $pixel): PixelPayload => $pixel->toPayload())
            ->all();

        return new CachedBioPage(
            id: $page->id,
            uuid: $page->uuid,
            handle: $page->handle,
            displayName: $page->display_name,
            bio: $page->bio,
            avatarUrl: $page->avatar_url,
            seoTitle: $page->seo_title,
            seoDescription: $page->seo_description,
            theme: $this->resolveTheme($page),
            qrOptions: $page->qr_options,
            status: $page->status->value,
            campaignId: $page->campaign_id,
            tenantId: $page->resolveTenantId(),
            blocks: $cachedBlocks,
            pixels: $pixelPayloads,
        );
    }
}
