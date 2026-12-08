export type ConversationMode = 'direct' | 'group' | 'channel';

export interface ConversationForm {
    type: ConversationMode;
    name: string;
    description: string;
    is_private: boolean;
    team_id: number | null;
    user_ids: number[];
}
