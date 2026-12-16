<?php

declare(strict_types=1);

namespace Linkxtr\Biopage\Services;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Linkxtr\Biopage\Models\BioBlock;
use Linkxtr\Biopage\Models\BioPage;

/**
 * Manages CRUD, ordering, and active scheduling queries for bio blocks.
 */
final readonly class BioBlockManager
{
    public function __construct(
        private BlockValidator $blockValidator,
        private BioBlockLinkSynchronizer $linkSynchronizer,
    ) {}

    /**
     * Validate and append a new block to a bio page.
     *
     * @param  array<string, mixed>  $attributes
     */
    public function addBlock(BioPage $page, array $attributes): BioBlock
    {
        $validated = $this->blockValidator->validate($attributes);

        if (! isset($validated['sort_order'])) {
            $maxOrder = $page->blocks()->max('sort_order');
            $validated['sort_order'] = (is_numeric($maxOrder) ? intval($maxOrder) : -1) + 1;
        }

        if ($this->linkSynchronizer->shouldAutoCreate($validated)) {
            $validated['link_id'] = $this->linkSynchronizer->createForPage($page, $validated)->id;
        }

        /** @var BioBlock $block */
        $block = $page->blocks()->create($validated);

        return $block->refresh();
    }

    /**
     * Validate and update an existing bio block.
     *
     * @param  array<string, mixed>  $attributes
     */
    public function updateBlock(BioBlock $block, array $attributes): BioBlock
    {
        $merged = array_merge([
            'type' => $block->type,
            'label' => $block->label,
            'url' => $block->url,
            'payload' => $block->payload,
            'starts_at' => $block->starts_at,
            'ends_at' => $block->ends_at,
        ], $attributes);

        $validated = $this->blockValidator->validate($merged);
        $block->update($validated);
        $this->linkSynchronizer->syncOnBlockUpdate($block, $validated);
        $block->bioPage?->flushCache();

        return $block->refresh();
    }

    /**
     * Delete a bio block and invalidate its parent page cache.
     */
    public function deleteBlock(BioBlock $block): bool
    {
        $page = $block->bioPage;
        $deleted = $block->delete() === true;
        $page?->flushCache();

        return $deleted;
    }

    /**
     * Reorder blocks on a bio page according to the given ordered block IDs.
     *
     * @param  list<int>  $orderedBlockIds
     */
    public function reorderBlocks(BioPage $page, array $orderedBlockIds): BioPage
    {
        DB::transaction(function () use ($page, $orderedBlockIds): void {
            $blocks = $page->blocks()->get()->keyBy('id');
            $position = 0;

            foreach ($orderedBlockIds as $blockId) {
                $block = $blocks->get($blockId);
                if (! $block instanceof BioBlock) {
                    continue;
                }
                $block->update(['sort_order' => $position]);
                ++$position;
                $blocks->forget($blockId);
            }

            foreach ($blocks as $remaining) {
                $remaining->update(['sort_order' => $position]);
                ++$position;
            }
        });

        $page->flushCache();

        return $page->refresh()->load('blocks');
    }

    /**
     * Retrieve currently active and scheduled blocks in display order.
     *
     * @return Collection<int, BioBlock>
     */
    public function activeBlocks(BioPage $page): Collection
    {
        /** @var Collection<int, BioBlock> $blocks */
        $blocks = BioBlock::applyActiveFilter(BioBlock::query()->where('bio_page_id', $page->id))
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();

        return $blocks;
    }
}
