<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

#[Fillable([
    'name',
    'email',
    'password',
    'dob',
    'grade_year',
    'curriculum',
    'city',
    'goal_type',
    'weekly_study_goal_hours',
    'google_id',
    'apple_id',
    'reminder_lead_minutes',
    'nudge_if_not_begun',
    'notify_session_reminders',
    'notify_break_timer_alerts',
    'notify_streak_nudges',
    'notify_achievements',
    'notify_product_updates',
    'notify_daily_planning',
])]
// role, organization_id, and the ai_requests_* usage counters are deliberately NOT fillable —
// never settable through a normal profile-update style request; role/organization_id are only
// ever assigned directly from a context that's already verified the caller may do that, and the
// usage counters are only ever written by AiUsageService.
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, Notifiable;

    public function subjects(): BelongsToMany
    {
        return $this->belongsToMany(Subject::class);
    }

    public function studySessions(): HasMany
    {
        return $this->hasMany(StudySession::class);
    }

    public function quizAttempts(): HasMany
    {
        return $this->hasMany(QuizAttempt::class);
    }

    public function userBadges(): HasMany
    {
        return $this->hasMany(UserBadge::class);
    }

    public function documents(): HasMany
    {
        return $this->hasMany(Document::class);
    }

    public function isAdmin(): bool
    {
        return $this->role === 'admin';
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'dob' => 'date',
            'password' => 'hashed',
            'nudge_if_not_begun' => 'boolean',
            'notify_session_reminders' => 'boolean',
            'notify_break_timer_alerts' => 'boolean',
            'notify_streak_nudges' => 'boolean',
            'notify_achievements' => 'boolean',
            'notify_product_updates' => 'boolean',
            'notify_daily_planning' => 'boolean',
            'ai_requests_date' => 'date',
        ];
    }
}
