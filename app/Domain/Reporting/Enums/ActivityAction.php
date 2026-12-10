<?php

namespace App\Domain\Reporting\Enums;

/**
 * FR-23: the key actions written to the activity log, and how each reads in the log.
 */
enum ActivityAction: string
{
    case CampaignCreated = 'campaign.created';
    case CampaignUpdated = 'campaign.updated';
    case CampaignPublished = 'campaign.published';
    case CampaignCompleted = 'campaign.completed';
    case CampaignArchived = 'campaign.archived';
    case CampaignDeleted = 'campaign.deleted';
    case CampaignUpdatePosted = 'campaign_update.posted';
    case CampaignUpdateDeleted = 'campaign_update.deleted';
    case MemberInvited = 'member.invited';
    case MemberJoined = 'member.joined';
    case MemberRemoved = 'member.removed';
    case SiteUpdated = 'site.updated';
    case BrandingUpdated = 'branding.updated';
    case DonationsExported = 'donations.exported';
    case FundraiserApproved = 'fundraiser.approved';
    case FundraiserHidden = 'fundraiser.hidden';
    case FundraiserShown = 'fundraiser.shown';
    case FundraiserClosed = 'fundraiser.closed';

    /**
     * "Edited" actions repeat while someone works on a form; one entry per person and subject is
     * enough within this many minutes.
     */
    public function quietMinutes(): int
    {
        return match ($this) {
            self::CampaignUpdated, self::SiteUpdated, self::BrandingUpdated => 30,
            default => 0,
        };
    }

    /**
     * @param  array<string, string>  $replace  `user` plus the entry's own details (`title`, `name`, `email`, `role`, `from`, `to`)
     */
    public function sentence(array $replace): string
    {
        return match ($this) {
            self::CampaignCreated => __(':user created the campaign “:title”.', $replace),
            self::CampaignUpdated => __(':user edited the campaign “:title”.', $replace),
            self::CampaignPublished => __(':user published the campaign “:title”.', $replace),
            self::CampaignCompleted => __(':user marked the campaign “:title” as completed.', $replace),
            self::CampaignArchived => __(':user archived the campaign “:title”.', $replace),
            self::CampaignDeleted => __(':user deleted the draft “:title”.', $replace),
            self::CampaignUpdatePosted => __(':user posted an update on the campaign “:title”.', $replace),
            self::CampaignUpdateDeleted => __(':user deleted an update from the campaign “:title”.', $replace),
            self::MemberInvited => __(':user invited :email as :role.', $replace),
            self::MemberJoined => __(':user joined the team as :role.', $replace),
            self::MemberRemoved => __(':user removed :email from the team.', $replace),
            self::SiteUpdated => __(':user updated the public site.', $replace),
            self::BrandingUpdated => __(':user updated the branding and settings.', $replace),
            self::DonationsExported => __(':user exported the donations from :from to :to.', $replace),
            self::FundraiserApproved => __(':user approved the fundraising page “:title” by :name.', $replace),
            self::FundraiserHidden => __(':user hid the fundraising page “:title” by :name.', $replace),
            self::FundraiserShown => __(':user showed the fundraising page “:title” by :name again.', $replace),
            self::FundraiserClosed => __(':user closed the fundraising page “:title” by :name.', $replace),
        };
    }

    public function icon(): string
    {
        return match ($this) {
            self::CampaignCreated, self::CampaignUpdated, self::CampaignPublished,
            self::CampaignCompleted, self::CampaignArchived, self::CampaignDeleted => 'megaphone',
            self::CampaignUpdatePosted, self::CampaignUpdateDeleted => 'newspaper',
            self::MemberInvited, self::MemberJoined, self::MemberRemoved => 'users',
            self::SiteUpdated => 'globe',
            self::BrandingUpdated => 'swatch',
            self::DonationsExported => 'arrow-down-tray',
            self::FundraiserApproved, self::FundraiserShown => 'check-circle',
            self::FundraiserHidden => 'eye-slash',
            self::FundraiserClosed => 'flag',
        };
    }
}
