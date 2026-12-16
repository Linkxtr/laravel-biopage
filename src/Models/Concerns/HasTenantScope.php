<?php

declare(strict_types=1);

namespace Linkxtr\Biopage\Models\Concerns;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Provides configurable tenant query scoping and tenant ID resolution.
 */
trait HasTenantScope
{
    /**
     * Apply tenant filtering to any Eloquent builder when a tenant ID is provided.
     *
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $query
     * @return Builder<TModel>
     */
    public static function applyTenantFilter(Builder $query, ?string $tenantId): Builder
    {
        if ($tenantId === null || $tenantId === '') {
            return $query;
        }

        return $query->where($query->qualifyColumn(self::configuredTenancyColumn()), $tenantId);
    }

    /**
     * Scope query to a specific tenant identifier using the configured tenancy column.
     *
     * @param  Builder<static>  $query
     * @return Builder<static>
     */
    public function scopeForTenant(Builder $query, ?string $tenantId): Builder
    {
        return self::applyTenantFilter($query, $tenantId);
    }

    /**
     * Resolve the normalized string tenant identifier from this model instance.
     */
    public function resolveTenantId(): ?string
    {
        $value = $this->getAttribute(self::configuredTenancyColumn());

        if (is_string($value) && $value !== '') {
            return $value;
        }

        if (is_int($value)) {
            return (string) $value;
        }

        return null;
    }

    private static function configuredTenancyColumn(): string
    {
        $configured = config('laravel-biopage.tenancy.column');

        return is_string($configured) && $configured !== '' ? $configured : 'tenant_id';
    }
}
