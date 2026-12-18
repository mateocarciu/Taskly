<script setup lang="ts">
import AppContent from '@/components/AppContent.vue';
import AppShell from '@/components/AppShell.vue';
import AppSidebar from '@/components/AppSidebar.vue';
import AppSidebarHeader from '@/components/AppSidebarHeader.vue';
import { Toaster } from '@/components/ui/sonner';
import { usePresenceSync } from '@/composables/chat/presence/usePresenceSync';
import type { BreadcrumbItemType } from '@/types';

interface Props {
    breadcrumbs?: BreadcrumbItemType[];
}

withDefaults(defineProps<Props>(), {
    breadcrumbs: () => [],
});

usePresenceSync();
</script>

<template>
    <AppShell variant="sidebar">
        <AppSidebar />
        <AppContent variant="sidebar" class="overflow-x-clip md:mt-0">
            <AppSidebarHeader :breadcrumbs="breadcrumbs" />
            <div class="overflow-x-hidden">
                <slot />
            </div>
        </AppContent>
    </AppShell>
    <Toaster position="bottom-right" :duration="4000" />
</template>
