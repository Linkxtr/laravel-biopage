<?php

declare(strict_types=1);

namespace Linkxtr\Biopage\Services;

/**
 * Validates URLs and communication targets to block XSS schemes such as javascript: or data:.
 */
final class SafeUrlValidator
{
    /**
     * Determine whether a URL uses an allowed scheme and valid structure.
     *
     * @param  list<string>  $allowedSchemes
     */
    public function isSafeUrl(string $url, array $allowedSchemes = ['http', 'https']): bool
    {
        if (preg_match('/[\x00-\x1F\x7F]/', $url) === 1) {
            return false;
        }

        $trimmed = trim($url);
        $scheme = $this->extractScheme($trimmed);

        if ($scheme === null || ! in_array($scheme, $allowedSchemes, true)) {
            return false;
        }

        return match ($scheme) {
            'http', 'https' => filter_var($trimmed, FILTER_VALIDATE_URL) !== false,
            'mailto' => $this->isValidMailto($trimmed),
            'tel', 'sms' => $this->isValidPhoneUri($trimmed, $scheme),
            default => false,
        };
    }

    /**
     * Extract lowercase scheme from a URL string, or null when missing.
     */
    public function extractScheme(string $url): ?string
    {
        $scheme = parse_url(trim($url), PHP_URL_SCHEME);

        return is_string($scheme) ? strtolower($scheme) : null;
    }

    /**
     * Validate a standalone phone number string (for contact/tel/whatsapp payloads).
     */
    public function isValidPhoneNumber(string $phone): bool
    {
        if (preg_match('/^[+0-9(). -]+\z/', $phone) !== 1) {
            return false;
        }

        $digits = preg_replace('/\D/', '', $phone);

        return is_string($digits) && strlen($digits) >= 5 && strlen($digits) <= 20;
    }

    private function isValidMailto(string $url): bool
    {
        $target = substr($url, strlen('mailto:'));
        $email = explode('?', $target)[0];

        return filter_var($email, FILTER_VALIDATE_EMAIL) !== false;
    }

    private function isValidPhoneUri(string $url, string $scheme): bool
    {
        $target = substr($url, strlen($scheme) + 1);
        $phone = explode('?', $target)[0];

        return $this->isValidPhoneNumber($phone);
    }
}
