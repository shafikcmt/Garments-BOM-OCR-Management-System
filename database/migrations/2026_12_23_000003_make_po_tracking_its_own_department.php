<?php

use App\Support\DepartmentRoles;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Export/Import Tracking (role po_tracking) becomes a department of its own instead of a role inside Supply
 * Chain. A user's department is read from their role, so users who already hold
 * the role move with it and lose nothing.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! DB::table('departments')->where('key', 'po_tracking')->exists()) {
            DB::table('departments')->insert([
                'key' => 'po_tracking', 'label' => 'Export/Import Tracking', 'is_active' => true,
                'sort_order' => (int) DB::table('departments')->max('sort_order') + 1,
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        $this->move('po_tracking', true);
    }

    public function down(): void
    {
        $this->move('supply_chain', false);
        DB::table('departments')->where('key', 'po_tracking')->delete();
        DepartmentRoles::refresh();
    }

    private function move(string $department, bool $primary): void
    {
        DB::table('department_roles')->updateOrInsert(
            ['role_name' => 'po_tracking'],
            ['department_key' => $department, 'is_primary' => $primary, 'sort_order' => 50, 'updated_at' => now()],
        );
        DepartmentRoles::refresh();
    }
};
