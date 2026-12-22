<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** One uploaded buyer PO PDF. It can hold several POs. */
class ExportPoFile extends Model
{
    protected $fillable = ['buyer_id', 'original_name', 'file_path', 'file_size', 'sha256', 'text', 'uploaded_by'];

    public function buyer()
    {
        return $this->belongsTo(Buyer::class)->withTrashed();
    }

    public function uploader()
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }

    public function pos()
    {
        return $this->belongsToMany(ExportPo::class, 'export_po_file')->withTimestamps()->orderBy('po_no');
    }

    /** The first page (from 1) that shows this text, or null. */
    public function pageOf(?string $needle): ?int
    {
        $needle = trim((string) $needle);
        $at = $needle === '' ? false : mb_stripos((string) $this->text, $needle);

        return $at === false ? null : substr_count(mb_substr((string) $this->text, 0, $at), "\f") + 1;
    }

    /** The person who uploaded it can take it back; anyone else needs the delete right. */
    public function mayBeDeletedBy(User $user): bool
    {
        return $user->can('po_tracking.delete')
            || ($user->can('po_tracking.create') && (int) $this->uploaded_by === (int) $user->id);
    }
}
