<?php

declare(strict_types=1);

namespace Linkxtr\Biopage\Services;

use Carbon\Carbon;
use Illuminate\Http\Request;
use Linkxtr\Biopage\Contracts\BioPageCacheContract;
use Linkxtr\Biopage\DTOs\CachedBioPage;
use Linkxtr\Biopage\Exceptions\BioPageArchivedException;
use Linkxtr\Biopage\Exceptions\BioPageNotFoundException;
use Linkxtr\Biopage\Models\BioPage;

/**
 * Cache-first public bio page resolver, QR scan detector, and salted IP hasher.
 */
final readonly class BioPageResolutionEngine
{
    public function __construct(
        private BioPageCacheContract $cache,
        private HandleValidator $handleValidator,
    ) {}

    /**
     * Resolve a bio page payload by handle using cache-first lookup.
     */
    public function resolveByHandle(string $handle, ?string $tenantId = null): CachedBioPage
    {
        $normalized = $this->handleValidator->normalize($handle);
        $cacheKey = $this->buildCacheKey($normalized, $tenantId);

        $cached = $this->cache->get($cacheKey);
        if ($cached instanceof CachedBioPage) {
            return $cached;
        }

        $query = BioPage::query()
            ->with(['blocks.link', 'pixels'])
            ->where('handle', $normalized);

        /** @var BioPage|null $page */
        $page = BioPage::applyTenantFilter($query, $tenantId)->first();

        if (! $page instanceof BioPage) {
            throw new BioPageNotFoundException("Bio page not found for handle: {$normalized}");
        }

        $cachedPage = $page->toCachedBioPage();
        $this->cache->put($cacheKey, $cachedPage);

        return $cachedPage;
    }

    /**
     * Resolve a bio page and assert it is publicly published.
     */
    public function resolvePublishedByHandle(string $handle, ?string $tenantId = null): CachedBioPage
    {
        $cached = $this->resolveByHandle($handle, $tenantId);

        if ($cached->isArchived()) {
            throw new BioPageArchivedException("Bio page is archived for handle: {$cached->handle}");
        }

        if (! $cached->isPublished()) {
            throw new BioPageNotFoundException("Bio page is not published for handle: {$cached->handle}");
        }

        return $cached;
    }

    /**
     * Invalidate cache keys for a handle (and optional tenant namespace).
     */
    public function forgetCachedHandle(string $handle, ?string $tenantId = null): void
    {
        $normalized = $this->handleValidator->normalize($handle);
        $this->cache->forget($normalized);

        $scopedKey = $this->buildCacheKey($normalized, $tenantId);
        if ($scopedKey !== $normalized) {
            $this->cache->forget($scopedKey);
        }
    }

    /**
     * Determine whether an incoming request carries the QR scan attribution parameter.
     */
    public function isQrScan(Request $request): bool
    {
        $param = config('laravel-biopage.tracking.qr_query_param', 'src');
        $expected = config('laravel-biopage.tracking.qr_query_value', 'qr');

        $queryParam = is_string($param) && $param !== '' ? $param : 'src';
        $queryExpected = is_string($expected) && $expected !== '' ? $expected : 'qr';
        $value = $request->query($queryParam);

        return is_string($value) && $value === $queryExpected;
    }

    /**
     * Compute a privacy-preserving monthly rotating HMAC-SHA256 hash of the client IP.
     */
    public function buildIpHash(Request $request): string
    {
        $configuredSalt = config('laravel-biopage.privacy.ip_hash_salt');
        $appKey = config('app.key');

        $baseSalt = is_string($configuredSalt) && $configuredSalt !== ''
            ? $configuredSalt
            : (is_string($appKey) && $appKey !== '' ? $appKey : 'laravel-biopage-default-salt');

        $monthlySalt = $baseSalt.'-'.Carbon::now()->format('Y-m');
        $clientIp = $request->ip() ?? '127.0.0.1';

        return hash_hmac('sha256', $clientIp, $monthlySalt);
    }

    private function buildCacheKey(string $normalizedHandle, ?string $tenantId): string
    {
        if ($tenantId !== null && $tenantId !== '') {
            return $tenantId.':'.$normalizedHandle;
        }

        return $normalizedHandle;
    }
}
