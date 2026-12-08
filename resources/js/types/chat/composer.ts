export interface PendingFile {
    id: string;
    file: File;
    previewUrl: string | null;
}

export interface UseComposerAttachmentsOptions {
    /** When true, files can neither be added nor dragged in. */
    isDisabled: () => boolean;
    /** Called after every addFiles() call (even if nothing was accepted). */
    onAdded?: () => void;
}
