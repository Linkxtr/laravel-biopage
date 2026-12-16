<?php

declare(strict_types=1);

namespace Linkxtr\Biopage\Services;

use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Linkxtr\Biopage\DTOs\BioPageAnalyticsSummary;
use Linkxtr\Biopage\DTOs\BlockClickBreakdownRow;
use Linkxtr\Biopage\DTOs\CountryBlockMatrixRow;
use Linkxtr\Biopage\DTOs\CountryViewsBreakdownRow;
use Linkxtr\Biopage\DTOs\DailyBioViewsPoint;
use Linkxtr\Biopage\DTOs\DeviceViewsBreakdownRow;
use Linkxtr\Biopage\DTOs\ReferrerBreakdownRow;
use Linkxtr\Biopage\Models\BioPage;

/**
 * Cross-database portable analytics facade for bio page views and block click funnels.
 */
final readonly class BioPageAnalytics
{
    public function __construct(
        private BioPageViewAnalytics $viewAnalytics,
        private BioPageClickAnalytics $clickAnalytics,
    ) {}

    /**
     * Compute high-level view, visitor, QR, bot, and CTR summary for a bio page.
     */
    public function summary(
        BioPage $page,
        ?CarbonInterface $from = null,
        ?CarbonInterface $to = null,
        ?string $tenantId = null,
    ): BioPageAnalyticsSummary {
        $metrics = $this->viewAnalytics->summaryMetrics($page, $from, $to, $tenantId);
        $totalClicks = $this->clickAnalytics->totalClicksForPage($page, $from, $to, $tenantId);
        $totalViews = $metrics['totalViews'];
        $ctr = $totalViews > 0 ? round(($totalClicks / $totalViews) * 100, 2) : 0.0;

        return new BioPageAnalyticsSummary(
            bioPageId: $page->id,
            handle: $page->handle,
            totalViews: $totalViews,
            uniqueVisitors: $metrics['uniqueVisitors'],
            qrScans: $metrics['qrScans'],
            humanViews: $totalViews - $metrics['botViews'],
            botViews: $metrics['botViews'],
            totalBlockClicks: $totalClicks,
            clickThroughRate: $ctr,
        );
    }

    /** @return Collection<int, DailyBioViewsPoint> */
    public function viewsPerDay(
        BioPage $page,
        ?CarbonInterface $from = null,
        ?CarbonInterface $to = null,
        ?string $tenantId = null,
    ): Collection {
        return $this->viewAnalytics->viewsPerDay($page, $from, $to, $tenantId);
    }

    /** @return Collection<int, CountryViewsBreakdownRow> */
    public function viewsByCountry(
        BioPage $page,
        ?CarbonInterface $from = null,
        ?CarbonInterface $to = null,
        ?string $tenantId = null,
    ): Collection {
        return $this->viewAnalytics->viewsByCountry($page, $from, $to, $tenantId);
    }

    /** @return Collection<int, DeviceViewsBreakdownRow> */
    public function viewsByDevice(
        BioPage $page,
        ?CarbonInterface $from = null,
        ?CarbonInterface $to = null,
        ?string $tenantId = null,
    ): Collection {
        return $this->viewAnalytics->viewsByDevice($page, $from, $to, $tenantId);
    }

    /** @return Collection<int, ReferrerBreakdownRow> */
    public function topReferrers(
        BioPage $page,
        ?CarbonInterface $from = null,
        ?CarbonInterface $to = null,
        ?string $tenantId = null,
        int $limit = 10,
    ): Collection {
        return $this->viewAnalytics->topReferrers($page, $from, $to, $tenantId, $limit);
    }

    /** @return Collection<int, BlockClickBreakdownRow> */
    public function blockClickBreakdown(
        BioPage $page,
        ?CarbonInterface $from = null,
        ?CarbonInterface $to = null,
        ?string $tenantId = null,
    ): Collection {
        $totalViews = $this->viewAnalytics->countViews($page, $from, $to, $tenantId);

        return $this->clickAnalytics->blockClickBreakdown($page, $totalViews, $from, $to, $tenantId);
    }

    /** @return Collection<int, CountryBlockMatrixRow> */
    public function countryByBlockMatrix(
        BioPage $page,
        ?CarbonInterface $from = null,
        ?CarbonInterface $to = null,
        ?string $tenantId = null,
    ): Collection {
        return $this->clickAnalytics->countryByBlockMatrix($page, $from, $to, $tenantId);
    }
}
