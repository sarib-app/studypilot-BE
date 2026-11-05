<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Badge;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class BadgeController extends Controller
{
    /** All badges, each flagged with whether (and when) this user earned it — the Progress tab
     * shows the full starter set so locked badges are visible as something to work toward. */
    public function index(Request $request): JsonResponse
    {
        $earned = $request->user()->userBadges()->pluck('awarded_at', 'badge_id');

        $badges = Badge::all()->map(fn (Badge $badge) => [
            'slug' => $badge->slug,
            'name' => $badge->name,
            'description' => $badge->description,
            'earned' => $earned->has($badge->id),
            'awarded_at' => $earned->get($badge->id),
        ]);

        return response()->json($badges);
    }
}
