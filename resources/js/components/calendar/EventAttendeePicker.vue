<script setup lang="ts">
import EventAttendeeStatusBadge from '@/components/calendar/EventAttendeeStatusBadge.vue';
import SelectedUserChips from '@/components/users/SelectedUserChips.vue';
import UserPickerList from '@/components/users/UserPickerList.vue';
import InputError from '@/components/InputError.vue';
import { Label } from '@/components/ui/label';
import type { CalendarEvent } from '@/types';
import type { UserLabel } from '@/types/users';
import { Users } from '@lucide/vue';

const props = defineProps<{
    teamId: number | null;
    invitedAttendees?: CalendarEvent['attendees'] | null;
    stats?: { accepted: number; declined: number; pending: number } | null;
    error?: string;
}>();

const selectedUsers = defineModel<UserLabel[]>('selectedUsers', {
    required: true,
});

const statusOf = (userId: number) => {
    const attendee = props.invitedAttendees?.find(({ id }) => id === userId);

    return attendee ? (attendee.participation_status ?? null) : 'new';
};
</script>

<template>
    <div class="space-y-2">
        <div class="flex items-center justify-between">
            <Label class="flex items-center gap-1.5">
                <Users class="size-4 text-muted-foreground" />
                Invite teammates
            </Label>
            <span class="text-xs text-muted-foreground tabular-nums">
                <template v-if="stats">
                    {{ stats.accepted }} accepted ·
                    {{ stats.declined }} declined · {{ stats.pending }} pending
                </template>
                <template v-else>
                    {{ selectedUsers.length }} selected
                </template>
            </span>
        </div>

        <SelectedUserChips v-model="selectedUsers" label="Invited teammates">
            <template v-if="invitedAttendees" #badge="{ user }">
                <EventAttendeeStatusBadge :status="statusOf(user.id)" compact />
            </template>
        </SelectedUserChips>

        <UserPickerList
            v-model="selectedUsers"
            :team-id="teamId"
            exclude-self
            multiple
            search-placeholder="Search teammates by name or email"
            empty-message="No teammates to invite."
        />
        <InputError :message="error" />
    </div>
</template>
