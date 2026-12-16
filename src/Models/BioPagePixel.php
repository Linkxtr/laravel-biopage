<?php

declare(strict_types=1);

namespace Linkxtr\Biopage\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\Pivot;
use Linkxtr\Links\Models\LinkPixel;

/**
 * Pivot model linking bio pages and retargeting pixels with automatic cache invalidation.
 *
 * @property int $id
 * @property int $bio_page_id
 * @property int $link_pixel_id
 * @property CarbonInterface|null $created_at
 * @property CarbonInterface|null $updated_at
 * @property-read BioPage|null $bioPage
 * @property-read LinkPixel|null $pixel
 */
final class BioPagePixel extends Pivot
{
    public $incrementing = true;

    /**
     * Resolve the configured pivot table name.
     */
    public function getTable(): string
    {
        /** @var string $table */
        $table = config('laravel-biopage.table_names.bio_page_pixel', 'bio_page_pixel');

        return $table;
    }

    /**
     * Associated bio page.
     *
     * @return BelongsTo<BioPage, $this>
     */
    public function bioPage(): BelongsTo
    {
        return $this->belongsTo(BioPage::class, 'bio_page_id');
    }

    /**
     * Associated retargeting pixel.
     *
     * @return BelongsTo<LinkPixel, $this>
     */
    public function pixel(): BelongsTo
    {
        return $this->belongsTo(LinkPixel::class, 'link_pixel_id');
    }

    protected static function booted(): void
    {
        self::saved(function (self $pivot): void {
            $pivot->bioPage?->flushCache();
        });

        self::deleted(function (self $pivot): void {
            $pivot->bioPage?->flushCache();
        });
    }
}
