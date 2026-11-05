<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\JsonResponse;

class UserController extends Controller
{
    /** Read-only user list for the admin dashboard. No subscription column yet — that only
     * means something once Subscription (free/premium) actually exists, which isn't built. */
    public function index(): JsonResponse
    {
        // select() must come before withCount() — paginate()'s own column list is silently
        // ignored once withCount() has already populated the query's select clause.
        $users = User::select(['id', 'name', 'email', 'role', 'xp', 'created_at'])
            ->withCount('subjects')
            ->orderByDesc('created_at')
            ->paginate(50);

        return response()->json($users);
    }
}
