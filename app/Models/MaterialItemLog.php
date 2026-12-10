<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** One line of a Material Item's history: who did what, and which details changed. */
class MaterialItemLog extends Model
{
    protected $fillable = ['material_item_id', 'user_id', 'action', 'changes'];

    protected $casts = ['changes' => 'array'];

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
