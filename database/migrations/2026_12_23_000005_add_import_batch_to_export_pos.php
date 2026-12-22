<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** The Excel import a PO came from, so that a wrong import can be taken back. Additive only. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('export_pos', function (Blueprint $table) {
            $table->string('import_batch', 40)->nullable()->index();
        });
    }

    public function down(): void
    {
        Schema::table('export_pos', function (Blueprint $table) {
            $table->dropIndex(['import_batch']);
            $table->dropColumn('import_batch');
        });
    }
};
