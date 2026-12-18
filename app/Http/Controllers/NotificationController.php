<?php

namespace App\Http\Controllers;

use App\Http\Resources\NotificationResource;
use App\Services\NotificationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Notifications\DatabaseNotification;

class NotificationController extends Controller
{
    public function __construct(private readonly NotificationService $notificationService) {}

    public function index(Request $request): JsonResponse
    {
        return response()->json(
            NotificationResource::paginated($this->notificationService->paginateFor($request->user()), $request)
        );
    }

    public function markAsRead(Request $request, DatabaseNotification $notification): RedirectResponse|Response
    {
        abort_unless($this->notificationService->isOwnedBy($notification, $request->user()), 403);

        $this->notificationService->markAsRead($notification);

        if ($request->wantsJson()) {
            return response()->noContent();
        }

        return back();
    }

    public function markAllAsRead(Request $request): RedirectResponse
    {
        $this->notificationService->markAllAsRead($request->user());

        return back();
    }
}
