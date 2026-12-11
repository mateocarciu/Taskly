<script setup lang="ts">
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuLabel,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import type { Team } from '@/types';
import { Check, ChevronsUpDown } from '@lucide/vue';
import { computed } from 'vue';

const props = defineProps<{
    teams: Team[];
    /** Forwarded to the trigger so a `<Label for>` can target it. */
    id?: string;
    disabled?: boolean;
}>();

const teamId = defineModel<number | null>({ required: true });

const selectedTeam = computed(
    () => props.teams.find((team) => team.id === teamId.value) ?? null,
);
</script>

<template>
    <DropdownMenu>
        <DropdownMenuTrigger as-child>
            <Button
                :id="id"
                type="button"
                variant="outline"
                class="h-9 w-full justify-between px-3"
                :disabled="disabled || teams.length === 0"
            >
                <span
                    class="truncate text-sm"
                    :class="selectedTeam ? '' : 'text-muted-foreground'"
                >
                    {{ selectedTeam?.name ?? 'Select a team…' }}
                </span>
                <ChevronsUpDown class="ml-2 size-4 shrink-0 opacity-50" />
            </Button>
        </DropdownMenuTrigger>

        <DropdownMenuContent
            align="start"
            class="w-(--reka-dropdown-menu-trigger-width)"
        >
            <DropdownMenuLabel class="text-xs text-muted-foreground"
                >Teams</DropdownMenuLabel
            >
            <DropdownMenuItem
                v-for="team in teams"
                :key="team.id"
                class="cursor-pointer"
                @click="teamId = team.id"
            >
                <span class="truncate">{{ team.name }}</span>
                <Check
                    v-if="teamId === team.id"
                    class="ml-auto size-4 text-primary"
                />
            </DropdownMenuItem>
        </DropdownMenuContent>
    </DropdownMenu>
</template>
