<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\HtmlString;

class SignInCodeNotification extends Notification
{
    public function __construct(
        public readonly string $code,
        public readonly ?string $browser = null,
        public readonly ?string $ip = null,
        public readonly ?string $securityUrl = null,
    ) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $mail = (new MailMessage)
            ->subject('Your sign in code')
            ->greeting('Your sign in code')
            ->line('Enter this code to finish signing in. It expires in 10 minutes.')
            ->line(new HtmlString('<p style="color:#0b1220;font-family:ui-monospace,SFMono-Regular,Menlo,Consolas,monospace;font-size:32px;font-weight:bold;letter-spacing:8px;text-align:center;margin:16px 0;">'.e($this->code).'</p>'))
            ->markdown('notifications::email', ['preheader' => 'Your code expires in 10 minutes.']);

        $from = array_filter([$this->browser ? 'Requested from '.$this->browser : null, $this->ip ? 'IP address '.$this->ip : null]);
        if ($from) {
            $mail->line(implode(', ', $from).'.');
        }

        $mail->line('We never ask for this code. If you did not try to sign in, someone has your password: change it now.');

        if ($this->securityUrl) {
            $mail->line(new HtmlString("[Add a passkey or an authenticator app]({$this->securityUrl}) to skip this email next time."));
        }

        return $mail;
    }
}
