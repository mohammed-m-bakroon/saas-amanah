<?php

namespace App\Domain\Donors\Notifications;

use App\Domain\Donors\Jobs\ExportDonations;
use App\Domain\Tenancy\Models\Tenant;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\URL;

/**
 * FR-21: to the member who asked for the export, when the file is ready. The link is signed and
 * expires with the file; it also needs the member to be signed in (ExportController).
 */
class DonationsExportReady extends Notification
{
    public function __construct(
        public readonly Tenant $tenant,
        public readonly string $file,
        public readonly string $from,
        public readonly string $to,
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
            'charity' => $this->tenant->name,
            'from' => Carbon::parse($this->from)->translatedFormat('j F Y'),
            'to' => Carbon::parse($this->to)->translatedFormat('j F Y'),
            'days' => ExportDonations::EXPORT_DAYS,
        ];

        return (new MailMessage)
            ->subject(__('Your donations export for :charity is ready', $replace))
            ->line(__('The donations from :from to :to are ready to download as a CSV file (opens in Excel).', $replace))
            ->action(__('Download CSV'), $this->downloadUrl())
            ->line(__('The link works for :days days.', $replace));
    }

    public function downloadUrl(): string
    {
        return URL::temporarySignedRoute('tenant.exports.show', now()->addDays(ExportDonations::EXPORT_DAYS), [
            'subdomain' => $this->tenant->subdomain,
            'file' => $this->file,
        ]);
    }
}
