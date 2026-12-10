<?php

namespace App\Domain\Fundraising\Notifications;

use App\Domain\Donations\Models\Donation;
use App\Domain\Fundraising\Models\Fundraiser;
use App\Support\Money;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Peer-to-peer: tells a supporter that someone gave on their page, with the page's new total. Sent by
 * RecordDonation for every new gift on a page (not for the supporter's own gift). Queued with the charity
 * bound (QueueTenancy); it carries ids and reads the gift and the page when it is sent. The donor is named
 * by Donation::publicName(), so an anonymous gift stays anonymous. In the supporter's language (User locale).
 */
class FundraiserGiftReceived extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public readonly int $fundraiserId,
        public readonly int $donationId,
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
        $fundraiser = Fundraiser::query()->with('campaign')->findOrFail($this->fundraiserId);
        $donation = Donation::query()->findOrFail($this->donationId);

        $replace = [
            'donor' => $donation->publicName(),
            'amount' => Money::format($donation->amount, $donation->currency),
            'title' => $fundraiser->title,
            'raised' => Money::format($fundraiser->raised_amount, $fundraiser->currency),
            'goal' => Money::format($fundraiser->goal_amount, $fundraiser->currency),
            'campaign' => $fundraiser->campaign->title,
        ];

        return (new MailMessage)
            ->subject(__('Someone gave :amount on your fundraising page', $replace))
            ->line(__(':donor gave :amount on your page “:title”.', $replace))
            ->line(trans_choice('Your page has now raised :raised of your :goal goal, from :count gift.|Your page has now raised :raised of your :goal goal, from :count gifts.',
                $fundraiser->donations_count, $replace))
            ->action(__('Open your page'), route('tenant.fundraisers.show', $fundraiser))
            ->line(__('Share it once more: every gift on your page goes to “:campaign”.', $replace));
    }
}
