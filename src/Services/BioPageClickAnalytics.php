<?php

declare(strict_types=1);

namespace Linkxtr\Biopage\Services;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Linkxtr\Biopage\DTOs\BlockClickBreakdownRow;
use Linkxtr\Biopage\DTOs\CountryBlockMatrixRow;
use Linkxtr\Biopage\Enums\BlockType;
use Linkxtr\Biopage\Models\BioBlock;
use Linkxtr\Biopage\Models\BioPage;
use Linkxtr\Links\Models\LinkClick;
use stdClass;

/**
 * Portable click-funnel analytics combining bio_blocks with linkxtr/laravel-links clicks.
 */
final class BioPageClickAnalytics
{
    public function totalClicksForPage(
        BioPage $page,
        ?CarbonInterface $from = null,
        ?CarbonInterface $to = null,
        ?string $tenantId = null,
    ): int {
        /** @var list<int> $linkIds */
        $linkIds = $page->blocks()->whereNotNull('link_id')->pluck('link_id')->filter(static fn (mixed $id): bool => is_int($id))->values()->all();
        if ($linkIds === []) {
            return 0;
        }

        /** @var Builder<LinkClick> $query */
        $query = LinkClick::applyTenantFilter(LinkClick::query(), $tenantId)
            ->whereIn('link_id', $linkIds);

        return $query
            ->when($from instanceof CarbonInterface, static fn (Builder $b): Builder => $b->where('created_at', '>=', $from))
            ->when($to instanceof CarbonInterface, static fn (Builder $b): Builder => $b->where('created_at', '<=', $to))
            ->count();
    }

    /** @return Collection<int, BlockClickBreakdownRow> */
    public function blockClickBreakdown(
        BioPage $page,
        int $totalViews,
        ?CarbonInterface $from = null,
        ?CarbonInterface $to = null,
        ?string $tenantId = null,
    ): Collection {
        /** @var Collection<int, BioBlock> $rawBlocks */
        $rawBlocks = $page->blocks()
            ->with('link')
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();

        /** @var Collection<int, BioBlock> $blocks */
        $blocks = $rawBlocks
            ->filter(static fn (BioBlock $block): bool => $block->type === BlockType::Link || $block->link_id !== null)
            ->values();

        /** @var list<int> $linkIds */
        $linkIds = $blocks->pluck('link_id')->filter(static fn (mixed $id): bool => is_int($id))->values()->all();
        $aggregated = $this->aggregateClicksByLinkId($linkIds, $from, $to, $tenantId);

        return $blocks->map(static function (BioBlock $block) use ($aggregated, $totalViews): BlockClickBreakdownRow {
            $stats = $block->link_id !== null ? ($aggregated[$block->link_id] ?? null) : null;
            $clicks = $stats['total'] ?? 0;

            return new BlockClickBreakdownRow(
                blockId: $block->id,
                blockUuid: $block->uuid,
                type: $block->type->value,
                label: $block->label,
                url: $block->url,
                linkId: $block->link_id,
                linkSlug: $block->link?->slug,
                totalClicks: $clicks,
                uniqueVisitors: $stats !== null ? count($stats['visitors']) : 0,
                qrScans: $stats['qr'] ?? 0,
                ctrPercentage: $totalViews > 0 ? round(($clicks / $totalViews) * 100, 2) : 0.0,
            );
        })->values();
    }

    /** @return Collection<int, CountryBlockMatrixRow> */
    public function countryByBlockMatrix(
        BioPage $page,
        ?CarbonInterface $from = null,
        ?CarbonInterface $to = null,
        ?string $tenantId = null,
    ): Collection {
        /** @var string $clicksTable */
        $clicksTable = config('laravel-links.table_names.link_clicks', 'link_clicks');
        /** @var string $linksTable */
        $linksTable = config('laravel-links.table_names.links', 'links');
        /** @var string $blocksTable */
        $blocksTable = config('laravel-biopage.table_names.bio_blocks', 'bio_blocks');

        $colCountry = $clicksTable.'.country_code';
        $colBlockId = $blocksTable.'.id';
        $colLabel = $blocksTable.'.label';
        $colSlug = $linksTable.'.slug';

        $query = DB::table($clicksTable)
            ->join($linksTable, $linksTable.'.id', '=', $clicksTable.'.link_id')
            ->join($blocksTable, $blocksTable.'.link_id', '=', $linksTable.'.id')
            ->where($blocksTable.'.bio_page_id', $page->id)
            ->select([$colCountry, $colBlockId.' as block_id', $colLabel, $colSlug.' as link_slug'])
            ->selectRaw('COUNT(*) as total_clicks, COUNT(DISTINCT ip_hash) as unique_visitors')
            ->groupBy($colCountry, $colBlockId, $colLabel, $colSlug)
            ->orderByDesc('total_clicks')
            ->orderBy($colBlockId)
            ->orderBy($colCountry);

        if ($from instanceof CarbonInterface) {
            $query->where($clicksTable.'.created_at', '>=', $from);
        }
        if ($to instanceof CarbonInterface) {
            $query->where($clicksTable.'.created_at', '<=', $to);
        }
        if ($tenantId !== null && $tenantId !== '') {
            $configured = config('laravel-links.tenancy.column');
            $tenancyColumn = is_string($configured) && $configured !== '' ? $configured : 'tenant_id';
            $query->where($clicksTable.'.'.$tenancyColumn, $tenantId);
        }

        return $query->get()->map(static function (stdClass $row): CountryBlockMatrixRow {
            /** @var string|null $rawCountry */
            $rawCountry = $row->country_code;
            /** @var int|string $rawBlockId */
            $rawBlockId = $row->block_id;
            /** @var string|null $label */
            $label = $row->label;
            /** @var string|null $linkSlug */
            $linkSlug = $row->link_slug;
            /** @var int|string $rawTotal */
            $rawTotal = $row->total_clicks;
            /** @var int|string $rawUnique */
            $rawUnique = $row->unique_visitors;

            return new CountryBlockMatrixRow(
                countryCode: is_string($rawCountry) && $rawCountry !== '' ? $rawCountry : 'UNKNOWN',
                blockId: intval($rawBlockId),
                label: $label,
                linkSlug: $linkSlug,
                totalClicks: intval($rawTotal),
                uniqueVisitors: intval($rawUnique),
            );
        })->values();
    }

    /**
     * @param  list<int>  $linkIds
     * @return array<int, array{total: int, visitors: array<string, string>, qr: int}>
     */
    private function aggregateClicksByLinkId(array $linkIds, ?CarbonInterface $from, ?CarbonInterface $to, ?string $tenantId): array
    {
        if ($linkIds === []) {
            return [];
        }

        /** @var Builder<LinkClick> $query */
        $query = LinkClick::applyTenantFilter(LinkClick::query(), $tenantId)
            ->whereIn('link_id', $linkIds);

        /** @var Collection<int, LinkClick> $clicks */
        $clicks = $query
            ->when($from instanceof CarbonInterface, static fn (Builder $b): Builder => $b->where('created_at', '>=', $from))
            ->when($to instanceof CarbonInterface, static fn (Builder $b): Builder => $b->where('created_at', '<=', $to))
            ->get(['link_id', 'ip_hash', 'is_qr_scan']);

        $totals = [];
        $visitors = [];
        $qrCounts = [];
        foreach ($clicks as $click) {
            $linkId = $click->link_id;
            $totals[$linkId] = ($totals[$linkId] ?? 0) + 1;
            $visitors[$linkId][$click->ip_hash] = $click->ip_hash;
            if ($click->is_qr_scan) {
                $qrCounts[$linkId] = ($qrCounts[$linkId] ?? 0) + 1;
            }
        }

        $aggregated = [];
        foreach ($totals as $linkId => $total) {
            $aggregated[$linkId] = [
                'total' => $total,
                'visitors' => $visitors[$linkId],
                'qr' => $qrCounts[$linkId] ?? 0,
            ];
        }

        return $aggregated;
    }
}
