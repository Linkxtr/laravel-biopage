<?php

declare(strict_types=1);

namespace Linkxtr\Biopage\Services;

use Illuminate\Support\Facades\Config;
use Linkxtr\Biopage\DTOs\CachedBioBlock;
use Linkxtr\Biopage\DTOs\CachedBioPage;
use Linkxtr\Biopage\Enums\BlockType;
use Linkxtr\Biopage\Enums\SocialPlatform;
use Linkxtr\Links\Facades\Links;
use Linkxtr\Links\Services\PixelScriptRenderer;

/**
 * Prepares sanitized, theme-resolved view data for the public bio page template.
 */
final readonly class BioPageViewModelBuilder
{
    public function __construct(
        private SocialIconRenderer $iconRenderer,
        private BioPageQrGenerator $qrGenerator,
        private BioPageUrlBuilder $urlBuilder,
        private PixelScriptRenderer $pixelRenderer,
    ) {}

    /**
     * Build the full template view model for a cached published bio page.
     *
     * @return array<string, mixed>
     */
    public function build(CachedBioPage $page, ?int $nowTimestamp = null): array
    {
        $allowCustom = Config::boolean('laravel-biopage.pixels.allow_custom_scripts', false);
        $blocks = array_map(
            fn (CachedBioBlock $block): array => $this->presentBlock($page, $block),
            $page->activeBlocks($nowTimestamp),
        );

        return [
            'page' => $page,
            'blocks' => $blocks,
            'primaryColor' => $page->theme['primary_color'],
            'themeMode' => $page->theme['mode'],
            'seoTitle' => $page->seoTitle ?? "{$page->displayName} (@{$page->handle})",
            'seoDescription' => $page->seoDescription ?? $page->bio ?? '',
            'canonicalUrl' => $this->urlBuilder->publicUrl($page->handle),
            'pixelsHtml' => $this->pixelRenderer->renderAll($page->pixels, $allowCustom),
            'initials' => $this->buildInitials($page->displayName, $page->handle),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function presentBlock(CachedBioPage $page, CachedBioBlock $block): array
    {
        return match ($block->type) {
            BlockType::Link => [
                'type' => BlockType::Link->value,
                'label' => $block->label ?? '',
                'href' => $block->linkSlug !== null ? Links::shortUrl($block->linkSlug) : ($block->url ?? '#'),
                'subtitle' => is_string($block->payload['subtitle'] ?? null) ? $block->payload['subtitle'] : null,
            ],
            BlockType::Social => $this->presentSocialBlock($block),
            BlockType::Contact => [
                'type' => BlockType::Contact->value,
                'label' => $block->label,
                'items' => $this->buildContactItems($block->payload),
            ],
            BlockType::Heading => [
                'type' => BlockType::Heading->value,
                'label' => $block->label ?? '',
                'subtitle' => is_string($block->payload['subtitle'] ?? null) ? $block->payload['subtitle'] : null,
            ],
            BlockType::Text => [
                'type' => BlockType::Text->value,
                'label' => $block->label,
                'body' => is_string($block->payload['body'] ?? null) ? $block->payload['body'] : '',
            ],
            BlockType::Divider => ['type' => BlockType::Divider->value],
            BlockType::QrCard => $this->presentQrCardBlock($page, $block),
        };
    }

    /**
     * @return array<string, mixed>
     */
    private function presentSocialBlock(CachedBioBlock $block): array
    {
        $rawPlatform = is_string($block->payload['platform'] ?? null) ? $block->payload['platform'] : 'website';
        $platform = SocialPlatform::tryFrom($rawPlatform) ?? SocialPlatform::Website;

        return [
            'type' => BlockType::Social->value,
            'label' => $block->label ?? $platform->label(),
            'href' => $block->url ?? '#',
            'platform' => $platform->value,
            'iconSvg' => $this->iconRenderer->render($platform),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function presentQrCardBlock(CachedBioPage $page, CachedBioBlock $block): array
    {
        $overrideSize = is_int($block->payload['size'] ?? null) ? $block->payload['size'] : null;
        $qrUrl = $this->urlBuilder->publicUrl($page->handle, qr: true);

        return [
            'type' => BlockType::QrCard->value,
            'label' => $block->label ?? 'Scan QR Code',
            'caption' => is_string($block->payload['caption'] ?? null) ? $block->payload['caption'] : null,
            'qrSvg' => $this->qrGenerator->svg($qrUrl, $page->qrOptions, $overrideSize),
            'qrUrl' => $qrUrl,
        ];
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return list<array{kind: string, label: string, display: string, href: ?string, iconSvg: string}>
     */
    private function buildContactItems(array $payload): array
    {
        $items = [];

        if (is_string($payload['email'] ?? null)) {
            $email = $payload['email'];
            $items[] = ['kind' => 'email', 'label' => 'Email', 'display' => $email, 'href' => 'mailto:'.$email, 'iconSvg' => $this->iconRenderer->render(SocialPlatform::Email)];
        }

        if (is_string($payload['phone'] ?? null)) {
            $phone = $payload['phone'];
            $items[] = ['kind' => 'phone', 'label' => 'Phone', 'display' => $phone, 'href' => 'tel:'.preg_replace('/\s+/', '', $phone), 'iconSvg' => $this->iconRenderer->render(SocialPlatform::Phone)];
        }

        if (is_string($payload['whatsapp'] ?? null)) {
            $wa = $payload['whatsapp'];
            $href = str_starts_with($wa, 'https://') ? $wa : 'https://wa.me/'.preg_replace('/\D/', '', $wa);
            $items[] = ['kind' => 'whatsapp', 'label' => 'WhatsApp', 'display' => $wa, 'href' => $href, 'iconSvg' => $this->iconRenderer->render(SocialPlatform::WhatsApp)];
        }

        if (is_string($payload['website'] ?? null)) {
            $site = $payload['website'];
            $items[] = ['kind' => 'website', 'label' => 'Website', 'display' => $site, 'href' => $site, 'iconSvg' => $this->iconRenderer->render(SocialPlatform::Website)];
        }

        if (is_string($payload['location'] ?? null)) {
            $items[] = ['kind' => 'location', 'label' => 'Location', 'display' => $payload['location'], 'href' => null, 'iconSvg' => $this->iconRenderer->locationPin()];
        }

        return $items;
    }

    private function buildInitials(string $displayName, string $handle): string
    {
        $trimmed = trim($displayName);
        $source = $trimmed !== '' ? $trimmed : $handle;

        return strtoupper(mb_substr($source, 0, 2));
    }
}
