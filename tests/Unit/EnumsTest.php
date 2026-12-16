<?php

declare(strict_types=1);

use Linkxtr\Biopage\Enums\BioPageStatus;
use Linkxtr\Biopage\Enums\BlockType;
use Linkxtr\Biopage\Enums\SocialPlatform;
use Linkxtr\Biopage\Enums\ThemeMode;

covers([
    BioPageStatus::class,
    BlockType::class,
    ThemeMode::class,
    SocialPlatform::class,
]);

test('bio page status enum cases and labels', function (): void {
    expect(BioPageStatus::Published->value)->toBe('published')
        ->and(BioPageStatus::Draft->value)->toBe('draft')
        ->and(BioPageStatus::Archived->value)->toBe('archived')
        ->and(BioPageStatus::Published->label())->toBe('Published')
        ->and(BioPageStatus::Draft->label())->toBe('Draft')
        ->and(BioPageStatus::Archived->label())->toBe('Archived');
});

test('block type enum cases and labels', function (): void {
    expect(BlockType::Link->value)->toBe('link')
        ->and(BlockType::Social->value)->toBe('social')
        ->and(BlockType::Contact->value)->toBe('contact')
        ->and(BlockType::Heading->value)->toBe('heading')
        ->and(BlockType::Text->value)->toBe('text')
        ->and(BlockType::Divider->value)->toBe('divider')
        ->and(BlockType::QrCard->value)->toBe('qr_card')
        ->and(BlockType::Link->label())->toBe('Link Button')
        ->and(BlockType::Social->label())->toBe('Social Profile')
        ->and(BlockType::Contact->label())->toBe('Contact Card')
        ->and(BlockType::Heading->label())->toBe('Section Heading')
        ->and(BlockType::Text->label())->toBe('Text Block')
        ->and(BlockType::Divider->label())->toBe('Divider')
        ->and(BlockType::QrCard->label())->toBe('QR Code Card');
});

test('theme mode enum cases and labels', function (): void {
    expect(ThemeMode::Light->value)->toBe('light')
        ->and(ThemeMode::Dark->value)->toBe('dark')
        ->and(ThemeMode::System->value)->toBe('system')
        ->and(ThemeMode::Light->label())->toBe('Light')
        ->and(ThemeMode::Dark->label())->toBe('Dark')
        ->and(ThemeMode::System->label())->toBe('System');
});

test('social platform enum cases and labels cover all 13 platforms', function (): void {
    $expected = [
        SocialPlatform::Instagram->value => ['instagram', 'Instagram'],
        SocialPlatform::TikTok->value => ['tiktok', 'TikTok'],
        SocialPlatform::YouTube->value => ['youtube', 'YouTube'],
        SocialPlatform::X->value => ['x', 'X'],
        SocialPlatform::LinkedIn->value => ['linkedin', 'LinkedIn'],
        SocialPlatform::GitHub->value => ['github', 'GitHub'],
        SocialPlatform::Facebook->value => ['facebook', 'Facebook'],
        SocialPlatform::Snapchat->value => ['snapchat', 'Snapchat'],
        SocialPlatform::WhatsApp->value => ['whatsapp', 'WhatsApp'],
        SocialPlatform::Telegram->value => ['telegram', 'Telegram'],
        SocialPlatform::Website->value => ['website', 'Website'],
        SocialPlatform::Email->value => ['email', 'Email'],
        SocialPlatform::Phone->value => ['phone', 'Phone'],
    ];

    expect(SocialPlatform::cases())->toHaveCount(13);

    foreach (SocialPlatform::cases() as $platform) {
        expect($platform->value)->toBe($expected[$platform->value][0])
            ->and($platform->label())->toBe($expected[$platform->value][1]);
    }
});
