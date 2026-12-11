<?php

namespace App\Notifications;

use App\Models\Task;
use App\Models\TaskComment;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Str;

class TaskCommented extends Notification
{
    use Queueable;

    /**
     * Create a new notification instance.
     */
    public function __construct(public Task $task, public TaskComment $comment, public User $actor) {}

    /**
     * Get the notification's delivery channels.
     *
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['database', 'mail'];
    }

    /**
     * @return array{task_id: int, task_title: string, commenter: string, comment: string, is_reply: bool}
     */
    public function toDatabase(object $notifiable): array
    {
        return [
            'task_id' => $this->task->id,
            'task_title' => $this->task->title,
            'commenter' => $this->actor->name,
            'comment' => $this->excerpt(),
            'is_reply' => $this->comment->parent_id !== null,
        ];
    }

    /**
     * Get the array representation of the notification.
     *
     * @return array{task_id: int, task_title: string, commenter: string, comment: string, is_reply: bool}
     */
    public function toArray(object $notifiable): array
    {
        return $this->toDatabase($notifiable);
    }

    /**
     * Get the mail representation of the notification.
     */
    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('New comment on: '.$this->task->title)
            ->greeting('Hello '.$notifiable->name.',')
            ->line($this->actor->name.' commented on a task you are following on Taskly.')
            ->line($this->task->title)
            ->line('"'.$this->excerpt().'"')
            ->action('View comment', url('/tasks?id='.$this->task->id))
            ->line('Open the task to read the full conversation.');
    }

    private function excerpt(): string
    {
        return Str::limit(strip_tags($this->comment->body), 140);
    }
}
