<?php

declare(strict_types=1);

namespace Linkxtr\Biopage\DTOs;

/**
 * Device-type breakdown row for a bio page.
 */
final readonly class DeviceViewsBreakdownRow
{
    public function __construct(
        public string $deviceType,
        public int $totalViews,
        public int $uniqueVisitors,
    ) {}
}
