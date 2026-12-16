<?php

declare(strict_types=1);

namespace Linkxtr\Biopage\Services;

use Illuminate\Contracts\Cache\Repository as CacheRepository;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Config;
use Linkxtr\Biopage\Contracts\BioPageCacheContract;
use Linkxtr\Biopage\DTOs\CachedBioPage;

/**
 * Laravel cache-backed store for serialized public bio pages.
 */
final class LaravelBioPageCache implements BioPageCacheContract
{
    /**
     * Retrieve a cached bio page DTO by cache key.
     */
    public function get(string $key): ?CachedBioPage
    {
        if (! $this->isEnabled()) {
            return null;
        }

        $cached = $this->store()->get($this->cacheKey($key));

        return $cached instanceof CachedBioPage ? $cached : null;
    }

    /**
     * Persist a cached bio page DTO with configured TTL.
     */
    public function put(string $key, CachedBioPage $page): void
    {
        if (! $this->isEnabled()) {
            return;
        }

        /** @var int $ttl */
        $ttl = config('laravel-biopage.cache.ttl_seconds', 86400);

        $this->store()->put($this->cacheKey($key), $page, $ttl);
    }

    /**
     * Invalidate a cached bio page entry by key.
     */
    public function forget(string $key): void
    {
        $this->store()->forget($this->cacheKey($key));
    }

    private function isEnabled(): bool
    {
        return Config::boolean('laravel-biopage.cache.enabled', true);
    }

    private function cacheKey(string $key): string
    {
        /** @var string $prefix */
        $prefix = config('laravel-biopage.cache.prefix', 'laravel-biopage:handle:');

        return $prefix.$key;
    }

    private function store(): CacheRepository
    {
        $store = config('laravel-biopage.cache.store');

        return is_string($store) && $store !== ''
            ? Cache::store($store)
            : Cache::store();
    }
}
