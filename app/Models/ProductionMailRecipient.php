<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** One person (or shared mailbox) that receives the daily production summary mail. */
class ProductionMailRecipient extends Model
{
    public const REPORT = 'daily_production';

    public const TYPES = ['to' => 'To', 'cc' => 'Cc', 'bcc' => 'Bcc'];

    protected $fillable = ['email', 'name', 'recipient_type', 'report_type', 'is_active', 'user_id', 'created_by'];

    protected $casts = ['is_active' => 'boolean'];

    public function scopeActive($q)
    {
        return $q->where('is_active', true)->where('report_type', self::REPORT);
    }

    public function label(): string
    {
        return $this->name ? $this->name.' ('.$this->email.')' : $this->email;
    }
}
