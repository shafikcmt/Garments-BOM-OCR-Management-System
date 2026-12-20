<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // The "Total" row of each daily DPR sheet: plan and achieved efficiency of all lines and the hours behind them.
        Schema::create('production_dpr_day_totals', function (Blueprint $t) {
            $t->id();
            $t->date('report_date')->unique();
            $t->decimal('plan_eff', 8, 4)->nullable();
            $t->decimal('actual_eff', 8, 4)->nullable();
            $t->decimal('allocated', 14, 2)->default(0);
            $t->unsignedBigInteger('upload_id')->nullable();
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('production_dpr_day_totals');
    }
};
