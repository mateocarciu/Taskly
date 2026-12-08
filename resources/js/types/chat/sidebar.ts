import type { ChatConversation, TeamChannelGroup } from './models';

export interface SidebarConversationSource {
    activeConversationId: number | null;
    direct: ChatConversation[];
    groups: ChatConversation[];
    channelGroups: TeamChannelGroup[];
}
