<?php

declare(strict_types=1);

namespace Linkxtr\Biopage\DTOs;

/**
 * Daily view aggregation point for a bio page.
 */
final readonly class DailyBioViewsPoint
{
    public function __construct(
        public string $date,
        public int $totalViews,
        public int $uniqueVisitors,
        public int $qrScans,
    ) {}
}
