<?php

declare(strict_types=1);

namespace Linkxtr\Biopage\DTOs;

use Linkxtr\Biopage\Enums\BioPageStatus;
use Linkxtr\Links\DTOs\PixelPayload;

/**
 * Immutable cached representation of a bio page with blocks and retargeting pixels.
 */
final readonly class CachedBioPage
{
    /**
     * @param  array{primary_color: string, mode: string}  $theme
     * @param  array<string, mixed>|null  $qrOptions
     * @param  list<CachedBioBlock>  $blocks
     * @param  list<PixelPayload>  $pixels
     */
    public function __construct(
        public int $id,
        public string $uuid,
        public string $handle,
        public string $displayName,
        public ?string $bio,
        public ?string $avatarUrl,
        public ?string $seoTitle,
        public ?string $seoDescription,
        public array $theme,
        public ?array $qrOptions,
        public string $status,
        public ?int $campaignId,
        public ?string $tenantId,
        public array $blocks = [],
        public array $pixels = [],
    ) {}

    /**
     * Determine whether the bio page is publicly published.
     */
    public function isPublished(): bool
    {
        return $this->status === BioPageStatus::Published->value;
    }

    /**
     * Determine whether the bio page has been archived.
     */
    public function isArchived(): bool
    {
        return $this->status === BioPageStatus::Archived->value;
    }

    /**
     * Filter blocks that are currently active and within their scheduled window.
     *
     * @return list<CachedBioBlock>
     */
    public function activeBlocks(?int $nowTimestamp = null): array
    {
        return array_values(array_filter(
            $this->blocks,
            static fn (CachedBioBlock $block): bool => $block->isCurrentlyActive($nowTimestamp),
        ));
    }

    /**
     * Determine whether any active retargeting pixels are attached.
     */
    public function hasPixels(): bool
    {
        return $this->pixels !== [];
    }
}
