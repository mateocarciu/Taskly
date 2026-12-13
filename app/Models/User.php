<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Fortify\TwoFactorAuthenticatable;

class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable, TwoFactorAuthenticatable;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'email',
        'password',
        'team_id',
        'role',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'two_factor_secret',
        'two_factor_recovery_codes',
        'remember_token',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'two_factor_confirmed_at' => 'datetime',
        ];
    }

    /**
     * The team the user is currently working in.
     *
     * @return BelongsTo<Team, $this>
     */
    public function team(): BelongsTo
    {
        return $this->belongsTo(Team::class);
    }

    /**
     * @return HasMany<TeamMembership, $this>
     */
    public function teamMemberships(): HasMany
    {
        return $this->hasMany(TeamMembership::class);
    }

    /**
     * @return BelongsToMany<Conversation, $this>
     */
    public function conversations(): BelongsToMany
    {
        return $this->belongsToMany(Conversation::class, 'conversation_participants')
            ->withPivot(['role', 'last_read_message_id', 'is_muted', 'joined_at'])
            ->withTimestamps();
    }

    public function isOwner(): bool
    {
        return $this->role === 'owner';
    }

    public function isAdmin(): bool
    {
        return $this->role === 'admin';
    }

    public function isPrivileged(): bool
    {
        return $this->isOwner() || $this->isAdmin();
    }

    /**
     * Privileged users can access every team; members only the teams they belong to.
     */
    public function canAccessTeam(Team|int $team): bool
    {
        if ($this->isPrivileged()) {
            return true;
        }

        return $this->teamMemberships()
            ->where('team_id', $team instanceof Team ? $team->getKey() : $team)
            ->exists();
    }

    public function hasActiveTeam(): bool
    {
        return $this->team_id !== null && $this->canAccessTeam($this->team_id);
    }

    /**
     * @return Builder<Team>
     */
    public function accessibleTeamsQuery(): Builder
    {
        return $this->isPrivileged()
            ? Team::query()
            : Team::query()->whereHas('memberships', fn (Builder $query) => $query->where('user_id', $this->id));
    }

    /**
     * Owners and admins implicitly belong to every team.
     *
     * @param  Builder<User>  $query
     * @return Builder<User>
     */
    public function scopeInTeam(Builder $query, int $teamId): Builder
    {
        return $query->where(function (Builder $query) use ($teamId): void {
            $query->whereIn('role', ['owner', 'admin'])
                ->orWhereHas('teamMemberships', fn (Builder $membership) => $membership->where('team_id', $teamId));
        });
    }

    /**
     * A literal match: `%` and `_` in the search are not wildcards. The escape
     * character is explicit because SQLite has no default one and MySQL treats a
     * backslash specially.
     *
     * @param  Builder<User>  $query
     * @return Builder<User>
     */
    public function scopeWhereNameOrEmailContains(Builder $query, string $search): Builder
    {
        $pattern = '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $search).'%';

        return $query->where(fn (Builder $query) => $query
            ->whereRaw("name like ? escape '!'", [$pattern])
            ->orWhereRaw("email like ? escape '!'", [$pattern])
        );
    }
}
