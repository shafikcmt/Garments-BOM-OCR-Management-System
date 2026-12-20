<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('production_mail_recipients', function (Blueprint $t) {
            $t->id();
            $t->string('email', 190);
            $t->string('name', 150)->nullable();
            $t->string('recipient_type', 10)->default('to'); // to | cc | bcc
            $t->string('report_type', 40)->default('daily_production');
            $t->boolean('is_active')->default(true);
            $t->unsignedBigInteger('user_id')->nullable();
            $t->unsignedBigInteger('created_by')->nullable();
            $t->timestamps();
            $t->unique(['email', 'report_type'], 'prod_mail_recipient_unique');
        });

        Permission::findOrCreate('production_reports.mail.manage', 'web');
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        // Keep today's receivers: everyone who held "Daily Summary Mail (receive)" becomes a To recipient.
        $perm = Permission::where('name', 'production_reports.mail.receive')->where('guard_name', 'web')->first();
        if ($perm) {
            $users = \App\Models\User::permission($perm)->whereNotNull('email')->get(['id', 'name', 'email', 'status']);
            foreach ($users->unique('email') as $u) {
                DB::table('production_mail_recipients')->insertOrIgnore([
                    'email' => strtolower(trim($u->email)), 'name' => $u->name, 'recipient_type' => 'to',
                    'report_type' => 'daily_production', 'is_active' => (int) $u->status === 1,
                    'user_id' => $u->id, 'created_at' => now(), 'updated_at' => now(),
                ]);
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('production_mail_recipients');
        Permission::where('name', 'production_reports.mail.manage')->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
