<?php

namespace App\Notifications;

use App\Models\WorkspaceInvitation;
use App\Support\Branding;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

final class WorkspaceInvitationMail extends Notification
{
    public function __construct(private readonly string $agency, private readonly string $url) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject(__(':agency invites you to join them on :app', ['agency' => $this->agency, 'app' => Branding::name()]))
            ->greeting(__('Hello,'))
            ->line(__(':agency would like you to join their team of freelancers. You will see your shifts, send your hours and follow your payments in one place.', ['agency' => $this->agency]))
            ->action(__('Join :agency', ['agency' => $this->agency]), $this->url)
            ->line(__('This link works for :days days. If you already use :app with another agency, you keep the same email and password.', ['days' => WorkspaceInvitation::VALID_DAYS, 'app' => Branding::name()]))
            ->line(__('If you did not expect this email, you can ignore it.'))
            ->salutation(Branding::name());
    }
}
