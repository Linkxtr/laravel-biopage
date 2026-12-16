<?php

declare(strict_types=1);

namespace Linkxtr\Biopage\Services;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Str;
use Linkxtr\Biopage\Enums\BlockType;
use Linkxtr\Biopage\Models\BioBlock;
use Linkxtr\Biopage\Models\BioPage;
use Linkxtr\Links\Models\Link;
use Linkxtr\Links\Models\LinkPixel;
use Linkxtr\Links\Services\LinkManager;

/**
 * Synchronizes tracked short links in linkxtr/laravel-links with link-type bio blocks.
 */
final readonly class BioBlockLinkSynchronizer
{
    public function __construct(
        private SafeUrlValidator $urlValidator,
        private LinkManager $linkManager,
    ) {}

    /**
     * Determine whether a block should automatically generate a tracked short link.
     *
     * @param  array<string, mixed>  $attributes
     */
    public function shouldAutoCreate(array $attributes): bool
    {
        if (! Config::boolean('laravel-biopage.auto_create_short_links', true)) {
            return false;
        }

        if (($attributes['type'] ?? null) !== BlockType::Link || isset($attributes['link_id'])) {
            return false;
        }

        return $this->isTrackableWebUrl($attributes['url'] ?? null);
    }

    /**
     * Create a tracked short link inheriting the parent page's campaign, tenant, owner, and pixels.
     *
     * @param  array<string, mixed>  $attributes
     */
    public function createForPage(BioPage $page, array $attributes): Link
    {
        /** @var list<int> $pixelIds */
        $pixelIds = $page->pixels()->get()->map(static fn (LinkPixel $pixel): int => $pixel->id)->values()->all();

        return $this->linkManager->create([
            'tenant_id' => $page->tenant_id,
            'owner_type' => $page->owner_type,
            'owner_id' => $page->owner_id,
            'campaign_id' => $page->campaign_id,
            'slug' => 'bp-'.Str::lower(Str::ulid()->toBase32()),
            'destination_url' => $attributes['url'],
            'title' => $attributes['label'] ?? null,
            'created_by' => $page->created_by,
        ], $pixelIds);
    }

    /**
     * Synchronize or lazily create a short link when a bio block is updated.
     *
     * @param  array<string, mixed>  $attributes
     */
    public function syncOnBlockUpdate(BioBlock $block, array $attributes): void
    {
        if ($block->type !== BlockType::Link || ! $this->isTrackableWebUrl($attributes['url'] ?? null)) {
            return;
        }

        $linked = $block->link;
        if ($linked instanceof Link) {
            $this->linkManager->update($linked, [
                'destination_url' => $attributes['url'],
                'title' => $attributes['label'] ?? $block->label,
            ]);

            return;
        }

        if (Config::boolean('laravel-biopage.auto_create_short_links', true) && $block->link_id === null && $block->bioPage instanceof BioPage) {
            $created = $this->createForPage($block->bioPage, $attributes);
            $block->update(['link_id' => $created->id]);
        }
    }

    /**
     * Sync attached pixel IDs onto all short links owned by blocks of the given page.
     *
     * @param  list<int>  $pixelIds
     */
    public function syncPagePixels(BioPage $page, array $pixelIds): void
    {
        /** @var Collection<int, BioBlock> $blocks */
        $blocks = $page->blocks()
            ->with('link')
            ->whereNotNull('link_id')
            ->get();

        $blocks->each(static function (BioBlock $block) use ($pixelIds): void {
            if ($block->link instanceof Link) {
                $block->link->pixels()->sync($pixelIds);
                $block->link->touch();
            }
        });
    }

    /**
     * Keep campaign_id and tenant_id aligned on block short links when page metadata updates.
     */
    public function syncPageMetadata(BioPage $page): void
    {
        /** @var Collection<int, BioBlock> $blocks */
        $blocks = $page->blocks()
            ->with('link')
            ->whereNotNull('link_id')
            ->get();

        $blocks->each(function (BioBlock $block) use ($page): void {
            if ($block->link instanceof Link) {
                $this->linkManager->update($block->link, [
                    'campaign_id' => $page->campaign_id,
                    'tenant_id' => $page->tenant_id,
                ]);
            }
        });
    }

    private function isTrackableWebUrl(mixed $url): bool
    {
        return is_string($url) && in_array($this->urlValidator->extractScheme($url), ['http', 'https'], true);
    }
}
