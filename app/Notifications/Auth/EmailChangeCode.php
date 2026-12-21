<?php

namespace App\Notifications\Auth;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\HtmlString;

class EmailChangeCode extends Notification
{
    public function __construct(public readonly string $code, public readonly string $company) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('Confirm your new email')
            ->greeting('Confirm your new email')
            ->line('Someone asked to change their '.$this->company.' email on TekStacks to this address. Enter this code on the Security page to confirm it. It expires in 30 minutes.')
            ->line(new HtmlString('<p style="color:#0b1220;font-family:ui-monospace,SFMono-Regular,Menlo,Consolas,monospace;font-size:32px;font-weight:bold;letter-spacing:8px;text-align:center;margin:16px 0;">'.e($this->code).'</p>'))
            ->line('If this was not you, ignore this email and nothing changes.')
            ->markdown('notifications::email', ['preheader' => 'Your code expires in 30 minutes.']);
    }
}
