<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** One user's saved, not-yet-generated booking preview. */
class BookingDraft extends Model
{
    protected $fillable = ['user_id', 'draft_key', 'payload', 'row_ids', 'label'];

    protected $casts = ['payload' => 'array', 'row_ids' => 'array'];

    /** Same key for the same set of source rows, whatever order they were picked in. */
    public static function keyFor(array $rowIds): string
    {
        $ids = array_values(array_unique(array_map('intval', $rowIds)));
        sort($ids);

        return md5(implode(',', $ids));
    }

    public static function forUser(?int $userId, array $rowIds): ?self
    {
        return $userId ? static::where('user_id', $userId)->where('draft_key', static::keyFor($rowIds))->first() : null;
    }

    public static function forget(?int $userId, array $rowIds): void
    {
        if ($userId) {
            static::where('user_id', $userId)->where('draft_key', static::keyFor($rowIds))->delete();
        }
    }
}
