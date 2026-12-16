<?php

declare(strict_types=1);

use Carbon\Carbon;
use Illuminate\Routing\RouteCollection;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\ServiceProvider;
use Linkxtr\Biopage\BioPageServiceProvider;
use Linkxtr\Biopage\Contracts\BioPageCacheContract;
use Linkxtr\Biopage\Http\Controllers\BioPageController;
use Linkxtr\Biopage\Models\BioPage;
use Linkxtr\Biopage\Services\BioBlockLinkSynchronizer;
use Linkxtr\Biopage\Services\BioBlockManager;
use Linkxtr\Biopage\Services\BioPageAnalytics;
use Linkxtr\Biopage\Services\BioPageAttributeValidator;
use Linkxtr\Biopage\Services\BioPageCacheSerializer;
use Linkxtr\Biopage\Services\BioPageClickAnalytics;
use Linkxtr\Biopage\Services\BioPageManager;
use Linkxtr\Biopage\Services\BioPageQrGenerator;
use Linkxtr\Biopage\Services\BioPageResolutionEngine;
use Linkxtr\Biopage\Services\BioPageUrlBuilder;
use Linkxtr\Biopage\Services\BioPageViewAnalytics;
use Linkxtr\Biopage\Services\BioPageViewModelBuilder;
use Linkxtr\Biopage\Services\BlockPayloadValidator;
use Linkxtr\Biopage\Services\BlockValidator;
use Linkxtr\Biopage\Services\HandleValidator;
use Linkxtr\Biopage\Services\LaravelBioPageCache;
use Linkxtr\Biopage\Services\SafeUrlValidator;
use Linkxtr\Biopage\Services\SocialIconRenderer;
use Linkxtr\Biopage\Services\ThemeValidator;
use Linkxtr\Links\Models\LinkPixel;

covers([BioPageServiceProvider::class]);

test('service provider registers singletons, views, publishable tags, and default @ prefix route', function (): void {
    Carbon::setTestNow('2026-12-16 14:30:00');

    config()->set('laravel-biopage', []);
    Route::setRoutes(new RouteCollection);
    $provider = new BioPageServiceProvider(app());
    $provider->register();
    $provider->boot();
    Route::getRoutes()->refreshNameLookups();

    expect(config('laravel-biopage.prefix'))->toBe('@')
        ->and(app()->isShared(BioPageCacheContract::class))->toBeTrue()
        ->and(app()->isShared(HandleValidator::class))->toBeTrue()
        ->and(app()->isShared(ThemeValidator::class))->toBeTrue()
        ->and(app()->isShared(SafeUrlValidator::class))->toBeTrue()
        ->and(app()->isShared(BlockPayloadValidator::class))->toBeTrue()
        ->and(app()->isShared(BlockValidator::class))->toBeTrue()
        ->and(app()->isShared(BioPageAttributeValidator::class))->toBeTrue()
        ->and(app()->isShared(BioPageCacheSerializer::class))->toBeTrue()
        ->and(app()->isShared(BioPageUrlBuilder::class))->toBeTrue()
        ->and(app()->isShared(BioPageQrGenerator::class))->toBeTrue()
        ->and(app()->isShared(SocialIconRenderer::class))->toBeTrue()
        ->and(app()->isShared(BioPageResolutionEngine::class))->toBeTrue()
        ->and(app()->isShared(BioPageViewModelBuilder::class))->toBeTrue()
        ->and(app()->isShared(BioBlockLinkSynchronizer::class))->toBeTrue()
        ->and(app()->isShared(BioBlockManager::class))->toBeTrue()
        ->and(app()->isShared(BioPageViewAnalytics::class))->toBeTrue()
        ->and(app()->isShared(BioPageClickAnalytics::class))->toBeTrue()
        ->and(app()->isShared(BioPageAnalytics::class))->toBeTrue()
        ->and(app()->isShared(BioPageManager::class))->toBeTrue()
        ->and(app(BioPageCacheContract::class))->toBeInstanceOf(LaravelBioPageCache::class)
        ->and(app('laravel-biopage'))->toBeInstanceOf(BioPageManager::class)
        ->and(view()->exists('laravel-biopage::show'))->toBeTrue();

    $showRoute = Route::getRoutes()->getByName('laravel-biopage.show');
    expect($showRoute)->not->toBeNull()
        ->and($showRoute?->uri())->toBe('@{handle}')
        ->and($showRoute?->getAction('controller'))->toBe('\\'.BioPageController::class.'@show')
        ->and($showRoute?->methods())->toContain('GET')
        ->and($showRoute?->gatherMiddleware())->toBe(['web']);

    $configPublish = ServiceProvider::pathsToPublish(BioPageServiceProvider::class, 'biopage-config');
    $viewsPublish = ServiceProvider::pathsToPublish(BioPageServiceProvider::class, 'biopage-views');
    $migrationsPublish = ServiceProvider::pathsToPublish(BioPageServiceProvider::class, 'biopage-migrations');
    $allPublish = ServiceProvider::pathsToPublish(BioPageServiceProvider::class, 'biopage');
    $expectedMigration = database_path('migrations/2026_12_16_143000_create_laravel_biopage_tables.php');

    expect(realpath((string) array_key_first($configPublish)))->toBe(realpath(__DIR__.'/../../config/laravel-biopage.php'))
        ->and(realpath((string) array_key_first($viewsPublish)))->toBe(realpath(__DIR__.'/../../resources/views'))
        ->and(realpath((string) array_key_first($migrationsPublish)))->toBe(realpath(__DIR__.'/../../database/migrations/create_laravel_biopage_tables.php.stub'))
        ->and(array_values($configPublish))->toBe([config_path('laravel-biopage.php')])
        ->and(array_values($viewsPublish))->toBe([resource_path('views/vendor/laravel-biopage')])
        ->and(array_values($migrationsPublish))->toBe([$expectedMigration])
        ->and(array_values($allPublish))->toBe([
            config_path('laravel-biopage.php'),
            resource_path('views/vendor/laravel-biopage'),
            $expectedMigration,
        ]);

    Carbon::setTestNow();
});

test('service provider supports custom domain, empty prefix, bio prefix, disabling routes, and pixel invalidation', function (): void {
    $provider = new BioPageServiceProvider(app());

    config()->set('laravel-biopage.domain', 'bio.example.com');
    config()->set('laravel-biopage.prefix', 'bio');
    config()->set('laravel-biopage.routes_enabled', true);
    Route::setRoutes(new RouteCollection);
    $provider->boot();
    Route::getRoutes()->refreshNameLookups();

    $bioRoute = Route::getRoutes()->getByName('laravel-biopage.show');
    expect($bioRoute?->uri())->toBe('bio/{handle}')
        ->and($bioRoute?->getDomain())->toBe('bio.example.com');

    config()->set('laravel-biopage.domain', '');
    config()->set('laravel-biopage.prefix', '');
    Route::setRoutes(new RouteCollection);
    $provider->boot();
    Route::getRoutes()->refreshNameLookups();

    $rootRoute = Route::getRoutes()->getByName('laravel-biopage.show');
    expect($rootRoute?->uri())->toBe('{handle}')
        ->and($rootRoute?->getDomain())->toBeNull();

    config()->set('laravel-biopage.routes_enabled', false);
    Route::setRoutes(new RouteCollection);
    $provider->boot();
    Route::getRoutes()->refreshNameLookups();

    expect(Route::getRoutes()->getByName('laravel-biopage.show'))->toBeNull();

    $withoutFlags = config('laravel-biopage');
    unset($withoutFlags['routes_enabled'], $withoutFlags['middleware']);
    config()->set('laravel-biopage', $withoutFlags);
    Route::setRoutes(new RouteCollection);
    $provider->boot();
    Route::getRoutes()->refreshNameLookups();

    expect(Route::getRoutes()->getByName('laravel-biopage.show')?->gatherMiddleware())->toBe(['web']);

    $cache = app(BioPageCacheContract::class);
    $page = BioPage::factory()->create(['handle' => 'pixel-sync']);
    $pixel = LinkPixel::factory()->create();
    $page->pixels()->attach($pixel);
    $cache->put('pixel-sync', $page->toCachedBioPage());

    $pixel->update(['name' => 'Renamed Pixel']);
    expect($cache->get('pixel-sync'))->toBeNull();

    $cache->put('pixel-sync', $page->toCachedBioPage());
    $pixel->delete();
    expect($cache->get('pixel-sync'))->toBeNull();

    Schema::dropIfExists('bio_page_pixel');
    $otherPixel = LinkPixel::factory()->create();
    expect($otherPixel->update(['name' => 'NoPivot']))->toBeTrue();
});
