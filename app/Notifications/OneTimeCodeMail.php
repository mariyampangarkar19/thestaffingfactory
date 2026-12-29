<?php

namespace App\Notifications;

use App\Actions\Freelancers\ConfirmInvitationEmail;
use App\Support\Branding;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

final class OneTimeCodeMail extends Notification
{
    public function __construct(#[\SensitiveParameter] private readonly string $code) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject(__('Your code: :code', ['code' => $this->code]))
            ->greeting(__('Hello,'))
            ->line(__('Enter this code to confirm your email:'))
            ->line('**'.$this->code.'**')
            ->line(__('It works for :minutes minutes. Never share it with anyone, not even the agency.', ['minutes' => ConfirmInvitationEmail::MINUTES]))
            ->salutation(Branding::name());
    }

    public function code(): string
    {
        return $this->code;
    }
}
