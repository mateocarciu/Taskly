/**
 * First validation message for a field or any of its items: array fields are
 * reported per item (`user_ids.0`, `attendee_ids.2`, …) as well as as a whole.
 */
export const firstErrorFor = (
    errors: Partial<Record<string, unknown>>,
    field: string,
): string | undefined => {
    const entry = Object.entries(errors).find(
        ([key]) => key === field || key.startsWith(`${field}.`),
    );
    const value: unknown = entry?.[1];

    if (Array.isArray(value)) return String(value[0] ?? '');

    return typeof value === 'string' ? value : undefined;
};
