<?php

namespace App\Services;

use App\Models\Column;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ColumnService
{
    /**
     * @return EloquentCollection<int, Column>
     */
    public function listForTeam(?int $teamId): EloquentCollection
    {
        return Column::query()
            ->where('team_id', $teamId)
            ->orderBy('order')
            ->get();
    }

    /**
     * New columns are appended after the team's last column.
     *
     * @param  array{name: string, type?: ?string}  $data
     */
    public function createColumn(array $data, User $user): Column
    {
        $lastOrder = Column::where('team_id', $user->team_id)->max('order');

        return Column::create([
            'name' => $data['name'],
            'type' => $data['type'] ?? 'todo',
            'team_id' => $user->team_id,
            'order' => $lastOrder !== null ? $lastOrder + 1 : 0,
        ]);
    }

    /**
     * @param  array{name: string, type?: string}  $data
     */
    public function updateColumn(Column $column, array $data): void
    {
        $column->update($data);
    }

    /**
     * Renumbers every column of the team from 0 inside a locked transaction, so
     * concurrent moves never leave duplicate or missing positions. An out-of-range
     * order is clamped to the first or last position.
     */
    public function updateSequence(Column $column, int $newOrder): void
    {
        DB::transaction(function () use ($column, $newOrder): void {
            $orderedIds = Column::query()
                ->where('team_id', $column->team_id)
                ->orderBy('order')
                ->orderBy('id')
                ->lockForUpdate()
                ->pluck('id')
                ->all();

            $currentIndex = array_search($column->id, $orderedIds, true);
            $targetIndex = max(0, min($newOrder, count($orderedIds) - 1));

            if ($currentIndex === false || $targetIndex === $currentIndex) {
                return;
            }

            array_splice($orderedIds, $currentIndex, 1);
            array_splice($orderedIds, $targetIndex, 0, [$column->id]);

            foreach ($orderedIds as $index => $columnId) {
                Column::query()
                    ->whereKey($columnId)
                    ->update(['order' => $index]);
            }
        });
    }

    /**
     * @throws ValidationException when the column still contains tasks
     */
    public function deleteColumn(Column $column): void
    {
        if ($column->tasks()->exists()) {
            throw ValidationException::withMessages([
                'column' => 'Cannot delete a column that contains tasks. Please move or delete the tasks first.',
            ]);
        }

        $column->delete();
    }
}
