/** Stands in for the author of content whose account was deleted. */
export const DELETED_USER_NAME = 'Deleted user';

export const authorName = (user: { name: string } | null | undefined): string =>
    user?.name ?? DELETED_USER_NAME;
