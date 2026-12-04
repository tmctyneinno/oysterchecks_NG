<?php

namespace App\Http\Controllers\Api;

use App\Http\Resources\Api\NotificationResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * The signed-in user's in-app notifications.
 */
class NotificationController extends ApiController
{
    /** GET /api/notifications → {items, unread} (latest 50) */
    public function index(): JsonResponse
    {
        $user = $this->user();

        return response()->json([
            'items' => NotificationResource::collection($user->inbox()->limit(50)->get())->resolve(),
            'unread' => $user->inbox()->whereNull('read_at')->count(),
        ]);
    }

    /** POST /api/notifications/read {ids?} — marks the given (or all) notifications as read. */
    public function read(Request $request): JsonResponse
    {
        $ids = (array) ($this->body($request)['ids'] ?? []);
        $query = $this->user()->inbox()->whereNull('read_at');
        if ($ids) {
            $query->whereIn('id', $ids);
        }
        $query->update(['read_at' => now()]);

        return response()->json(['ok' => true]);
    }
}
