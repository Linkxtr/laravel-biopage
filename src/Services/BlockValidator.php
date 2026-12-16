<?php

declare(strict_types=1);

namespace Linkxtr\Biopage\Services;

use Carbon\Carbon;
use Carbon\CarbonInterface;
use Linkxtr\Biopage\Enums\BlockType;
use Linkxtr\Biopage\Enums\SocialPlatform;
use Linkxtr\Biopage\Exceptions\InvalidBlockException;

/**
 * Validates bio block attributes, URL safety, scheduling windows, and payloads.
 */
final readonly class BlockValidator
{
    public function __construct(
        private SafeUrlValidator $urlValidator,
        private BlockPayloadValidator $payloadValidator,
    ) {}

    /**
     * Validate and normalize bio block attributes before persistence.
     *
     * @param  array<string, mixed>  $attributes
     * @return array<string, mixed>
     */
    public function validate(array $attributes): array
    {
        $type = $this->resolveBlockType($attributes['type'] ?? null);
        $payload = $this->payloadValidator->validate($type, $attributes['payload'] ?? null);
        $label = $this->validateLabel($type, $attributes['label'] ?? null, $payload);
        $url = $this->validateUrl($type, $attributes['url'] ?? null);
        $this->validateScheduleWindow($attributes['starts_at'] ?? null, $attributes['ends_at'] ?? null);

        $attributes['type'] = $type;
        $attributes['label'] = $label;
        $attributes['url'] = $url;
        $attributes['payload'] = $payload;

        return $attributes;
    }

    private function resolveBlockType(mixed $rawType): BlockType
    {
        if ($rawType instanceof BlockType) {
            return $rawType;
        }

        $type = is_string($rawType) ? BlockType::tryFrom(strtolower(trim($rawType))) : null;
        if (! $type instanceof BlockType) {
            throw new InvalidBlockException('Invalid or missing bio block type.');
        }

        return $type;
    }

    /**
     * @param  array<string, mixed>|null  $payload
     */
    private function validateLabel(BlockType $type, mixed $rawLabel, ?array $payload): ?string
    {
        if ($type === BlockType::Divider) {
            return null;
        }

        $label = is_string($rawLabel) && trim($rawLabel) !== '' ? trim($rawLabel) : null;

        if ($label === null && $type === BlockType::Social && is_string($payload['platform'] ?? null)) {
            $label = SocialPlatform::from($payload['platform'])->label();
        }

        if (in_array($type, [BlockType::Link, BlockType::Heading], true) && $label === null) {
            throw new InvalidBlockException("Block type '{$type->value}' requires a non-empty label.");
        }

        if ($label !== null && mb_strlen($label) > 255) {
            throw new InvalidBlockException('Block label cannot exceed 255 characters.');
        }

        return $label;
    }

    private function validateUrl(BlockType $type, mixed $rawUrl): ?string
    {
        $requiresUrl = in_array($type, [BlockType::Link, BlockType::Social], true);

        if (! $requiresUrl) {
            if ($rawUrl !== null && $rawUrl !== '') {
                throw new InvalidBlockException("Block type '{$type->value}' cannot specify a URL.");
            }

            return null;
        }

        if (! is_string($rawUrl)) {
            throw new InvalidBlockException("Block type '{$type->value}' requires a valid URL.");
        }

        $allowedSchemes = $type === BlockType::Link
            ? ['http', 'https', 'mailto', 'tel', 'sms']
            : ['http', 'https', 'mailto', 'tel'];

        $trimmed = trim($rawUrl);
        if (! $this->urlValidator->isSafeUrl($trimmed, $allowedSchemes)) {
            throw new InvalidBlockException('Block URL must use a safe allowed scheme.');
        }

        return $trimmed;
    }

    private function validateScheduleWindow(mixed $startsAt, mixed $endsAt): void
    {
        $start = $startsAt instanceof CarbonInterface
            ? $startsAt
            : (is_string($startsAt) ? Carbon::parse($startsAt) : null);

        $end = $endsAt instanceof CarbonInterface
            ? $endsAt
            : (is_string($endsAt) ? Carbon::parse($endsAt) : null);

        if ($start instanceof CarbonInterface && $end instanceof CarbonInterface && $end->lt($start)) {
            throw new InvalidBlockException('Block ends_at cannot be earlier than starts_at.');
        }
    }
}
