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

    public const TYPES = ['line_plan' => 'Line Plan', 'dpr' => 'Daily Production Report (DPR)', 'dhu' => 'Daily Sewing DHU Report', 'shipment' => 'Style Wise Shipment Plan', 'machine' => 'Machine Efficiency Report'];

    /**
     * The permission that lets a person upload one file type without the
     * all-types "Upload Excel" right: whoever may enter that data by hand may
     * also bring it in from Excel. Gives the per-user entry points on the
     * Admin > Users form (App\Support\PortalAccess) their upload half.
     */
    public const TYPE_PERMISSIONS = [
        'line_plan' => 'production_reports.line_plan.create',
        'dpr' => 'production_reports.dpr.create',
        'dhu' => 'production_reports.dhu.create',
        'shipment' => 'production_reports.shipment.create',
        'machine' => 'production_reports.machine.create',
    ];

    /**
     * File types this person may upload. "Upload Excel" (upload.create) still
     * means every type, as before; otherwise one type per entry permission.
     *
     * @return list<string>
     */
    public static function allowedTypes(?User $user): array
    {
        if (! $user) {
            return [];
        }
        if ($user->can('production_reports.upload.create')) {
            return array_keys(self::TYPES);
        }

        return array_values(array_filter(array_keys(self::TYPES), fn ($t) => $user->can(self::TYPE_PERMISSIONS[$t])));
    }

    public static function mayUpload(?User $user, string $type): bool
    {
        return in_array($type, self::allowedTypes($user), true);
    }

    public function uploader()
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }

    public function typeLabel(): string
    {
        return self::TYPES[$this->type] ?? $this->type;
    }
}
