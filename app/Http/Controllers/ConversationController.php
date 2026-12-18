<?php

namespace App\Http\Controllers;

use App\Http\Requests\ConversationParticipantStoreRequest;
use App\Http\Requests\ConversationStoreRequest;
use App\Http\Resources\ConversationResource;
use App\Http\Resources\MessageResource;
use App\Models\Conversation;
use App\Models\User;
use App\Services\ChatService;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Inertia\Inertia;
use Inertia\Response;

class ConversationController extends Controller
{
    public function __construct(private readonly ChatService $chatService) {}

    public function index(): Response
    {
        return Inertia::render('Chat/Index');
    }

    /**
     * This GET has no side effect: the client marks the conversation as read
     * (conversations.read) only when the latest messages are actually visible.
     */
    public function show(Request $request, Conversation $conversation): Response
    {
        $this->authorize('view', $conversation);

        $this->chatService->loadForShow($conversation);

        $messagePage = $this->memoize(fn (): array => $this->chatService->listMessages($conversation));

        return Inertia::render('Chat/Show', [
            'conversation' => ConversationResource::make($conversation)->resolve($request),
            'messages' => fn () => MessageResource::collection($messagePage()['items'])->resolve($request),
            'pagination' => fn () => [
                'has_more' => $messagePage()['has_more'],
                'next_cursor' => $messagePage()['next_cursor'],
            ],
        ]);
    }

    public function store(ConversationStoreRequest $request): JsonResponse|RedirectResponse
    {
        $conversation = $this->chatService->startConversation($request->validated(), $request->user());

        if ($this->wantsPlainJson($request)) {
            return response()->json(ConversationResource::make($conversation)->resolve($request), 201);
        }

        return to_route('chat.show', $conversation);
    }

    public function addParticipants(
        ConversationParticipantStoreRequest $request,
        Conversation $conversation
    ): JsonResponse|RedirectResponse {
        $updated = $this->chatService->addParticipants(
            $conversation,
            $request->validated('user_ids'),
            $request->user()
        );

        if ($this->wantsPlainJson($request)) {
            return response()->json(ConversationResource::make($updated)->resolve($request));
        }

        return back();
    }

    public function leave(Request $request, Conversation $conversation): HttpResponse|RedirectResponse
    {
        $this->authorize('leave', $conversation);

        $this->chatService->leaveConversation($conversation, $request->user());

        if ($this->wantsPlainJson($request)) {
            return response()->noContent();
        }

        return to_route('chat.index');
    }

    public function removeParticipant(Request $request, Conversation $conversation, User $member): HttpResponse|RedirectResponse
    {
        $this->authorize('removeParticipant', [$conversation, $member]);

        $this->chatService->removeParticipant($conversation, $member, $request->user());

        if ($this->wantsPlainJson($request)) {
            return response()->noContent();
        }

        return back();
    }

    /**
     * @template T
     *
     * @param  Closure(): T  $resolver
     * @return Closure(): T
     */
    private function memoize(Closure $resolver): Closure
    {
        $resolved = false;
        $value = null;

        return function () use ($resolver, &$resolved, &$value): mixed {
            if (! $resolved) {
                $value = $resolver();
                $resolved = true;
            }

            return $value;
        };
    }

    /**
     * Inertia visits get a redirect; plain JSON clients get the payload.
     */
    private function wantsPlainJson(Request $request): bool
    {
        return $request->wantsJson() && ! $request->inertia();
    }
}
