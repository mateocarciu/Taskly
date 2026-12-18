<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\ConversationParticipantIndexRequest;
use App\Http\Resources\ConversationParticipantResource;
use App\Models\Conversation;
use App\Services\ChatService;
use Illuminate\Http\JsonResponse;

class ConversationParticipantController extends Controller
{
    public function __construct(private readonly ChatService $chatService) {}

    public function index(ConversationParticipantIndexRequest $request, Conversation $conversation): JsonResponse
    {
        $this->authorize('view', $conversation);

        return response()->json(ConversationParticipantResource::cursorPaginated(
            $this->chatService->paginateParticipants($conversation),
            $request,
        ));
    }
}
