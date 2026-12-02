<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The export Sales Contract / LC master the Accounts team tracks back-to-back limits
     * against. One row per SC/LC number. New table, nothing existing is touched.
     */
    public function up(): void
    {
        if (Schema::hasTable('sales_contracts')) {
            return;
        }

        Schema::create('sales_contracts', function (Blueprint $table) {
            $table->id();
            $table->string('sc_no');
            // Upper-case, trimmed sc_no: the matching key, so "haplhb/wi26/08 " finds "HAPLHB/WI26/08".
            $table->string('sc_key')->unique();
            $table->string('buyer_name')->nullable();
            $table->string('season_name')->nullable();
            $table->string('importer')->nullable();
            $table->decimal('amount', 16, 2)->default(0);
            $table->date('lc_date')->nullable();
            $table->date('last_shipment_date')->nullable();
            $table->decimal('btb_percent', 6, 2)->default(55);
            $table->string('lien_bank')->nullable();
            $table->string('status', 20)->default('running'); // running | closed
            $table->decimal('shipped_qty', 16, 2)->nullable();
            $table->decimal('shipped_value', 16, 2)->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sales_contracts');
    }
};
