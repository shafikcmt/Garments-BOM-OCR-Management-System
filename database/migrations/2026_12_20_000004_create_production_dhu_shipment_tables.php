<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('production_dhu_entries', function (Blueprint $table) {
            $table->id();
            $table->date('report_date')->index();
            $table->string('floor', 60)->nullable();
            $table->unsignedSmallInteger('line_no');
            $table->string('buyer')->nullable();
            $table->string('style');
            $table->string('colour')->default('');
            $table->unsignedInteger('check_qty')->default(0);
            $table->unsignedInteger('pass_qty')->default(0);
            $table->unsignedInteger('total_defects')->default(0);
            $table->json('defects')->nullable();            // {"UPDOWN": 6, "SKIP STC": 3}
            $table->string('source', 10)->default('upload'); // upload | entry
            $table->string('status', 12)->default('approved'); // draft | submitted | approved (entry only)
            $table->foreignId('upload_id')->nullable()->constrained('production_report_uploads')->nullOnDelete();
            $table->foreignId('entered_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['report_date', 'line_no', 'style', 'colour', 'source'], 'prod_dhu_unique');
        });

        Schema::create('production_shipment_rows', function (Blueprint $table) {
            $table->id();
            $table->date('ex_factory_date')->index();
            $table->date('ihod_date')->nullable();
            $table->string('buyer')->default('');
            $table->string('style');
            $table->string('ship_status', 30)->nullable();
            $table->unsignedInteger('order_qty')->default(0);
            $table->unsignedInteger('cutting_qty')->default(0);
            $table->unsignedInteger('input_qty')->default(0);
            $table->unsignedInteger('output_qty')->default(0);
            $table->unsignedInteger('pack_qty')->default(0);
            $table->unsignedInteger('ship_qty')->default(0);
            $table->string('source', 10)->default('upload');
            $table->foreignId('upload_id')->nullable()->constrained('production_report_uploads')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['ex_factory_date', 'buyer', 'style', 'source'], 'prod_ship_unique');
        });

        Schema::create('production_shipment_fob', function (Blueprint $table) {
            $table->id();
            $table->date('ex_factory_date')->index();
            $table->string('order_status', 40)->default('');
            $table->string('ship_status', 30)->default('');
            $table->decimal('plan_fob', 14, 2)->default(0);
            $table->decimal('ship_fob', 14, 2)->default(0);
            $table->foreignId('upload_id')->nullable()->constrained('production_report_uploads')->nullOnDelete();
            $table->timestamps();
            $table->unique(['ex_factory_date', 'order_status', 'ship_status'], 'prod_fob_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('production_shipment_fob');
        Schema::dropIfExists('production_shipment_rows');
        Schema::dropIfExists('production_dhu_entries');
    }
};
