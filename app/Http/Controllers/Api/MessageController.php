<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\ConversationReadRequest;
use App\Http\Requests\MessageReactionRequest;
use App\Http\Requests\MessageStoreRequest;
use App\Http\Requests\MessageUpdateRequest;
use App\Http\Requests\TypingRequest;
use App\Http\Resources\MessageResource;
use App\Models\Conversation;
use App\Models\Message;
use App\Services\ChatService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;

class MessageController extends Controller
{
    public function __construct(private readonly ChatService $chatService) {}

    /**
     * Messages older than the `before` cursor id, oldest first.
     */
    public function index(Request $request, Conversation $conversation): JsonResponse
    {
        $this->authorize('view', $conversation);

        $page = $this->chatService->listMessages($conversation, before: $request->integer('before') ?: null);

        return response()->json(
            MessageResource::cursorPaginated($page['items'], $page['has_more'], $page['next_cursor'], $request)
        );
    }

    public function store(MessageStoreRequest $request, Conversation $conversation): JsonResponse
    {
        $this->authorize('sendMessage', $conversation);

        $message = $this->chatService->sendMessage($conversation, $request->validated(), $request->user());

        return response()->json(MessageResource::make($message)->resolve($request), 201);
    }

    public function update(MessageUpdateRequest $request, Conversation $conversation, Message $message): JsonResponse
    {
        $this->authorize('update', $message);

        $updated = $this->chatService->updateMessage($message, $request->validated('body'));

        return response()->json(MessageResource::make($updated)->resolve($request));
    }

    public function destroy(Conversation $conversation, Message $message): HttpResponse
    {
        $this->authorize('delete', $message);

        $this->chatService->deleteMessage($message);

        return response()->noContent();
    }

    public function react(MessageReactionRequest $request, Conversation $conversation, Message $message): JsonResponse
    {
        $this->authorize('react', $message);

        $message = $this->chatService->toggleReaction($message, $request->user(), $request->validated('emoji'));

        return response()->json([
            'reactions' => MessageResource::make($message)->resolve($request)['reactions'],
        ]);
    }

    public function typing(TypingRequest $request, Conversation $conversation): HttpResponse
    {
        $this->authorize('view', $conversation);

        $this->chatService->broadcastTyping($request->user(), $conversation->id, $request->boolean('is_typing'));

        return response()->noContent();
    }

    public function read(ConversationReadRequest $request, Conversation $conversation): HttpResponse
    {
        $this->chatService->markConversationAsRead($conversation, $request->user(), $request->safe()->integer('message_id'));

        return response()->noContent();
    }
}
