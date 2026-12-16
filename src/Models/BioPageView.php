<?php

declare(strict_types=1);

namespace Linkxtr\Biopage\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Linkxtr\Biopage\Database\Factories\BioPageViewFactory;
use Linkxtr\Biopage\Models\Concerns\HasTenantScope;
use Linkxtr\Links\Enums\DeviceType;
use Linkxtr\Links\Models\LinkCampaign;

/**
 * @property int $id
 * @property int $bio_page_id
 * @property int|null $campaign_id
 * @property string|null $tenant_id
 * @property string $ip_hash
 * @property string|null $country_code
 * @property string|null $city
 * @property DeviceType $device_type
 * @property string|null $os
 * @property string|null $browser
 * @property string|null $referrer_domain
 * @property string|null $referrer_url
 * @property bool $is_robot
 * @property bool $is_qr_scan
 * @property CarbonInterface $created_at
 * @property-read BioPage $bioPage
 * @property-read LinkCampaign|null $campaign
 *
 * @method static Builder<static> forTenant(?string $tenantId)
 */
final class BioPageView extends Model
{
    /** @use HasFactory<BioPageViewFactory> */
    use HasFactory;

    use HasTenantScope;

    /**
     * @var bool
     */
    public $timestamps = false;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'bio_page_id',
        'campaign_id',
        'tenant_id',
        'ip_hash',
        'country_code',
        'city',
        'device_type',
        'os',
        'browser',
        'referrer_domain',
        'referrer_url',
        'is_robot',
        'is_qr_scan',
        'created_at',
    ];

    /**
     * Resolve the configured table name for bio page views.
     */
    public function getTable(): string
    {
        /** @var string $table */
        $table = config('laravel-biopage.table_names.bio_page_views', 'bio_page_views');

        return $table;
    }

    /**
     * Bio page associated with this view record.
     *
     * @return BelongsTo<BioPage, $this>
     */
    public function bioPage(): BelongsTo
    {
        return $this->belongsTo(BioPage::class, 'bio_page_id');
    }

    /**
     * Optional campaign associated with this view record.
     *
     * @return BelongsTo<LinkCampaign, $this>
     */
    public function campaign(): BelongsTo
    {
        return $this->belongsTo(LinkCampaign::class, 'campaign_id');
    }

    protected static function newFactory(): BioPageViewFactory
    {
        return BioPageViewFactory::new();
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'bio_page_id' => 'integer',
            'campaign_id' => 'integer',
            'device_type' => DeviceType::class,
            'is_robot' => 'boolean',
            'is_qr_scan' => 'boolean',
            'created_at' => 'datetime',
        ];
    }
}
