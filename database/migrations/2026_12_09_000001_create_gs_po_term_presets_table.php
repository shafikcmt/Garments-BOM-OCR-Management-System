<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Saved wordings for the Internal PO edit screen (payment terms, delivery terms, remarks,
 * dispatched through, destination). Typed once, then picked from a dropdown; one per kind can be
 * the default. Additive and standalone: no foreign keys, nothing existing is touched.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('gs_po_term_presets', function (Blueprint $table) {
            $table->id();
            $table->string('kind', 20)->index(); // payment | delivery | remark | dispatch | destination
            $table->text('body');                // several lines are stored joined by a newline
            $table->boolean('is_default')->default(false);
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('gs_po_term_presets');
    }
};
