<?php

namespace App\Domain\Donations\Notifications;

use App\Domain\Donations\Enums\DonationFrequency;
use App\Domain\Donations\Models\Donation;
use App\Domain\Tenancy\Models\Tenant;
use App\Support\Money;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\Storage;

/**
 * FR-17: thank-you email with the PDF receipt attached, in the donor's language. A monthly gift's
 * email also carries the signed "stop my monthly gift" link (FR-16).
 */
class DonationReceipt extends Notification
{
    public function __construct(public readonly Donation $donation) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $donation = $this->donation;
        $tenant = Tenant::query()->findOrFail($donation->tenant_id);
        $campaign = $donation->campaign()->first();
        $replace = [
            'charity' => $tenant->name,
            'campaign' => $campaign !== null ? $campaign->title : '',
            'amount' => Money::format($donation->amount, $donation->currency),
            'number' => (string) $donation->receiptCode(),
        ];

        $mail = (new MailMessage)
            ->subject(__('Your donation receipt from :charity', $replace))
            ->greeting($donation->donor_name !== null ? __('Dear :name,', ['name' => $donation->donor_name]) : __('Dear donor,'))
            ->line(__('Thank you for your gift of :amount to “:campaign”.', $replace))
            ->line(__('Your receipt :number is attached to this email.', $replace))
            ->action(__('Download receipt'), $donation->receiptUrl());

        $recurring = $donation->frequency === DonationFrequency::Monthly ? $donation->recurringDonation()->first() : null;
        if ($recurring !== null && $recurring->isActive()) {
            $mail->line(__('You give :amount every month. You can stop your monthly gift at any time: [stop my monthly gift](:url).', [
                'amount' => Money::format($recurring->amount, $recurring->currency),
                'url' => $recurring->stopUrl(),
            ]));
        }

        $mail->salutation(__('With gratitude, :charity', $replace));

        $path = $donation->receipt_path;
        $disk = Storage::disk(Donation::RECEIPT_DISK);
        if ($path !== null && $disk->exists($path)) {
            $mail->attachData((string) $disk->get($path), $donation->receiptCode().'.pdf', ['mime' => 'application/pdf']);
        }

        return $mail;
    }
}
