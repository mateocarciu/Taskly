import { InertiaLinkProps } from '@inertiajs/vue3';
import type { LucideIcon } from '@lucide/vue';
import type { UserLabel } from './users';

export interface Auth {
    user: User;
}

export interface BreadcrumbItem {
    title: string;
    href: string;
}

export interface NavItem {
    title: string;
    href: NonNullable<InertiaLinkProps['href']>;
    icon?: LucideIcon;
    isActive?: boolean;
}

export type AppPageProps<
    T extends Record<string, unknown> = Record<string, unknown>,
> = T & {
    name: string;
    quote: { message: string; author: string };
    auth: Auth;
    currentTeam?: Team | null;
    teams?: Team[];
    sidebarOpen: boolean;
    notifications: {
        unreadCount: number;
    };
};

export interface CursorPagination<TCursor = number> {
    has_more: boolean;
    next_cursor: TCursor | null;
}

export interface PaginationMeta {
    current_page: number;
    last_page: number;
    total: number;
    has_more: boolean;
}

export interface User {
    id: number;
    name: string;
    email: string;
    avatar?: string;
    email_verified_at: string | null;
    created_at: string;
    updated_at: string;
    team_id: number | null;
    team?: Team;
    role: 'owner' | 'admin' | 'member';
}

export interface Tag {
    id: number;
    name: string;
    color: string;
}

export interface TaskAttachment {
    id: string;
    filename: string;
    mime_type: string;
    size: number;
    url: string;
}

export interface Task {
    id: number;
    team_id: number;
    column_id: number | null;
    column?: {
        id: number;
        name: string;
        type: 'todo' | 'in_progress' | 'done';
    };
    order: number;
    title: string;
    description?: string | null;
    days_in_column: number;
    due_date: string;
    created_by: number;
    assigned_to?: number | null;
    creator?: {
        id: number;
        name: string;
    };
    assignee?: {
        id: number;
        name: string;
    };
    tags?: Tag[];
    comments?: TaskComment[];
    events?: TaskEvent[];
    attachments?: TaskAttachment[];
}

export interface Column {
    id: number;
    team_id: number;
    name: string;
    type: 'todo' | 'in_progress' | 'done';
    order: number;
    tasks: Task[];
    pagination?: PaginationMeta;
}

export type AssigneeFilterValue = number | 'unassigned' | '';

export interface TaskFilterQuery {
    search?: string | null;
    assignee_id?: string | null;
    tag_ids?: Array<number | string> | null;
    due_date?: string | null;
}

export interface TaskFilterState {
    search: string;
    assignee_id: AssigneeFilterValue;
    tag_ids: number[];
    due_date: string;
}

export interface TaskForm {
    title: string;
    description: string;
    due_date: string;
    assigned_to: number | null;
    created_by: number | null;
    tag_ids: number[];
    attachments: File[];
}

export interface TeamMember {
    id: number;
    name: string;
    email: string;
    role: 'owner' | 'admin' | 'member';
}

export interface TaskComment {
    id: number;
    body: string;
    parent_id?: number | null;
    created_at: string;
    user: UserLabel | null;
    replies?: TaskComment[];
}

export interface TaskEvent {
    id: number;
    type: 'created' | 'moved' | 'assigned' | string;
    created_at: string;
    actor?: {
        id: number;
        name: string;
    } | null;
    metadata?: Record<string, unknown>;
}

export interface Team {
    id: number;
    name: string;
    count_days_in_column_tasks?: number;
}

export interface AppNotificationData {
    event_id?: number;
    title?: string | null;
    description?: string | null;
    start_time?: string | null;
    end_time?: string | null;
    inviter?: string | null;
    has_video?: boolean;
    response?: 'needs_action' | 'accepted' | 'declined' | 'tentative';
    task_id?: number;
    task_title?: string;
    assigner?: string;
    commenter?: string;
    comment?: string;
    due_date?: string | null;
    is_reply?: boolean;
    [key: string]: unknown;
}

/**
 * Notification type aliases — must match the TYPE_ALIASES map in
 * App\Http\Resources\NotificationResource.
 */
export type NotificationType =
    'event_invitation' | 'task_assigned' | 'task_commented' | (string & {});

export interface AppNotification {
    id: string;
    type: NotificationType;
    data: AppNotificationData;
    read_at: string | null;
    created_at: string;
}

export interface PaginationLink {
    url: string | null;
    label: string;
    page: number | null;
    active: boolean;
}

export type PageWindowItem = number | 'gap-start' | 'gap-end';

export interface Paginated<T> {
    current_page: number;
    data: T[];
    from: number | null;
    to: number | null;
    last_page: number;
    links: PaginationLink[];
    next_page_url: string | null;
    prev_page_url: string | null;
    total: number;
}

export interface PaginatedTasks {
    current_page: number;
    data: Task[];
    first_page_url: string;
    from: number;
    last_page: number;
    last_page_url: string;
    links: PaginationLink[];
    next_page_url: string | null;
    path: string;
    per_page: number;
    prev_page_url: string | null;
    to: number;
    total: number;
}

export interface TaskEditFormState {
    title: string;
    description: string;
    due_date: string;
    assigned_to: number | null;
    created_by: number | null;
    tag_ids: number[];
    attachments: File[];
    removed_attachment_ids: string[];
    errors: Record<string, string | undefined>;
    isDirty: boolean;
    processing: boolean;
}

export interface DashboardColumnStat {
    id: number;
    name: string;
    count: number;
}

export interface DashboardTaskStat {
    id: number;
    title: string;
    column_name: string;
    due_date: string | null;
    reason?: string;
    assignee_name?: string | null;
    comments_count?: number;
}

export interface DashboardStats {
    team_name: string;
    team_members: number;
    total_tasks: number;
    overdue_tasks: number;
    due_today_tasks: number;
    column_stats: DashboardColumnStat[];
    attention_tasks: DashboardTaskStat[];
    recent_tasks: DashboardTaskStat[];
}

export type BreadcrumbItemType = BreadcrumbItem;

export interface PreviewData {
    url: string;
    title: string | null;
    description: string | null;
    image: string | null;
    favicon: string | null;
}

export interface UnifiedAttachment {
    id: string | number;
    key: string;
    filename: string;
    size: number;
    mime_type: string;
    url?: string;
    previewUrl?: string;
    isImage: boolean;
    isPending: boolean;
    isRemoved: boolean;
    pendingIndex?: number;
}

export interface CalendarEventIndex {
    id: number;
    title: string;
    start_at: string;
    end_at: string;
    has_video: boolean;
    is_declined?: boolean;
}

export interface CalendarEvent {
    id: number;
    calendar_id: number;
    organizer_id: number;
    title: string;
    description: string | null;
    start_at: string;
    end_at: string;
    timezone: string;
    room_name: string | null;
    has_video: boolean;
    status: 'confirmed' | 'cancelled';
    user_participation_status?:
        'needs_action' | 'accepted' | 'declined' | 'tentative' | null;
    organizer?: {
        id: number;
        name: string;
    };
    attendees?: {
        id: number;
        name: string;
        participation_status?:
            'needs_action' | 'accepted' | 'declined' | 'tentative';
    }[];
}
