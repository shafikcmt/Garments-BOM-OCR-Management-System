<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** One Excel file sent to Production Reports: kept so an import can be traced back to its file and person. */
class ProductionReportUpload extends Model
{
    protected $fillable = [
        'type', 'original_name', 'path', 'status', 'row_count', 'date_from', 'date_to',
        'warnings', 'uploaded_by', 'imported_by', 'imported_at',
    ];

    protected $casts = ['warnings' => 'array', 'date_from' => 'date', 'date_to' => 'date', 'imported_at' => 'datetime'];

    public const TYPES = ['line_plan' => 'Line Plan', 'dpr' => 'Daily Production Report (DPR)', 'dhu' => 'Daily Sewing DHU Report', 'shipment' => 'Style Wise Shipment Plan'];

    public function uploader()
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }

    public function typeLabel(): string
    {
        return self::TYPES[$this->type] ?? $this->type;
    }
}
