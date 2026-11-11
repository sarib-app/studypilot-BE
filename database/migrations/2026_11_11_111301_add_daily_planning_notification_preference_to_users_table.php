<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Stephanie's ask: a morning reminder to plan the day, plus an early-afternoon follow-up
     * if nothing's been planned yet — both scheduled client-side (local notifications, no
     * server push), gated by this one combined toggle since the spec described them as a
     * single optional feature, not two independent settings. */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->boolean('notify_daily_planning')->default(true)->after('notify_product_updates');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('notify_daily_planning');
        });
    }
};
