<?php

namespace App\Http\Resources;

use App\Models\Attachment;
use App\Models\Message;
use App\Models\MessageReaction;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

class MessageResource extends JsonResource
{
    /**
     * @param  Collection<int, Message>  $messages
     * @return array{data: array<int, array<string, mixed>>, pagination: array{has_more: bool, next_cursor: int|null}}
     */
    public static function cursorPaginated(Collection $messages, bool $hasMore, ?int $nextCursor, Request $request): array
    {
        return [
            'data' => self::collection($messages)->resolve($request),
            'pagination' => [
                'has_more' => $hasMore,
                'next_cursor' => $nextCursor,
            ],
        ];
    }

    /**
     * @param  EloquentCollection<int, MessageReaction>  $reactions
     * @return Collection<int, array{emoji: string, count: int, users: Collection<int, array{id: int, name: string}>}>
     */
    public static function groupReactions(EloquentCollection $reactions): Collection
    {
        return $reactions->groupBy('emoji')
            ->map(fn (EloquentCollection $group, int|string $emoji) => [
                'emoji' => $emoji,
                'count' => $group->count(),
                'users' => $group->pluck('user')
                    ->filter()
                    ->map(fn (User $user) => ['id' => $user->id, 'name' => $user->name])
                    ->values(),
            ])
            ->values();
    }

    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $isDeleted = $this->trashed();

        return [
            'id' => $this->id,
            'conversation_id' => $this->conversation_id,
            'parent_id' => $this->parent_id,
            'body' => $isDeleted ? '' : $this->body,
            'type' => $this->type,
            'edited_at' => $this->edited_at?->toIso8601String(),
            'created_at' => $this->created_at->toIso8601String(),
            'deleted_at' => $this->deleted_at?->toIso8601String(),
            'user' => $this->whenLoaded('user', fn () => $this->user ? [
                'id' => $this->user->id,
                'name' => $this->user->name,
            ] : null),
            'attachments' => $isDeleted
                ? []
                : $this->whenLoaded('attachments', fn () => $this->attachments->map(fn (Attachment $attachment) => [
                    'id' => $attachment->id,
                    'filename' => $attachment->filename,
                    'mime_type' => $attachment->mime_type,
                    'size' => $attachment->size,
                    'url' => route('attachments.show', $attachment->id, false),
                ])->values()),
            'reactions' => $isDeleted
                ? []
                : $this->whenLoaded('reactions', fn () => self::groupReactions($this->reactions)),
            'reply_to' => $isDeleted
                ? null
                : $this->whenLoaded('parent', function () {
                    if (! $this->parent) {
                        return null;
                    }

                    // Bodies are plain text (escaped by the client): only collapse whitespace.
                    $snippet = $this->parent->trashed()
                        ? null
                        : Str::limit(Str::squish((string) $this->parent->body), 120);

                    return [
                        'id' => $this->parent->id,
                        'body' => $snippet,
                        'deleted' => $this->parent->trashed(),
                        'has_attachments' => ! $this->parent->trashed() && (
                            ($this->parent->attachments_count ?? 0) > 0
                            || ($this->parent->relationLoaded('attachments') && $this->parent->attachments->isNotEmpty())
                        ),
                        'user' => $this->parent->user ? [
                            'id' => $this->parent->user->id,
                            'name' => $this->parent->user->name,
                        ] : null,
                    ];
                }),
        ];
    }
}
