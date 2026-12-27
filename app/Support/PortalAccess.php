<?php

namespace App\Support;

/**
 * The "Portal Access" switches on the Admin > Users form.
 *
 * Each switch is a named bundle of existing permissions, so an admin can give
 * somebody one everyday ability from their own portal without opening the full
 * permission matrix. A switch never invents a permission: it writes the ones
 * listed here as direct grants on the user, on top of whatever their role
 * already carries.
 *
 * To add a switch, add one entry below. The form, the save and the matrix
 * sync all read this list, so nothing else changes.
 */
final class PortalAccess
{
    /**
     * "group" names the heading the switch sits under on the form; switches
     * without one sit under "Portal Access".
     *
     * @return array<string, array{group?: string, label: string, description: string, icon: string, permissions: list<string>}>
     */
    public static function toggles(): array
    {
        return [
            'general_requisition' => [
                'label' => 'General Stock Requisition',
                'description' => 'Raise and follow their own Purchase Requisitions.',
                'icon' => 'bi-clipboard-check',
                'permissions' => ['store.requisition.view', 'store.requisition.create'],
            ],
            // General Stock purchasing sign-offs. Given per person, never by the
            // Supply Chain General role itself, so nobody approves their own work.
            'purchase_cs_check' => [
                'label' => 'Comparative Statement: Check',
                'description' => 'Check a Comparative Statement (the Manager - SCM box).',
                'icon' => 'bi-check2-square',
                'permissions' => ['store.purchase_cs.view', 'store.purchase_cs.review'],
            ],
            'purchase_cs_approve' => [
                'label' => 'Comparative Statement: Approve',
                'description' => 'Give the final approval on a Comparative Statement.',
                'icon' => 'bi-check2-circle',
                'permissions' => ['store.purchase_cs.view', 'store.purchase_cs.approve', 'store.purchase_po.view'],
            ],
            'purchase_po_check' => [
                'label' => 'Internal PO: Check',
                'description' => 'Check a purchase order (the Checked By box), the first of its two approvals.',
                'icon' => 'bi-check2-square',
                'permissions' => ['store.purchase_po.view', 'store.purchase_po.review'],
            ],
            'purchase_po_authorise' => [
                'label' => 'Internal PO: Authorise',
                'description' => 'Authorise a checked purchase order (the Authorised Signatory box), the second approval, so Store can receive against it.',
                'icon' => 'bi-patch-check',
                'permissions' => ['store.purchase_po.view', 'store.purchase_po.approve'],
            ],
            'purchase_po_edit' => [
                'label' => 'Internal PO: Edit after approval',
                'description' => 'Correct a purchase order (quantity, rate, remarks, terms) after it has been checked or authorised. Every change is recorded with a reason.',
                'icon' => 'bi-pencil-square',
                'permissions' => ['store.purchase_po.view', 'store.purchase_po.edit_approved'],
            ],

            // Production Reports entry points: each person enters or uploads one
            // kind of data and sees that data's own page. The Overview, which
            // compares them all, is a separate switch for management.
            'production_line_plan' => [
                'group' => 'Production Data Entry',
                'label' => 'Line Plan Entry',
                'description' => 'Enter the Line Plan or upload the Line Plan Excel, and see the Line Plan page.',
                'icon' => 'bi-calendar3',
                'permissions' => ['production_reports.line_plan.view', 'production_reports.line_plan.create'],
            ],
            'production_dpr' => [
                'group' => 'Production Data Entry',
                'label' => 'Daily Production Entry (DPR)',
                'description' => 'Enter each line\'s daily output or upload the DPR Excel.',
                'icon' => 'bi-pencil-square',
                'permissions' => ['production_reports.dpr.view', 'production_reports.dpr.create'],
            ],
            'production_dhu' => [
                'group' => 'Production Data Entry',
                'label' => 'DHU Quality Entry',
                'description' => 'Enter daily DHU or upload the DHU Excel, and see the DHU Quality page.',
                'icon' => 'bi-shield-check',
                'permissions' => ['production_reports.dhu.view', 'production_reports.dhu.create'],
            ],
            'production_shipment' => [
                'group' => 'Production Data Entry',
                'label' => 'Shipment Plan Entry',
                'description' => 'Add shipment rows or upload the Shipment Plan Excel, and see the Shipment page.',
                'icon' => 'bi-truck',
                'permissions' => ['production_reports.shipment.view', 'production_reports.shipment.create'],
            ],
            'production_machine' => [
                'group' => 'Production Data Entry',
                'label' => 'Machine Efficiency Upload',
                'description' => 'Upload the Machine Efficiency Excel, and see the Machine Efficiency page.',
                'icon' => 'bi-grid-3x3-gap',
                'permissions' => ['production_reports.machine.view', 'production_reports.machine.create'],
            ],
            'production_dashboard' => [
                'group' => 'Production Data Entry',
                'label' => 'View Production Dashboards',
                'description' => 'See the Overview, Sewing and Day Details pages that compare all production data.',
                'icon' => 'bi-speedometer2',
                'permissions' => ['production_reports.view'],
            ],
        ];
    }
}
