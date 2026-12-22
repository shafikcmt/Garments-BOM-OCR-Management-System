<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** One saved change of an export PO: [{field, old, new}, ...]. */
class ExportPoLog extends Model
{
    public const ACTIONS = ['created' => 'Entered', 'changed' => 'Changed', 'file' => 'PDF added', 'file_removed' => 'PDF removed', 'imported' => 'Added from Excel'];

    protected $fillable = ['export_po_id', 'user_id', 'action', 'reason', 'changes'];

    protected $casts = ['changes' => 'array'];

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
