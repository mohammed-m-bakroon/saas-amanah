<?php

namespace App\Domain\Billing\Notifications;

use App\Domain\Billing\Enums\ReadOnlyReason;
use App\Domain\Tenancy\Models\Tenant;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * FR-10: to the Owners, once, when their charity becomes read-only.
 */
class CharityIsReadOnly extends Notification
{
    public function __construct(
        public readonly Tenant $tenant,
        public readonly ReadOnlyReason $reason,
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
        return (new MailMessage)
            ->subject(__(':charity is now read-only', ['charity' => $this->tenant->name]))
            ->line($this->reason->explanation())
            ->line(__('Your team can still sign in and see everything, but changes are paused. Nothing is deleted.'))
            ->action(
                $this->reason === ReadOnlyReason::Payment ? __('Update payment') : __('Choose a plan'),
                $this->tenant->url('billing'),
            )
            ->line(__('Everything works again as soon as the plan is paid.'));
    }
}
