<?php

declare(strict_types=1);

namespace Linkxtr\Biopage\DTOs;

use Carbon\Carbon;
use Linkxtr\Biopage\Enums\BlockType;

/**
 * Immutable cached representation of a single bio page block.
 */
final readonly class CachedBioBlock
{
    /**
     * @param  array<string, mixed>  $payload
     */
    public function __construct(
        public int $id,
        public string $uuid,
        public BlockType $type,
        public ?string $label,
        public ?string $url,
        public ?string $linkSlug,
        public array $payload,
        public int $sortOrder,
        public bool $isActive,
        public ?int $startsAtTimestamp,
        public ?int $endsAtTimestamp,
    ) {}

    /**
     * Determine whether this block is active and within its scheduled window.
     */
    public function isCurrentlyActive(?int $nowTimestamp = null): bool
    {
        if (! $this->isActive) {
            return false;
        }

        $now = $nowTimestamp ?? Carbon::now()
            ->getTimestamp();

        if ($this->startsAtTimestamp !== null && $this->startsAtTimestamp > $now) {
            return false;
        }

        return $this->endsAtTimestamp === null || $this->endsAtTimestamp >= $now;
    }
}
