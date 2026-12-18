<?php

namespace App\Services;

use App\Models\Tag;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

class TagService
{
    /**
     * @return LengthAwarePaginator<int, Tag>
     */
    public function listForTeam(int $teamId): LengthAwarePaginator
    {
        return Tag::query()
            ->where('team_id', $teamId)
            ->orderBy('name')
            ->paginate(10)
            ->withQueryString();
    }

    /**
     * @param  array{name: string, color: string}  $data
     */
    public function create(array $data, User $user): Tag
    {
        return Tag::create([
            'team_id' => $user->team_id,
            ...$data,
        ]);
    }

    /**
     * @param  array{name?: string, color?: string}  $data
     */
    public function update(Tag $tag, array $data): void
    {
        $tag->update($data);
    }

    public function delete(Tag $tag): void
    {
        $tag->delete();
    }
}
