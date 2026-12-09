<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Material Items: who approves a new item (chosen by Admin), the Store's
 * "verified" tick, and the link from a Consumption Master line to its item.
 * Everything is additive. Items that already exist stay Approved.
 */
return new class extends Migration
{
    public function up(): void
    {
        // Admin picks the approvers. item_type_id empty = approves every type.
        Schema::create('material_item_approvers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('item_type_id')->nullable()->constrained('material_item_types')->cascadeOnDelete();
            $table->boolean('is_active')->default(true);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['user_id', 'item_type_id']);
        });

        Schema::table('material_items', function (Blueprint $table) {
            $table->string('approval_status', 12)->default('approved')->after('status');
            $table->foreignId('approved_by')->nullable()->after('approval_status')->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable()->after('approved_by');
            $table->text('approval_note')->nullable()->after('approved_at');
            $table->foreignId('store_verified_by')->nullable()->after('approval_note')->constrained('users')->nullOnDelete();
            $table->timestamp('store_verified_at')->nullable()->after('store_verified_by');

            $table->index('approval_status');
        });

        Schema::table('consumption_masters', function (Blueprint $table) {
            $table->foreignId('material_item_id')->nullable()->after('buyer_id')->constrained('material_items')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('consumption_masters', function (Blueprint $table) {
            $table->dropConstrainedForeignId('material_item_id');
        });
        Schema::table('material_items', function (Blueprint $table) {
            $table->dropIndex(['approval_status']);
            $table->dropConstrainedForeignId('store_verified_by');
            $table->dropConstrainedForeignId('approved_by');
            $table->dropColumn(['approval_status', 'approved_at', 'approval_note', 'store_verified_at']);
        });
        Schema::dropIfExists('material_item_approvers');
    }
};
