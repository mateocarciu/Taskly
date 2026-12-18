<?php

namespace App\Http\Resources;

use App\Models\Column;
use App\Models\Task;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Column
 */
class ColumnResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $tasks = $this->relationLoaded('tasks') ? $this->tasks : null;

        return [
            'id' => $this->id,
            'team_id' => $this->team_id,
            'name' => $this->name,
            'type' => $this->type,
            'order' => $this->order,
            'tasks' => $tasks !== null ? TaskResource::collection($tasks) : [],
            'pagination' => $tasks instanceof LengthAwarePaginator ? $this->pagination($tasks) : null,
        ];
    }

    /**
     * The board loads each column's tasks page by page (see TaskService::indexData).
     *
     * @param  LengthAwarePaginator<int, Task>  $tasks
     * @return array{current_page: int, last_page: int, total: int, has_more: bool}
     */
    private function pagination(LengthAwarePaginator $tasks): array
    {
        return [
            'current_page' => $tasks->currentPage(),
            'last_page' => $tasks->lastPage(),
            'total' => $tasks->total(),
            'has_more' => $tasks->hasMorePages(),
        ];
    }
}
