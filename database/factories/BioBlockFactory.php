<?php

declare(strict_types=1);

namespace Linkxtr\Biopage\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;
use Linkxtr\Biopage\Enums\BlockType;
use Linkxtr\Biopage\Models\BioBlock;
use Linkxtr\Biopage\Models\BioPage;

/**
 * @extends Factory<BioBlock>
 */
final class BioBlockFactory extends Factory
{
    protected $model = BioBlock::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'uuid' => (string) Str::uuid(),
            'bio_page_id' => BioPage::factory(),
            'link_id' => null,
            'type' => BlockType::Link,
            'label' => 'Visit Website',
            'url' => 'https://example.com/'.Str::lower(Str::random(5)),
            'payload' => null,
            'sort_order' => 0,
            'is_active' => true,
            'starts_at' => null,
            'ends_at' => null,
        ];
    }

    /**
     * Mark the block as inactive.
     */
    public function inactive(): static
    {
        return $this->state(fn (array $attributes): array => [
            'is_active' => false,
        ]);
    }

    /**
     * Configure a social profile block.
     */
    public function social(string $platform = 'instagram', string $url = 'https://instagram.com/linkxtr'): static
    {
        return $this->state(fn (array $attributes): array => [
            'type' => BlockType::Social,
            'label' => ucfirst($platform),
            'url' => $url,
            'payload' => ['platform' => $platform],
        ]);
    }
}
