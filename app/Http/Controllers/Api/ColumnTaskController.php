<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\TaskListRequest;
use App\Http\Resources\TaskResource;
use App\Models\Column;
use App\Services\TaskService;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class ColumnTaskController extends Controller
{
    public function __construct(private readonly TaskService $taskService) {}

    public function index(TaskListRequest $request, Column $column): AnonymousResourceCollection
    {
        $this->authorize('view', $column);

        return TaskResource::collection(
            $this->taskService->paginateColumnTasks($column, $request->validated())
        );
    }
}
