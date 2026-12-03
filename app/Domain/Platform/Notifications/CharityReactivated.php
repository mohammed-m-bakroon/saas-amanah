<?php

namespace App\Domain\Platform\Notifications;

use App\Domain\Tenancy\Models\Tenant;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * FR-24: to the Owners when Amanah lifts the suspension.
 */
class CharityReactivated extends Notification
{
    public function __construct(public readonly Tenant $tenant) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject(__(':charity is active again', ['charity' => $this->tenant->name]))
            ->line(__('Amanah has reactivated your charity. Your site, donations and dashboard are back.'))
            ->action(__('Open your dashboard'), $this->tenant->url('dashboard'));
    }
}
