<?php

namespace App\Models\Concerns;

use Illuminate\Database\Eloquent\Builder;

/**
 * Rows the production reports count: everything uploaded from Excel, and
 * typed-in rows once they are submitted. A draft stays out until submitted.
 * Used by the DPR and DHU entry models so the rule lives in one place.
 */
trait CountsInProductionReports
{
    public function scopeCounted(Builder $query): Builder
    {
        return $query->where(fn ($q) => $q->where('source', 'upload')->orWhere('status', '!=', 'draft'));
    }
}
