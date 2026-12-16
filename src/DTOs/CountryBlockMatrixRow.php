<?php

declare(strict_types=1);

namespace Linkxtr\Biopage\DTOs;

/**
 * Country-by-block click matrix row joining bio_blocks, links, and link_clicks.
 */
final readonly class CountryBlockMatrixRow
{
    public function __construct(
        public string $countryCode,
        public int $blockId,
        public ?string $label,
        public ?string $linkSlug,
        public int $totalClicks,
        public int $uniqueVisitors,
    ) {}
}
