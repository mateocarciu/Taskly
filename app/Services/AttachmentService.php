<?php

namespace App\Services;

use App\Models\Attachment;
use App\Models\Message;
use App\Models\Task;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

class AttachmentService
{
    /**
     * Task attachments are visible to the task's team, chat attachments only to
     * the participants of the message's conversation.
     */
    public function canAccess(Attachment $attachment, User $user): bool
    {
        $attachable = $attachment->attachable;

        return match (true) {
            $attachable instanceof Task => $user->canAccessTeam($attachable->team_id),
            $attachable instanceof Message => $attachable->conversation
                ->participants()
                ->where('user_id', $user->id)
                ->exists(),
            default => false,
        };
    }

    /**
     * Stores each file on the "local" disk and records it as an attachment of the given model.
     *
     * @param  list<UploadedFile>  $files
     */
    public function store(Task|Message $attachable, array $files, User $uploader): void
    {
        foreach ($files as $file) {
            $attachable->attachments()->create([
                'user_id' => $uploader->id,
                'path' => $file->store($this->directoryFor($attachable), 'local'),
                'filename' => $file->getClientOriginalName(),
                'mime_type' => $file->getMimeType(),
                'size' => $file->getSize(),
            ]);
        }
    }

    /**
     * Removes the stored file along with the attachment row.
     */
    public function delete(Attachment $attachment): void
    {
        Storage::disk('local')->delete($attachment->path);
        $attachment->delete();
    }

    private function directoryFor(Task|Message $attachable): string
    {
        return $attachable instanceof Message ? 'chat-attachments' : 'attachments';
    }
}
