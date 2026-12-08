<?php

use App\Models\ConversationParticipant;
use App\Models\Message;
use App\Models\Team;
use App\Models\TeamMembership;
use App\Models\User;
use App\Services\ChatService;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    $this->team = Team::factory()->create();
    $this->user = User::factory()->create(['team_id' => $this->team->id]);
    TeamMembership::create(['team_id' => $this->team->id, 'user_id' => $this->user->id]);

    $this->colleague = User::factory()->create(['team_id' => $this->team->id]);
    TeamMembership::create(['team_id' => $this->team->id, 'user_id' => $this->colleague->id]);

    $this->chat = app(ChatService::class);
    $this->group = $this->chat->createConversation([
        'type' => 'group',
        'name' => 'Launch squad',
        'user_ids' => [$this->colleague->id],
    ], $this->user);
});

/**
 * Simulate another request winning a race: run $insert right after the first
 * SELECT on $table, i.e. between the service's existence check and its own insert.
 */
function simulateConcurrentInsert(string $table, Closure $insert): void
{
    $done = false;

    DB::listen(function (QueryExecuted $query) use ($table, $insert, &$done): void {
        if ($done || ! str_starts_with($query->sql, 'select') || ! str_contains($query->sql, "\"{$table}\"")) {
            return;
        }

        $done = true;
        $insert();
    });
}

test('a concurrent identical reaction does not make the toggle fail', function () {
    $message = Message::create([
        'conversation_id' => $this->group->id,
        'user_id' => $this->colleague->id,
        'body' => 'React',
    ]);

    simulateConcurrentInsert('message_reactions', fn () => DB::table('message_reactions')->insert([
        'message_id' => $message->id,
        'user_id' => $this->user->id,
        'emoji' => '🎉',
        'created_at' => now(),
        'updated_at' => now(),
    ]));

    $this->chat->toggleReaction($message, $this->user, '🎉');

    expect($message->reactions()->where('user_id', $this->user->id)->where('emoji', '🎉')->count())->toBe(1);
});

test('a participant added concurrently is neither duplicated nor announced twice', function () {
    $newcomer = User::factory()->create(['team_id' => $this->team->id]);
    $systemMessagesBefore = $this->group->messages()->where('type', 'system')->count();

    simulateConcurrentInsert('conversation_participants', fn () => DB::table('conversation_participants')->insert([
        'conversation_id' => $this->group->id,
        'user_id' => $newcomer->id,
        'role' => 'member',
        'joined_at' => now(),
        'created_at' => now(),
        'updated_at' => now(),
    ]));

    $this->chat->addParticipants($this->group, [$newcomer->id], $this->user);

    expect(ConversationParticipant::where('conversation_id', $this->group->id)->where('user_id', $newcomer->id)->count())->toBe(1)
        ->and($this->group->messages()->where('type', 'system')->count())->toBe($systemMessagesBefore);
});
