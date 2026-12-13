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
import type { User } from '@/types';
import {
    ArrowLeftRight,
    Crown,
    MoreHorizontal,
    Shield,
    Trash2,
    User as UserIcon,
} from '@lucide/vue';
import { ref } from 'vue';

defineProps<{
    user: User;
    isCurrentUser: boolean;
    canTransfer: boolean;
    canDelete: boolean;
}>();

const emit = defineEmits<{
    transfer: [];
    delete: [];
}>();

// Reka's tooltip popper captures the nested dropdown's anchor, so the menu is positioned against its own wrapper.
const actionsAnchor = ref<HTMLElement>();

const roleBadgeClass = (role: User['role']) => {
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
                {{ user.name }}
                <span
                    v-if="isCurrentUser"
                    class="ml-1 text-xs text-muted-foreground"
                    >(you)</span
                >
            </p>
            <p class="truncate text-xs text-muted-foreground">
                {{ user.email }}
            </p>
        </div>

        <div class="flex shrink-0 items-center gap-2">
            <span :class="roleBadgeClass(user.role)">
                <Crown v-if="user.role === 'owner'" class="size-3" />
                <Shield v-else-if="user.role === 'admin'" class="size-3" />
                <UserIcon v-else class="size-3" />
                {{ capitalize(user.role) }}
            </span>

            <span
                v-if="canTransfer || canDelete"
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
                                    :aria-label="`Actions for ${user.name}`"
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
                        class="w-48"
                    >
                        <DropdownMenuItem
                            v-if="canTransfer"
                            class="cursor-pointer"
                            @click="emit('transfer')"
                        >
                            <ArrowLeftRight class="mr-2 size-3.5" />
                            <span>Transfer ownership</span>
                        </DropdownMenuItem>
                        <DropdownMenuItem
                            v-if="canDelete"
                            class="cursor-pointer text-destructive focus:bg-destructive/10 focus:text-destructive"
                            @click="emit('delete')"
                        >
                            <Trash2 class="mr-2 size-3.5" />
                            <span>Delete user</span>
                        </DropdownMenuItem>
                    </DropdownMenuContent>
                </DropdownMenu>
            </span>
        </div>
    </li>
</template>
