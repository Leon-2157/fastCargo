<?php

namespace App\Modules\Shared\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Shared\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class NotificationController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $user = $this->resolveAuthenticatedUser($request);
        $items = $user->notifications()->latest()->limit(20)->get()->map(fn ($n): array => [
            'id' => $n->id,
            'type' => $n->type,
            'data' => (array) $n->data,
            'read_at' => $n->read_at?->toIso8601String(),
            'created_at' => $n->created_at?->toIso8601String(),
            'time_ago' => $n->created_at?->diffForHumans() ?? 'just now',
        ])->values()->all();

        return response()->json([
            'success' => true,
            'unread_count' => $user->unreadNotifications()->count(),
            'notifications' => $items,
        ]);
    }

    public function markRead(Request $request, string $id): JsonResponse
    {
        $user = $this->resolveAuthenticatedUser($request);
        $notification = $user->notifications()->where('id', $id)->firstOrFail();
        $notification->markAsRead();

        return response()->json([
            'success' => true,
            'unread_count' => $user->unreadNotifications()->count(),
        ]);
    }

    public function markAllRead(Request $request): JsonResponse
    {
        $user = $this->resolveAuthenticatedUser($request);
        $user->unreadNotifications()->update(['read_at' => now()]);

        return response()->json([
            'success' => true,
            'unread_count' => 0,
        ]);
    }

    public function updatePreferences(Request $request): JsonResponse|RedirectResponse
    {
        $user = $this->resolveAuthenticatedUser($request);

        $prefs = [
            'in_app' => $request->boolean('in_app'),
            'email' => $request->boolean('email'),
            'whatsapp' => $request->boolean('whatsapp'),
        ];

        $user->forceFill(['notification_preferences' => $prefs])->save();

        if ($request->expectsJson()) {
            return response()->json([
                'success' => true,
                'notification_preferences' => $prefs,
            ]);
        }

        return back()->with('success', __('notifications.preferences_title').' saved.');
    }

    private function resolveAuthenticatedUser(Request $request): User
    {
        $host = $request->getHost();
        $guardOrder = match (true) {
            str_starts_with($host, 'admin.') => ['admin', 'operator', 'customer', 'web'],
            str_starts_with($host, 'operator.') => ['operator', 'admin', 'customer', 'web'],
            default => ['customer', 'operator', 'admin', 'web'],
        };

        foreach ($guardOrder as $guard) {
            $u = auth($guard)->user();
            if ($u instanceof User) {
                return $u;
            }
        }

        abort(401, 'Unauthenticated.');
    }
}
