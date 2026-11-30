<?php

namespace App\Domain\Campaigns\Enums;

/**
 * FR-12: a campaign's lifecycle. Transitions only go forward:
 * draft → published → completed → archived.
 */
enum CampaignStatus: string
{
    case Draft = 'draft';
    case Published = 'published';
    case Completed = 'completed';
    case Archived = 'archived';

    public function label(): string
    {
        return match ($this) {
            self::Draft => __('Draft'),
            self::Published => __('Published'),
            self::Completed => __('Completed'),
            self::Archived => __('Archived'),
        };
    }

    /**
     * The one status this status may move to, or null at the end of the line.
     */
    public function next(): ?self
    {
        return match ($this) {
            self::Draft => self::Published,
            self::Published => self::Completed,
            self::Completed => self::Archived,
            self::Archived => null,
        };
    }

    public function canTransitionTo(self $status): bool
    {
        return $this->next() === $status;
    }

    /**
     * Completed and archived campaigns are a record of what happened: no edits.
     */
    public function isEditable(): bool
    {
        return $this === self::Draft || $this === self::Published;
    }
}
