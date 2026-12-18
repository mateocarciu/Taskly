import type { PendingFile, UseComposerAttachmentsOptions } from '@/types/chat';
import { onBeforeUnmount, ref, shallowRef } from 'vue';
import { toast } from 'vue-sonner';

/** Mirrors the limits enforced by MessageStoreRequest. */
export const MAX_FILES = 10;
export const MAX_FILE_SIZE_MB = 50;
const MAX_FILE_SIZE = MAX_FILE_SIZE_MB * 1024 * 1024;

const revokePreview = (pending: PendingFile) => {
    if (pending.previewUrl) {
        URL.revokeObjectURL(pending.previewUrl);
    }
};

const isFileDrag = (event: DragEvent): boolean =>
    Array.from(event.dataTransfer?.types ?? []).includes('Files');

/**
 * Files queued in the message composer: limits, previews (object URLs), paste,
 * drag & drop, and the snapshot of files included in an in-flight send.
 */
export function useComposerAttachments({
    isDisabled,
    onAdded,
}: UseComposerAttachmentsOptions) {
    const pendingFiles = ref<PendingFile[]>([]);
    /** Ids of the files included in the in-flight send (snapshotted at send time). */
    const submittingFileIds = shallowRef<ReadonlySet<string>>(new Set());
    const isDragging = ref(false);
    let dragDepth = 0;

    const addFiles = (incoming: Iterable<File>) => {
        if (isDisabled()) {
            return;
        }

        let skippedTooLarge = 0;
        let skippedOverLimit = 0;

        for (const file of incoming) {
            if (file.size > MAX_FILE_SIZE) {
                skippedTooLarge++;
                continue;
            }

            if (pendingFiles.value.length >= MAX_FILES) {
                skippedOverLimit++;
                continue;
            }

            pendingFiles.value.push({
                id: `${file.name}-${file.size}-${file.lastModified}-${Math.random().toString(36).slice(2)}`,
                file,
                previewUrl: file.type.startsWith('image/')
                    ? URL.createObjectURL(file)
                    : null,
            });
        }

        if (skippedTooLarge > 0) {
            toast.error(
                skippedTooLarge === 1
                    ? `A file exceeds the ${MAX_FILE_SIZE_MB} MB limit and was skipped.`
                    : `${skippedTooLarge} files exceed the ${MAX_FILE_SIZE_MB} MB limit and were skipped.`,
            );
        }

        if (skippedOverLimit > 0) {
            toast.error(`You can attach up to ${MAX_FILES} files per message.`);
        }

        onAdded?.();
    };

    const removeFile = (id: string) => {
        const index = pendingFiles.value.findIndex((p) => p.id === id);

        if (index === -1) {
            return;
        }

        revokePreview(pendingFiles.value[index]);
        pendingFiles.value.splice(index, 1);
    };

    /** Remove only the given files, keeping any added while a send was in flight. */
    const removeFiles = (ids: ReadonlySet<string>) => {
        pendingFiles.value = pendingFiles.value.filter((pending) => {
            if (!ids.has(pending.id)) {
                return true;
            }

            revokePreview(pending);

            return false;
        });
    };

    const clearFiles = () => {
        pendingFiles.value.forEach(revokePreview);
        pendingFiles.value = [];
    };

    /** Snapshot the currently queued files as the ones being sent. */
    const beginSubmit = (): ReadonlySet<string> => {
        const ids: ReadonlySet<string> = new Set(
            pendingFiles.value.map((p) => p.id),
        );
        submittingFileIds.value = ids;

        return ids;
    };

    /** Clear the snapshot, unless a newer one (or a reset) replaced it. */
    const endSubmit = (ids: ReadonlySet<string>) => {
        if (submittingFileIds.value === ids) {
            submittingFileIds.value = new Set();
        }
    };

    const submittingFiles = (): File[] =>
        pendingFiles.value
            .filter((p) => submittingFileIds.value.has(p.id))
            .map((p) => p.file);

    const handlePaste = (event: ClipboardEvent) => {
        const files = Array.from(event.clipboardData?.files ?? []);

        if (files.length === 0) {
            return;
        }

        event.preventDefault();
        addFiles(files);
    };

    const handleDragEnter = (event: DragEvent) => {
        if (!isFileDrag(event) || isDisabled()) {
            return;
        }

        event.preventDefault();
        dragDepth++;
        isDragging.value = true;
    };

    const handleDragOver = (event: DragEvent) => {
        if (!isFileDrag(event) || isDisabled()) {
            return;
        }

        event.preventDefault();

        if (event.dataTransfer) {
            event.dataTransfer.dropEffect = 'copy';
        }
    };

    const handleDragLeave = (event: DragEvent) => {
        if (!isFileDrag(event)) {
            return;
        }

        dragDepth = Math.max(0, dragDepth - 1);

        if (dragDepth === 0) {
            isDragging.value = false;
        }
    };

    const handleDrop = (event: DragEvent) => {
        if (!isFileDrag(event)) {
            return;
        }

        event.preventDefault();
        dragDepth = 0;
        isDragging.value = false;
        addFiles(Array.from(event.dataTransfer?.files ?? []));
    };

    /** Drop everything (queued files, send snapshot, drag state). */
    const reset = () => {
        dragDepth = 0;
        isDragging.value = false;
        clearFiles();
        submittingFileIds.value = new Set();
    };

    onBeforeUnmount(clearFiles);

    return {
        pendingFiles,
        submittingFileIds,
        isDragging,
        addFiles,
        removeFile,
        removeFiles,
        beginSubmit,
        endSubmit,
        submittingFiles,
        reset,
        handlePaste,
        handleDragEnter,
        handleDragOver,
        handleDragLeave,
        handleDrop,
    };
}
