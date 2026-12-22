<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * A user is online while `connected_at` is set: the time their latest socket connection
 * was recorded. `last_seen_at` is when they last connected or, once offline, when they
 * disconnected.
 */
class UserPresence extends Model
{
    protected $primaryKey = 'user_id';

    public $incrementing = false;

    public $timestamps = false;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'user_id',
        'last_seen_at',
        'connected_at',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'last_seen_at' => 'datetime',
            'connected_at' => 'datetime',
        ];
    }
}
