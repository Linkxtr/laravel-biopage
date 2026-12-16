<?php

declare(strict_types=1);

namespace Linkxtr\Biopage\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;
use Linkxtr\Biopage\Database\Factories\BioBlockFactory;
use Linkxtr\Biopage\DTOs\CachedBioBlock;
use Linkxtr\Biopage\Enums\BlockType;
use Linkxtr\Links\Models\Link;

/**
 * @property int $id
 * @property string $uuid
 * @property int $bio_page_id
 * @property int|null $link_id
 * @property BlockType $type
 * @property string|null $label
 * @property string|null $url
 * @property array<string, mixed>|null $payload
 * @property int $sort_order
 * @property bool $is_active
 * @property CarbonInterface|null $starts_at
 * @property CarbonInterface|null $ends_at
 * @property CarbonInterface|null $created_at
 * @property CarbonInterface|null $updated_at
 * @property-read BioPage|null $bioPage
 * @property-read Link|null $link
 *
 * @method static Builder<static> active()
 */
final class BioBlock extends Model
{
    /** @use HasFactory<BioBlockFactory> */
    use HasFactory;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'uuid',
        'bio_page_id',
        'link_id',
        'type',
        'label',
        'url',
        'payload',
        'sort_order',
        'is_active',
        'starts_at',
        'ends_at',
    ];

    /**
     * Apply active status and scheduled date-window filtering to a block query.
     *
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public static function applyActiveFilter(Builder $query): Builder
    {
        $now = now();

        return $query
            ->where('is_active', true)
            ->where(function (Builder $subQuery) use ($now): void {
                $subQuery->whereNull('starts_at')
                    ->orWhere('starts_at', '<=', $now);
            })
            ->where(function (Builder $subQuery) use ($now): void {
                $subQuery->whereNull('ends_at')
                    ->orWhere('ends_at', '>=', $now);
            });
    }

    /**
     * Resolve the configured table name for bio blocks.
     */
    public function getTable(): string
    {
        /** @var string $table */
        $table = config('laravel-biopage.table_names.bio_blocks', 'bio_blocks');

        return $table;
    }

    /**
     * Parent bio page that owns this block.
     *
     * @return BelongsTo<BioPage, $this>
     */
    public function bioPage(): BelongsTo
    {
        return $this->belongsTo(BioPage::class, 'bio_page_id');
    }

    /**
     * Optional tracked short link associated with this block.
     *
     * @return BelongsTo<Link, $this>
     */
    public function link(): BelongsTo
    {
        return $this->belongsTo(Link::class, 'link_id');
    }

    /**
     * Scope query to active blocks currently within their scheduled window.
     *
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeActive(Builder $query): Builder
    {
        return self::applyActiveFilter($query);
    }

    /**
     * Serialize this block into an immutable cached block DTO.
     */
    public function toCachedBioBlock(): CachedBioBlock
    {
        /** @var array<string, mixed> $payload */
        $payload = is_array($this->payload) ? $this->payload : [];

        return new CachedBioBlock(
            id: $this->id,
            uuid: $this->uuid,
            type: $this->type,
            label: $this->label,
            url: $this->url,
            linkSlug: $this->link?->slug,
            payload: $payload,
            sortOrder: $this->sort_order,
            isActive: $this->is_active,
            startsAtTimestamp: $this->starts_at?->getTimestamp(),
            endsAtTimestamp: $this->ends_at?->getTimestamp(),
        );
    }

    protected static function booted(): void
    {
        self::creating(function (self $block): void {
            $uuid = $block->getAttribute('uuid');
            if (! is_string($uuid) || $uuid === '') {
                $block->uuid = (string) Str::uuid();
            }

            if ($block->getAttribute('sort_order') === null) {
                $block->sort_order = 0;
            }

            if ($block->getAttribute('is_active') === null) {
                $block->is_active = true;
            }
        });

        self::saved(function (self $block): void {
            $block->bioPage?->flushCache();
        });

        self::deleted(function (self $block): void {
            $block->bioPage?->flushCache();
        });
    }

    protected static function newFactory(): BioBlockFactory
    {
        return BioBlockFactory::new();
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'bio_page_id' => 'integer',
            'link_id' => 'integer',
            'type' => BlockType::class,
            'payload' => 'array',
            'sort_order' => 'integer',
            'is_active' => 'boolean',
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
        ];
    }
}
