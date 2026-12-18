<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class EventIndexResource extends JsonResource
{
    /**
     * Lightweight representation for the calendar grid.
     *
     * @return array{id: int, title: string, start_at: string|null, end_at: string|null, has_video: bool, is_declined: bool}
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'title' => $this->title,
            'start_at' => $this->start_at?->toIso8601String(),
            'end_at' => $this->end_at?->toIso8601String(),
            'has_video' => $this->has_video,
            'is_declined' => $this->isDeclinedBy($request->user()?->id),
        ];
    }

    private function isDeclinedBy(?int $userId): bool
    {
        if (! $this->relationLoaded('attendees')) {
            return false;
        }

        return $this->attendees->firstWhere('id', $userId)?->pivot?->participation_status === 'declined';
    }
}
