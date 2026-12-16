<?php

declare(strict_types=1);

namespace Linkxtr\Biopage\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;
use Linkxtr\Biopage\Enums\BioPageStatus;
use Linkxtr\Biopage\Models\BioPage;
use Linkxtr\Links\Models\LinkCampaign;

/**
 * @extends Factory<BioPage>
 */
final class BioPageFactory extends Factory
{
    protected $model = BioPage::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'uuid' => (string) Str::uuid(),
            'tenant_id' => null,
            'campaign_id' => null,
            'handle' => 'user-'.Str::lower(Str::random(6)),
            'display_name' => 'Creator '.Str::upper(Str::random(4)),
            'bio' => 'Digital creator and builder.',
            'avatar_url' => null,
            'seo_title' => null,
            'seo_description' => null,
            'theme' => null,
            'qr_options' => null,
            'status' => BioPageStatus::Published,
            'views_count' => 0,
            'created_by' => null,
        ];
    }

    /**
     * Mark the bio page as a draft.
     */
    public function draft(): static
    {
        return $this->state(fn (array $attributes): array => [
            'status' => BioPageStatus::Draft,
        ]);
    }

    /**
     * Mark the bio page as archived.
     */
    public function archived(): static
    {
        return $this->state(fn (array $attributes): array => [
            'status' => BioPageStatus::Archived,
        ]);
    }

    /**
     * Associate the bio page with a campaign.
     */
    public function forCampaign(?LinkCampaign $campaign = null): static
    {
        return $this->state(fn (array $attributes): array => [
            'campaign_id' => $campaign instanceof LinkCampaign ? $campaign->id : LinkCampaign::factory(),
        ]);
    }
}
