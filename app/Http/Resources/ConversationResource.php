<?php

namespace App\Http\Resources;

use App\Http\Resources\Concerns\CursorPaginatesCollection;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ConversationResource extends JsonResource
{
    use CursorPaginatesCollection;

    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $user = $request->user();

        $participant = null;
        if ($this->pivot instanceof Model) {
            $participant = $this->pivot;
        } elseif ($user) {
            $participant = $this->relationLoaded('participants')
                ? $this->participants->firstWhere('user_id', $user->id)
                : $this->participants()->where('user_id', $user->id)->first();
        }

        return [
            'id' => $this->id,
            'type' => $this->type,
            'name' => $this->name,
            'description' => $this->description,
            'is_private' => (bool) $this->is_private,
            'team_id' => $this->team_id,
            'created_by' => $this->created_by,
            'created_at' => $this->created_at->toIso8601String(),
            'last_activity_at' => $this->last_activity_at?->toIso8601String(),
            'team' => $this->whenLoaded('team', fn () => $this->team ? [
                'id' => $this->team->id,
                'name' => $this->team->name,
            ] : null),
            'participant_preview' => $this->whenLoaded('previewUsers', fn () => $this->previewUsers->map(fn (User $participantUser) => [
                'id' => $participantUser->id,
                'name' => $participantUser->name,
            ])->values()),
            'participant_count' => $this->when(
                isset($this->participants_count),
                fn () => (int) $this->participants_count
            ),
            'latest_message' => $this->whenLoaded('latestMessage', fn () => $this->latestMessage
                ? MessageResource::make($this->latestMessage)->resolve($request)
                : null),
            'unread_count' => $this->when(
                isset($this->unread_count),
                fn () => (int) $this->unread_count
            ),
            'role' => $participant?->role,
            'is_muted' => (bool) ($participant?->is_muted ?? false),
            'last_read_message_id' => $participant?->last_read_message_id ?? null,
            'peer_last_read_message_id' => $this->when(
                $this->type === 'direct' && $this->resource->hasAttribute('peer_last_read_message_id'),
                fn () => $this->peer_last_read_message_id === null ? null : (int) $this->peer_last_read_message_id
            ),
            'read_markers' => $this->whenLoaded('readMarkers', fn () => ReadMarkerResource::collection(
                $this->readMarkers->where('user_id', '!=', $user?->id)->values()
            )->resolve($request)),
        ];
    }
}
