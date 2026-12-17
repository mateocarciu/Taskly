/**
 * Strip the lightweight chat markup (**bold**, *italic*, `code`) and collapse
 * whitespace so a message body can be shown as a single-line plain-text snippet.
 */
export const stripChatFormatting = (body: string | null | undefined): string =>
    (body ?? '')
        .replace(/\*\*([^*\n]+)\*\*/g, '$1')
        .replace(/\*([^*\n]+)\*/g, '$1')
        .replace(/`([^`\n]+)`/g, '$1')
        .replace(/\s+/g, ' ')
        .trim();

export const DELETED_USER_NAME = 'Deleted user';

export const authorName = (user: { name: string } | null | undefined): string =>
    user?.name ?? DELETED_USER_NAME;

/**
 * Human-readable placeholder for a message that has attachments but no text.
 */
export const attachmentSummary = (count: number): string =>
    count > 1 ? `${count} attachments` : 'Attachment';

const UNTITLED_GROUP_NAMES = 3;

/**
 * The name of a group without a title, from the other participants the client knows
 * (a preview) and how many there are in all: "Ana, Bo, Cy +2".
 */
export const untitledGroupName = (
    names: string[],
    otherCount: number,
    fallback: string,
): string => {
    const shown = names.slice(0, UNTITLED_GROUP_NAMES);
    if (shown.length === 0) return fallback;

    const rest = otherCount - shown.length;

    return rest > 0 ? `${shown.join(', ')} +${rest}` : shown.join(', ');
};
