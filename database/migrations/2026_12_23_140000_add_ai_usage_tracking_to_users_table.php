<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Stefan's ask: a visible daily cap on AI usage (Need Help answers + on-demand quiz
     * generation). A flat per-user counter, reset once a day — there's no plan/tier column on
     * User yet (see Organization's doc comment), so a single limit for everyone is the only
     * thing supportable without new schema beyond this. */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->unsignedInteger('ai_requests_used_today')->default(0)->after('notify_daily_planning');
            $table->date('ai_requests_date')->nullable()->after('ai_requests_used_today');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['ai_requests_used_today', 'ai_requests_date']);
        });
    }
};
