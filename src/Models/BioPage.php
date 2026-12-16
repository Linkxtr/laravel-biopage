<?php

declare(strict_types=1);

namespace Linkxtr\Biopage\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;
use Linkxtr\Biopage\Contracts\BioPageCacheContract;
use Linkxtr\Biopage\Database\Factories\BioPageFactory;
use Linkxtr\Biopage\DTOs\CachedBioPage;
use Linkxtr\Biopage\Enums\BioPageStatus;
use Linkxtr\Biopage\Models\Concerns\HasOwnerRelation;
use Linkxtr\Biopage\Models\Concerns\HasTenantScope;
use Linkxtr\Biopage\Services\BioPageCacheSerializer;
use Linkxtr\Links\Models\LinkCampaign;
use Linkxtr\Links\Models\LinkPixel;

/**
 * @property int $id
 * @property string $uuid
 * @property string|null $tenant_id
 * @property string|null $owner_type
 * @property string|null $owner_id
 * @property int|null $campaign_id
 * @property string $handle
 * @property string $display_name
 * @property string|null $bio
 * @property string|null $avatar_url
 * @property string|null $seo_title
 * @property string|null $seo_description
 * @property array{primary_color?: string, mode?: string}|null $theme
 * @property array<string, mixed>|null $qr_options
 * @property BioPageStatus $status
 * @property int $views_count
 * @property int|null $created_by
 * @property CarbonInterface|null $created_at
 * @property CarbonInterface|null $updated_at
 * @property CarbonInterface|null $deleted_at
 * @property-read LinkCampaign|null $campaign
 * @property-read Collection<int, BioBlock> $blocks
 * @property-read Collection<int, LinkPixel> $pixels
 * @property-read Collection<int, BioPageView> $views
 *
 * @method static Builder<static> published()
 * @method static Builder<static> forTenant(?string $tenantId)
 */
final class BioPage extends Model
{
    /** @use HasFactory<BioPageFactory> */
    use HasFactory;

    use HasOwnerRelation;
    use HasTenantScope;
    use SoftDeletes;

    /** @var list<string> */
    protected $fillable = [
        'uuid', 'tenant_id', 'owner_type', 'owner_id', 'campaign_id',
        'handle', 'display_name', 'bio', 'avatar_url', 'seo_title',
        'seo_description', 'theme', 'qr_options', 'status', 'views_count', 'created_by',
    ];

    public function getTable(): string
    {
        /** @var string $table */
        $table = config('laravel-biopage.table_names.bio_pages', 'bio_pages');

        return $table;
    }

    /** @return BelongsTo<LinkCampaign, $this> */
    public function campaign(): BelongsTo
    {
        return $this->belongsTo(LinkCampaign::class, 'campaign_id');
    }

    /** @return HasMany<BioBlock, $this> */
    public function blocks(): HasMany
    {
        /** @var HasMany<BioBlock, $this> $relation */
        $relation = $this->hasMany(BioBlock::class, 'bio_page_id')->orderBy('sort_order')->orderBy('id');

        return $relation;
    }

    /** @return BelongsToMany<LinkPixel, $this, BioPagePixel> */
    public function pixels(): BelongsToMany
    {
        /** @var string $pivotTable */
        $pivotTable = config('laravel-biopage.table_names.bio_page_pixel', 'bio_page_pixel');

        return $this->belongsToMany(LinkPixel::class, $pivotTable, 'bio_page_id', 'link_pixel_id')
            ->using(BioPagePixel::class)
            ->withTimestamps();
    }

    /** @return HasMany<BioPageView, $this> */
    public function views(): HasMany
    {
        return $this->hasMany(BioPageView::class, 'bio_page_id');
    }

    /**
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopePublished(Builder $query): Builder
    {
        return $query->where('status', BioPageStatus::Published->value);
    }

    public function toCachedBioPage(): CachedBioPage
    {
        return app(BioPageCacheSerializer::class)->serialize($this);
    }

    /**
     * Invalidate all cached keys associated with this bio page.
     */
    public function flushCache(): void
    {
        /** @var BioPageCacheContract $cache */
        $cache = app(BioPageCacheContract::class);
        $tenantId = $this->resolveTenantId();
        $handles = [$this->handle];

        $originalHandle = $this->getOriginal('handle');
        if (is_string($originalHandle) && $originalHandle !== '') {
            $handles[] = $originalHandle;
        }

        foreach (array_unique($handles) as $handle) {
            $cache->forget($handle);
            if ($tenantId !== null) {
                $cache->forget($tenantId.':'.$handle);
            }
        }
    }

    protected static function booted(): void
    {
        self::creating(function (self $page): void {
            $uuid = $page->getAttribute('uuid');
            if (! is_string($uuid) || $uuid === '') {
                $page->uuid = (string) Str::uuid();
            }
            if ($page->getAttribute('status') === null) {
                $page->status = BioPageStatus::Published;
            }
            if ($page->getAttribute('views_count') === null) {
                $page->views_count = 0;
            }
        });

        self::saving(function (self $page): void {
            $page->handle = strtolower(trim($page->handle));
        });

        self::saved(fn (self $page) => $page->flushCache());
        self::deleted(fn (self $page) => $page->flushCache());
    }

    protected static function newFactory(): BioPageFactory
    {
        return BioPageFactory::new();
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'campaign_id' => 'integer',
            'theme' => 'array',
            'qr_options' => 'array',
            'status' => BioPageStatus::class,
            'views_count' => 'integer',
            'created_by' => 'integer',
        ];
    }
}
