/** Stands in for the author of content whose account was deleted. */
export const DELETED_USER_NAME = 'Deleted user';

export const authorName = (user: { name: string } | null | undefined): string =>
    user?.name ?? DELETED_USER_NAME;

/**
 * "Ana", "Ana and Ben", "Ana, Ben and Cy", or past `limit` names "Ana, Ben, Cy and 2 more".
 */
export const formatNameList = (names: string[], limit = 3): string => {
    if (names.length > limit) {
        return `${names.slice(0, limit).join(', ')} and ${names.length - limit} more`;
    }

    if (names.length <= 1) return names[0] ?? '';

    return `${names.slice(0, -1).join(', ')} and ${names.at(-1)}`;
};
