<script setup lang="ts">
import ChannelVisibilityPicker from '@/components/chat/new-conversation/ChannelVisibilityPicker.vue';
import { toChannelSlug } from '@/components/chat/new-conversation/conversationForm';
import InputError from '@/components/InputError.vue';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import type { Team } from '@/types';
import { Hash } from '@lucide/vue';
import { computed } from 'vue';

const props = defineProps<{
    teams: Team[];
    errors: Partial<Record<'name' | 'description' | 'team_id', string>>;
}>();

const teamId = defineModel<number | null>('teamId', { required: true });
const name = defineModel<string>('name', { required: true });
const description = defineModel<string>('description', { required: true });
const isPrivate = defineModel<boolean>('isPrivate', { required: true });

const channelSlug = computed(() => toChannelSlug(name.value));

const selectedTeamName = computed(
    () => props.teams.find((team) => team.id === teamId.value)?.name ?? '',
);
</script>

<template>
    <div class="grid gap-2">
        <Label for="channel-team">Team</Label>
        <select
            v-if="teams.length > 1"
            id="channel-team"
            v-model="teamId"
            class="h-9 w-full rounded-md border border-input bg-transparent px-3 text-sm shadow-xs outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50 dark:bg-input/30"
        >
            <option v-for="team in teams" :key="team.id" :value="team.id">
                {{ team.name }}
            </option>
        </select>
        <p
            v-else-if="teams.length === 1"
            id="channel-team"
            class="flex h-9 items-center rounded-md border border-dashed border-input px-3 text-sm text-muted-foreground"
        >
            {{ teams[0].name }}
        </p>
        <p v-else class="text-sm text-muted-foreground">
            You need to belong to a team to create a channel.
        </p>
        <InputError :message="errors.team_id" />
    </div>

    <div class="grid gap-2">
        <Label for="channel-name">Channel name</Label>
        <div class="relative">
            <Hash
                class="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground"
                aria-hidden="true"
            />
            <Input
                id="channel-name"
                v-model="name"
                data-autofocus
                class="pl-8"
                maxlength="80"
                placeholder="e.g. product-launch"
                autocomplete="off"
            />
        </div>
        <p v-if="name.trim() !== ''" class="text-xs text-muted-foreground">
            <template v-if="channelSlug">
                Will be created as
                <span
                    class="rounded bg-muted px-1 py-0.5 font-mono text-foreground"
                    >#{{ channelSlug }}</span
                >
            </template>
            <template v-else> Use letters or numbers in the name. </template>
        </p>
        <InputError :message="errors.name" />
    </div>

    <div class="grid gap-2">
        <Label for="channel-description">
            Description
            <span class="font-normal text-muted-foreground"> (optional) </span>
        </Label>
        <Textarea
            id="channel-description"
            v-model="description"
            rows="2"
            maxlength="500"
            class="resize-none"
            placeholder="What is this channel about?"
        />
        <InputError :message="errors.description" />
    </div>

    <div class="grid gap-2">
        <Label id="channel-visibility">Visibility</Label>
        <ChannelVisibilityPicker
            v-model:is-private="isPrivate"
            :team-name="selectedTeamName"
        />
    </div>
</template>
