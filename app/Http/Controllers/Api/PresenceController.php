<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\PresenceSnapshotRequest;
use App\Http\Resources\PresenceSnapshotResource;
use App\Services\PresenceService;
use Illuminate\Http\JsonResponse;

class PresenceController extends Controller
{
    public function __construct(private readonly PresenceService $presenceService) {}

    public function snapshot(PresenceSnapshotRequest $request): JsonResponse
    {
        $snapshot = $this->presenceService->snapshot($request->user(), $request->watchedIds());

        return response()->json(PresenceSnapshotResource::make($snapshot)->resolve($request));
    }
}
