<?php

declare(strict_types=1);

namespace Linkxtr\Biopage\Enums;

/**
 * Supported social and communication platforms with bundled inline SVG icons.
 */
enum SocialPlatform: string
{
    case Instagram = 'instagram';
    case TikTok = 'tiktok';
    case YouTube = 'youtube';
    case X = 'x';
    case LinkedIn = 'linkedin';
    case GitHub = 'github';
    case Facebook = 'facebook';
    case Snapchat = 'snapchat';
    case WhatsApp = 'whatsapp';
    case Telegram = 'telegram';
    case Website = 'website';
    case Email = 'email';
    case Phone = 'phone';

    /**
     * Human-readable platform display name.
     */
    public function label(): string
    {
        return match ($this) {
            self::Instagram => 'Instagram',
            self::TikTok => 'TikTok',
            self::YouTube => 'YouTube',
            self::X => 'X',
            self::LinkedIn => 'LinkedIn',
            self::GitHub => 'GitHub',
            self::Facebook => 'Facebook',
            self::Snapchat => 'Snapchat',
            self::WhatsApp => 'WhatsApp',
            self::Telegram => 'Telegram',
            self::Website => 'Website',
            self::Email => 'Email',
            self::Phone => 'Phone',
        };
    }
}
