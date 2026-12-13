<?php

namespace App\Http\Resources;

use App\Http\Resources\Concerns\CursorPaginatesCollection;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A user as a participant: the role is the one in the conversation.
 */
class ConversationParticipantResource extends JsonResource
{
    use CursorPaginatesCollection;

    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'role' => $this->role,
        ];
    }
}
