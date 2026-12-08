<?php

namespace App\Services;

use App\Jobs\NotifyEventInvitees;
use App\Models\Calendar;
use App\Models\Event;
use App\Models\User;
use App\Notifications\EventInvitation;
use Firebase\JWT\JWT;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class CalendarService
{
    private const ATTENDEE_TABLE = 'event_attendees';

    /**
     * Without an explicit range, the calendar shows the current month padded by two weeks on each side.
     *
     * @return array{events: EloquentCollection<int, Event>, teamMembers: EloquentCollection<int, User>}
     */
    public function indexData(User $user, ?string $start = null, ?string $end = null): array
    {
        return [
            'events' => $this->visibleEvents(
                $user,
                $start ?: now()->startOfMonth()->subDays(14)->toIso8601String(),
                $end ?: now()->endOfMonth()->addDays(14)->toIso8601String(),
            ),
            'teamMembers' => $this->teamColleagues($user),
        ];
    }

    public function show(Event $event): Event
    {
        return $event->load(['organizer:id,name', 'attendees:id,name']);
    }

    public function loadForRoom(Event $event): Event
    {
        return $event->load('organizer:id,name');
    }

    public function personalCalendar(User $user): Calendar
    {
        return Calendar::firstOrCreate(
            ['team_id' => $user->team_id, 'owner_id' => $user->id],
            ['name' => 'My Calendar', 'color' => null],
        );
    }

    /**
     * Attendees outside the organizer's team are silently dropped. Queues the invitation notifications.
     *
     * @param  array{title: string, description?: string|null, start_at: string, end_at: string, timezone?: string, has_video?: bool, attendee_ids?: list<int>}  $data
     */
    public function create(array $data, User $user): Event
    {
        $calendar = $this->personalCalendar($user);
        $hasVideo = (bool) ($data['has_video'] ?? false);

        $event = Event::create([
            'calendar_id' => $calendar->id,
            'organizer_id' => $user->id,
            'title' => $data['title'],
            'description' => $data['description'] ?? null,
            'start_at' => $data['start_at'],
            'end_at' => $data['end_at'],
            'timezone' => $data['timezone'] ?? 'UTC',
            'has_video' => $hasVideo,
            'room_name' => $this->generateRoomName($hasVideo, $data['title']),
        ]);

        $event->attendees()->attach(
            $this->teamAttendeeIds($user->team_id, $data['attendee_ids'] ?? [])
                ->mapWithKeys(fn (int $id) => [$id => ['participation_status' => 'needs_action']])
        );

        $event->load('attendees');
        NotifyEventInvitees::dispatch($event, $event->attendees->pluck('id')->all());

        return $event;
    }

    /**
     * Existing attendees keep their response and hidden state. Only newly added attendees are
     * notified, and removed attendees lose their invitation notification.
     *
     * @param  array{title: string, description?: string|null, start_at: string, end_at: string, timezone?: string, has_video?: bool, attendee_ids?: list<int>}  $data
     */
    public function update(Event $event, array $data): void
    {
        $hasVideo = (bool) ($data['has_video'] ?? false);

        $event->update([
            'title' => $data['title'],
            'description' => $data['description'] ?? null,
            'start_at' => $data['start_at'],
            'end_at' => $data['end_at'],
            'timezone' => $data['timezone'] ?? $event->timezone,
            'has_video' => $hasVideo,
            'room_name' => $this->generateRoomName($hasVideo, $data['title'], $event->room_name),
        ]);

        $existingStatuses = $event->attendees()->pluck(self::ATTENDEE_TABLE.'.participation_status', 'users.id');
        $existingHidden = $event->attendees()->pluck(self::ATTENDEE_TABLE.'.hidden_at', 'users.id');

        $attendeeIds = $this->teamAttendeeIds($event->calendar->team_id, $data['attendee_ids'] ?? []);

        $event->attendees()->sync(
            $attendeeIds->mapWithKeys(fn (int $id) => [
                $id => [
                    'participation_status' => $existingStatuses->get($id, 'needs_action'),
                    'hidden_at' => $existingHidden->get($id),
                ],
            ])
        );

        $addedIds = $attendeeIds->diff($existingStatuses->keys());

        if ($addedIds->isNotEmpty()) {
            NotifyEventInvitees::dispatch($event, $addedIds->all());
        }

        $this->deleteInvitationNotifications($event, $existingStatuses->keys()->diff($attendeeIds));
    }

    /**
     * Hides the event for this user only; the event is deleted for good once nobody needs it anymore.
     */
    public function hide(Event $event, User $user): void
    {
        $event->attendees()->syncWithoutDetaching([
            $user->id => ['hidden_at' => now()],
        ]);

        $this->deleteIfAbandoned($event);
    }

    /**
     * Answering un-hides the event, stamps the response on the user's invitation notifications
     * and marks them as read.
     */
    public function respond(Event $event, User $user, string $response): void
    {
        $attendee = $event->attendees()->whereKey($user->id)->firstOrFail();

        $event->attendees()->updateExistingPivot($attendee->id, [
            'participation_status' => $response,
            'responded_at' => now(),
            'hidden_at' => null,
        ]);

        $this->markInvitationNotificationsResponded($user, $event, $response);

        $this->deleteIfAbandoned($event);
    }

    /**
     * The organizer joins as moderator. Returns null when no Jitsi secret is configured.
     */
    public function roomToken(User $user, Event $event): ?string
    {
        return $this->generateJitsiToken($user, $event->room_name, $user->id === $event->organizer_id);
    }

    /**
     * @return EloquentCollection<int, Event>
     */
    private function visibleEvents(User $user, string $start, string $end): EloquentCollection
    {
        return Event::query()
            ->select(['id', 'calendar_id', 'organizer_id', 'title', 'start_at', 'end_at', 'has_video'])
            ->whereHas('calendar', fn (Builder $query) => $query->where('team_id', $user->team_id))
            ->where(fn (Builder $query) => $query->where('organizer_id', $user->id)
                ->orWhereHas('attendees', fn (Builder $attendees) => $attendees
                    ->where(self::ATTENDEE_TABLE.'.user_id', $user->id)
                    ->whereIn(self::ATTENDEE_TABLE.'.participation_status', ['accepted', 'declined'])))
            ->whereDoesntHave('attendees', fn (Builder $attendees) => $attendees
                ->where(self::ATTENDEE_TABLE.'.user_id', $user->id)
                ->whereNotNull(self::ATTENDEE_TABLE.'.hidden_at'))
            ->where('start_at', '<=', $end)
            ->where('end_at', '>=', $start)
            ->with(['attendees' => fn ($query) => $query->where(self::ATTENDEE_TABLE.'.user_id', $user->id)])
            ->orderBy('start_at')
            ->get();
    }

    /**
     * @return EloquentCollection<int, User>
     */
    private function teamColleagues(User $user): EloquentCollection
    {
        return User::inTeam($user->team_id)
            ->where('id', '!=', $user->id)
            ->orderBy('name')
            ->get(['id', 'name', 'email']);
    }

    private function generateJitsiToken(User $user, string $roomName, bool $isModerator): ?string
    {
        $secret = config('services.jitsi.secret');

        if (! $secret) {
            return null;
        }

        return JWT::encode([
            'aud' => 'jitsi',
            'iss' => config('services.jitsi.app_id'),
            'sub' => config('services.jitsi.app_id'),
            'room' => $roomName,
            'exp' => time() + 3600,
            'context' => [
                'user' => [
                    'name' => $user->name,
                    'email' => $user->email,
                    'id' => (string) $user->id,
                    'affiliation' => $isModerator ? 'owner' : 'member',
                ],
            ],
        ], $secret, 'HS256');
    }

    /**
     * An existing room name is kept so links already shared keep working.
     */
    private function generateRoomName(bool $hasVideo, string $title, ?string $existingRoom = null): ?string
    {
        if (! $hasVideo) {
            return null;
        }

        return $existingRoom ?? Str::slug($title).'-'.Str::random(10);
    }

    private function deleteIfAbandoned(Event $event): void
    {
        if ($this->isAbandoned($event)) {
            $this->deletePermanently($event);
        }
    }

    /**
     * An event is abandoned once the organizer has hidden it and no pending or accepted attendee still sees it.
     */
    private function isAbandoned(Event $event): bool
    {
        $organizerHidden = $event->attendees()
            ->where('users.id', $event->organizer_id)
            ->whereNotNull(self::ATTENDEE_TABLE.'.hidden_at')
            ->exists();

        if (! $organizerHidden) {
            return false;
        }

        $activeAttendees = $event->attendees()
            ->whereIn(self::ATTENDEE_TABLE.'.participation_status', ['accepted', 'needs_action'])
            ->whereNull(self::ATTENDEE_TABLE.'.hidden_at')
            ->count();

        return $activeAttendees === 0;
    }

    private function deletePermanently(Event $event): void
    {
        $this->deleteInvitationNotifications($event, $event->attendees->pluck('id'));

        $event->delete();
    }

    /**
     * @param  Collection<int, int>  $userIds
     */
    private function deleteInvitationNotifications(Event $event, Collection $userIds): void
    {
        if ($userIds->isEmpty()) {
            return;
        }

        DB::table('notifications')
            ->where('type', EventInvitation::class)
            ->where('data->event_id', $event->id)
            ->whereIn('notifiable_id', $userIds)
            ->delete();
    }

    private function markInvitationNotificationsResponded(User $user, Event $event, string $response): void
    {
        $user->notifications()
            ->where('type', EventInvitation::class)
            ->where('data->event_id', $event->id)
            ->get()
            ->each(function (DatabaseNotification $notification) use ($response) {
                $notification->forceFill([
                    'data' => [...$notification->data, 'response' => $response],
                    'read_at' => now(),
                ])->save();
            });
    }

    /**
     * @param  list<int>  $attendeeIds
     * @return Collection<int, int>
     */
    private function teamAttendeeIds(int $teamId, array $attendeeIds): Collection
    {
        return User::inTeam($teamId)
            ->whereIn('id', $attendeeIds)
            ->pluck('id');
    }
}
