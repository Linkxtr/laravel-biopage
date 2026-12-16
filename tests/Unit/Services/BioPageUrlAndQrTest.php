<?php

declare(strict_types=1);

use Carbon\Carbon;
use Illuminate\Contracts\Cache\Repository as CacheRepository;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Linkxtr\Biopage\Contracts\BioPageCacheContract;
use Linkxtr\Biopage\DTOs\CachedBioBlock;
use Linkxtr\Biopage\DTOs\CachedBioPage;
use Linkxtr\Biopage\Enums\BioPageStatus;
use Linkxtr\Biopage\Enums\BlockType;
use Linkxtr\Biopage\Enums\SocialPlatform;
use Linkxtr\Biopage\Exceptions\BioPageArchivedException;
use Linkxtr\Biopage\Exceptions\BioPageNotFoundException;
use Linkxtr\Biopage\Models\BioBlock;
use Linkxtr\Biopage\Models\BioPage;
use Linkxtr\Biopage\Services\BioPageCacheSerializer;
use Linkxtr\Biopage\Services\BioPageQrGenerator;
use Linkxtr\Biopage\Services\BioPageResolutionEngine;
use Linkxtr\Biopage\Services\BioPageUrlBuilder;
use Linkxtr\Biopage\Services\BioPageViewModelBuilder;
use Linkxtr\Biopage\Services\LaravelBioPageCache;
use Linkxtr\Biopage\Services\SocialIconRenderer;
use Linkxtr\Links\Enums\PixelProvider;
use Linkxtr\Links\Models\Link;
use Linkxtr\Links\Models\LinkPixel;

covers([
    BioPageUrlBuilder::class,
    BioPageQrGenerator::class,
    SocialIconRenderer::class,
    LaravelBioPageCache::class,
    BioPageCacheSerializer::class,
    BioPageResolutionEngine::class,
    BioPageViewModelBuilder::class,
]);

test('url builder handles @, root, and custom prefixes with base_url, domain, and qr tracking', function (): void {
    $builder = app(BioPageUrlBuilder::class);

    Config::set('laravel-biopage.prefix', '@');
    Config::set('laravel-biopage.base_url', '   ');
    Config::set('laravel-biopage.domain', '   ');
    expect($builder->routeUri())->toBe('@{handle}')
        ->and($builder->publicPath('  Khaled  '))->toBe('@khaled')
        ->and($builder->publicUrl('Khaled'))->toBe('http://localhost/@khaled')
        ->and($builder->publicUrl('Khaled', qr: true))->toBe('http://localhost/@khaled?src=qr');

    Config::set('laravel-biopage.prefix', '');
    Config::set('laravel-biopage.domain', '  bio.example.com/  ');
    expect($builder->routeUri())->toBe('{handle}')
        ->and($builder->publicPath('khaled'))->toBe('khaled')
        ->and($builder->publicUrl('khaled'))->toBe('https://bio.example.com/khaled');

    Config::set('laravel-biopage.prefix', '/bio/');
    Config::set('laravel-biopage.base_url', '  https://links.custom.io/pages/  ');
    Config::set('laravel-biopage.tracking.qr_query_param', 'via');
    Config::set('laravel-biopage.tracking.qr_query_value', 'card');
    expect($builder->routeUri())->toBe('bio/{handle}')
        ->and($builder->publicPath('khaled'))->toBe('bio/khaled')
        ->and($builder->publicUrl('khaled', qr: true))->toBe('https://links.custom.io/pages/bio/khaled?via=card');

    Config::set('laravel-biopage.base_url', 'https://links.custom.io?x=1');
    Config::set('laravel-biopage.tracking.qr_query_param', 'via');
    Config::set('laravel-biopage.tracking.qr_query_value', '');
    expect($builder->publicUrl('khaled', qr: true))->toBe('https://links.custom.io?x=1/bio/khaled&via=qr');

    Config::set('laravel-biopage.tracking.qr_query_param', '');
    Config::set('laravel-biopage.tracking.qr_query_value', 123);
    expect($builder->publicUrl('khaled', qr: true))->toBe('https://links.custom.io?x=1/bio/khaled&src=qr');

    Config::set('laravel-biopage.prefix', null);
    expect($builder->routeUri())->toBe('{handle}');
});

test('qr generator renders styled svgs and base64 data uris using laravel-qrcode', function (): void {
    $qr = app(BioPageQrGenerator::class);
    $url = 'https://bio.example.com/@khaled?src=qr';

    $defaultSvg = $qr->svg($url);
    $zeroSizeSvg = $qr->svg($url, ['size' => 0, 'margin' => 0, 'color' => '   ', 'background_color' => '   ']);
    $styledDot = $qr->svg($url, [
        'size' => 160,
        'margin' => 0,
        'error_correction' => 'H',
        'style' => 'dot',
        'eye_style' => 'circle',
        'color' => '#ff5600',
        'background_color' => '#112233',
    ]);
    $styledSquare = $qr->svg($url, [
        'size' => 160,
        'margin' => 4,
        'error_correction' => 'L',
        'style' => 'square',
        'eye_style' => 'square',
        'color' => '#ff5600',
        'background_color' => '#112233',
    ]);
    $minSizeSvg = $qr->svg($url, [
        'size' => 1,
        'margin' => -1,
        'error_correction' => '',
        'style' => '',
        'eye_style' => '',
    ]);
    $marginZeroSvg = $qr->svg($url, ['size' => 160, 'margin' => 0]);
    $marginFourSvg = $qr->svg($url, ['size' => 160, 'margin' => 4]);
    $ecHighSvg = $qr->svg($url, ['error_correction' => 'H']);
    $ecLowSvg = $qr->svg($url, ['error_correction' => 'L']);
    $dotOnlySvg = $qr->svg($url, ['style' => 'dot']);
    $squareOnlySvg = $qr->svg($url, ['style' => 'square']);
    $eyeCircleSvg = $qr->svg($url, ['eye_style' => 'circle']);
    $eyeSquareSvg = $qr->svg($url, ['eye_style' => 'square']);
    $overrideSvg = $qr->svg($url, ['color' => [10, 20, 30]], overrideSize: 320);

    Config::set('laravel-biopage.qr', 'invalid');
    $fallbackSvg = $qr->svg($url);
    $dataUri = $qr->dataUri($url);

    expect($defaultSvg)->toContain('<svg')->toContain('width="280"')->not->toContain('<?xml')
        ->and($zeroSizeSvg)->toContain('width="400"')
        ->and($minSizeSvg)->toContain('width="1"')
        ->and($marginZeroSvg)->not->toBe($marginFourSvg)
        ->and($ecHighSvg)->not->toBe($ecLowSvg)
        ->and($dotOnlySvg)->not->toBe($squareOnlySvg)
        ->and($eyeCircleSvg)->not->toBe($eyeSquareSvg)
        ->and($styledDot)->toContain('width="160"')->toContain('#ff5600')->toContain('#112233')
        ->and($styledDot)->not->toBe($styledSquare)
        ->and($overrideSvg)->toContain('width="320"')->toContain('#0a141e')
        ->and($fallbackSvg)->toContain('width="280"')
        ->and($dataUri)->toStartWith('data:image/svg+xml;base64,');
});

test('social icon renderer produces distinct inline svgs for all 13 platforms and location pin', function (): void {
    $renderer = app(SocialIconRenderer::class);
    $expectedSnippets = [
        SocialPlatform::Instagram->value => '<circle cx="17.5"',
        SocialPlatform::TikTok->value => 'M9 12a4 4',
        SocialPlatform::YouTube->value => '<polygon points="10,9',
        SocialPlatform::X->value => 'M4 4l16 16',
        SocialPlatform::LinkedIn->value => 'M7 10v7',
        SocialPlatform::GitHub->value => 'M9 19c-4.3',
        SocialPlatform::Facebook->value => 'M18 2h-3',
        SocialPlatform::Snapchat->value => 'M12 3c-2.8',
        SocialPlatform::WhatsApp->value => 'M21 11.5a8.5',
        SocialPlatform::Telegram->value => 'M21 4L3 11',
        SocialPlatform::Website->value => 'M3.6 9h16.8',
        SocialPlatform::Email->value => 'M2 6l10 7',
        SocialPlatform::Phone->value => 'M22 16.92',
    ];

    foreach (SocialPlatform::cases() as $platform) {
        $svg = $renderer->render($platform);
        expect($svg)->toStartWith('<svg ')->toContain($expectedSnippets[$platform->value])->toContain('</svg>');
    }

    expect($renderer->locationPin())->toContain('M12 21s-6-5.3')->toContain('</svg>');
});

test('cache store respects enabled flag, prefix, custom stores, ttl, and type checks', function (): void {
    $cache = app(LaravelBioPageCache::class);
    $dto = new CachedBioPage(1, 'u1', 'khaled', 'Khaled', null, null, null, null, ['primary_color' => '#ff5600', 'mode' => 'system'], null, 'published', null, null);

    Config::set('laravel-biopage.cache.store', '');
    $cache->put('khaled', $dto);
    expect(Cache::has('laravel-biopage:handle:khaled'))->toBeTrue()
        ->and($cache->get('khaled'))->toEqual($dto);

    Cache::put('laravel-biopage:handle:corrupt', 'not-a-dto', 60);
    expect($cache->get('corrupt'))->toBeNull();

    $cache->forget('khaled');
    expect($cache->get('khaled'))->toBeNull();

    $mockStore = Mockery::mock(CacheRepository::class);
    $mockStore->shouldReceive('put')->once()->with('laravel-biopage:handle:ttl-test', $dto, 86400);
    Cache::shouldReceive('store')->once()->with('custom-store')->andReturn($mockStore);

    $noTtlConfig = config('laravel-biopage.cache');
    unset($noTtlConfig['ttl_seconds'], $noTtlConfig['enabled']);
    $noTtlConfig['store'] = 'custom-store';
    Config::set('laravel-biopage.cache', $noTtlConfig);
    $cache->put('ttl-test', $dto);

    Cache::clearResolvedInstances();
    Config::set('laravel-biopage.cache.store', null);
    Config::set('laravel-biopage.cache.enabled', false);
    $cache->put('disabled', $dto);
    expect($cache->get('disabled'))->toBeNull();
});

test('cache serializer and resolution engine handle hits, misses, eager/lazy loading, draft, archived, and ip hash', function (): void {
    Carbon::setTestNow('2026-12-16 12:00:00');
    $engine = app(BioPageResolutionEngine::class);
    $cache = app(BioPageCacheContract::class);

    $page = BioPage::factory()->create([
        'handle' => 'khaled',
        'tenant_id' => 't1',
        'theme' => ['primary_color' => '#ABCDEF', 'mode' => 'LIGHT'],
    ]);
    $pixelActive = LinkPixel::factory()->create(['is_active' => true, 'provider' => PixelProvider::Ga4, 'pixel_id' => 'G-111']);
    $pixelInactive = LinkPixel::factory()->inactive()->create();
    $page->pixels()->attach([$pixelActive->id, $pixelInactive->id]);
    $link = Link::factory()->create(['slug' => 'btn-slug']);
    BioBlock::factory()->create(['bio_page_id' => $page->id, 'link_id' => $link->id, 'label' => 'B1']);

    $lazySerialized = $page->toCachedBioPage();
    expect($lazySerialized->theme)->toBe(['primary_color' => '#abcdef', 'mode' => 'light'])
        ->and($lazySerialized->blocks)->toHaveCount(1)
        ->and($lazySerialized->blocks[0]->linkSlug)->toBe('btn-slug')
        ->and($lazySerialized->pixels)->toHaveCount(1)
        ->and($lazySerialized->pixels[0]->id)->toBe($pixelActive->id);

    $eagerPage = $page->fresh()->load(['blocks.link', 'pixels']);
    DB::enableQueryLog();
    DB::flushQueryLog();
    $eagerSerialized = app(BioPageCacheSerializer::class)->serialize($eagerPage);
    expect($eagerSerialized->blocks)->toHaveCount(1)
        ->and(DB::getQueryLog())->toBeEmpty();

    DB::flushQueryLog();
    Model::preventLazyLoading(true);
    try {
        $resolved = $engine->resolvePublishedByHandle('  Khaled  ', 't1');
        $eagerSql = implode("\n", array_column(DB::getQueryLog(), 'query'));
        expect($resolved->handle)->toBe('khaled')
            ->and($resolved->pixels)->toHaveCount(1)
            ->and($resolved->blocks)->toHaveCount(1)
            ->and($resolved->blocks[0]->linkSlug)->toBe('btn-slug')
            ->and($cache->get('t1:khaled'))->not->toBeNull()
            ->and(count(DB::getQueryLog()))->toBeLessThanOrEqual(4)
            ->and($eagerSql)->toContain('"bio_blocks"."bio_page_id" in (')
            ->and($eagerSql)->not->toContain('is_active');
    } finally {
        Model::preventLazyLoading(false);
        DB::disableQueryLog();
    }

    DB::enableQueryLog();
    DB::flushQueryLog();
    $fromCache = $engine->resolveByHandle('khaled', 't1');
    expect($fromCache->id)->toBe($page->id)
        ->and(DB::getQueryLog())->toBeEmpty();
    DB::disableQueryLog();

    $cache->put('khaled', $fromCache);
    $cache->put('t1:khaled', $fromCache);

    $engine->forgetCachedHandle('khaled', 't1');
    expect($cache->get('khaled'))->toBeNull()
        ->and($cache->get('t1:khaled'))->toBeNull();

    $publicPage = BioPage::factory()->create(['handle' => 'public-only', 'tenant_id' => null]);
    expect($engine->resolveByHandle('public-only', '')->id)->toBe($publicPage->id)
        ->and($cache->get('public-only'))->not->toBeNull()
        ->and($cache->get(':public-only'))->toBeNull();

    $draft = BioPage::factory()->draft()->create(['handle' => 'drafted']);
    $archived = BioPage::factory()->archived()->create(['handle' => 'gone']);

    expect(fn (): CachedBioPage => $engine->resolveByHandle('missing'))->toThrow(BioPageNotFoundException::class)
        ->and(fn (): CachedBioPage => $engine->resolvePublishedByHandle($draft->handle))->toThrow(BioPageNotFoundException::class)
        ->and(fn (): CachedBioPage => $engine->resolvePublishedByHandle($archived->handle))->toThrow(BioPageArchivedException::class);

    expect($engine->isQrScan(Request::create('/@khaled?src=qr', 'GET')))->toBeTrue()
        ->and($engine->isQrScan(Request::create('/@khaled?src=bio', 'GET')))->toBeFalse();

    Config::set('laravel-biopage.tracking.qr_query_param', '');
    Config::set('laravel-biopage.tracking.qr_query_value', '');
    expect($engine->isQrScan(Request::create('/@khaled?src=qr', 'GET')))->toBeTrue();

    Config::set('laravel-biopage.privacy.ip_hash_salt', 'salt-1');
    $req = Request::create('/@khaled', 'GET', [], [], [], ['REMOTE_ADDR' => '198.51.100.7']);
    expect($engine->buildIpHash($req))->toBe(hash_hmac('sha256', '198.51.100.7', 'salt-1-2026-12'));

    Config::set('laravel-biopage.privacy.ip_hash_salt', '');
    Config::set('app.key', 'app-secret');
    expect($engine->buildIpHash($req))->toBe(hash_hmac('sha256', '198.51.100.7', 'app-secret-2026-12'));

    Config::set('app.key', '');
    expect($engine->buildIpHash($req))->toBe(hash_hmac('sha256', '198.51.100.7', 'laravel-biopage-default-salt-2026-12'));

    Carbon::setTestNow();
});

test('view model builder prepares all 7 block types, fallbacks, pixel gating, and initials', function (): void {
    $builder = app(BioPageViewModelBuilder::class);
    $link = Link::factory()->create(['slug' => 'bp-abc', 'destination_url' => 'https://example.com']);
    $customPixel = LinkPixel::factory()->custom('<script>window.__custom=1;</script>')->create();

    $pixelConfig = config('laravel-biopage.pixels');
    unset($pixelConfig['allow_custom_scripts']);
    Config::set('laravel-biopage.pixels', $pixelConfig);

    $cached = new CachedBioPage(
        id: 1,
        uuid: 'u-page',
        handle: 'creator',
        displayName: '  Khaled Sadek  ',
        bio: null,
        avatarUrl: null,
        seoTitle: null,
        seoDescription: null,
        theme: ['primary_color' => '#ff5600', 'mode' => 'dark'],
        qrOptions: null,
        status: BioPageStatus::Published->value,
        campaignId: null,
        tenantId: null,
        blocks: [
            new CachedBioBlock(1, 'b1', BlockType::Link, null, null, null, [], 0, true, null, null),
            new CachedBioBlock(2, 'b2', BlockType::Link, 'Shop', 'https://example.com', $link->slug, ['subtitle' => '20% off'], 1, true, null, null),
            new CachedBioBlock(3, 'b3', BlockType::Link, 'Direct', 'https://direct.example.com', null, [], 2, true, null, null),
            new CachedBioBlock(4, 'b4', BlockType::Social, null, null, null, ['platform' => 'github'], 3, true, null, null),
            new CachedBioBlock(5, 'b5', BlockType::Social, 'Follow Me', 'https://github.com/khaled', null, ['platform' => 'github'], 4, true, null, null),
            new CachedBioBlock(6, 'b6', BlockType::Contact, 'Contact', null, null, [
                'email' => 'hi@example.com',
                'phone' => '+1 555 123 4567',
                'whatsapp' => '+1 555 111 2222',
                'website' => 'https://linkxtr.dev',
                'location' => 'Cairo',
            ], 5, true, null, null),
            new CachedBioBlock(7, 'b7', BlockType::Contact, 'WA URL', null, null, [
                'whatsapp' => 'https://wa.me/15559876543?text=1',
            ], 6, true, null, null),
            new CachedBioBlock(8, 'b8', BlockType::Heading, null, null, null, ['subtitle' => 'Latest'], 7, true, null, null),
            new CachedBioBlock(9, 'b9', BlockType::Heading, 'Section', null, null, [], 8, true, null, null),
            new CachedBioBlock(10, 'b10', BlockType::Text, 'Note', null, null, [], 9, true, null, null),
            new CachedBioBlock(11, 'b11', BlockType::Text, 'Full Note', null, null, ['body' => 'Hello body'], 10, true, null, null),
            new CachedBioBlock(12, 'b12', BlockType::Divider, null, null, null, [], 11, true, null, null),
            new CachedBioBlock(13, 'b13', BlockType::QrCard, null, null, null, ['caption' => 'Share profile', 'size' => 200], 12, true, null, null),
            new CachedBioBlock(14, 'b14', BlockType::QrCard, 'My QR', null, null, ['size' => 200], 13, true, null, null),
        ],
        pixels: [$customPixel->toPayload()],
    );

    $vm = $builder->build($cached);

    expect($vm)->toHaveKeys(['page', 'blocks', 'primaryColor', 'themeMode', 'seoTitle', 'seoDescription', 'canonicalUrl', 'pixelsHtml', 'initials'])
        ->and($vm['initials'])->toBe('KH')
        ->and($vm['primaryColor'])->toBe('#ff5600')
        ->and($vm['themeMode'])->toBe('dark')
        ->and($vm['seoTitle'])->toBe('  Khaled Sadek   (@creator)')
        ->and($vm['seoDescription'])->toBe('')
        ->and($vm['canonicalUrl'])->toBe('http://localhost/@creator')
        ->and($vm['pixelsHtml'])->toBe('')
        ->and($vm['blocks'][0])->toBe(['type' => 'link', 'label' => '', 'href' => '#', 'subtitle' => null])
        ->and($vm['blocks'][1]['label'])->toBe('Shop')
        ->and($vm['blocks'][1]['subtitle'])->toBe('20% off')
        ->and($vm['blocks'][1]['href'])->toEndWith('/l/bp-abc')
        ->and($vm['blocks'][2]['href'])->toBe('https://direct.example.com')
        ->and($vm['blocks'][3])->toMatchArray(['type' => 'social', 'label' => 'GitHub', 'href' => '#', 'platform' => 'github'])
        ->and($vm['blocks'][3]['iconSvg'])->toContain('<svg')
        ->and($vm['blocks'][4])->toMatchArray(['type' => 'social', 'label' => 'Follow Me', 'href' => 'https://github.com/khaled', 'platform' => 'github'])
        ->and($vm['blocks'][5])->toHaveKeys(['type', 'label', 'items'])
        ->and($vm['blocks'][5]['items'][0])->toMatchArray(['kind' => 'email', 'label' => 'Email', 'display' => 'hi@example.com', 'href' => 'mailto:hi@example.com'])
        ->and($vm['blocks'][5]['items'][0]['iconSvg'])->toContain('<svg')
        ->and($vm['blocks'][5]['items'][1])->toMatchArray(['kind' => 'phone', 'label' => 'Phone', 'display' => '+1 555 123 4567', 'href' => 'tel:+15551234567'])
        ->and($vm['blocks'][5]['items'][1]['iconSvg'])->toContain('<svg')
        ->and($vm['blocks'][5]['items'][2])->toMatchArray(['kind' => 'whatsapp', 'label' => 'WhatsApp', 'display' => '+1 555 111 2222', 'href' => 'https://wa.me/15551112222'])
        ->and($vm['blocks'][5]['items'][2]['iconSvg'])->toContain('<svg')
        ->and($vm['blocks'][5]['items'][3])->toMatchArray(['kind' => 'website', 'label' => 'Website', 'display' => 'https://linkxtr.dev', 'href' => 'https://linkxtr.dev'])
        ->and($vm['blocks'][5]['items'][3]['iconSvg'])->toContain('<svg')
        ->and($vm['blocks'][5]['items'][4])->toMatchArray(['kind' => 'location', 'label' => 'Location', 'display' => 'Cairo', 'href' => null])
        ->and($vm['blocks'][5]['items'][4]['iconSvg'])->toContain('<svg')
        ->and($vm['blocks'][6]['items'][0])->toMatchArray(['kind' => 'whatsapp', 'display' => 'https://wa.me/15559876543?text=1', 'href' => 'https://wa.me/15559876543?text=1'])
        ->and($vm['blocks'][7])->toBe(['type' => 'heading', 'label' => '', 'subtitle' => 'Latest'])
        ->and($vm['blocks'][8])->toBe(['type' => 'heading', 'label' => 'Section', 'subtitle' => null])
        ->and($vm['blocks'][9])->toBe(['type' => 'text', 'label' => 'Note', 'body' => ''])
        ->and($vm['blocks'][10])->toBe(['type' => 'text', 'label' => 'Full Note', 'body' => 'Hello body'])
        ->and($vm['blocks'][11])->toBe(['type' => 'divider'])
        ->and($vm['blocks'][12])->toHaveKeys(['type', 'label', 'caption', 'qrSvg', 'qrUrl'])
        ->and($vm['blocks'][12]['label'])->toBe('Scan QR Code')
        ->and($vm['blocks'][12]['caption'])->toBe('Share profile')
        ->and($vm['blocks'][12]['qrUrl'])->toBe('http://localhost/@creator?src=qr')
        ->and($vm['blocks'][12]['qrSvg'])->toContain('width="200"')
        ->and($vm['blocks'][13]['label'])->toBe('My QR')
        ->and($vm['blocks'][13]['caption'])->toBeNull();

    $blankNamePage = new CachedBioPage(2, 'u2', 'anon', '   ', 'Bio text', null, 'SEO T', null, ['primary_color' => '#ff5600', 'mode' => 'light'], null, 'published', null, null);
    $blankVm = $builder->build($blankNamePage);
    expect($blankVm['initials'])->toBe('AN')
        ->and($blankVm['seoTitle'])->toBe('SEO T')
        ->and($blankVm['seoDescription'])->toBe('Bio text');

    $explicitSeoDescPage = new CachedBioPage(3, 'u3', 'anon2', 'Anon', 'Bio text', null, null, 'Explicit SEO', ['primary_color' => '#ff5600', 'mode' => 'light'], null, 'published', null, null);
    $explicitVm = $builder->build($explicitSeoDescPage);
    expect($explicitVm['seoDescription'])->toBe('Explicit SEO')
        ->and($explicitVm['seoTitle'])->toBe('Anon (@anon2)');
});
