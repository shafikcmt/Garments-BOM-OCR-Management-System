<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A Comparative Statement follows Admin > CS Signatures unless its maker
 * changed the boxes on that one sheet. Every existing sheet is therefore
 * "not custom" (the default), so a sheet saved under an older setting prints
 * the current one.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('gs_comparative_statements', function (Blueprint $table) {
            $table->boolean('signatories_custom')->default(false)->after('signatories');
        });
    }

    public function down(): void
    {
        Schema::table('gs_comparative_statements', function (Blueprint $table) {
            $table->dropColumn('signatories_custom');
        });
    }
};
