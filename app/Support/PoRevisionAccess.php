<?php

namespace App\Support;

use App\Models\BookingPo;
use App\Models\User;

/**
 * Who, besides Admin, may revise (re-generate) a generated PO / WO / Booking.
 *
 * Admin decides per PO, on Admin > PO Generate Control > Control (Edit Permission
 * and the authorized users), and saving there is what grants it:
 *
 *   Admin only                          nobody but Admin
 *   Only authorized Supply Chain users  the users Admin picked on that PO
 *   All users can edit                  every Supply Chain user (with the buyer's access)
 *
 * A PO Admin has never saved the control for, and one saved before this rule
 * existed (access_version below 1; its "authorized" list then only held every
 * Supply Chain user by default), is Admin only: nothing is granted by accident.
 * A lock on the PO (for everyone, the user's role, or the user) still stops it.
 */
class PoRevisionAccess
{
    public const VERSION = 1;

    public static function allows(BookingPo $bookingPo, ?User $user): bool
    {
        if (! $user) {
            return false;
        }

        if ($user->hasRole('admin')) {
            return true;
        }

        if (! $user->hasRole('supply_chain')) {
            return false;
        }

        $control = ($bookingPo->booking_data ?: [])['admin_control'] ?? null;

        if (! is_array($control) || (int) ($control['access_version'] ?? 0) < self::VERSION) {
            return false;
        }

        if (self::lockedFor($control, $user)) {
            return false;
        }

        return match ($control['edit_permission'] ?? 'admin_only') {
            'all_users' => true,
            'authorized_users' => in_array((int) $user->id, array_map('intval', (array) ($control['authorized_user_ids'] ?? [])), true),
            default => false,
        };
    }

    /** @param  array<string, mixed>  $control */
    private static function lockedFor(array $control, User $user): bool
    {
        if (! (bool) ($control['locked'] ?? false)) {
            return false;
        }

        return match ($control['lock_scope'] ?? 'all_users') {
            'specific_users' => in_array((int) $user->id, array_map('intval', (array) ($control['locked_user_ids'] ?? [])), true),
            'specific_roles' => $user->roles()->pluck('id')->map(fn ($id) => (int) $id)
                ->intersect(array_map('intval', (array) ($control['locked_role_ids'] ?? [])))->isNotEmpty(),
            default => true,
        };
    }
}
