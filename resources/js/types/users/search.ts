import type { CursorPagination } from '@/types';
import type { MaybeRefOrGetter } from 'vue';

export interface UserSummary {
    id: number;
    name: string;
    email: string;
    team_id: number | null;
}

export interface UserPage {
    data: UserSummary[];
    pagination: CursorPagination<string>;
}

export interface UserLabel {
    id: number;
    name: string;
}

export interface UserSearchFilters {
    teamId?: MaybeRefOrGetter<number | null | undefined>;
    outsideTeamId?: MaybeRefOrGetter<number | null | undefined>;
    conversationId?: MaybeRefOrGetter<number | null | undefined>;
    excludeSelf?: MaybeRefOrGetter<boolean | undefined>;
}
