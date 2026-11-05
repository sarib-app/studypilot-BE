<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * An enum, not a hardcoded is_admin boolean, so Teacher/Parent/School-Admin roles can slot
     * in later — permission checks should read role capability, never "if isAdmin".
     *
     * organization_id already exists on users (added outside any tracked migration, present on
     * both local and production before this one) — left alone here rather than re-added or
     * retrofit with a constraint it was never given.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->enum('role', ['student', 'admin'])->default('student')->after('id');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('role');
        });
    }
};
