<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Bill Tracker (Supply Chain General): one row per supplier bill, challan or
 * invoice, following it from Receiving to the cheque.
 *
 * Rows made from Receiving are keyed by supplier + challan no (link_key), so a
 * challan that arrives in two deliveries is ONE bill; their GRN and PO numbers
 * are gathered on it and the amount is the sum of the received value, which
 * the team may override with the amount on the supplier's bill. Rows with no
 * receiving (service bills) are added by hand, source = manual.
 *
 * The eight stage dates are entered by SCM. Days at each step, days given and
 * the stage a bill waits at are worked out when read, never stored.
 *
 * Additive: a new table. Plain column types, the same on MySQL, PostgreSQL and
 * SQLite.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('gs_bill_trackings', function (Blueprint $table) {
            $table->id();
            $table->string('link_key', 255)->unique();
            $table->string('source', 20)->default('receiving');
            $table->unsignedBigInteger('general_stock_supplier_id')->nullable()->index();
            $table->string('supplier_name')->nullable();
            $table->string('challan_no', 100)->nullable()->index();
            $table->date('challan_date')->index();
            $table->text('grn_nos')->nullable();
            $table->text('po_nos')->nullable();
            $table->decimal('auto_amount', 16, 2)->default(0);
            $table->decimal('bill_amount', 16, 2)->nullable();

            $table->date('store_to_scm_date')->nullable();
            $table->date('bill_process_date')->nullable();
            $table->date('bill_check_date')->nullable();
            $table->date('bill_release_date')->nullable();
            $table->date('audit_submission_date')->nullable();
            $table->date('audit_release_date')->nullable();
            $table->date('account_submission_date')->nullable();
            $table->date('cheque_received_date')->nullable()->index();

            $table->text('remarks')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('gs_bill_trackings');
    }
};
