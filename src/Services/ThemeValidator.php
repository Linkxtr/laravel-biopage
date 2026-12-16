<?php

declare(strict_types=1);

namespace Linkxtr\Biopage\Services;

use Linkxtr\Biopage\Enums\ThemeMode;
use Linkxtr\Biopage\Exceptions\InvalidThemeException;

/**
 * Validates and resolves the single-primary-color light/dark theme payload.
 */
final class ThemeValidator
{
    private const string HEX_COLOR_PATTERN = '/^#[0-9a-fA-F]{6}$/';

    /**
     * Resolve default theme settings from configuration.
     *
     * @return array{primary_color: string, mode: string}
     */
    public function resolveDefaults(): array
    {
        $configuredColor = config('laravel-biopage.theme.primary_color', '#ff5600');
        $configuredMode = config('laravel-biopage.theme.mode', ThemeMode::System->value);

        $primaryColor = is_string($configuredColor) && $this->isValidHexColor($configuredColor)
            ? strtolower(trim($configuredColor))
            : '#ff5600';

        $modeEnum = is_string($configuredMode)
            ? ThemeMode::tryFrom(strtolower(trim($configuredMode)))
            : null;

        return [
            'primary_color' => $primaryColor,
            'mode' => ($modeEnum ?? ThemeMode::System)->value,
        ];
    }

    /**
     * Validate a hex primary color string (#RRGGBB).
     */
    public function isValidHexColor(string $color): bool
    {
        return preg_match(self::HEX_COLOR_PATTERN, trim($color)) === 1;
    }

    /**
     * Merge and strictly validate user-supplied theme overrides.
     *
     * @param  array<mixed>  $theme
     * @return array{primary_color: string, mode: string}
     */
    public function validate(array $theme): array
    {
        $defaults = $this->resolveDefaults();

        $allowedKeys = ['primary_color', 'mode'];
        foreach (array_keys($theme) as $key) {
            if (! in_array($key, $allowedKeys, true)) {
                throw new InvalidThemeException("Unsupported theme property: {$key}");
            }
        }

        $primaryColor = $defaults['primary_color'];
        if (array_key_exists('primary_color', $theme)) {
            $rawColor = $theme['primary_color'];
            if (! is_string($rawColor) || ! $this->isValidHexColor($rawColor)) {
                throw new InvalidThemeException('Theme primary_color must be a valid 6-digit hex color (#RRGGBB).');
            }

            $primaryColor = strtolower(trim($rawColor));
        }

        $mode = $defaults['mode'];
        if (array_key_exists('mode', $theme)) {
            $rawMode = $theme['mode'];
            $modeEnum = is_string($rawMode) ? ThemeMode::tryFrom(strtolower(trim($rawMode))) : null;
            if (! $modeEnum instanceof ThemeMode) {
                throw new InvalidThemeException('Theme mode must be one of: light, dark, system.');
            }

            $mode = $modeEnum->value;
        }

        return [
            'primary_color' => $primaryColor,
            'mode' => $mode,
        ];
    }
}
