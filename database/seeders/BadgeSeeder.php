<?php

namespace Database\Seeders;

use App\Models\Badge;
use Illuminate\Database\Seeder;

class BadgeSeeder extends Seeder
{
    public function run(): void
    {
        $badges = [
            ['slug' => 'first_flight', 'name' => 'First Flight', 'description' => 'Completed your first study session.'],
            ['slug' => 'seven_day_streak', 'name' => 'Seven-Day Streak', 'description' => 'Studied seven days in a row.'],
            ['slug' => 'focused_flyer', 'name' => 'Focused Flyer', 'description' => 'Completed five study sessions.'],
            ['slug' => 'goal_getter', 'name' => 'Goal Getter', 'description' => 'Hit your weekly study goal.'],
            ['slug' => 'quiz_climber', 'name' => 'Quiz Climber', 'description' => 'Improved a quiz score on a retry.'],
            ['slug' => 'practice_pilot', 'name' => 'Practice Pilot', 'description' => 'Completed ten quizzes.'],
        ];

        foreach ($badges as $badge) {
            Badge::updateOrCreate(['slug' => $badge['slug']], $badge);
        }
    }
}
