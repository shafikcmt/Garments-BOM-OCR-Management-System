<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('material_item_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('material_item_id')->constrained('material_items')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('action', 40);
            $table->json('changes')->nullable();
            $table->timestamps();
            $table->index(['material_item_id', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('material_item_logs');
    }
};
