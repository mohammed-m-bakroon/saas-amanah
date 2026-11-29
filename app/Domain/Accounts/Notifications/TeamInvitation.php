<?php

namespace App\Domain\Accounts\Notifications;

use App\Domain\Accounts\Models\Invitation;
use App\Domain\Tenancy\Models\Tenant;
use App\Models\User;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class TeamInvitation extends Notification
{
    public function __construct(
        public readonly Invitation $invitation,
        public readonly Tenant $tenant,
        public readonly User $inviter,
    ) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $replace = [
            'inviter' => $this->inviter->name,
            'charity' => $this->tenant->name,
            'role' => $this->invitation->role->label(),
        ];

        return (new MailMessage)
            ->subject(__('You are invited to join :charity', $replace))
            ->line(__(':inviter invited you to join :charity as :role.', $replace))
            ->action(__('Accept invitation'), $this->invitation->acceptUrl())
            ->line(__('This invitation expires on :date.', ['date' => $this->invitation->expires_at->translatedFormat('j F Y')]))
            ->line(__('If you were not expecting this invitation, you can ignore this email.'));
    }
}
