<?php

namespace App\Notifications;

use App\Services\Settings;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class AccountMessage extends Notification
{
    public function __construct(public string $subject, public string $message, public ?string $url = null) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $shop = Settings::get();
        $mail = (new MailMessage)->subject($this->subject)
            ->from(config('mail.from.address'), $shop['sender_name'] ?: $shop['name']);
        if ($shop['reply_to']) {
            $mail->replyTo($shop['reply_to']);
        }

        return $mail->view('mail.account', ['shop' => $shop, 'title' => $this->subject, 'text' => $this->message,
            'link' => $this->url, 'action' => 'Accept invitation']);
    }
}
