import type { ChatConversation, TeamChannelGroup } from './models';

export interface SidebarConversationSource {
    activeConversationId: number | null;
    directMessages: ChatConversation[];
    channelGroups: TeamChannelGroup[];
}
