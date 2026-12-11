<?php

namespace App\Models;

use Illuminate\Contracts\Database\Query\Builder as BuilderContract;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Support\Collection;

class Attachment extends Model
{
    use HasUuids;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'attachable_type',
        'attachable_id',
        'user_id',
        'path',
        'filename',
        'mime_type',
        'size',
    ];

    /**
     * @return MorphTo<Model, $this>
     */
    public function attachable(): MorphTo
    {
        return $this->morphTo();
    }

    /**
     * Delete the attachment rows of the given attachables and return their stored paths.
     * Call it inside the transaction that removes the attachables, then delete the
     * returned files from the "local" disk once that transaction has committed.
     *
     * @param  class-string<Model>  $attachableType
     * @param  BuilderContract|Collection<int, int>|array<int, int>  $attachableIds
     * @return list<string>
     */
    public static function deleteFor(string $attachableType, BuilderContract|Collection|array $attachableIds): array
    {
        $query = static::query()
            ->where('attachable_type', $attachableType)
            ->whereIn('attachable_id', $attachableIds);

        $paths = $query->clone()->pluck('path')->all();

        $query->delete();

        return $paths;
    }
}
