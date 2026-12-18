<script setup lang="ts">
import InputError from '@/components/InputError.vue';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';

defineProps<{
    error?: string;
}>();

const name = defineModel<string>('name', { required: true });
</script>

<template>
    <div class="grid gap-2">
        <Label for="group-name">Group name</Label>
        <Input
            id="group-name"
            v-model="name"
            data-autofocus
            maxlength="100"
            placeholder="e.g. Launch squad"
            autocomplete="off"
        />
        <InputError :message="error" />
    </div>
</template>
