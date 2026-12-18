<script setup lang="ts">
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import {
    Tooltip,
    TooltipContent,
    TooltipTrigger,
} from '@/components/ui/tooltip';
import { capitalize } from '@/lib/utils';
import type { TeamMember } from '@/types';
import {
    Crown,
    MoreHorizontal,
    Shield,
    ShieldOff,
    Trash2,
    User as UserIcon,
} from '@lucide/vue';
import { ref } from 'vue';

defineProps<{
    member: TeamMember;
    isCurrentUser: boolean;
    canPromote: boolean;
    canDemote: boolean;
    canRemove: boolean;
}>();

const emit = defineEmits<{
    promote: [];
    demote: [];
    remove: [];
}>();

const actionsAnchor = ref<HTMLElement>();

const roleBadgeClass = (role: TeamMember['role']) => {
    if (role === 'owner')
        return 'inline-flex items-center gap-1 rounded-full bg-amber-100 px-2 py-0.5 text-xs font-medium text-amber-700 dark:bg-amber-900/30 dark:text-amber-400';
    if (role === 'admin')
        return 'inline-flex items-center gap-1 rounded-full bg-blue-100 px-2 py-0.5 text-xs font-medium text-blue-700 dark:bg-blue-900/30 dark:text-blue-400';
    return 'inline-flex items-center gap-1 rounded-full bg-muted px-2 py-0.5 text-xs font-medium text-muted-foreground';
};
</script>

<template>
    <li class="flex items-center justify-between gap-3 px-4 py-3">
        <div class="min-w-0 flex-1">
            <p class="truncate text-sm font-medium">
                {{ member.name }}
                <span
                    v-if="isCurrentUser"
                    class="ml-1 text-xs text-muted-foreground"
                    >(you)</span
                >
            </p>
            <p class="truncate text-xs text-muted-foreground">
                {{ member.email }}
            </p>
        </div>

        <div class="flex shrink-0 items-center gap-2">
            <span :class="roleBadgeClass(member.role)">
                <Crown v-if="member.role === 'owner'" class="size-3" />
                <Shield v-else-if="member.role === 'admin'" class="size-3" />
                <UserIcon v-else class="size-3" />
                {{ capitalize(member.role) }}
            </span>

            <span
                v-if="canPromote || canDemote || canRemove"
                ref="actionsAnchor"
                class="inline-flex"
            >
                <DropdownMenu>
                    <Tooltip>
                        <TooltipTrigger as-child>
                            <DropdownMenuTrigger as-child>
                                <Button
                                    variant="ghost"
                                    size="icon-sm"
                                    class="h-7 w-7 text-muted-foreground hover:bg-accent hover:text-accent-foreground"
                                    :aria-label="`Actions for ${member.name}`"
                                >
                                    <MoreHorizontal class="size-3.5" />
                                </Button>
                            </DropdownMenuTrigger>
                        </TooltipTrigger>
                        <TooltipContent>Actions</TooltipContent>
                    </Tooltip>
                    <DropdownMenuContent
                        :reference="actionsAnchor"
                        align="end"
                        class="w-44"
                    >
                        <DropdownMenuItem
                            v-if="canPromote"
                            class="cursor-pointer"
                            @click="emit('promote')"
                        >
                            <Shield class="mr-2 size-3.5" />
                            <span>Promote to admin</span>
                        </DropdownMenuItem>
                        <DropdownMenuItem
                            v-if="canDemote"
                            class="cursor-pointer"
                            @click="emit('demote')"
                        >
                            <ShieldOff class="mr-2 size-3.5" />
                            <span>Demote to member</span>
                        </DropdownMenuItem>
                        <DropdownMenuItem
                            v-if="canRemove"
                            class="cursor-pointer text-destructive focus:bg-destructive/10 focus:text-destructive"
                            @click="emit('remove')"
                        >
                            <Trash2 class="mr-2 size-3.5" />
                            <span>Remove from team</span>
                        </DropdownMenuItem>
                    </DropdownMenuContent>
                </DropdownMenu>
            </span>
        </div>
    </li>
</template>
