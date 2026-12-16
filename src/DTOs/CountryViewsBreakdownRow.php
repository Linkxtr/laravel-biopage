<?php

declare(strict_types=1);

namespace Linkxtr\Biopage\DTOs;

/**
 * Country-level view breakdown row for a bio page.
 */
final readonly class CountryViewsBreakdownRow
{
    public function __construct(
        public string $countryCode,
        public int $totalViews,
        public int $uniqueVisitors,
    ) {}
}
