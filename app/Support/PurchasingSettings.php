<?php

namespace App\Support;

use App\Models\AppSetting;
use App\Models\User;

/**
 * Admin-managed settings for General Stock purchasing: what a NEW Internal PO
 * is printed with, the titles of its two signature boxes, and who may give each
 * purchase approval.
 *
 * The built-in values live in config/purchasing.php and are the fallback, so
 * nothing changes until somebody saves a value here. A PO keeps the values it
 * was created with: editing the defaults never rewrites an existing PO.
 */
final class PurchasingSettings
{
    public const KEY_PO_DEFAULTS = 'gs_po_defaults';

    public const KEY_PO_SIGN = 'gs_po_sign_labels';

    public const KEY_PO_NUMBER = 'gs_po_number_pattern';

    /** What a PO number pattern can contain. @return array<string, string> token => meaning */
    public static function poNumberTokens(): array
    {
        return [
            '{PO}' => 'PO prefix',
            '{FY}' => 'Financial year, 26-27',
            '{YYYY}' => 'Calendar year, 2026',
            '{YY}' => 'Year, 26',
            '{MON}' => 'Month in letters, NOV',
            '{MM}' => 'Month, 11',
            '{DD}' => 'Day, 28',
            '{DATE}' => 'Date as DDMMYY, 281126',
            '{UNIT}' => 'Unit code, T',
            '{SUP}' => 'Supplier, up to 3 letters, KTC',
            '{USER}' => 'Creator, 2 letters, SS',
            '{SEQ}' => 'Serial number, 009 (required)',
        ];
    }

    /** The standard PO number: NOV-26-KTC-SS-009 = month, year, supplier, creator, serial. */
    public const DEFAULT_PO_NUMBER = '{MON}-{YY}-{SUP}-{USER}-{SEQ}';

    /** The saved pattern, else the standard one. */
    public static function poNumberPattern(): string
    {
        $pattern = trim((string) AppSetting::get(self::KEY_PO_NUMBER, ''));

        return $pattern !== '' ? $pattern : self::DEFAULT_PO_NUMBER;
    }

    public static function savePoNumberPattern(?string $pattern): void
    {
        AppSetting::put(self::KEY_PO_NUMBER, trim((string) $pattern));
    }

    public const KEY_CS_PREPARER = 'gs_cs_default_preparer';

    public const KEY_CS_SHOW_SIGNATURE = 'gs_cs_show_signature';

    /** Whether a Comparative Statement prints the signers' saved signature images. On unless Admin turns it off. */
    public static function csShowSignature(): bool
    {
        return (string) AppSetting::get(self::KEY_CS_SHOW_SIGNATURE, '1') !== '0';
    }

    public static function saveCsShowSignature(bool $on): void
    {
        AppSetting::put(self::KEY_CS_SHOW_SIGNATURE, $on ? '1' : '0');
    }

    /**
     * The person printed in the Prepared box of a Comparative Statement that a
     * manager prepared (a manager does not appear as their own junior).
     */
    public static function csDefaultPreparer(): ?User
    {
        $id = (int) AppSetting::get(self::KEY_CS_PREPARER, 0);

        return $id > 0 ? User::query()->where('status', 1)->find($id) : null;
    }

    public static function saveCsDefaultPreparer(?int $userId): void
    {
        AppSetting::put(self::KEY_CS_PREPARER, (string) ($userId ?: ''));
    }

    /**
     * The fields of the PO format. `admin_only` fields are shown read-only to a
     * team head (the company BIN is a legal identifier).
     *
     * @return array<string, array{label: string, rows: int, hint: string, admin_only?: bool}>
     */
    public static function poFields(): array
    {
        return [
            'invoice_to' => ['label' => 'Bill to / company block', 'rows' => 3, 'hint' => 'Printed under the company name at the top of the PO.'],
            'consignee' => ['label' => 'Consignee (ship to)', 'rows' => 2, 'hint' => 'Where the goods are delivered.'],
            'destination' => ['label' => 'Destination', 'rows' => 1, 'hint' => 'Short place name.'],
            'dispatched_through' => ['label' => 'Dispatched through', 'rows' => 1, 'hint' => 'For example Vendor Transport.'],
            'payment_terms' => ['label' => 'Mode / terms of payment', 'rows' => 2, 'hint' => 'Used when the supplier has no terms of its own.'],
            'delivery_terms' => ['label' => 'Terms of delivery', 'rows' => 3, 'hint' => 'One line per term.'],
            'remarks' => ['label' => 'Remarks', 'rows' => 3, 'hint' => 'One line per remark; printed as a numbered list.'],
            'due_on' => ['label' => 'Due on (each line)', 'rows' => 1, 'hint' => 'For example ASAP.'],
            'bin_number' => ['label' => 'Company BIN', 'rows' => 1, 'hint' => 'Printed on every PO. Only Admin can change it.', 'admin_only' => true],
        ];
    }

    /** Saved value if there is one (even blank), else the built-in default. @return array<string, string|null> */
    public static function poDefaults(): array
    {
        $saved = json_decode((string) AppSetting::get(self::KEY_PO_DEFAULTS, ''), true);
        $saved = is_array($saved) ? $saved : [];
        $defaults = (array) config('purchasing.po_defaults');

        $merged = [];
        foreach (array_keys(self::poFields()) as $key) {
            $merged[$key] = array_key_exists($key, $saved) ? $saved[$key] : ($defaults[$key] ?? null);
        }

        return $merged;
    }

    /** @param array<string, mixed> $values */
    public static function savePoDefaults(array $values, bool $isAdmin): void
    {
        $current = self::poDefaults();

        foreach (self::poFields() as $key => $field) {
            if (! array_key_exists($key, $values)) {
                continue;
            }
            if (($field['admin_only'] ?? false) && ! $isAdmin) {
                continue;
            }
            $current[$key] = trim((string) $values[$key]);
        }

        AppSetting::put(self::KEY_PO_DEFAULTS, json_encode($current));
    }

    /** @return array{checked: string, authorised: string} */
    public static function poSignLabels(): array
    {
        $saved = json_decode((string) AppSetting::get(self::KEY_PO_SIGN, ''), true);
        $saved = is_array($saved) ? $saved : [];

        return [
            'checked' => trim((string) ($saved['checked'] ?? '')) ?: 'Checked By',
            'authorised' => trim((string) ($saved['authorised'] ?? '')) ?: 'Authorised Signatory',
        ];
    }

    public static function savePoSignLabels(?string $checked, ?string $authorised): void
    {
        AppSetting::put(self::KEY_PO_SIGN, json_encode([
            'checked' => trim((string) $checked),
            'authorised' => trim((string) $authorised),
        ]));
    }

    /** Who may open and change these settings: Admin, or the head of a department. */
    public static function mayManage(?User $user): bool
    {
        return $user !== null && ($user->hasRole('admin') || $user->isDepartmentAdmin());
    }

    /**
     * The approval points of purchasing, each backed by a Portal Access switch,
     * so assigning someone here and ticking the switch on their user form are the
     * same grant.
     *
     * @return array<string, array{label: string, description: string, permissions: list<string>}>
     */
    public static function approvalPoints(): array
    {
        $toggles = PortalAccess::toggles();

        return collect(['purchase_cs_check', 'purchase_cs_approve', 'purchase_po_check', 'purchase_po_authorise', 'purchase_po_edit'])
            ->mapWithKeys(fn ($key) => [$key => [
                'label' => $toggles[$key]['label'],
                'description' => $toggles[$key]['description'],
                'permissions' => $toggles[$key]['permissions'],
            ]])->all();
    }
}
