<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class ProgrammeBillingNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(private readonly string $url, private readonly bool $confirmation)
    {
        $this->afterCommit();
    }

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject($this->confirmation ? 'Your programme renewal is due' : 'Your new programme invoice is ready')
            ->line($this->confirmation ? 'Review your renewal and confirm the next billing period.' : 'View your programme fees and payment options.')
            ->action($this->confirmation ? 'Review renewal' : 'View programme fees', $this->url);
    }
}
