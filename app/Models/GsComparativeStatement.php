<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * General Stock purchasing: a Comparative Statement (CS).
 *
 * Compares the suppliers' rates for approved Purchase Requisition lines and
 * records which supplier is chosen for each line. An approved CS is what an
 * Internal PO is made from. See migration 2026_11_05_000001.
 *
 * Sign-off boxes follow the printed form: Prepared (Jr. Executive - SCM),
 * Checked (Manager - SCM), Approved By.
 */
class GsComparativeStatement extends Model
{
    public const STATUS_DRAFT = 'draft';
    public const STATUS_SUBMITTED = 'submitted';
    public const STATUS_CHECKED = 'checked';
    public const STATUS_APPROVED = 'approved';
    public const STATUS_CANCELLED = 'cancelled';

    protected $table = 'gs_comparative_statements';

    protected $fillable = [
        'cs_no', 'cs_date', 'status',
        'form_code', 'form_issue_date', 'form_version_no', 'form_revision_no',
        'recommendation', 'approver_note', 'remarks', 'signatories', 'signatories_custom',
        'prepared_by', 'prepared_at', 'prepared_as_id', 'checked_by', 'checked_at', 'approved_by', 'approved_at',
        'return_note', 'returned_by', 'returned_at', 'cancel_reason', 'created_by',
    ];

    protected $casts = [
        'cs_date' => 'date',
        'signatories' => 'array',
        'signatories_custom' => 'boolean',
        'prepared_at' => 'datetime',
        'checked_at' => 'datetime',
        'approved_at' => 'datetime',
        'returned_at' => 'datetime',
    ];

    public const SIGN_ROLES = [
        'prepared' => 'Name of the preparer',
        'checked' => 'Name of the checker',
        'approved' => 'Name of the approver',
        'blank' => 'Blank signature line',
    ];

    public const MAX_SIGNATORIES = 5;

    public const SIGN_SETTING = 'cs_signatories';

    /** The three boxes every sheet printed before this was configurable; kept for sheets that stored none. @return list<array{label: string, role: string}> */
    public static function standardSignatories(): array
    {
        return [
            ['label' => 'Jr. Executive - SCM', 'role' => 'prepared'],
            ['label' => 'Manager - SCM', 'role' => 'checked'],
            ['label' => 'Approved By', 'role' => 'approved'],
        ];
    }

    /** The boxes a NEW sheet starts with: Admin > Settings > CS Signatures, else the standard three. @return list<array{label: string, role: string}> */
    public static function defaultSignatories(): array
    {
        $saved = json_decode((string) \App\Models\AppSetting::get(self::SIGN_SETTING, ''), true);

        return self::cleanSignatories(is_array($saved) ? $saved : []) ?: self::standardSignatories();
    }

    /** @return list<array{label: string, role: string}> */
    public static function cleanSignatories(array $boxes): array
    {
        return collect($boxes)
            ->filter(fn ($b) => is_array($b) && filled($b['label'] ?? null))
            ->take(self::MAX_SIGNATORIES)
            ->map(fn ($b) => [
                'label' => trim((string) $b['label']),
                'role' => array_key_exists($b['role'] ?? '', self::SIGN_ROLES) ? $b['role'] : 'blank',
            ])->values()->all();
    }

    /**
     * Boxes printed under the recommendation. A sheet follows Admin > CS Signatures
     * (so a changed setting reaches sheets already made) unless its maker changed
     * the boxes on that one sheet.
     *
     * @return list<array{label: string, role: string}>
     */
    public function signBoxes(): array
    {
        if ($this->signatories_custom) {
            return self::cleanSignatories($this->signatories ?? []) ?: self::defaultSignatories();
        }

        return self::defaultSignatories();
    }

    /** @return array<string, string> */
    public static function statusLabels(): array
    {
        return [
            self::STATUS_DRAFT => 'Draft',
            self::STATUS_SUBMITTED => 'Waiting for Check',
            self::STATUS_CHECKED => 'Waiting for Approval',
            self::STATUS_APPROVED => 'Approved',
            self::STATUS_CANCELLED => 'Cancelled',
        ];
    }

    public function statusLabel(): string
    {
        return self::statusLabels()[$this->status] ?? $this->status;
    }

    /** Only a draft (new, or sent back) may be edited. */
    public function isEditable(): bool
    {
        return $this->status === self::STATUS_DRAFT;
    }

    public function isApproved(): bool
    {
        return $this->status === self::STATUS_APPROVED;
    }

    public function suppliers()
    {
        return $this->hasMany(GsCsSupplier::class, 'gs_comparative_statement_id')->orderBy('sort_order')->orderBy('id');
    }

    public function items()
    {
        return $this->hasMany(GsCsItem::class, 'gs_comparative_statement_id')->orderBy('sort_order')->orderBy('id');
    }

    public function purchaseOrders()
    {
        return $this->hasMany(GsPurchaseOrder::class, 'gs_comparative_statement_id');
    }

    public function preparedBy()
    {
        return $this->belongsTo(User::class, 'prepared_by');
    }

    /** The default preparer printed in the Prepared box when a manager prepared the sheet. */
    public function preparedAs()
    {
        return $this->belongsTo(User::class, 'prepared_as_id');
    }

    /** Whether a manager (someone who can check Comparative Statements) submitted this sheet. */
    public function preparedByManager(): bool
    {
        return (bool) $this->preparedBy?->can('store.purchase_cs.review');
    }

    /**
     * Whose name the Prepared box prints. When a manager prepared the sheet, that is the
     * default preparer from Purchase Setup (also for sheets made before it existed);
     * otherwise the person who submitted it.
     */
    public function preparerShown(): ?User
    {
        if ($this->preparedAs) {
            return $this->preparedAs;
        }

        if ($this->preparedByManager()) {
            $default = \App\Support\PurchasingSettings::csDefaultPreparer();

            if ($default && $default->id !== $this->prepared_by) {
                return $default;
            }
        }

        return $this->preparedBy;
    }

    /**
     * Whose name the Manager - SCM (checked) box prints. A manager who prepared the sheet is
     * its manager signature, so that is them, not whoever else clicked Check on an older sheet.
     */
    public function checkerShown(): ?User
    {
        if ($this->checked_by && $this->preparedByManager()) {
            return $this->preparedBy;
        }

        return $this->checkedBy;
    }

    /**
     * The signer's saved signature image (My Profile) for the printed box, or null: Admin has
     * the setting off, the sheet is still a draft, or the person has no signature uploaded.
     * $embed gives a data: URI for the PDF.
     */
    public function signatureSrc(?User $user, bool $embed = false): ?string
    {
        if (! $user || $this->status === self::STATUS_DRAFT || ! \App\Support\PurchasingSettings::csShowSignature() || ! $user->hasSignature()) {
            return null;
        }

        $disk = \Illuminate\Support\Facades\Storage::disk('public');

        return $embed
            ? 'data:'.($disk->mimeType($user->signature_path) ?: 'image/png').';base64,'.base64_encode($disk->get($user->signature_path))
            : $disk->url($user->signature_path);
    }

    public function checkedBy()
    {
        return $this->belongsTo(User::class, 'checked_by');
    }

    public function approvedBy()
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function returnedBy()
    {
        return $this->belongsTo(User::class, 'returned_by');
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function scopeStatus(Builder $query, ?string $status): Builder
    {
        return $status ? $query->where('status', $status) : $query;
    }

    /**
     * What one supplier's column adds up to, over every line it quoted.
     * Needs items.quotes loaded.
     */
    public function totalFor(GsCsSupplier $supplier): float
    {
        $total = 0.0;

        foreach ($this->items as $item) {
            $price = $item->quoteFor($supplier->id)?->unit_price;

            if ($price !== null) {
                $total += (float) $item->qty * (float) $price;
            }
        }

        return round($total, 2);
    }

    /** What the chosen supplier of every line comes to in all. Needs items.quotes loaded. */
    public function chosenTotal(): float
    {
        $total = 0.0;

        foreach ($this->items as $item) {
            $price = $item->selectedQuote()?->unit_price;

            if ($price !== null) {
                $total += (float) $item->qty * (float) $price;
            }
        }

        return round($total, 2);
    }
}
