<?php

declare(strict_types=1);

namespace Linkxtr\Biopage\Services;

use Linkxtr\Biopage\Enums\BlockType;
use Linkxtr\Biopage\Enums\SocialPlatform;
use Linkxtr\Biopage\Exceptions\InvalidBlockException;

/**
 * Validates and normalizes block-type-specific JSON payloads.
 */
final readonly class BlockPayloadValidator
{
    public function __construct(
        private SafeUrlValidator $urlValidator,
    ) {}

    /**
     * Validate and normalize payload attributes for the specified block type.
     *
     * @return array<string, mixed>|null
     */
    public function validate(BlockType $type, mixed $payload): ?array
    {
        return match ($type) {
            BlockType::Link, BlockType::Heading => $this->validateOptionalSubtitlePayload($payload),
            BlockType::Social => $this->validateSocialPayload($payload),
            BlockType::Contact => $this->validateContactPayload($payload),
            BlockType::Text => $this->validateTextPayload($payload),
            BlockType::Divider => $this->validateEmptyPayload($payload),
            BlockType::QrCard => $this->validateQrCardPayload($payload),
        };
    }

    /**
     * @return array{subtitle?: string}|null
     */
    private function validateOptionalSubtitlePayload(mixed $payload): ?array
    {
        if ($payload === null || $payload === []) {
            return null;
        }

        $map = $this->assertArrayPayload($payload, ['subtitle']);
        if (! isset($map['subtitle']) || ! is_string($map['subtitle']) || trim($map['subtitle']) === '') {
            throw new InvalidBlockException('Optional subtitle must be a non-empty string.');
        }

        return ['subtitle' => trim($map['subtitle'])];
    }

    /**
     * @return array{platform: string}
     */
    private function validateSocialPayload(mixed $payload): array
    {
        $map = $this->assertArrayPayload($payload, ['platform']);
        $rawPlatform = $map['platform'] ?? null;
        $platform = is_string($rawPlatform) ? SocialPlatform::tryFrom(strtolower(trim($rawPlatform))) : null;

        if (! $platform instanceof SocialPlatform) {
            throw new InvalidBlockException('Social block requires a valid SocialPlatform in payload.platform.');
        }

        return ['platform' => $platform->value];
    }

    /**
     * @return array<string, string>
     */
    private function validateContactPayload(mixed $payload): array
    {
        /** @var list<'email'|'phone'|'whatsapp'|'website'|'location'> $allowed */
        $allowed = ['email', 'phone', 'whatsapp', 'website', 'location'];
        $map = $this->assertArrayPayload($payload, $allowed);
        $normalized = [];

        foreach ($allowed as $field) {
            if (! array_key_exists($field, $map) || $map[$field] === null) {
                continue;
            }

            $value = $map[$field];
            if (! is_string($value) || trim($value) === '') {
                throw new InvalidBlockException("Contact payload field '{$field}' must be a non-empty string.");
            }

            $trimmed = trim($value);
            $this->assertValidContactField($field, $trimmed);
            $normalized[$field] = $trimmed;
        }

        if ($normalized === []) {
            throw new InvalidBlockException('Contact block payload must specify at least one contact field.');
        }

        return $normalized;
    }

    /**
     * @return array{body: string}
     */
    private function validateTextPayload(mixed $payload): array
    {
        $map = $this->assertArrayPayload($payload, ['body']);
        $body = $map['body'] ?? null;

        if (! is_string($body) || trim($body) === '') {
            throw new InvalidBlockException('Text block requires a non-empty string in payload.body.');
        }

        return ['body' => trim($body)];
    }

    private function validateEmptyPayload(mixed $payload): null
    {
        if ($payload !== null && $payload !== []) {
            throw new InvalidBlockException('Divider block cannot contain payload data.');
        }

        return null;
    }

    /**
     * @return array<string, int|string>|null
     */
    private function validateQrCardPayload(mixed $payload): ?array
    {
        if ($payload === null) {
            return null;
        }

        $map = $this->assertArrayPayload($payload, ['caption', 'size']);
        $normalized = [];

        if (array_key_exists('caption', $map) && $map['caption'] !== null) {
            if (! is_string($map['caption']) || trim($map['caption']) === '') {
                throw new InvalidBlockException('QR card caption must be a non-empty string.');
            }
            $normalized['caption'] = trim($map['caption']);
        }

        if (array_key_exists('size', $map) && $map['size'] !== null) {
            if (! is_int($map['size']) || $map['size'] < 120 || $map['size'] > 1024) {
                throw new InvalidBlockException('QR card size must be an integer between 120 and 1024.');
            }
            $normalized['size'] = $map['size'];
        }

        return $normalized === [] ? null : $normalized;
    }

    /**
     * @param  list<string>  $allowedKeys
     * @return array<string, mixed>
     */
    private function assertArrayPayload(mixed $payload, array $allowedKeys): array
    {
        if (! is_array($payload)) {
            throw new InvalidBlockException('Block payload must be an associative array.');
        }

        /** @var array<string, mixed> $validated */
        $validated = [];
        foreach ($payload as $key => $value) {
            if (! is_string($key) || ! in_array($key, $allowedKeys, true)) {
                $keyLabel = is_string($key) ? $key : get_debug_type($key);
                throw new InvalidBlockException('Unsupported payload key: '.$keyLabel);
            }
            $validated[$key] = $value;
        }

        return $validated;
    }

    /**
     * @param  'email'|'phone'|'whatsapp'|'website'|'location'  $field
     */
    private function assertValidContactField(string $field, string $value): void
    {
        $valid = match ($field) {
            'email' => filter_var($value, FILTER_VALIDATE_EMAIL) !== false,
            'phone' => $this->urlValidator->isValidPhoneNumber($value),
            'whatsapp' => $this->urlValidator->isValidPhoneNumber($value) || $this->urlValidator->isSafeUrl($value, ['https']),
            'website' => $this->urlValidator->isSafeUrl($value, ['http', 'https']),
            'location' => mb_strlen($value) <= 255,
        };

        if (! $valid) {
            throw new InvalidBlockException("Invalid contact value for '{$field}'.");
        }
    }
}
