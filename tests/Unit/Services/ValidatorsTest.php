<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Config;
use Linkxtr\Biopage\Enums\BioPageStatus;
use Linkxtr\Biopage\Enums\BlockType;
use Linkxtr\Biopage\Exceptions\InvalidBioPageException;
use Linkxtr\Biopage\Exceptions\InvalidBlockException;
use Linkxtr\Biopage\Exceptions\InvalidHandleException;
use Linkxtr\Biopage\Exceptions\InvalidThemeException;
use Linkxtr\Biopage\Services\BioPageAttributeValidator;
use Linkxtr\Biopage\Services\BlockPayloadValidator;
use Linkxtr\Biopage\Services\BlockValidator;
use Linkxtr\Biopage\Services\HandleValidator;
use Linkxtr\Biopage\Services\SafeUrlValidator;
use Linkxtr\Biopage\Services\ThemeValidator;

covers([
    HandleValidator::class,
    ThemeValidator::class,
    SafeUrlValidator::class,
    BlockPayloadValidator::class,
    BlockValidator::class,
    BioPageAttributeValidator::class,
]);

test('handle validator normalizes, validates format, and blocks reserved handles case-insensitively', function (): void {
    $validator = app(HandleValidator::class);

    expect($validator->normalize('  Khaled.Sadek  '))->toBe('khaled.sadek')
        ->and($validator->validate('  Khaled_Sadek-1.0  '))->toBe('khaled_sadek-1.0')
        ->and($validator->validate('x'))->toBe('x')
        ->and($validator->validate(str_repeat('a', 64)))->toBe(str_repeat('a', 64))
        ->and($validator->isReserved('ADMIN'))->toBeTrue()
        ->and($validator->isReserved('Favicon.ICO'))->toBeTrue()
        ->and($validator->isReserved('valid-user'))->toBeFalse();

    expect(fn (): string => $validator->validate(''))->toThrow(InvalidHandleException::class)
        ->and(fn (): string => $validator->validate('bad..dots'))->toThrow(InvalidHandleException::class)
        ->and(fn (): string => $validator->validate('.leadingdot'))->toThrow(InvalidHandleException::class)
        ->and(fn (): string => $validator->validate('trailingdot.'))->toThrow(InvalidHandleException::class)
        ->and(fn (): string => $validator->validate('has space'))->toThrow(InvalidHandleException::class)
        ->and(fn (): string => $validator->validate(str_repeat('a', 65)))->toThrow(InvalidHandleException::class)
        ->and(fn (): string => $validator->validate('AdMiN'))->toThrow(InvalidHandleException::class, 'reserved');

    Config::set('laravel-biopage.reserved_handles', 'not-an-array');
    expect($validator->isReserved('admin'))->toBeFalse()
        ->and($validator->validate('admin'))->toBe('admin');
});

test('theme validator resolves defaults and rejects invalid colors, modes, or unknown keys', function (): void {
    $validator = app(ThemeValidator::class);

    expect($validator->resolveDefaults())->toBe(['primary_color' => '#ff5600', 'mode' => 'system'])
        ->and($validator->validate(['primary_color' => ' #10B981 ', 'mode' => '  DARK  ']))
        ->toBe(['primary_color' => '#10b981', 'mode' => 'dark'])
        ->and($validator->validate([]))->toBe(['primary_color' => '#ff5600', 'mode' => 'system']);

    Config::set('laravel-biopage.theme.primary_color', ' #ABCDEF ');
    Config::set('laravel-biopage.theme.mode', '  LIGHT  ');
    expect($validator->resolveDefaults())->toBe(['primary_color' => '#abcdef', 'mode' => 'light']);

    Config::set('laravel-biopage.theme.primary_color', 'not-hex');
    Config::set('laravel-biopage.theme.mode', 'invalid-mode');
    expect($validator->resolveDefaults())->toBe(['primary_color' => '#ff5600', 'mode' => 'system']);

    Config::set('laravel-biopage.theme.mode', 123);
    expect($validator->resolveDefaults())->toBe(['primary_color' => '#ff5600', 'mode' => 'system']);

    expect(fn (): array => $validator->validate(['extra' => 'bad']))->toThrow(InvalidThemeException::class)
        ->and(fn (): array => $validator->validate(['primary_color' => '#fff']))->toThrow(InvalidThemeException::class)
        ->and(fn (): array => $validator->validate(['primary_color' => 123]))->toThrow(InvalidThemeException::class)
        ->and(fn (): array => $validator->validate(['mode' => 'neon']))->toThrow(InvalidThemeException::class)
        ->and(fn (): array => $validator->validate(['mode' => 123]))->toThrow(InvalidThemeException::class);
});

test('safe url validator permits safe schemes and blocks xss or malformed targets', function (): void {
    $validator = app(SafeUrlValidator::class);

    expect($validator->isSafeUrl('  https://example.com/path?a=1  '))->toBeTrue()
        ->and($validator->isSafeUrl('http://example.com'))->toBeTrue()
        ->and($validator->isSafeUrl('mailto:hi@example.com?subject=Hey', ['mailto']))->toBeTrue()
        ->and($validator->isSafeUrl('tel:+1 (555) 123-4567', ['tel']))->toBeTrue()
        ->and($validator->isSafeUrl('sms:+15551234567?body=hi', ['sms']))->toBeTrue()
        ->and($validator->isValidPhoneNumber('  12345  '))->toBeTrue()
        ->and($validator->isValidPhoneNumber(str_repeat('1', 20)))->toBeTrue()
        ->and($validator->extractScheme('  HTTPS://Example.COM  '))->toBe('https')
        ->and($validator->extractScheme('/relative'))->toBeNull()
        ->and($validator->isSafeUrl(''))->toBeFalse()
        ->and($validator->isSafeUrl('   '))->toBeFalse()
        ->and($validator->isSafeUrl("https://example.com\n"))->toBeFalse()
        ->and($validator->isSafeUrl('//evil.example.com'))->toBeFalse()
        ->and($validator->isSafeUrl('/relative/path'))->toBeFalse()
        ->and($validator->isSafeUrl('javascript:alert(1)'))->toBeFalse()
        ->and($validator->isSafeUrl('data:text/html,<script>alert(1)</script>'))->toBeFalse()
        ->and($validator->isSafeUrl('ftp://example.com/file', ['ftp']))->toBeFalse()
        ->and($validator->isSafeUrl('https://bad host.com'))->toBeFalse()
        ->and($validator->isSafeUrl('http:///no-host'))->toBeFalse()
        ->and($validator->isSafeUrl('mailto:not-an-email', ['mailto']))->toBeFalse()
        ->and($validator->isSafeUrl('tel:1234', ['tel']))->toBeFalse()
        ->and($validator->isSafeUrl('tel:+1234', ['tel']))->toBeFalse()
        ->and($validator->isSafeUrl('tel:abcde', ['tel']))->toBeFalse()
        ->and($validator->isSafeUrl('tel:   ', ['tel']))->toBeFalse()
        ->and($validator->isSafeUrl('tel:'.str_repeat('1', 21), ['tel']))->toBeFalse()
        ->and($validator->isValidPhoneNumber('1234'))->toBeFalse()
        ->and($validator->isValidPhoneNumber("12345\n"))->toBeFalse()
        ->and($validator->isValidPhoneNumber(''))->toBeFalse();
});

test('block validator validates all seven block types, payloads, url safety, and schedule windows', function (): void {
    $validator = app(BlockValidator::class);

    $link = $validator->validate([
        'type' => '  LINK  ',
        'label' => '  My Store  ',
        'url' => '  https://shop.example.com  ',
        'payload' => ['subtitle' => '  New drop  '],
    ]);
    expect($link['type'])->toBe(BlockType::Link)
        ->and($link['label'])->toBe('My Store')
        ->and($link['url'])->toBe('https://shop.example.com')
        ->and($link['payload'])->toBe(['subtitle' => 'New drop']);

    foreach (['http://a.test', 'https://a.test', 'mailto:a@b.test', 'tel:+15551234567', 'sms:+15551234567'] as $url) {
        expect($validator->validate(['type' => 'link', 'label' => 'L', 'url' => $url])['url'])->toBe($url);
    }

    foreach (['http://a.test', 'https://a.test', 'mailto:a@b.test', 'tel:+15551234567'] as $url) {
        expect($validator->validate(['type' => 'social', 'url' => $url, 'payload' => ['platform' => 'x']])['url'])->toBe($url);
    }

    $social = $validator->validate([
        'type' => BlockType::Social,
        'url' => 'https://github.com/khaled-sadek',
        'payload' => ['platform' => '  GITHUB  '],
    ]);
    $socialCustomLabel = $validator->validate([
        'type' => BlockType::Social,
        'label' => 'Code',
        'url' => 'https://github.com/khaled-sadek',
        'payload' => ['platform' => 'github'],
    ]);
    expect($social['label'])->toBe('GitHub')
        ->and($social['payload'])->toBe(['platform' => 'github'])
        ->and($socialCustomLabel['label'])->toBe('Code');

    $contact = $validator->validate([
        'type' => 'contact',
        'label' => 'Reach Out',
        'payload' => [
            'email' => '  team@example.com  ',
            'phone' => '+1 555 234 5678',
            'whatsapp' => 'https://wa.me/15552345678',
            'website' => 'http://example.com',
            'location' => str_repeat('a', 255),
        ],
    ]);
    $partialContact = $validator->validate([
        'type' => 'contact',
        'payload' => [
            'email' => null,
            'location' => 'Cairo',
            'website' => 'https://example.com',
        ],
    ]);
    expect($contact['payload']['email'])->toBe('team@example.com')
        ->and($contact['payload'])->toHaveCount(5)
        ->and($partialContact['payload'])->toBe(['website' => 'https://example.com', 'location' => 'Cairo'])
        ->and($contact['url'])->toBeNull();

    $heading = $validator->validate(['type' => 'heading', 'label' => str_repeat('a', 255), 'url' => '', 'payload' => []]);
    $text = $validator->validate(['type' => 'text', 'payload' => ['body' => '  Hello world  ']]);
    $divider = $validator->validate(['type' => 'divider', 'label' => 'ignored', 'payload' => []]);
    $qrNull = $validator->validate(['type' => 'qr_card']);
    $qrDefault = $validator->validate(['type' => 'qr_card', 'payload' => []]);
    $qrEmptyKeys = $validator->validate(['type' => 'qr_card', 'payload' => ['caption' => null, 'size' => null]]);
    $qrCustom = $validator->validate(['type' => 'qr_card', 'payload' => ['caption' => '  Scan me  ', 'size' => 120]]);
    $qrMax = $validator->validate(['type' => 'qr_card', 'payload' => ['size' => 1024]]);

    expect($heading['payload'])->toBeNull()
        ->and($text['payload'])->toBe(['body' => 'Hello world'])
        ->and($divider['label'])->toBeNull()
        ->and($divider['payload'])->toBeNull()
        ->and($qrNull['payload'])->toBeNull()
        ->and($qrDefault['payload'])->toBeNull()
        ->and($qrEmptyKeys['payload'])->toBeNull()
        ->and($qrCustom['payload'])->toBe(['caption' => 'Scan me', 'size' => 120])
        ->and($qrMax['payload'])->toBe(['size' => 1024]);

    $scheduledStrings = $validator->validate([
        'type' => 'divider',
        'starts_at' => '2026-12-16 10:00:00',
        'ends_at' => '2026-12-16 12:00:00',
    ]);
    $scheduledPartial = $validator->validate([
        'type' => 'divider',
        'starts_at' => now(),
        'ends_at' => null,
    ]);
    $scheduledNonDates = $validator->validate([
        'type' => 'divider',
        'starts_at' => 123,
        'ends_at' => 456,
    ]);
    $scheduledMixedLeft = $validator->validate([
        'type' => 'divider',
        'starts_at' => now(),
        'ends_at' => 456,
    ]);
    $scheduledMixedRight = $validator->validate([
        'type' => 'divider',
        'starts_at' => 123,
        'ends_at' => now(),
    ]);
    expect($scheduledStrings['starts_at'])->toBe('2026-12-16 10:00:00')
        ->and($scheduledPartial['ends_at'])->toBeNull()
        ->and($scheduledNonDates['starts_at'])->toBe(123)
        ->and($scheduledMixedLeft['ends_at'])->toBe(456)
        ->and($scheduledMixedRight['starts_at'])->toBe(123);
});

test('block validator rejects invalid types, payloads, labels, urls, and inverted schedule windows', function (): void {
    $validator = app(BlockValidator::class);

    expect(fn (): array => $validator->validate([
        'type' => 'link',
        'label' => 'Key',
        'url' => 'https://example.com',
        'payload' => ['badkey' => 'x'],
    ]))->toThrow(InvalidBlockException::class, 'Unsupported payload key: badkey');

    $invalidCases = [
        ['type' => 'unknown'],
        ['type' => 'link', 'url' => 'https://example.com'],
        ['type' => 'link', 'label' => '   ', 'url' => 'https://example.com'],
        ['type' => 'link', 'label' => str_repeat('a', 256), 'url' => 'https://example.com'],
        ['type' => 'link', 'label' => 'Bad URL'],
        ['type' => 'link', 'label' => 'Blank URL', 'url' => '   '],
        ['type' => 'link', 'label' => 'XSS', 'url' => 'javascript:alert(1)'],
        ['type' => 'link', 'label' => 'Sub', 'url' => 'https://example.com', 'payload' => ['subtitle' => '   ']],
        ['type' => 'link', 'label' => 'SubType', 'url' => 'https://example.com', 'payload' => ['subtitle' => 123]],
        ['type' => 'link', 'label' => 'NonArr', 'url' => 'https://example.com', 'payload' => 'str'],
        ['type' => 'link', 'label' => 'IntKey', 'url' => 'https://example.com', 'payload' => [0 => 'x']],
        ['type' => 'heading'],
        ['type' => 'heading', 'label' => 'H', 'url' => 'https://not-allowed.com'],
        ['type' => 'social', 'url' => 'https://x.com/a', 'payload' => ['platform' => 'myspace']],
        ['type' => 'social', 'url' => 'sms:+15551234567', 'payload' => ['platform' => 'x']],
        ['type' => 'contact', 'payload' => []],
        ['type' => 'contact', 'payload' => ['email' => '   ']],
        ['type' => 'contact', 'payload' => ['email' => 123]],
        ['type' => 'contact', 'payload' => ['email' => 'bad-email']],
        ['type' => 'contact', 'payload' => ['phone' => '123']],
        ['type' => 'contact', 'payload' => ['whatsapp' => 'http://wa.me/123']],
        ['type' => 'contact', 'payload' => ['website' => 'javascript:alert(1)']],
        ['type' => 'contact', 'payload' => ['location' => '   ']],
        ['type' => 'contact', 'payload' => ['location' => str_repeat('a', 256)]],
        ['type' => 'text', 'payload' => ['body' => '   ']],
        ['type' => 'divider', 'payload' => ['bad' => true]],
        ['type' => 'qr_card', 'payload' => ['caption' => '   ']],
        ['type' => 'qr_card', 'payload' => ['size' => 'big']],
        ['type' => 'qr_card', 'payload' => ['size' => 119]],
        ['type' => 'qr_card', 'payload' => ['size' => 1025]],
        ['type' => 'divider', 'starts_at' => now()->addHour(), 'ends_at' => now()],
        ['type' => 'divider', 'starts_at' => '2026-12-16 12:00:00', 'ends_at' => '2026-12-16 10:00:00'],
    ];

    foreach ($invalidCases as $case) {
        expect(fn (): array => $validator->validate($case))->toThrow(InvalidBlockException::class);
    }
});

test('page attribute validator validates handles, themes, avatar urls, and statuses', function (): void {
    $validator = app(BioPageAttributeValidator::class);

    $valid = $validator->validate([
        'handle' => 'Khaled',
        'theme' => ['primary_color' => '#FF5600', 'mode' => 'light'],
        'avatar_url' => 'http://cdn.example.com/avatar.jpg',
        'status' => '  DRAFT  ',
    ], requireHandle: true);

    $partial = $validator->validate([
        'display_name' => 'Updated Name',
        'avatar_url' => '',
        'status' => BioPageStatus::Published,
    ], requireHandle: false);

    $httpsAvatar = $validator->validate([
        'display_name' => 'HTTPS Avatar',
        'avatar_url' => 'https://cdn.example.com/avatar.jpg',
    ], requireHandle: false);

    expect($valid['handle'])->toBe('khaled')
        ->and($valid['theme'])->toBe(['primary_color' => '#ff5600', 'mode' => 'light'])
        ->and($valid['status'])->toBe(BioPageStatus::Draft)
        ->and($partial['display_name'])->toBe('Updated Name')
        ->and($partial['status'])->toBe(BioPageStatus::Published)
        ->and($httpsAvatar['avatar_url'])->toBe('https://cdn.example.com/avatar.jpg');

    foreach ([[], ['handle' => 123]] as $badHandleInput) {
        try {
            $validator->validate($badHandleInput, requireHandle: true);
            $this->fail('Expected InvalidHandleException');
        } catch (InvalidHandleException $exception) {
            expect($exception->getMessage())->toBe('Invalid bio page handle format: ');
        }
    }

    expect(fn (): array => $validator->validate(['theme' => 'bad'], requireHandle: false))->toThrow(InvalidThemeException::class)
        ->and(fn (): array => $validator->validate(['avatar_url' => 'javascript:alert(1)'], requireHandle: false))->toThrow(InvalidBioPageException::class)
        ->and(fn (): array => $validator->validate(['status' => 'unknown'], requireHandle: false))->toThrow(InvalidBioPageException::class);
});
