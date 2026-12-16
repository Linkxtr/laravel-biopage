<?php

declare(strict_types=1);

namespace Linkxtr\Biopage\Services;

use Linkxtr\Biopage\Exceptions\InvalidHandleException;

/**
 * Normalizes and validates bio page handles against format and reserved rules.
 */
final class HandleValidator
{
    private const string FORMAT_PATTERN = '/^[a-z0-9](?:[a-z0-9._-]{0,62}[a-z0-9])?$/';

    /**
     * Normalize a raw handle into canonical lowercase trimmed form.
     */
    public function normalize(string $handle): string
    {
        return strtolower(trim($handle));
    }

    /**
     * Check whether a normalized handle matches length and character constraints.
     */
    public function isValidFormat(string $normalizedHandle): bool
    {
        if (str_contains($normalizedHandle, '..')) {
            return false;
        }

        return preg_match(self::FORMAT_PATTERN, $normalizedHandle) === 1;
    }

    /**
     * Check case-insensitively whether a handle is in the configured reserved list.
     */
    public function isReserved(string $handle): bool
    {
        $normalized = $this->normalize($handle);
        $reserved = config('laravel-biopage.reserved_handles', []);

        if (! is_array($reserved)) {
            return false;
        }

        foreach ($reserved as $item) {
            if (is_string($item) && $this->normalize($item) === $normalized) {
                return true;
            }
        }

        return false;
    }

    /**
     * Normalize, validate, and return a bio page handle or throw on failure.
     */
    public function validate(string $handle): string
    {
        $normalized = $this->normalize($handle);

        if (! $this->isValidFormat($normalized)) {
            throw new InvalidHandleException("Invalid bio page handle format: {$handle}");
        }

        if ($this->isReserved($normalized)) {
            throw new InvalidHandleException("Bio page handle is reserved: {$normalized}");
        }

        return $normalized;
    }
}
