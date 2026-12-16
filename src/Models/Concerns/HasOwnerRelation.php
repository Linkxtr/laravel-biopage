<?php

declare(strict_types=1);

namespace Linkxtr\Biopage\Models\Concerns;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/**
 * Provides an optional polymorphic owner relationship for multi-owner setups.
 */
trait HasOwnerRelation
{
    /**
     * Polymorphic owner relationship when owner tracking is enabled.
     *
     * @return MorphTo<Model, $this>
     */
    public function owner(): MorphTo
    {
        return $this->morphTo('owner');
    }
}
