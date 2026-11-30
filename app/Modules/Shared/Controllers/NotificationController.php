<?php

namespace App\Modules\Shared\Controllers;

use App\Modules\Customer\Services\CustomerDashboardActivity;
use App\Modules\Shared\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;

class NotificationController extends Controller
{
    public function index(Request $request, CustomerDashboardActivity $activity): JsonResponse|View
    {
        $user = $this->resolveAuthenticatedUser($request);
        $unreadCount = $user->unreadNotifications()->count();
        $role = $this->resolvePortalRole($request);

        if (! $request->expectsJson() && ! $request->wantsJson()) {
            $notifications = $user->notifications()->latest()->paginate(20)->withQueryString();

            return view($role.'.notifications.index', [
                'role' => $role,
                'notifications' => $notifications,
                'unreadCount' => $unreadCount,
                'activity' => $activity,
            ]);
        }

        $locale = app()->getLocale() ?: 'en';
        $items = $user->notifications()->latest()->limit(20)->get()->map(function ($n) use ($activity, $locale): array {
            $data = (array) $n->data;
            if (isset($data['title']) && is_string($data['title'])) {
                $data['title'] = $activity->localizeNotificationText($data['title']);
            }
            if (isset($data['message']) && is_string($data['message'])) {
                $data['message'] = $activity->localizeNotificationText($data['message']);
            }

            return [
                'id' => $n->id,
                'type' => $n->type,
                'data' => $data,
                'read_at' => $n->read_at?->toIso8601String(),
                'created_at' => $n->created_at?->toIso8601String(),
                'time_ago' => $n->created_at?->copy()->locale($locale)->diffForHumans() ?? __('just now'),
            ];
        })->values()->all();

        return response()->json([
            'success' => true,
            'unread_count' => $unreadCount,
            'notifications' => $items,
        ]);
    }

    public function markRead(Request $request, string $id): JsonResponse|RedirectResponse
    {
        $user = $this->resolveAuthenticatedUser($request);
        $notification = $user->notifications()->where('id', $id)->firstOrFail();
        $notification->markAsRead();

        if ($request->expectsJson() || $request->wantsJson()) {
            return response()->json([
                'success' => true,
                'unread_count' => $user->unreadNotifications()->count(),
            ]);
        }

        return back()->with('success', __('notifications.mark_read'));
    }

    public function markAllRead(Request $request): JsonResponse|RedirectResponse
    {
        $user = $this->resolveAuthenticatedUser($request);
        $user->unreadNotifications()->update(['read_at' => now()]);

        if ($request->expectsJson() || $request->wantsJson()) {
            return response()->json([
                'success' => true,
                'unread_count' => 0,
            ]);
        }

        return back()->with('success', __('notifications.mark_all_read'));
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

        return back()->with('success', __('Notification channel preferences saved.'));
    }

    private function resolvePortalRole(Request $request): string
    {
        $routeName = (string) ($request->route()?->getName() ?? '');
        if (str_starts_with($routeName, 'admin.')) {
            return 'admin';
        }
        if (str_starts_with($routeName, 'operator.')) {
            return 'operator';
        }
        if (str_starts_with($routeName, 'customer.')) {
            return 'customer';
        }

        $host = $request->getHost();
        if (str_starts_with($host, 'admin.')) {
            return 'admin';
        }
        if (str_starts_with($host, 'operator.')) {
            return 'operator';
        }

        return 'customer';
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

        abort(401, __('Unauthenticated.'));
    }
}
