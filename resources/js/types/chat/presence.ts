export interface PresenceSnapshot {
    online_user_ids: number[];
    last_seen: Record<string, string>;
}

export interface PresenceChangedPayload {
    user_id: number;
    online: boolean;
    last_seen_at: string | null;
}

export interface PresencePush {
    sequence: number;
    online: boolean;
    lastSeenAt: string | null;
}

export interface PresenceSnapshotPayload {
    user_ids: number[];
}
