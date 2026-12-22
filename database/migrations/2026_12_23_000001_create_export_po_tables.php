<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * PO Tracking: the buyers' export POs and the PDF files they came in.
 *
 *   export_po_files   one uploaded PDF (kept private) and the text read from it
 *   export_pos        one buyer PO; po_key is the number without spaces / case
 *   export_po_lines   one style / colour / destination of a PO, with its sizes
 *   export_po_file    which PDFs belong to which PO. A PDF can hold many POs
 *                     and a revised PO has several PDFs
 *   export_po_logs    every change, old and new value
 *
 * Separate from buyer_orders, which is Merchandising's register of a style's
 * customer POs and needs a style to exist first. Additive only.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('export_po_files', function (Blueprint $table) {
            $table->id();
            $table->foreignId('buyer_id')->constrained('buyers')->restrictOnDelete();
            $table->string('original_name');
            $table->string('file_path');
            $table->unsignedBigInteger('file_size')->default(0);
            // The same PDF is never stored twice.
            $table->char('sha256', 64)->unique();
            // Pages are separated by a form feed. Null = the text could not be read.
            $table->longText('text')->nullable();
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('export_pos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('buyer_id')->constrained('buyers')->restrictOnDelete();
            $table->string('po_no', 80);
            $table->string('po_key', 80);
            $table->string('contract_no', 80)->nullable();
            $table->string('season', 40)->nullable();
            $table->date('po_date')->nullable();
            $table->string('buyer_version', 20)->nullable();
            $table->string('currency', 3)->default('USD');
            $table->string('status', 20)->default('placed')->index();
            $table->text('remarks')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['buyer_id', 'po_key']);
        });

        Schema::create('export_po_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('export_po_id')->constrained('export_pos')->cascadeOnDelete();
            $table->unsignedSmallInteger('position')->default(0);
            $table->string('item_no', 40)->nullable();
            $table->string('style_no', 80)->index();
            $table->string('style_name', 160)->nullable();
            $table->string('color', 120)->nullable();
            $table->string('destination', 120)->nullable();
            $table->string('ship_mode', 20)->nullable();
            $table->date('ihod')->nullable()->index();
            $table->json('sizes')->nullable();
            $table->unsignedInteger('qty')->default(0);
            $table->decimal('unit_price', 12, 4)->nullable();
            $table->timestamps();
        });

        Schema::create('export_po_file', function (Blueprint $table) {
            $table->id();
            $table->foreignId('export_po_id')->constrained('export_pos')->cascadeOnDelete();
            $table->foreignId('export_po_file_id')->constrained('export_po_files')->cascadeOnDelete();
            $table->timestamps();

            $table->unique(['export_po_id', 'export_po_file_id']);
        });

        Schema::create('export_po_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('export_po_id')->constrained('export_pos')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('action', 20);
            $table->string('reason')->nullable();
            $table->json('changes')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('export_po_logs');
        Schema::dropIfExists('export_po_file');
        Schema::dropIfExists('export_po_lines');
        Schema::dropIfExists('export_pos');
        Schema::dropIfExists('export_po_files');
    }
};
