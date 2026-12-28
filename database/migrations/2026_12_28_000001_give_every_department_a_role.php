<?php

use App\Support\DepartmentOwnRole;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Departments added on the Departments screen without a role (Quality, for
 * one) could not be given a user, because the user form had no role to offer.
 * Each active one gets a role named after it. Additive only: departments that
 * already have a role, and everybody's existing access, are untouched.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::transaction(fn () => DepartmentOwnRole::ensureAll());
    }

    /** Kept: people may already hold these roles. */
    public function down(): void
    {
    }
};
