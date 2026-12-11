import type { ConversationForm, ConversationMode } from '@/types/chat';
import { Hash, MessageCircle, Users } from '@lucide/vue';
import type { Component } from 'vue';

export const conversationModes: {
    value: ConversationMode;
    label: string;
    icon: Component;
}[] = [
    { value: 'direct', label: 'Direct message', icon: MessageCircle },
    { value: 'group', label: 'Group', icon: Users },
    { value: 'channel', label: 'Channel', icon: Hash },
];

export const modeCopy: Record<
    ConversationMode,
    { title: string; description: string; submit: string }
> = {
    direct: {
        title: 'New message',
        description:
            'Start a private one-to-one conversation with a colleague.',
        submit: 'Open conversation',
    },
    group: {
        title: 'New group',
        description: 'Bring a few people together in a private conversation.',
        submit: 'Create group',
    },
    channel: {
        title: 'New channel',
        description: 'Channels keep a team’s conversations organised by topic.',
        submit: 'Create channel',
    },
};

/** Normalise a free-text name into a channel slug (e.g. "Product Launch" → "product-launch"). */
export const toChannelSlug = (value: string): string =>
    value
        .trim()
        .replace(/^#+/, '')
        .toLowerCase()
        .normalize('NFD')
        .replace(/[̀-ͯ]/g, '')
        .replace(/[\s_]+/g, '-')
        .replace(/[^a-z0-9-]/g, '')
        .replace(/-{2,}/g, '-')
        .replace(/^-+|-+$/g, '');

export const isFormComplete = (data: ConversationForm): boolean => {
    switch (data.type) {
        case 'direct':
            return data.user_ids.length === 1;
        case 'group':
            return data.name.trim() !== '' && data.user_ids.length > 0;
        case 'channel':
            return toChannelSlug(data.name) !== '' && data.team_id !== null;
    }

    return false;
};

/** The request body sent to `conversations.store`, trimmed to the fields of the mode. */
export const buildPayload = (
    data: ConversationForm,
): Record<string, unknown> => {
    switch (data.type) {
        case 'direct':
            return { type: 'direct', user_ids: data.user_ids.slice(0, 1) };
        case 'group':
            return {
                type: 'group',
                name: data.name.trim(),
                user_ids: data.user_ids,
            };
        case 'channel':
            return {
                type: 'channel',
                name: toChannelSlug(data.name),
                description: data.description.trim() || null,
                is_private: data.is_private,
                team_id: data.team_id,
                user_ids: data.is_private ? data.user_ids : [],
            };
    }
};

/** First validation message for `user_ids` or any of its items (`user_ids.0`, …). */
export const firstUserIdsError = (
    errors: Partial<Record<string, unknown>>,
): string | undefined => {
    const entry = Object.entries(errors).find(([key]) =>
        key.startsWith('user_ids'),
    );
    const value: unknown = entry?.[1];

    if (Array.isArray(value)) return String(value[0] ?? '');

    return typeof value === 'string' ? value : undefined;
};
