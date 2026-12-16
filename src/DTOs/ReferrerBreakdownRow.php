<?php

declare(strict_types=1);

namespace Linkxtr\Biopage\DTOs;

/**
 * Referrer-domain breakdown row for a bio page.
 */
final readonly class ReferrerBreakdownRow
{
    public function __construct(
        public string $referrerDomain,
        public int $totalViews,
        public int $uniqueVisitors,
    ) {}
}
