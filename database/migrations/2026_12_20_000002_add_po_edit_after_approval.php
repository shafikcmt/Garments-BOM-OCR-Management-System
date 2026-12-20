<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;

/**
 * Internal PO: Edit after approval. A person given store.purchase_po.edit_approved
 * may correct a Checked / Issued / Partly Received PO (quantity, rate, remarks and
 * the header). Each such change is written to gs_purchase_order_amendments with the
 * reason, so a signed PO never changes without a trace. ADDITIVE ONLY.
 */
return new class extends Migration
{
    public function up(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        DB::transaction(fn () => Permission::findOrCreate('store.purchase_po.edit_approved', 'web'));
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        if (! Schema::hasTable('gs_purchase_order_amendments')) {
            Schema::create('gs_purchase_order_amendments', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('gs_purchase_order_id')->index();
                $table->unsignedBigInteger('user_id')->nullable();
                $table->string('user_name')->nullable();
                $table->string('status_at_time', 30)->nullable();
                $table->text('reason')->nullable();
                $table->text('changes')->nullable();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('gs_purchase_order_amendments');
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $p = Permission::where('name', 'store.purchase_po.edit_approved')->where('guard_name', 'web')->first();
        if ($p && ! DB::table('role_has_permissions')->where('permission_id', $p->id)->exists()
            && ! DB::table('model_has_permissions')->where('permission_id', $p->id)->exists()) {
            $p->delete();
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
