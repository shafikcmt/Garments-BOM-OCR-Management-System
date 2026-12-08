<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Requisition Tracker (Supply Chain General): the manual "requisition tracker" workbook, one row
 * per requisition line.
 *
 * Lines raised in the system need no table of their own: the tracker reads them from the
 * requisitions, CS, PO and Receiving. These tables hold only what nobody else knows:
 *  - gs_tracker_lines: lines from before the system (imported from the old workbook) or typed by hand;
 *  - gs_tracker_payments: what was paid for a line, one row per payment (advance, balance, adjustment);
 *  - gs_tracker_holds: a requisition line put on hold or suspended, with the reason.
 *
 * Additive only. No foreign keys to the requisition, so a signed document is never blocked by the tracker.
 */
return new class extends Migration
{
    private const PERMISSIONS = ['store.req_tracker.view', 'store.req_tracker.edit'];

    public function up(): void
    {
        Schema::create('gs_tracker_lines', function (Blueprint $table) {
            $table->id();
            $table->string('source', 12)->default('import')->index(); // import | manual
            $table->date('requisition_date')->nullable()->index();
            $table->string('requisition_no', 60)->nullable()->index();
            $table->string('cs_no', 60)->nullable();
            $table->string('po_no', 60)->nullable();
            $table->string('factory_ho', 20)->nullable();
            $table->string('monthly_extra', 20)->nullable();
            $table->string('requested_by', 120)->nullable();
            $table->string('item_name', 255);
            $table->string('unit', 30)->nullable();
            $table->string('specification', 255)->nullable();
            $table->string('item_type', 30)->nullable();
            $table->string('department', 120)->nullable()->index();
            $table->string('item_used_for', 255)->nullable();
            $table->string('sub_category', 120)->nullable();
            $table->string('category', 120)->nullable()->index();
            $table->decimal('req_qty', 18, 4)->nullable();
            $table->decimal('unit_price', 18, 4)->nullable();
            $table->decimal('required_amount', 18, 2)->nullable();
            $table->string('challan_no', 100)->nullable();
            $table->string('supplier_name', 255)->nullable()->index();
            $table->decimal('purchase_qty', 18, 4)->nullable();
            $table->date('completion_date')->nullable();
            // Done | Pending | Hold | Suspended
            $table->string('rcv_status', 20)->default('Pending')->index();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('gs_tracker_payments', function (Blueprint $table) {
            $table->id();
            // One of the two: a requisition line raised in the system, or an imported / typed line.
            $table->unsignedBigInteger('purchase_requisition_item_id')->nullable()->index();
            $table->unsignedBigInteger('gs_tracker_line_id')->nullable()->index();
            $table->decimal('amount', 18, 2)->default(0);
            $table->date('paid_on')->nullable();
            $table->string('payment_type', 20)->nullable(); // Cash | BEFTN | Cheque | Other
            $table->string('paid_to', 255)->nullable();
            $table->decimal('adjusted_amount', 18, 2)->nullable();
            $table->date('adjusted_on')->nullable();
            $table->string('remarks', 500)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('gs_tracker_holds', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('purchase_requisition_item_id')->unique();
            $table->string('status', 20); // Hold | Suspended
            $table->string('note', 500)->nullable();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        app(PermissionRegistrar::class)->forgetCachedPermissions();

        DB::transaction(function () {
            foreach (self::PERMISSIONS as $name) {
                Permission::findOrCreate($name, 'web');
            }

            $role = Role::where('guard_name', 'web')->get()
                ->first(fn (Role $r) => preg_replace('/[^a-z0-9]/', '', strtolower($r->name)) === 'supplychaingeneral');

            foreach ($role ? self::PERMISSIONS : [] as $name) {
                $role->givePermissionTo($name);
            }
        });

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        Schema::dropIfExists('gs_tracker_holds');
        Schema::dropIfExists('gs_tracker_payments');
        Schema::dropIfExists('gs_tracker_lines');
        Permission::whereIn('name', self::PERMISSIONS)->where('guard_name', 'web')->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
