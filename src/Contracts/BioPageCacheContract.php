<?php

declare(strict_types=1);

namespace Linkxtr\Biopage\Contracts;

use Linkxtr\Biopage\DTOs\CachedBioPage;

/**
 * Contract for caching serialized public bio page payloads.
 */
interface BioPageCacheContract
{
    /**
     * Retrieve a cached bio page payload by cache key.
     */
    public function get(string $key): ?CachedBioPage;

    /**
     * Store a bio page payload in the cache.
     */
    public function put(string $key, CachedBioPage $page): void;

    /**
     * Remove a cached bio page payload by cache key.
     */
    public function forget(string $key): void;
}
