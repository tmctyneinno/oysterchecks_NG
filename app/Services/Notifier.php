<?php

namespace App\Services;

use App\Models\User;
use App\Models\UserNotification;

/**
 * Creates in-app notifications for platform users (the web app's bell menu).
 */
class Notifier
{
    /** @param array{severity?: string, title: string, body?: ?string, link?: ?string} $payload */
    public static function user(?int $userId, array $payload): void
    {
        if (! $userId) {
            return;
        }

        UserNotification::create([
            'user_id' => $userId,
            'severity' => $payload['severity'] ?? 'info',
            'title' => $payload['title'],
            'body' => $payload['body'] ?? null,
            'link' => $payload['link'] ?? null,
        ]);
    }

    /** Notify every active user holding a role. */
    public static function role(string $role, array $payload): void
    {
        User::where('role', $role)->where('active', true)->pluck('id')
            ->each(fn ($id) => static::user($id, $payload));
    }
}
