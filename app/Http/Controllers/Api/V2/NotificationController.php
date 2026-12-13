<?php

namespace App\Http\Controllers\Api\V2;

use App\Http\Controllers\Controller;
use App\Services\V2\NotificationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class NotificationController extends Controller
{
    public function __construct(private readonly NotificationService $notifications) {}

    public function index(Request $request): JsonResponse
    {
        $liste = $this->notifications->liste($request->user(), $request->integer('per_page', 15));

        return response()->json([...$liste->toArray(), 'unread_count' => $this->notifications->nonLues($request->user())]);
    }

    public function markAsRead(Request $request, string $id): JsonResponse
    {
        return response()->json($this->notifications->lire($request->user(), $id));
    }

    public function markAllAsRead(Request $request): JsonResponse
    {
        return response()->json(['count' => $this->notifications->toutLire($request->user())]);
    }

    public function destroy(Request $request, string $id): JsonResponse
    {
        return response()->json(['deleted' => $this->notifications->supprimer($request->user(), $id)]);
    }

    public function destroyAll(Request $request): JsonResponse
    {
        return response()->json(['count' => $this->notifications->toutSupprimer($request->user())]);
    }
}
