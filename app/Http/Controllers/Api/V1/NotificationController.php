<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\ApiResponse;
use App\Models\UserNotification;
use App\Services\AutoTranslationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class NotificationController extends Controller
{
    use ApiResponse;

    public function __construct(
        protected AutoTranslationService $translator
    ) {}

    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        $lang = $this->translator->resolveLocale($request);

        $rows = UserNotification::where('user_id', $user->id)
            ->orderByDesc('id')
            ->limit(30)
            ->get();

        $unreadCount = UserNotification::where('user_id', $user->id)
            ->whereNull('read_at')
            ->count();

        $items = $rows->map(function (UserNotification $n) use ($lang) {
            return [
                'id'         => $n->id,
                'type'       => $n->type,
                'title'      => $lang !== 'fr' ? $this->translator->translate($n->title, $lang) : $n->title,
                'body'       => $lang !== 'fr' ? $this->translator->translate($n->body, $lang) : $n->body,
                'action_tab' => $n->action_tab ?: 'overview',
                'icon'       => $n->icon ?: 'fa-bell',
                'tone'       => $n->tone ?: 'info',
                'is_read'    => $n->read_at !== null,
                'read_at'    => $n->read_at?->toIso8601String(),
                'created_at' => $n->created_at?->format('d/m/Y H:i'),
            ];
        })->values();

        return $this->successResponse(
            data: [
                'unread_count'  => $unreadCount,
                'notifications' => $items,
            ],
            message: 'Notifications récupérées.'
        );
    }

    public function markAsRead(int $id, Request $request): JsonResponse
    {
        $notification = UserNotification::where('user_id', $request->user()->id)
            ->where('id', $id)
            ->firstOrFail();

        if ($notification->read_at === null) {
            $notification->update(['read_at' => now()]);
        }

        $unreadCount = UserNotification::where('user_id', $request->user()->id)
            ->whereNull('read_at')
            ->count();

        return $this->successResponse(
            data: ['unread_count' => $unreadCount],
            message: 'Notification marquée comme lue.'
        );
    }

    public function markAllAsRead(Request $request): JsonResponse
    {
        UserNotification::where('user_id', $request->user()->id)
            ->whereNull('read_at')
            ->update(['read_at' => now()]);

        return $this->successResponse(
            data: ['unread_count' => 0],
            message: 'Toutes les notifications ont été marquées comme lues.'
        );
    }
}
