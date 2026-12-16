<?php

declare(strict_types=1);

namespace Linkxtr\Biopage\Services;

/**
 * Resolves public paths, route patterns, and canonical external URLs for bio pages.
 */
final class BioPageUrlBuilder
{
    /**
     * Build the route URI template matching the configured prefix mode ('@', '', or path).
     */
    public function routeUri(): string
    {
        $prefix = $this->trimmedPrefix();

        if ($prefix === '') {
            return '{handle}';
        }

        if ($prefix === '@') {
            return '@{handle}';
        }

        return $prefix.'/{handle}';
    }

    /**
     * Build the relative public URL path for a given handle.
     */
    public function publicPath(string $handle): string
    {
        $normalized = strtolower(trim($handle));
        $prefix = $this->trimmedPrefix();

        if ($prefix === '') {
            return $normalized;
        }

        if ($prefix === '@') {
            return '@'.$normalized;
        }

        return $prefix.'/'.$normalized;
    }

    /**
     * Build the full canonical public URL honoring base_url, domain, prefix, and ?src=qr.
     */
    public function publicUrl(string $handle, bool $qr = false): string
    {
        $path = $this->publicPath($handle);
        $baseUrl = config('laravel-biopage.base_url');
        $domain = config('laravel-biopage.domain');

        if (is_string($baseUrl) && trim($baseUrl) !== '') {
            $url = rtrim(trim($baseUrl), '/').'/'.$path;
        } elseif (is_string($domain) && trim($domain) !== '') {
            $url = 'https://'.rtrim(trim($domain), '/').'/'.$path;
        } else {
            $url = url($path);
        }

        if (! $qr) {
            return $url;
        }

        $param = config('laravel-biopage.tracking.qr_query_param', 'src');
        $value = config('laravel-biopage.tracking.qr_query_value', 'qr');
        $queryParam = is_string($param) && $param !== '' ? $param : 'src';
        $queryValue = is_string($value) && $value !== '' ? $value : 'qr';
        $separator = str_contains($url, '?') ? '&' : '?';

        return $url.$separator.rawurlencode($queryParam).'='.rawurlencode($queryValue);
    }

    private function trimmedPrefix(): string
    {
        $configured = config('laravel-biopage.prefix', '@');

        return is_string($configured) ? trim($configured, '/') : '';
    }
}
