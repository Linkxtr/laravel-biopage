<?php

declare(strict_types=1);

namespace Linkxtr\Biopage;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\ServiceProvider;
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

/**
 * Registers bio page services, cache invalidation listeners, publishable assets, and routes.
 */
final class BioPageServiceProvider extends ServiceProvider
{
    /**
     * Register package configuration and singleton services.
     */
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/laravel-biopage.php', 'laravel-biopage');

        $this->app->singleton(BioPageCacheContract::class, LaravelBioPageCache::class);
        $this->app->singleton(HandleValidator::class);
        $this->app->singleton(ThemeValidator::class);
        $this->app->singleton(SafeUrlValidator::class);
        $this->app->singleton(BlockPayloadValidator::class);
        $this->app->singleton(BlockValidator::class);
        $this->app->singleton(BioPageAttributeValidator::class);
        $this->app->singleton(BioPageCacheSerializer::class);
        $this->app->singleton(BioPageUrlBuilder::class);
        $this->app->singleton(BioPageQrGenerator::class);
        $this->app->singleton(SocialIconRenderer::class);
        $this->app->singleton(BioPageResolutionEngine::class);
        $this->app->singleton(BioPageViewModelBuilder::class);
        $this->app->singleton(BioBlockLinkSynchronizer::class);
        $this->app->singleton(BioBlockManager::class);
        $this->app->singleton(BioPageViewAnalytics::class);
        $this->app->singleton(BioPageClickAnalytics::class);
        $this->app->singleton(BioPageAnalytics::class);
        $this->app->singleton(BioPageManager::class);
        $this->app->alias(BioPageManager::class, 'laravel-biopage');
    }

    /**
     * Boot views, publishable tags, pixel cache listeners, and optional public routes.
     */
    public function boot(): void
    {
        $this->loadViewsFrom(__DIR__.'/../resources/views', 'laravel-biopage');

        if ($this->app->runningInConsole()) {
            $this->registerPublishables();
        }

        $this->registerPixelCacheInvalidation();

        if (Config::boolean('laravel-biopage.routes_enabled', true)) {
            $this->registerRoutes();
        }
    }

    private function registerPublishables(): void
    {
        $configSource = __DIR__.'/../config/laravel-biopage.php';
        $viewsSource = __DIR__.'/../resources/views';
        $migrationSource = __DIR__.'/../database/migrations/create_laravel_biopage_tables.php.stub';
        $migrationTarget = database_path('migrations/'.Carbon::now()->format('Y_m_d_His').'_create_laravel_biopage_tables.php');

        $this->publishes([$configSource => config_path('laravel-biopage.php')], 'biopage-config');
        $this->publishes([$viewsSource => resource_path('views/vendor/laravel-biopage')], 'biopage-views');
        $this->publishes([$migrationSource => $migrationTarget], 'biopage-migrations');
        $this->publishes([
            $configSource => config_path('laravel-biopage.php'),
            $viewsSource => resource_path('views/vendor/laravel-biopage'),
            $migrationSource => $migrationTarget,
        ], 'biopage');
    }

    private function registerPixelCacheInvalidation(): void
    {
        $flushAttachedPages = static function (LinkPixel $pixel): void {
            /** @var string $pivotTable */
            $pivotTable = config('laravel-biopage.table_names.bio_page_pixel', 'bio_page_pixel');
            /** @var string $pagesTable */
            $pagesTable = config('laravel-biopage.table_names.bio_pages', 'bio_pages');

            if (! Schema::hasTable($pivotTable) || ! Schema::hasTable($pagesTable)) {
                return;
            }

            $pageIds = DB::table($pivotTable)
                ->where('link_pixel_id', $pixel->id)
                ->pluck('bio_page_id');

            /** @var Collection<int, BioPage> $pages */
            $pages = BioPage::query()->whereIn('id', $pageIds)->get();

            foreach ($pages as $page) {
                $page->flushCache();
            }
        };

        LinkPixel::saved($flushAttachedPages);
        LinkPixel::deleted($flushAttachedPages);
    }

    private function registerRoutes(): void
    {
        /** @var string|null $domain */
        $domain = config('laravel-biopage.domain');
        /** @var list<string> $middleware */
        $middleware = config('laravel-biopage.middleware', ['web']);

        $router = Route::middleware($middleware);

        if (is_string($domain) && $domain !== '') {
            $router = $router->domain($domain);
        }

        $uri = $this->app->make(BioPageUrlBuilder::class)->routeUri();

        $router->get($uri, [BioPageController::class, 'show'])
            ->where('handle', '[a-zA-Z0-9._\-]+')
            ->name('laravel-biopage.show');
    }
}
