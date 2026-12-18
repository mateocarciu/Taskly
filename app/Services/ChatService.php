<?php

namespace App\Services;

use App\Events\ConversationParticipantRemoved;
use App\Events\ConversationRead;
use App\Events\ConversationUpdated;
use App\Events\MessageDeleted;
use App\Events\MessageSent;
use App\Events\MessageUpdated;
use App\Events\ReactionToggled;
use App\Events\UserTyping;
use App\Models\Conversation;
use App\Models\ConversationParticipant;
use App\Models\Message;
use App\Models\User;
use App\Support\LikePattern;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Http\UploadedFile;
use Illuminate\Pagination\CursorPaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class ChatService
{
    public function __construct(
        private readonly AttachmentService $attachmentService,
        private readonly ChannelMembershipService $channelMembership,
    ) {}

    public const MESSAGES_PER_PAGE = 30;

    public const PARTICIPANTS_PER_PAGE = 50;

    public const CONVERSATIONS_PER_PAGE = 30;

    /**
     * Direct messages and groups, most recent activity first. The search matches a
     * group's name or any other participant's name.
     *
     * @return CursorPaginator<int, Conversation>
     */
    public function paginateDirectMessages(User $user, ?string $search): CursorPaginator
    {
        return $this->sidebarQuery($user)
            ->whereIn('conversations.type', ['direct', 'group'])
            ->when($search, fn (Builder $query, string $search) => $query->where(fn (Builder $query) => $query
                ->whereRaw("conversations.name like ? escape '!'", [LikePattern::contains($search)])
                ->orWhereHas('users', fn (Builder $query) => $query
                    ->whereKeyNot($user->id)
                    ->whereRaw("users.name like ? escape '!'", [LikePattern::contains($search)]))))
            ->orderByDesc('conversations.last_activity_at')
            ->orderByDesc('conversations.id')
            ->cursorPaginate(self::CONVERSATIONS_PER_PAGE);
    }

    /**
     * Every channel of the user, grouped by team. Channels are few next to direct
     * messages, so they are not paginated.
     *
     * @return Collection<int, array{team: array{id: int, name: string}, channels: EloquentCollection<int, Conversation>}>
     */
    public function channelGroupsForUser(User $user): Collection
    {
        return $this->groupChannelsByTeam(
            $this->sidebarQuery($user)->where('conversations.type', 'channel')->get()
        );
    }

    /**
     * One conversation as a sidebar row, for a conversation the client has not loaded.
     */
    public function findForSidebar(User $user, Conversation $conversation): Conversation
    {
        return $this->sidebarQuery($user)->whereKey($conversation->id)->firstOrFail();
    }

    /**
     * The user's conversations with what a sidebar row shows: participant preview,
     * latest message, unread count and, for direct messages, how far the peer read.
     *
     * @return BelongsToMany<Conversation, User>
     */
    private function sidebarQuery(User $user): BelongsToMany
    {
        return $user->conversations()
            ->with([
                ...Conversation::displayRelations(),
                'latestMessage.user:id,name',
                'latestMessage.attachments',
            ])
            ->withCount([
                'participants',
                'messages as unread_count' => fn (Builder $query) => $this->whereUnreadBy($query, $user),
            ])
            // After withCount, which selects conversations.* only while nothing is selected.
            ->addSelect(['peer_last_read_message_id' => $this->peerReadMarker($user)]);
    }

    /**
     * The other participant's read marker, for the sidebar's 'Seen' on direct messages,
     * as a correlated subselect so a page of rows stays one query. Null for groups and
     * channels, whose rows never show it. The unique (conversation_id, user_id) index
     * serves the lookup.
     *
     * @return Builder<ConversationParticipant>
     */
    private function peerReadMarker(User $user): Builder
    {
        return ConversationParticipant::query()
            ->from('conversation_participants', 'peers')
            ->select('peers.last_read_message_id')
            ->whereColumn('peers.conversation_id', 'conversations.id')
            ->where('peers.user_id', '!=', $user->id)
            ->where('conversations.type', 'direct')
            ->limit(1);
    }

    /**
     * Unread messages across the user's direct messages and groups, muted ones aside.
     * The sidebar pages through them, so it cannot add up the rows it has not loaded.
     */
    public function countUnreadDirectMessages(User $user): int
    {
        $query = Message::query()
            ->join('conversation_participants', fn (JoinClause $join) => $join
                ->on('conversation_participants.conversation_id', '=', 'messages.conversation_id')
                ->where('conversation_participants.user_id', $user->id)
                ->where('conversation_participants.is_muted', false))
            ->join('conversations', 'conversations.id', '=', 'messages.conversation_id')
            ->whereIn('conversations.type', ['direct', 'group']);

        return $this->whereUnreadBy($query, $user)->count();
    }

    /**
     * Messages from others, system ones aside, past the user's read marker. The user's
     * conversation_participants row must already be joined.
     *
     * @param  Builder<Message>  $query
     * @return Builder<Message>
     */
    private function whereUnreadBy(Builder $query, User $user): Builder
    {
        return $query
            // A deleted author's messages have no user_id, and still count.
            ->where(fn (Builder $query) => $query
                ->whereNull('messages.user_id')
                ->orWhere('messages.user_id', '!=', $user->id))
            ->where('messages.type', '!=', 'system')
            ->whereColumn(
                'messages.id',
                '>',
                DB::raw('COALESCE(conversation_participants.last_read_message_id, 0)')
            );
    }

    /**
     * Admins first, then by name. The role comes from the participant row, not from the
     * user's instance role.
     *
     * @return CursorPaginator<int, User>
     */
    public function paginateParticipants(Conversation $conversation): CursorPaginator
    {
        return User::query()
            ->join('conversation_participants', 'conversation_participants.user_id', '=', 'users.id')
            ->where('conversation_participants.conversation_id', $conversation->id)
            ->orderBy('conversation_participants.role')
            ->orderBy('users.name')
            ->orderBy('users.id')
            ->cursorPaginate(self::PARTICIPANTS_PER_PAGE, ['users.id', 'users.name', 'conversation_participants.role']);
    }

    /**
     * A direct conversation is reused when it already exists for the pair; groups and
     * channels are always created.
     *
     * @param  array{type: 'direct'|'group'|'channel', name?: string|null, description?: string|null, is_private?: bool, team_id?: int|null, user_ids?: list<int>|null}  $data
     */
    public function startConversation(array $data, User $user): Conversation
    {
        if ($data['type'] === 'direct') {
            return $this->findOrCreateDirect($user, User::findOrFail($data['user_ids'][0]));
        }

        return $this->createConversation($data, $user);
    }

    /**
     * Runs in a transaction that locks both users, so concurrent requests for the same
     * pair cannot both create a direct conversation.
     */
    public function findOrCreateDirect(User $user, User $other): Conversation
    {
        return DB::transaction(function () use ($user, $other): Conversation {
            // Locked in a stable order to avoid deadlocks.
            User::query()
                ->whereKey([$user->id, $other->id])
                ->orderBy('id')
                ->lockForUpdate()
                ->pluck('id');

            $existing = Conversation::query()
                ->where('type', 'direct')
                ->whereNull('team_id')
                ->whereHas('participants', fn (Builder $query) => $query->where('user_id', $user->id))
                ->whereHas('participants', fn (Builder $query) => $query->where('user_id', $other->id))
                ->has('participants', '=', 2)
                ->first();

            if ($existing) {
                return $existing->loadForDisplay();
            }

            $conversation = Conversation::create([
                'type' => 'direct',
                'is_private' => true,
                'created_by' => $user->id,
            ]);

            // Direct conversations have no admin: both sides are equal members.
            $conversation->participants()->createMany([
                ['user_id' => $user->id, 'role' => 'member'],
                ['user_id' => $other->id, 'role' => 'member'],
            ]);

            return $conversation->loadForDisplay();
        });
    }

    /**
     * Creates a group or a team channel with the creator as admin, and posts a system
     * message. A public channel automatically includes every member of its team.
     *
     * @param  array{type: 'group'|'channel', name?: string|null, description?: string|null, is_private?: bool, team_id?: int|null, user_ids?: list<int>|null}  $data
     */
    public function createConversation(array $data, User $creator): Conversation
    {
        [$conversation, $systemMessage] = DB::transaction(function () use ($data, $creator): array {
            $type = $data['type'];
            $isPrivate = (bool) ($data['is_private'] ?? ($type === 'group'));

            $conversation = Conversation::create([
                'team_id' => $type === 'channel' ? ($data['team_id'] ?? null) : null,
                'type' => $type,
                'name' => $this->normalizeName($data['name'] ?? null, $type),
                'description' => isset($data['description']) ? trim((string) $data['description']) ?: null : null,
                'is_private' => $isPrivate,
                'created_by' => $creator->id,
            ]);

            $chosenIds = collect($data['user_ids'] ?? []);

            $conversation->participants()->createMany($type === 'channel'
                ? $this->channelMembership->initialMembers($conversation, $creator, $chosenIds)
                : $this->groupMembers($creator, $chosenIds));

            $label = $type === 'channel' ? "#{$conversation->name}" : $conversation->name;

            return [$conversation, $this->createSystemMessage($conversation, $creator, "{$creator->name} created {$label}.")];
        });

        // The members' sidebars only learn about the conversation through this event.
        $this->broadcastConversationUpdated($conversation->id, $systemMessage, 'created');

        return $conversation->loadForDisplay();
    }

    /**
     * The creator of a group is its admin.
     *
     * @param  Collection<int, mixed>  $chosenIds
     * @return list<array{user_id: int, role: string}>
     */
    private function groupMembers(User $creator, Collection $chosenIds): array
    {
        return [
            ['user_id' => $creator->id, 'role' => 'admin'],
            ...$chosenIds
                ->map(fn ($id) => (int) $id)
                ->unique()
                ->reject(fn (int $id) => $id === $creator->id)
                ->map(fn (int $id) => ['user_id' => $id, 'role' => 'member'])
                ->values()
                ->all(),
        ];
    }

    /**
     * Channel names are slugs: lowercase, without a leading "#", whitespace as dashes.
     */
    private function normalizeName(?string $name, string $type): ?string
    {
        if ($name === null) {
            return null;
        }

        $name = trim($name);

        if ($type !== 'channel') {
            return $name;
        }

        return (string) preg_replace('/\s+/', '-', mb_strtolower(ltrim($name, '#')));
    }

    /**
     * Ignores users who are already participants, then announces the added users with a
     * broadcast system message.
     *
     * @param  list<int>  $userIds
     */
    public function addParticipants(Conversation $conversation, array $userIds, User $actor): Conversation
    {
        $existingIds = $conversation->participants()->pluck('user_id')->all();
        $newIds = collect($userIds)
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->diff($existingIds)
            ->values();

        if ($newIds->isEmpty()) {
            return $conversation->loadForDisplay();
        }

        $candidates = User::whereIn('id', $newIds)->orderBy('name')->get(['id', 'name']);

        $systemMessage = DB::transaction(function () use ($conversation, $candidates, $actor): ?Message {
            // createOrFirst tolerates a concurrent request adding the same user: only rows
            // actually inserted by this request are announced.
            $addedUsers = $candidates->filter(fn (User $candidate) => $conversation->participants()
                ->createOrFirst(['user_id' => $candidate->id], ['role' => 'member'])
                ->wasRecentlyCreated
            );

            if ($addedUsers->isEmpty()) {
                return null;
            }

            $names = $addedUsers->pluck('name')->join(', ', ' and ');

            return $this->createSystemMessage($conversation, $actor, "{$actor->name} added {$names} to the conversation.");
        });

        if ($systemMessage) {
            broadcast(new MessageSent($systemMessage))->toOthers();
            // Also reaches the new members, whose sidebars do not list it yet.
            $this->broadcastConversationUpdated($conversation->id, $systemMessage, 'created');
        }

        return $conversation->loadForDisplay();
    }

    /**
     * Hands the admin role over when the leaving user was the last admin, and announces
     * the departure with a broadcast system message.
     */
    public function leaveConversation(Conversation $conversation, User $user): void
    {
        $systemMessage = DB::transaction(function () use ($conversation, $user): Message {
            $conversation->participants()->where('user_id', $user->id)->delete();

            $this->ensureAdmin($conversation);

            return $this->createSystemMessage($conversation, $user, "{$user->name} left the conversation.");
        });

        broadcast(new MessageSent($systemMessage))->toOthers();
        $this->broadcastConversationUpdated($conversation->id, $systemMessage, 'created');
    }

    /**
     * Muting only quiets the conversation for this user: its unread count stops drawing
     * attention in their sidebar.
     */
    public function setMuted(Conversation $conversation, User $user, bool $muted): void
    {
        $conversation->participants()
            ->where('user_id', $user->id)
            ->update(['is_muted' => $muted]);
    }

    /**
     * Announces the removal to the remaining members, and tells the removed user's open
     * pages to drop the conversation.
     */
    public function removeParticipant(Conversation $conversation, User $member, User $actor): void
    {
        $systemMessage = DB::transaction(function () use ($conversation, $member, $actor): Message {
            $conversation->participants()->where('user_id', $member->id)->delete();

            return $this->createSystemMessage($conversation, $actor, "{$actor->name} removed {$member->name} from the conversation.");
        });

        broadcast(new ConversationParticipantRemoved($conversation->id, $member->id));
        broadcast(new MessageSent($systemMessage))->toOthers();
        $this->broadcastConversationUpdated($conversation->id, $systemMessage, 'created');
    }

    /**
     * Make sure a group that still has participants keeps an admin: when the last one is
     * gone, the earliest-joined remaining participant is promoted. Channels have no admins
     * of their own (see ChannelMembershipService).
     */
    public function ensureAdmin(Conversation $conversation): void
    {
        if ($conversation->type !== 'group') {
            return;
        }

        if ($conversation->participants()->where('role', 'admin')->exists()) {
            return;
        }

        $conversation->participants()
            ->orderBy('joined_at')
            ->orderBy('id')
            ->first()
            ?->update(['role' => 'admin']);
    }

    private function createSystemMessage(Conversation $conversation, User $author, string $body): Message
    {
        return Message::create([
            'conversation_id' => $conversation->id,
            'user_id' => $author->id,
            'body' => $body,
            'type' => 'system',
        ]);
    }

    /**
     * Teams sorted by name, and within a team "general" first, then channels by name.
     *
     * @param  EloquentCollection<int, Conversation>  $channels
     * @return Collection<int, array{team: array{id: int, name: string}, channels: EloquentCollection<int, Conversation>}>
     */
    private function groupChannelsByTeam(EloquentCollection $channels): Collection
    {
        return $channels
            ->sortBy(fn (Conversation $channel) => [
                strtolower($channel->team?->name ?? ''),
                $channel->name === 'general' ? '0' : '1'.strtolower((string) $channel->name),
            ])
            ->groupBy('team_id')
            ->map(function (EloquentCollection $group): array {
                $team = $group->first()?->team;

                return [
                    'team' => $team
                        ? ['id' => $team->id, 'name' => $team->name]
                        : ['id' => 0, 'name' => 'General'],
                    'channels' => $group->values(),
                ];
            })
            ->values()
            ->toBase();
    }

    /**
     * The conversation as its page displays it, with the other participants' read
     * markers only where read receipts are on (Conversation::hasReadReceipts()).
     */
    public function loadForShow(Conversation $conversation): Conversation
    {
        $conversation->loadForDisplay();

        if ($conversation->hasReadReceipts()) {
            $conversation->load('readMarkers');
        }

        return $conversation;
    }

    /**
     * A cursor-paginated slice of messages, oldest first, including soft-deleted ones
     * (shown as deleted placeholders).
     *
     * @return array{items: EloquentCollection<int, Message>, has_more: bool, next_cursor: int|null}
     */
    public function listMessages(Conversation $conversation, int $perPage = self::MESSAGES_PER_PAGE, ?int $before = null): array
    {
        $fetched = $conversation->messages()
            ->with(Message::displayRelations())
            ->when($before, fn (Builder $query) => $query->where('id', '<', $before))
            ->withTrashed()
            ->orderByDesc('id')
            ->limit($perPage + 1)
            ->get();

        $hasMore = $fetched->count() > $perPage;
        $items = $fetched->take($perPage)->reverse()->values();

        return [
            'items' => $items,
            'has_more' => $hasMore,
            'next_cursor' => $hasMore ? $items->first()?->id : null,
        ];
    }

    /**
     * Stores the message and its attachments, marks the conversation as read for the
     * sender, then broadcasts the message and the sidebar update.
     *
     * @param  array{body?: string|null, parent_id?: int|null, attachments?: list<UploadedFile>|null}  $data
     */
    public function sendMessage(Conversation $conversation, array $data, User $sender): Message
    {
        $message = DB::transaction(function () use ($conversation, $data, $sender): Message {
            $body = trim((string) ($data['body'] ?? ''));
            $attachments = $data['attachments'] ?? [];

            $message = Message::create([
                'conversation_id' => $conversation->id,
                'user_id' => $sender->id,
                'parent_id' => $data['parent_id'] ?? null,
                'body' => $body,
                'type' => ($body === '' && ! empty($attachments)) ? 'file' : 'text',
            ]);

            $this->attachmentService->store($message, $attachments, $sender);

            $this->markAsRead($conversation, $sender, $message->id);

            return $message;
        });

        $message->load(Message::displayRelations());

        broadcast(new MessageSent($message))->toOthers();

        // Every participant's sidebar must move this conversation to the top.
        $this->broadcastConversationUpdated($conversation->id, $message, 'created');

        return $message;
    }

    /**
     * Broadcasts the edit, and refreshes the sidebar preview when it is the latest message.
     */
    public function updateMessage(Message $message, string $body): Message
    {
        $message->update([
            'body' => trim($body),
            'edited_at' => now(),
        ]);

        $message->load(Message::displayRelations());

        broadcast(new MessageUpdated($message))->toOthers();

        if ($this->isLatestMessage($message)) {
            $this->broadcastConversationUpdated($message->conversation_id, $message, 'updated');
        }

        return $message;
    }

    /**
     * Soft-deletes the message, hard-deletes its attachments (rows and stored files),
     * then broadcasts the deletion and, for the latest message, the sidebar update.
     */
    public function deleteMessage(Message $message): void
    {
        // Checked before deletion: once trashed, the message is no longer the latest one.
        $wasLatest = $this->isLatestMessage($message);

        $attachmentPaths = $message->attachments->pluck('path')->all();

        DB::transaction(function () use ($message): void {
            $message->attachments()->delete();
            $message->delete();
        });

        foreach ($attachmentPaths as $path) {
            Storage::disk('local')->delete($path);
        }

        broadcast(new MessageDeleted($message->id, $message->conversation_id))->toOthers();

        // The trashed message is serialized with deleted_at set and an empty body.
        if ($wasLatest) {
            $this->broadcastConversationUpdated($message->conversation_id, $message, 'deleted');
        }
    }

    /**
     * Whether the message is the latest (non-deleted) one of its conversation, i.e. the
     * one shown as the conversation preview in the sidebar.
     */
    private function isLatestMessage(Message $message): bool
    {
        $latestId = Message::query()
            ->where('conversation_id', $message->conversation_id)
            ->max('id');

        return $latestId !== null && (int) $latestId === $message->id;
    }

    /**
     * Refresh the sidebar preview of every participant (including the actor's other
     * tabs/devices). toOthers() only skips the acting socket, which updates its own
     * sidebar client-side.
     *
     * @param  'created'|'updated'|'deleted'  $kind
     */
    private function broadcastConversationUpdated(int $conversationId, Message $message, string $kind): void
    {
        $participantIds = ConversationParticipant::query()
            ->where('conversation_id', $conversationId)
            ->pluck('user_id')
            ->map(fn ($id) => (int) $id)
            ->all();

        broadcast(new ConversationUpdated($conversationId, $message, $participantIds, $kind))->toOthers();
    }

    /**
     * Broadcasts the new reactions, and returns the message with its reactions reloaded.
     */
    public function toggleReaction(Message $message, User $user, string $emoji): Message
    {
        $existing = $message->reactions()
            ->where('user_id', $user->id)
            ->where('emoji', $emoji)
            ->first();

        if ($existing) {
            $existing->delete();
        } else {
            // A concurrent identical toggle may have inserted the row in the meantime:
            // createOrFirst then returns it instead of failing on the unique index.
            $message->reactions()->createOrFirst([
                'user_id' => $user->id,
                'emoji' => $emoji,
            ]);
        }

        broadcast(new ReactionToggled($message))->toOthers();

        return $message->load('reactions.user:id,name');
    }

    /**
     * Broadcast synchronously (not queued): a late typing indicator is useless.
     */
    public function broadcastTyping(User $user, int $conversationId, bool $isTyping): void
    {
        broadcast(new UserTyping($user, $conversationId, $isTyping))->toOthers();
    }

    /**
     * Moves the user's read marker up to $messageId, the newest message their client
     * displayed rather than the conversation's latest, which may have arrived off-screen.
     * Only when the marker moved, it broadcasts synchronously to the user's other tabs
     * and devices, and to the other participants where read receipts are on. A broadcast
     * failure (Reverb down) is reported rather than thrown, so it never fails a read
     * that is already saved.
     */
    public function markConversationAsRead(Conversation $conversation, User $user, int $messageId): void
    {
        if (! $this->markAsRead($conversation, $user, $messageId)) {
            return;
        }

        // The closure returns nothing on purpose: PendingBroadcast sends from its
        // destructor, which must run inside rescue() for a failure to be caught.
        rescue(function () use ($conversation, $user, $messageId): void {
            broadcast(new ConversationRead($conversation, $user, $messageId))->toOthers();
        });
    }

    /**
     * The read marker only moves forward, so an older message id never un-reads newer
     * ones. Returns whether it moved.
     */
    public function markAsRead(Conversation $conversation, User $user, int $messageId): bool
    {
        return ConversationParticipant::query()
            ->where('conversation_id', $conversation->id)
            ->where('user_id', $user->id)
            ->where(fn (Builder $query) => $query
                ->whereNull('last_read_message_id')
                ->orWhere('last_read_message_id', '<', $messageId))
            ->update(['last_read_message_id' => $messageId]) > 0;
    }
}
