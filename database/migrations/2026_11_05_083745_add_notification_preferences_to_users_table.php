<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** The 5 toggle categories from the feature spec — individually switchable on top of the
     * OS-level notification permission. reminder_lead_minutes/nudge_if_not_begun (added earlier)
     * cover the timing of session reminders; these are the on/off switches per category. */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->boolean('notify_session_reminders')->default(true)->after('nudge_if_not_begun');
            $table->boolean('notify_break_timer_alerts')->default(true)->after('notify_session_reminders');
            $table->boolean('notify_streak_nudges')->default(true)->after('notify_break_timer_alerts');
            $table->boolean('notify_achievements')->default(true)->after('notify_streak_nudges');
            $table->boolean('notify_product_updates')->default(false)->after('notify_achievements');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn([
                'notify_session_reminders',
                'notify_break_timer_alerts',
                'notify_streak_nudges',
                'notify_achievements',
                'notify_product_updates',
            ]);
        });
    }
};
