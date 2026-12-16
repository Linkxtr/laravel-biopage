<?php

declare(strict_types=1);

namespace Linkxtr\Biopage\DTOs;

/**
 * Aggregated traffic and click-through summary for a bio page.
 */
final readonly class BioPageAnalyticsSummary
{
    public function __construct(
        public int $bioPageId,
        public string $handle,
        public int $totalViews,
        public int $uniqueVisitors,
        public int $qrScans,
        public int $humanViews,
        public int $botViews,
        public int $totalBlockClicks,
        public float $clickThroughRate,
    ) {}
}
