<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Thông báo nội bộ dùng chung (chuông trong app; email nếu bật NOTIFY_MAIL).
 * kind: approval_requested | approval_decided | video_published | video_failed | video_scheduled
 *       | task_assigned | deliverable_ready | task_overdue | budget_alert
 */
class AppNotice extends Notification
{
    use Queueable;

    public function __construct(
        public string $kind,
        public string $title,
        public string $body,
        public ?string $url = null,
        public string $icon = '🔔',
        public array $meta = [],
    ) {}

    public function via(object $notifiable): array
    {
        return config('notify.mail') && ! empty($notifiable->email) ? ['database', 'mail'] : ['database'];
    }

    public function toArray(object $notifiable): array
    {
        return ['kind' => $this->kind, 'title' => $this->title, 'body' => $this->body, 'url' => $this->url, 'icon' => $this->icon, 'meta' => $this->meta];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $mail = (new MailMessage)->subject($this->icon.' '.$this->title)->line($this->body);

        return $this->url ? $mail->action('Mở trong '.config('app.name'), $this->url) : $mail;
    }
}
