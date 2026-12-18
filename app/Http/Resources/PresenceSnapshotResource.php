<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * What the current user may see of their contacts' presence (PresenceService::snapshot).
 *
 * @property array{online_user_ids: list<int>, last_seen: array<int, string>} $resource
 */
class PresenceSnapshotResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array{online_user_ids: list<int>, last_seen: object}
     */
    public function toArray(Request $request): array
    {
        return [
            'online_user_ids' => $this->resource['online_user_ids'],
            'last_seen' => (object) $this->resource['last_seen'],
        ];
    }
}
