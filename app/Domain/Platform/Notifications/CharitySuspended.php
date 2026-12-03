<?php

namespace App\Domain\Platform\Notifications;

use App\Domain\Tenancy\Models\Tenant;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * FR-24: to the Owners when Amanah suspends their charity, with the reason.
 */
class CharitySuspended extends Notification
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
            ->subject(__(':charity has been suspended', ['charity' => $this->tenant->name]))
            ->line(__('Amanah has suspended your charity’s site and dashboard. Donors cannot give and your team cannot sign in to it until it is reactivated.'))
            ->line(__('Reason: :reason', ['reason' => (string) $this->tenant->suspension_reason]))
            ->line(__('Nothing has been deleted. Reply to this email if you have questions.'));
    }
}
