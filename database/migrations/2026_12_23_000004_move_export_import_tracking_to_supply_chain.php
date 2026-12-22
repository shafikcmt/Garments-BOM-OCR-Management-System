<?php

use App\Support\DepartmentRoles;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * The Export/Import Tracking role (po_tracking) sits in the Supply Chain
 * department (owner's decision). It stays closed to every BOM / OCR screen:
 * the KeepToPoTracking middleware asks the role, not the department.
 */
return new class extends Migration
{
    public function up(): void
    {
        $this->move('supply_chain', false);

        // The department made for this role alone goes, unless an admin put another role in it.
        if (! DB::table('department_roles')->where('department_key', 'po_tracking')->exists()) {
            DB::table('departments')->where('key', 'po_tracking')->delete();
        }
        DepartmentRoles::refresh();
    }

    public function down(): void
    {
        if (! DB::table('departments')->where('key', 'po_tracking')->exists()) {
            DB::table('departments')->insert([
                'key' => 'po_tracking', 'label' => 'Export/Import Tracking', 'is_active' => true,
                'sort_order' => (int) DB::table('departments')->max('sort_order') + 1,
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }
        $this->move('po_tracking', true);
        DepartmentRoles::refresh();
    }

    private function move(string $department, bool $primary): void
    {
        DB::table('department_roles')->updateOrInsert(
            ['role_name' => 'po_tracking'],
            ['department_key' => $department, 'is_primary' => $primary, 'sort_order' => 50, 'updated_at' => now()],
        );
    }
};
