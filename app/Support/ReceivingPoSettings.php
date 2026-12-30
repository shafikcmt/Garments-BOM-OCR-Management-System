<?php

namespace App\Support;

use App\Models\AppSetting;
use App\Models\User;

/**
 * Admin's rules for receiving General Stock against an Internal PO
 * (Admin > Requisition Setup > Receiving PO Rules).
 *
 * Until something is saved: a PO is required, every user who can record a
 * receiving may choose "Independent" with a reason, and every user who can edit a
 * receiving may change its PO. Admin may always do both.
 */
final class ReceivingPoSettings
{
    public const KEY = 'gs_receiving_po_rules';

    public const WHO_ALL = 'all';

    public const WHO_SELECTED = 'selected';

    /** @return array{required: bool, no_po_who: string, no_po_users: list<int>, change_po_who: string, change_po_users: list<int>} */
    public static function all(): array
    {
        $saved = json_decode((string) AppSetting::get(self::KEY, ''), true);
        $saved = is_array($saved) ? $saved : [];

        $who = fn (string $key) => ($saved[$key] ?? null) === self::WHO_SELECTED ? self::WHO_SELECTED : self::WHO_ALL;
        $ids = fn (string $key) => array_values(array_unique(array_map('intval', (array) ($saved[$key] ?? []))));

        return [
            'required' => (bool) ($saved['required'] ?? true),
            'no_po_who' => $who('no_po_who'),
            'no_po_users' => $ids('no_po_users'),
            'change_po_who' => $who('change_po_who'),
            'change_po_users' => $ids('change_po_users'),
        ];
    }

    /** @param array<string, mixed> $values */
    public static function save(array $values): void
    {
        AppSetting::put(self::KEY, json_encode([
            'required' => (bool) $values['required'],
            'no_po_who' => $values['no_po_who'],
            'no_po_users' => array_values(array_map('intval', $values['no_po_users'] ?? [])),
            'change_po_who' => $values['change_po_who'],
            'change_po_users' => array_values(array_map('intval', $values['change_po_users'] ?? [])),
        ]));
    }

    public static function required(): bool
    {
        return self::all()['required'];
    }

    /** May this user receive an item that has no PO? While a PO is optional, everyone may. */
    public static function mayReceiveWithoutPo(?User $user): bool
    {
        $rules = self::all();

        return ! $rules['required'] || self::allowed($user, $rules['no_po_who'], $rules['no_po_users']);
    }

    /** May this user add, change or remove the PO of a recorded receiving? (On top of the edit right.) */
    public static function mayChangePo(?User $user): bool
    {
        $rules = self::all();

        return self::allowed($user, $rules['change_po_who'], $rules['change_po_users']);
    }

    /** @param list<int> $ids */
    private static function allowed(?User $user, string $who, array $ids): bool
    {
        return $user !== null
            && ($who === self::WHO_ALL || in_array((int) $user->id, $ids, true) || $user->hasRole('admin'));
    }
}
