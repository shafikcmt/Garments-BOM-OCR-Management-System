<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Production Reports (Phase A: Line Plan + Daily Production Report).
 *
 * Both data tables carry a `source` ('upload' = read from the Excel file the
 * planning / production team already keeps, 'entry' = typed in daily by a user)
 * so the dashboard can show either one, or compare the two. Additive only: no
 * existing table is touched.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('production_report_uploads', function (Blueprint $table) {
            $table->id();
            $table->string('type', 20);                 // line_plan | dpr
            $table->string('original_name');
            $table->string('path');
            $table->string('status', 20)->default('pending'); // pending | imported | cancelled
            $table->unsignedInteger('row_count')->default(0);
            $table->date('date_from')->nullable();
            $table->date('date_to')->nullable();
            $table->json('warnings')->nullable();
            $table->unsignedBigInteger('uploaded_by')->nullable();
            $table->unsignedBigInteger('imported_by')->nullable();
            $table->timestamp('imported_at')->nullable();
            $table->timestamps();
        });

        Schema::create('production_line_plans', function (Blueprint $table) {
            $table->id();
            $table->date('plan_date');
            $table->unsignedSmallInteger('line_no');
            $table->string('buyer')->nullable();
            $table->string('style');
            $table->unsignedInteger('plan_qty')->default(0);
            $table->string('source', 10)->default('upload'); // upload | entry
            $table->unsignedBigInteger('upload_id')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();

            $table->unique(['plan_date', 'line_no', 'style', 'source'], 'prod_line_plan_unique');
            $table->index('plan_date');
        });

        Schema::create('production_dpr_entries', function (Blueprint $table) {
            $table->id();
            $table->date('report_date');
            $table->unsignedSmallInteger('line_no');
            $table->string('buyer')->nullable();
            $table->string('style');
            $table->unsignedSmallInteger('operators')->nullable();
            $table->decimal('work_hours', 5, 2)->nullable();
            $table->decimal('smv', 8, 2)->nullable();
            $table->unsignedInteger('plan_qty')->default(0);   // DPR build-up plan for the day
            $table->unsignedInteger('output_qty')->default(0); // actual sewing output
            $table->string('remarks')->nullable();
            $table->string('source', 10)->default('upload');   // upload | entry
            $table->string('status', 12)->default('approved'); // draft | submitted | approved (entry only)
            $table->unsignedBigInteger('upload_id')->nullable();
            $table->unsignedBigInteger('entered_by')->nullable();
            $table->unsignedBigInteger('approved_by')->nullable();
            $table->timestamps();

            $table->unique(['report_date', 'line_no', 'style', 'source'], 'prod_dpr_unique');
            $table->index('report_date');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('production_dpr_entries');
        Schema::dropIfExists('production_line_plans');
        Schema::dropIfExists('production_report_uploads');
    }
};
