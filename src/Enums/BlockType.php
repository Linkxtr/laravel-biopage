<?php

declare(strict_types=1);

namespace Linkxtr\Biopage\Enums;

/**
 * Supported content block types rendered on a bio page.
 */
enum BlockType: string
{
    case Link = 'link';
    case Social = 'social';
    case Contact = 'contact';
    case Heading = 'heading';
    case Text = 'text';
    case Divider = 'divider';
    case QrCard = 'qr_card';

    /**
     * Human-readable label for the block type.
     */
    public function label(): string
    {
        return match ($this) {
            self::Link => 'Link Button',
            self::Social => 'Social Profile',
            self::Contact => 'Contact Card',
            self::Heading => 'Section Heading',
            self::Text => 'Text Block',
            self::Divider => 'Divider',
            self::QrCard => 'QR Code Card',
        };
    }
}
