<?php

namespace App\Observers;

use App\Models\Calendar;
use App\Models\Conversation;
use App\Models\ConversationParticipant;
use App\Models\TeamMembership;

class TeamMembershipObserver
{
    /**
     * Each team member gets a personal calendar and joins the team's public channels.
     */
    public function created(TeamMembership $membership): void
    {
        Calendar::firstOrCreate(
            ['team_id' => $membership->team_id, 'owner_id' => $membership->user_id],
            ['name' => 'My Calendar', 'color' => null],
        );

        Conversation::query()
            ->where('team_id', $membership->team_id)
            ->where('type', 'channel')
            ->where('is_private', false)
            ->pluck('id')
            ->each(function (int $conversationId) use ($membership): void {
                ConversationParticipant::firstOrCreate(
                    ['conversation_id' => $conversationId, 'user_id' => $membership->user_id],
                    ['role' => 'member'],
                );
            });
    }
}
