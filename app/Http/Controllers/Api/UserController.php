<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\UserSearchRequest;
use App\Http\Resources\UserResource;
use App\Models\Conversation;
use App\Services\UserService;
use Illuminate\Http\JsonResponse;

class UserController extends Controller
{
    public function __construct(private readonly UserService $userService) {}

    /**
     * Users for the pickers, one page at a time. A `team_id` keeps the members of that
     * team; a `conversation_id` keeps the people who could still be added to it.
     */
    public function index(UserSearchRequest $request): JsonResponse
    {
        $joining = null;

        if ($conversationId = $request->validated('conversation_id')) {
            $joining = Conversation::findOrFail($conversationId);
            $this->authorize('addParticipant', $joining);
        }

        $page = $this->userService->search(
            $request->user(),
            search: $request->validated('search'),
            teamId: $request->validated('team_id'),
            outsideTeamId: $request->validated('outside_team_id'),
            joining: $joining,
            excludeSelf: $request->safe()->boolean('exclude_self'),
        );

        return response()->json(UserResource::cursorPaginated($page, $request));
    }
}
