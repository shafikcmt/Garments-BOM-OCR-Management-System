<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('production_responsibles', function (Blueprint $t) {
            $t->id();
            $t->unsignedSmallInteger('from_line');
            $t->unsignedSmallInteger('to_line');
            $t->string('pm_name', 60);
            $t->string('head_name', 60)->nullable();
            $t->timestamps();
        });

        // The list the factory gave in December 2026. It is changed on the Report Settings screen.
        DB::table('production_responsibles')->insert(array_map(fn ($r) => [
            'from_line' => $r[0], 'to_line' => $r[1], 'pm_name' => $r[2], 'head_name' => $r[3], 'created_at' => now(), 'updated_at' => now(),
        ], [[1, 7, 'Mamun', 'Liton'], [8, 11, 'Yousuf', 'Liton'], [12, 17, 'Md Ali', 'Liton'], [18, 24, 'Sujon', 'Jahangir']]));
    }

    public function down(): void
    {
        Schema::dropIfExists('production_responsibles');
    }
};
