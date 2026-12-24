<?php

namespace App\Support;

use App\Models\PaymentRequest;
use App\Models\PraApproval;
use App\Models\PraApprover;
use App\Models\User;

/**
 * The tabs of the Payment Requests workspace: every PRA screen this user may
 * open, in working order. One list feeds both the tab bar and the sidebar badge.
 *
 * Each tab repeats the rule of the route behind it, so a tab never answers 403.
 * The old check-and-approve queue and the departmental queue stay two tabs: they
 * have different permissions and must not be read as one list.
 */
final class PraTabs
{
    /** @return array<string, array{label: string, icon: string, url: string, badge: int}> */
    public static function for(?User $user): array
    {
        if (! $user) {
            return [];
        }

        $isAdmin = $user->hasRole('admin');
        $isSupplyChain = $user->hasRole('supply_chain');
        $hasStep = ! $isAdmin && $user->can('pra.departmental.act');
        $tabs = [];

        if ($isSupplyChain) {
            $tabs['pending'] = self::tab('Pending PI Payment', 'bi-hourglass-split', route('supply_chain.payment_requests.index'));
            $tabs['requests'] = self::tab('Payment Request List', 'bi-list-check', route('supply_chain.payment_requests.index', ['tab' => 'requests']));
            $tabs['my_status'] = self::tab('My PRA Status', 'bi-person-lines-fill', route('supply_chain.payment_requests.my_status'));
        }

        if ($hasStep) {
            $tabs['approvals'] = self::tab('Waiting for You', 'bi-inbox', route('pra_departmental.index'), PraQueueCount::forUser($user));
        }

        if (self::showsLegacyQueue($user)) {
            $tabs['legacy_approvals'] = self::tab('Old Process Approvals', 'bi-inbox', route('pra_approvals.index'), self::legacyPendingCount($user));
        }

        if ($hasStep || $isAdmin) {
            $tabs['history'] = self::tab('PRA History', 'bi-clock-history', route('pra_departmental.all'));
        }

        if ($isAdmin) {
            $tabs['admin_requests'] = self::tab('Manage Requests', 'bi-folder2-open', route('admin.payment_requests.index'));
            $tabs['steps'] = self::tab('Approval Steps', 'bi-list-ol', route('admin.pra-steps.index'));
            $tabs['routing'] = self::tab('Approval Routing', 'bi-diagram-3', route('admin.pra-routing.index'));

            if (self::showsApproverPool()) {
                $tabs['approvers'] = self::tab('PRA Approvers', 'bi-person-check', route('admin.pra-approvers.index'));
            }
        }

        if ($isSupplyChain || $isAdmin) {
            $tabs['extra_columns'] = self::tab('PRA Extra Columns', 'bi-layout-three-columns', route('admin.pra-extra-columns.index'));
        }

        if ($isAdmin) {
            $tabs['settings'] = self::tab('PI / PRA Settings', 'bi-gear', route('admin.payment-settings.edit'));
        }

        return $tabs;
    }

    /**
     * The one sidebar entry for all of the tabs, or null for a user with none.
     * It opens where work is waiting, otherwise at the first tab.
     *
     * @return array{label: string, icon: string, url: string, badge: int, active: bool}|null
     */
    public static function menuEntry(?User $user): ?array
    {
        $tabs = self::for($user);

        if ($tabs === []) {
            return null;
        }

        // Supply Chain and Admin run the whole module; everybody else only approves.
        $ownsModule = $user->hasRole('supply_chain') || $user->hasRole('admin');
        $waiting = collect($tabs)->firstWhere('badge', '>', 0);

        return [
            'label' => $ownsModule ? 'Payment Requests' : 'Payment Approvals',
            'icon' => $ownsModule ? 'bi-cash-coin' : 'bi-inbox',
            'url' => ($ownsModule || ! $waiting ? reset($tabs) : $waiting)['url'],
            'badge' => array_sum(array_column($tabs, 'badge')),
            'active' => request()->routeIs(
                'supply_chain.payment_requests.*', 'pra_departmental.*', 'pra_approvals.*',
                'admin.payment_requests.*', 'admin.payment-settings.*', 'admin.pra-*',
            ),
        ];
    }

    /**
     * The approver pool belongs to the OLD check-and-approve process: offered only
     * while somebody is in it, new PRAs use the old process, or an old PRA is open.
     */
    private static function showsApproverPool(): bool
    {
        try {
            return PraApprover::where('is_active', true)->exists()
                || ! PaymentRequestSettings::departmentalFlowEnabled()
                || PaymentRequest::where('flow_version', PaymentRequest::FLOW_LEGACY)
                    ->whereIn('status', ['pending_check', 'pending_approval', 'rejected'])->exists()
                || request()->routeIs('admin.pra-approvers.*');
        } catch (\Throwable $e) {
            return true;
        }
    }

    /** PRAs waiting on this user in the old check-and-approve process. */
    private static function legacyPendingCount(User $user): int
    {
        $waiting = fn (string $stage) => fn ($approval) => $approval
            ->where('approver_id', $user->id)->where('stage', $stage)->where('status', 'pending');

        return PaymentRequest::query()
            ->where(fn ($query) => $query
                ->where(fn ($q) => $q->where('status', 'pending_check')->whereHas('approvals', $waiting('check')))
                ->orWhere(fn ($q) => $q->where('status', 'pending_approval')->whereHas('approvals', $waiting('approve'))))
            ->count();
    }

    /** Only for someone who has, or ever had, a PRA on the old process. */
    private static function showsLegacyQueue(User $user): bool
    {
        return $user->can('approve-pra')
            && PraApproval::where('approver_id', $user->id)->where('sequence', PraApproval::SEQUENCE_LEGACY)->exists();
    }

    private static function tab(string $label, string $icon, string $url, int $badge = 0): array
    {
        return compact('label', 'icon', 'url', 'badge');
    }
}
