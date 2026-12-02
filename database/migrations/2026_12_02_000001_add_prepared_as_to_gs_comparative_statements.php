<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Whose name the Prepared box prints. Normally the person who submitted the
 * sheet; when a manager (who can check) prepares it, the default preparer set
 * on Purchase Setup is printed instead. prepared_by stays the real submitter,
 * so maker / checker rules and notifications are unchanged.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('gs_comparative_statements', function (Blueprint $table) {
            $table->unsignedBigInteger('prepared_as_id')->nullable()->after('prepared_at');
        });
    }

    public function down(): void
    {
        Schema::table('gs_comparative_statements', function (Blueprint $table) {
            $table->dropColumn('prepared_as_id');
        });
    }
};
