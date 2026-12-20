<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Cutting / Sewing / Finishing plan and actual pieces per day (the "Build up plan Vs. actual" sheet of the DPR workbook).
        Schema::create('production_buildup_days', function (Blueprint $t) {
            $t->id();
            $t->date('report_date');
            $t->string('stage', 12); // cutting | sewing | finishing
            $t->integer('plan_qty')->default(0);
            $t->integer('actual_qty')->default(0);
            $t->unsignedBigInteger('upload_id')->nullable();
            $t->timestamps();
            $t->unique(['report_date', 'stage'], 'prod_buildup_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('production_buildup_days');
    }
};
