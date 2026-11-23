<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * One general-purpose in-app notification (bell in the header). Also emailed when a real mailer is configured.
 *
 *   $user->notify(new AppNotification('approval', 'PO-0012 needs your approval', '₹1,24,000 · Supreme Plywood', $url));
 */
class AppNotification extends Notification
{
    use Queueable;

    public const ICONS = [
        'contract' => 'fa-solid fa-file-signature',
        'approval' => 'fa-solid fa-stamp', 'approved' => 'fa-solid fa-circle-check', 'rejected' => 'fa-solid fa-circle-xmark',
        'task' => 'fa-solid fa-list-check', 'lead' => 'fa-solid fa-user-plus', 'info' => 'fa-solid fa-bell',
    ];

    public function __construct(
        public string $kind,
        public string $title,
        public ?string $body = null,
        public ?string $url = null,
        public bool $mail = false,
    ) {}

    public function via(object $notifiable): array
    {
        $channels = ['database'];
        if ($this->mail && config('mail.default') !== 'log' && config('mail.default') !== 'array' && !empty($notifiable->email)) {
            $channels[] = 'mail';
        }

        return $channels;
    }

    /** Optional de-duplication key (e.g. "payment:12:2026-11-20"). */
    public ?string $key = null;

    public function withKey(string $key): self
    {
        $this->key = $key;

        return $this;
    }

    public function toArray(object $notifiable): array
    {
        return array_filter(['kind' => $this->kind, 'title' => $this->title, 'body' => $this->body, 'url' => $this->url,
            'icon' => self::ICONS[$this->kind] ?? self::ICONS['info'], 'key' => $this->key], fn ($v) => $v !== null);
    }

    public function toMail(object $notifiable): MailMessage
    {
        $m = (new MailMessage)->subject($this->title)->greeting('Hello ' . $notifiable->name . ',')->line($this->title);
        if ($this->body) {
            $m->line($this->body);
        }

        return $this->url ? $m->action('Open in C&W OS', $this->url) : $m;
    }
}
