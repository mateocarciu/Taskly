<?php

namespace App\Models;

use App\Observers\ConversationObserver;
use Closure;
use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

#[ObservedBy([ConversationObserver::class])]
class Conversation extends Model
{
    /** Enough participants to name an untitled group; the full list is paginated. */
    public const PARTICIPANT_PREVIEW_SIZE = 4;

    /**
     * Relations every serialized conversation (ConversationResource) needs, along with
     * the participant count.
     *
     * @return array<int|string, string|Closure>
     */
    public static function displayRelations(): array
    {
        return [
            'team:id,name',
            'previewUsers' => fn (BelongsToMany $query) => $query->select('users.id', 'users.name'),
        ];
    }

    public function loadForDisplay(): static
    {
        return $this->load(self::displayRelations())->loadCount('participants');
    }

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'team_id',
        'type',
        'name',
        'description',
        'is_private',
        'created_by',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_private' => 'boolean',
            'created_by' => 'integer',
            'last_activity_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Team, $this>
     */
    public function team(): BelongsTo
    {
        return $this->belongsTo(Team::class);
    }

    /**
     * Null once the creator's account is deleted.
     *
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * @return HasMany<Message, $this>
     */
    public function messages(): HasMany
    {
        return $this->hasMany(Message::class);
    }

    /**
     * @return HasOne<Message, $this>
     */
    public function latestMessage(): HasOne
    {
        return $this->hasOne(Message::class)->latestOfMany();
    }

    /**
     * @return HasMany<ConversationParticipant, $this>
     */
    public function participants(): HasMany
    {
        return $this->hasMany(ConversationParticipant::class);
    }

    /**
     * @return BelongsToMany<User, $this>
     */
    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'conversation_participants')
            ->withPivot(['role', 'last_read_message_id', 'is_muted', 'joined_at'])
            ->withTimestamps();
    }

    /**
     * The first participants by name, eager loaded per conversation.
     *
     * @return BelongsToMany<User, $this>
     */
    public function previewUsers(): BelongsToMany
    {
        return $this->users()
            ->orderBy('users.name')
            ->orderBy('users.id')
            ->limit(self::PARTICIPANT_PREVIEW_SIZE);
    }
}
