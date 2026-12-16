<?php

declare(strict_types=1);

namespace Linkxtr\Biopage\Enums;

/**
 * Color appearance modes supported by the default bio page theme.
 */
enum ThemeMode: string
{
    case Light = 'light';
    case Dark = 'dark';
    case System = 'system';

    /**
     * Human-readable label for the theme mode.
     */
    public function label(): string
    {
        return match ($this) {
            self::Light => 'Light',
            self::Dark => 'Dark',
            self::System => 'System',
        };
    }
}
