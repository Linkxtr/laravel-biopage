<?php

declare(strict_types=1);

namespace Linkxtr\Biopage\DTOs;

/**
 * Per-block click performance row combining bio_blocks with link_clicks.
 */
final readonly class BlockClickBreakdownRow
{
    public function __construct(
        public int $blockId,
        public string $blockUuid,
        public string $type,
        public ?string $label,
        public ?string $url,
        public ?int $linkId,
        public ?string $linkSlug,
        public int $totalClicks,
        public int $uniqueVisitors,
        public int $qrScans,
        public float $ctrPercentage,
    ) {}
}
