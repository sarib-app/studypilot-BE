<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Carbon;

/** Enforces Stefan's "no visible AI usage limits" ask: a flat daily cap shared across every
 * AI-generation call (Need Help answers, on-demand quiz generation) — there's no per-feature or
 * per-plan distinction yet, since no plan/tier column exists on User at all. */
class AiUsageService
{
    public function dailyLimit(): int
    {
        return (int) config('services.anthropic.daily_request_limit');
    }

    /** Current usage, without consuming a request — rolls the counter over first if it's a new day. */
    public function usageFor(User $user): array
    {
        $this->resetIfNewDay($user);

        return $this->snapshot($user);
    }

    /** Increments and returns the new usage if the student is still under today's cap, or null
     * if they've hit it — the caller returns 429 in that case, without making the AI call. */
    public function tryConsume(User $user): ?array
    {
        $this->resetIfNewDay($user);

        if ($user->ai_requests_used_today >= $this->dailyLimit()) {
            return null;
        }

        $user->increment('ai_requests_used_today');

        return $this->snapshot($user);
    }

    private function resetIfNewDay(User $user): void
    {
        $today = Carbon::today();
        if (! $user->ai_requests_date?->isSameDay($today)) {
            $user->forceFill(['ai_requests_date' => $today, 'ai_requests_used_today' => 0])->save();
        }
    }

    private function snapshot(User $user): array
    {
        return [
            'used' => $user->ai_requests_used_today,
            'limit' => $this->dailyLimit(),
            'remaining' => max(0, $this->dailyLimit() - $user->ai_requests_used_today),
        ];
    }
}
