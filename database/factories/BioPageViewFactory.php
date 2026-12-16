<?php

declare(strict_types=1);

namespace Linkxtr\Biopage\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Linkxtr\Biopage\Models\BioPage;
use Linkxtr\Biopage\Models\BioPageView;
use Linkxtr\Links\Enums\DeviceType;

/**
 * @extends Factory<BioPageView>
 */
final class BioPageViewFactory extends Factory
{
    protected $model = BioPageView::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'bio_page_id' => BioPage::factory(),
            'campaign_id' => null,
            'tenant_id' => null,
            'ip_hash' => hash('sha256', fake()->ipv4()),
            'country_code' => 'US',
            'city' => 'New York',
            'device_type' => DeviceType::Desktop,
            'os' => 'macOS',
            'browser' => 'Chrome',
            'referrer_domain' => null,
            'referrer_url' => null,
            'is_robot' => false,
            'is_qr_scan' => false,
            'created_at' => now(),
        ];
    }
}
