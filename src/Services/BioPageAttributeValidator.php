<?php

declare(strict_types=1);

namespace Linkxtr\Biopage\Services;

use Linkxtr\Biopage\Enums\BioPageStatus;
use Linkxtr\Biopage\Exceptions\InvalidBioPageException;
use Linkxtr\Biopage\Exceptions\InvalidThemeException;

/**
 * Validates and normalizes bio page attributes before persistence.
 */
final readonly class BioPageAttributeValidator
{
    public function __construct(
        private HandleValidator $handleValidator,
        private ThemeValidator $themeValidator,
        private SafeUrlValidator $urlValidator,
    ) {}

    /**
     * Validate bio page creation or update attributes.
     *
     * @param  array<string, mixed>  $attributes
     * @return array<string, mixed>
     */
    public function validate(array $attributes, bool $requireHandle): array
    {
        if ($requireHandle || array_key_exists('handle', $attributes)) {
            $rawHandle = $attributes['handle'] ?? '';
            $attributes['handle'] = $this->handleValidator->validate(is_string($rawHandle) ? $rawHandle : '');
        }

        if (array_key_exists('theme', $attributes) && $attributes['theme'] !== null) {
            if (! is_array($attributes['theme'])) {
                throw new InvalidThemeException('Theme must be an associative array.');
            }
            $attributes['theme'] = $this->themeValidator->validate($attributes['theme']);
        }

        if (array_key_exists('avatar_url', $attributes) && $attributes['avatar_url'] !== null && $attributes['avatar_url'] !== '') {
            $avatarUrl = $attributes['avatar_url'];
            if (! is_string($avatarUrl) || ! $this->urlValidator->isSafeUrl($avatarUrl, ['http', 'https'])) {
                throw new InvalidBioPageException('Avatar URL must be a valid http or https URL.');
            }
        }

        if (array_key_exists('status', $attributes) && is_string($attributes['status'])) {
            $status = BioPageStatus::tryFrom(strtolower(trim($attributes['status'])));
            if (! $status instanceof BioPageStatus) {
                throw new InvalidBioPageException('Bio page status must be published, draft, or archived.');
            }
            $attributes['status'] = $status;
        }

        return $attributes;
    }
}
