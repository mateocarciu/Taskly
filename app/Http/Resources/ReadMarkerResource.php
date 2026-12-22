<?php

namespace App\Http\Resources;

use App\Models\ConversationParticipant;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A participant's read marker, as a read receipt: the conversation_participants row
 * with its user loaded.
 *
 * @mixin ConversationParticipant
 */
class ReadMarkerResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array{user_id: int, name: string, last_read_message_id: int}
     */
    public function toArray(Request $request): array
    {
        return [
            'user_id' => (int) $this->user_id,
            'name' => $this->user->name,
            'last_read_message_id' => (int) $this->last_read_message_id,
        ];
    }
}
