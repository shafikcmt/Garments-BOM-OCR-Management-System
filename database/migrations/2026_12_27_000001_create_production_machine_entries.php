<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Machine Efficiency report: one row per line, day and style, from the monthly
 * "Machine shift Efficiency report" Excel. It adds what the DPR does not have:
 * why a line made nothing that day. Additive only.
 */
return new class extends Migration
{
    private const PERMS = ['production_reports.machine.view', 'production_reports.machine.create'];

    private const GRANTS = [
        'production' => self::PERMS,
        'management' => ['production_reports.machine.view'],
    ];

    public function up(): void
    {
        Schema::create('production_machine_entries', function (Blueprint $table) {
            $table->id();
            $table->date('report_date');
            $table->unsignedSmallInteger('line_no');
            $table->unsignedSmallInteger('machines')->default(0); // one operator runs one machine
            $table->string('season')->nullable();
            $table->string('buyer')->nullable();
            $table->string('style');
            $table->string('production_type', 50)->nullable();
            $table->decimal('smv', 8, 2)->default(0);             // sewing + quilting
            $table->unsignedInteger('output_qty')->default(0);
            $table->decimal('available_min', 12, 2)->default(0);
            $table->string('remarks')->nullable();                // reason for a zero-output day
            $table->unsignedBigInteger('upload_id')->nullable();
            $table->timestamps();

            $table->unique(['report_date', 'line_no', 'style'], 'prod_machine_unique');
        });

        foreach (self::PERMS as $name) {
            Permission::findOrCreate($name, 'web');
        }
        foreach (self::GRANTS as $role => $names) {
            Role::where('name', $role)->where('guard_name', 'web')->first()?->givePermissionTo($names);
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        Schema::dropIfExists('production_machine_entries');
        Permission::whereIn('name', self::PERMS)->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
