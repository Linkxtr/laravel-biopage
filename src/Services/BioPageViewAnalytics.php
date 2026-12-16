<?php

declare(strict_types=1);

namespace Linkxtr\Biopage\Services;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Linkxtr\Biopage\DTOs\CountryViewsBreakdownRow;
use Linkxtr\Biopage\DTOs\DailyBioViewsPoint;
use Linkxtr\Biopage\DTOs\DeviceViewsBreakdownRow;
use Linkxtr\Biopage\DTOs\ReferrerBreakdownRow;
use Linkxtr\Biopage\Models\BioPage;
use Linkxtr\Biopage\Models\BioPageView;
use stdClass;

/**
 * Portable view-level aggregations for bio pages across SQLite, MySQL, MariaDB, PostgreSQL, and SQL Server.
 */
final class BioPageViewAnalytics
{
    public function countViews(
        BioPage $page,
        ?CarbonInterface $from = null,
        ?CarbonInterface $to = null,
        ?string $tenantId = null,
    ): int {
        return $this->viewModelQuery($page->id, $from, $to, $tenantId)->count();
    }

    /**
     * @return array{totalViews: int, uniqueVisitors: int, qrScans: int, botViews: int}
     */
    public function summaryMetrics(
        BioPage $page,
        ?CarbonInterface $from = null,
        ?CarbonInterface $to = null,
        ?string $tenantId = null,
    ): array {
        /** @var Collection<int, BioPageView> $views */
        $views = $this->viewModelQuery($page->id, $from, $to, $tenantId)
            ->get(['ip_hash', 'is_robot', 'is_qr_scan']);

        $visitors = [];
        $qrScans = 0;
        $botViews = 0;

        foreach ($views as $view) {
            $visitors[$view->ip_hash] = $view->ip_hash;
            if ($view->is_qr_scan) {
                ++$qrScans;
            }
            if ($view->is_robot) {
                ++$botViews;
            }
        }

        return [
            'totalViews' => $views->count(),
            'uniqueVisitors' => count($visitors),
            'qrScans' => $qrScans,
            'botViews' => $botViews,
        ];
    }

    /** @return Collection<int, DailyBioViewsPoint> */
    public function viewsPerDay(
        BioPage $page,
        ?CarbonInterface $from = null,
        ?CarbonInterface $to = null,
        ?string $tenantId = null,
    ): Collection {
        /** @var Collection<int, BioPageView> $views */
        $views = $this->viewModelQuery($page->id, $from, $to, $tenantId)
            ->orderBy('created_at')
            ->get(['created_at', 'ip_hash', 'is_qr_scan']);

        $totals = [];
        $visitors = [];
        $qrCounts = [];

        foreach ($views as $view) {
            $date = $view->created_at->toDateString();
            $totals[$date] = ($totals[$date] ?? 0) + 1;
            $visitors[$date][$view->ip_hash] = $view->ip_hash;
            if ($view->is_qr_scan) {
                $qrCounts[$date] = ($qrCounts[$date] ?? 0) + 1;
            }
        }

        $points = [];
        foreach ($totals as $date => $total) {
            $points[] = new DailyBioViewsPoint($date, $total, count($visitors[$date]), $qrCounts[$date] ?? 0);
        }

        return new Collection($points);
    }

    /** @return Collection<int, CountryViewsBreakdownRow> */
    public function viewsByCountry(BioPage $page, ?CarbonInterface $from = null, ?CarbonInterface $to = null, ?string $tenantId = null): Collection
    {
        return $this->groupedBreakdown($page->id, 'country_code', $from, $to, $tenantId)
            ->map(static fn (array $r): CountryViewsBreakdownRow => new CountryViewsBreakdownRow(
                $r['key'] !== '' ? $r['key'] : 'UNKNOWN',
                $r['total'],
                $r['unique'],
            ));
    }

    /** @return Collection<int, DeviceViewsBreakdownRow> */
    public function viewsByDevice(BioPage $page, ?CarbonInterface $from = null, ?CarbonInterface $to = null, ?string $tenantId = null): Collection
    {
        return $this->groupedBreakdown($page->id, 'device_type', $from, $to, $tenantId)
            ->map(static fn (array $r): DeviceViewsBreakdownRow => new DeviceViewsBreakdownRow($r['key'], $r['total'], $r['unique']));
    }

    /** @return Collection<int, ReferrerBreakdownRow> */
    public function topReferrers(BioPage $page, ?CarbonInterface $from = null, ?CarbonInterface $to = null, ?string $tenantId = null, int $limit = 10): Collection
    {
        return $this->groupedBreakdown($page->id, 'referrer_domain', $from, $to, $tenantId, $limit)
            ->map(static fn (array $r): ReferrerBreakdownRow => new ReferrerBreakdownRow(
                $r['key'] !== '' ? $r['key'] : 'DIRECT',
                $r['total'],
                $r['unique'],
            ));
    }

    /** @return Builder<BioPageView> */
    private function viewModelQuery(
        int $bioPageId,
        ?CarbonInterface $from,
        ?CarbonInterface $to,
        ?string $tenantId,
    ): Builder {
        return BioPageView::applyTenantFilter(BioPageView::query(), $tenantId)
            ->where('bio_page_id', $bioPageId)
            ->when($from instanceof CarbonInterface, static fn (Builder $b): Builder => $b->where('created_at', '>=', $from))
            ->when($to instanceof CarbonInterface, static fn (Builder $b): Builder => $b->where('created_at', '<=', $to));
    }

    /**
     * @return Collection<int, array{key: string, total: int, unique: int}>
     */
    private function groupedBreakdown(
        int $bioPageId,
        string $column,
        ?CarbonInterface $from,
        ?CarbonInterface $to,
        ?string $tenantId,
        ?int $limit = null,
    ): Collection {
        /** @var string $viewsTable */
        $viewsTable = config('laravel-biopage.table_names.bio_page_views', 'bio_page_views');
        $configured = config('laravel-biopage.tenancy.column');
        $tenancyColumn = is_string($configured) && $configured !== '' ? $configured : 'tenant_id';

        $query = DB::table($viewsTable)
            ->where('bio_page_id', $bioPageId)
            ->select([$column])
            ->selectRaw('COUNT(*) as total_views, COUNT(DISTINCT ip_hash) as unique_visitors')
            ->groupBy($column)
            ->orderByDesc('total_views')
            ->orderBy($column);

        if ($from instanceof CarbonInterface) {
            $query->where('created_at', '>=', $from);
        }
        if ($to instanceof CarbonInterface) {
            $query->where('created_at', '<=', $to);
        }
        if ($tenantId !== null && $tenantId !== '') {
            $query->where($tenancyColumn, $tenantId);
        }
        if ($limit !== null) {
            $query->limit($limit);
        }

        return $query->get()->map(static function (stdClass $row) use ($column): array {
            /** @var string|null $rawKey */
            $rawKey = $row->{$column};
            /** @var int|string $total */
            $total = $row->total_views;
            /** @var int|string $unique */
            $unique = $row->unique_visitors;

            return ['key' => is_string($rawKey) ? $rawKey : '', 'total' => intval($total), 'unique' => intval($unique)];
        })->values();
    }
}
