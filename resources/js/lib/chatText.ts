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

/**
 * Human-readable placeholder for a message that has attachments but no text.
 */
export const attachmentSummary = (count: number): string =>
    count > 1 ? `${count} attachments` : 'Attachment';
