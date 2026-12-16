<?php

declare(strict_types=1);

namespace Linkxtr\Biopage\Enums;

/**
 * Publication lifecycle states for a bio page.
 */
enum BioPageStatus: string
{
    case Published = 'published';
    case Draft = 'draft';
    case Archived = 'archived';

    /**
     * Human-readable label for display in admin interfaces.
     */
    public function label(): string
    {
        return match ($this) {
            self::Published => 'Published',
            self::Draft => 'Draft',
            self::Archived => 'Archived',
        };
    }
}
