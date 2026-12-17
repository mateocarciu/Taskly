<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\ConversationMuteRequest;
use App\Http\Requests\DirectConversationIndexRequest;
use App\Http\Resources\ConversationResource;
use App\Models\Conversation;
use App\Services\ChatService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * The chat sidebar rows: direct messages one page at a time, channels all at once.
 */
class ConversationController extends Controller
{
    public function __construct(private readonly ChatService $chatService) {}

    public function direct(DirectConversationIndexRequest $request): JsonResponse
    {
        return response()->json(ConversationResource::cursorPaginated(
            $this->chatService->paginateDirectMessages($request->user(), $request->validated('search')),
            $request,
        ));
    }

    public function directUnread(Request $request): JsonResponse
    {
        return response()->json([
            'unread_total' => $this->chatService->countUnreadDirectMessages($request->user()),
        ]);
    }

    public function channels(Request $request): JsonResponse
    {
        $groups = $this->chatService->channelGroupsForUser($request->user());

        return response()->json($groups->map(fn (array $group) => [
            'team' => $group['team'],
            'channels' => ConversationResource::collection($group['channels'])->resolve($request),
        ])->values());
    }

    public function mute(ConversationMuteRequest $request, Conversation $conversation): Response
    {
        $this->chatService->setMuted($conversation, $request->user(), $request->boolean('muted'));

        return response()->noContent();
    }

    public function show(Request $request, Conversation $conversation): JsonResponse
    {
        $this->authorize('view', $conversation);

        return response()->json(ConversationResource::make(
            $this->chatService->findForSidebar($request->user(), $conversation)
        )->resolve($request));
    }
}
