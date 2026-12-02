<?php

namespace App\Domain\Billing\Notifications;

use App\Domain\Tenancy\Models\Tenant;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * FR-10: to the Owners each time Stripe could not take a subscription payment.
 */
class PaymentFailed extends Notification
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
        $plan = $this->tenant->currentPlan();
        $graceEnds = ($this->tenant->past_due_at ?? now())->copy()->addDays((int) config('billing.grace_days'));

        return (new MailMessage)
            ->subject(__('Payment failed for :charity', ['charity' => $this->tenant->name]))
            ->line($plan !== null
                ? __('We could not take the payment for your :plan plan.', ['plan' => $plan->name()])
                : __('We could not take the payment for your plan.'))
            ->line(__('Please update your card before :date. After that your charity becomes read-only until the plan is paid. Nothing is deleted.', [
                'date' => $graceEnds->translatedFormat('j F Y'),
            ]))
            ->action(__('Update payment'), $this->tenant->url('billing'));
    }
}
