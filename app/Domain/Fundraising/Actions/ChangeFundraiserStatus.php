<?php

namespace App\Domain\Fundraising\Actions;

use App\Domain\Fundraising\Enums\FundraiserStatus;
use App\Domain\Fundraising\Exceptions\InvalidFundraiserTransition;
use App\Domain\Fundraising\Models\Fundraiser;
use App\Domain\Reporting\ActivityLog;
use App\Domain\Reporting\Enums\ActivityAction;

/**
 * The charity approves, hides, shows again or closes a supporter's page (FundraiserStatus::canTransitionTo()),
 * and the step is written to its activity log with the page title and the supporter's name.
 *
 * Gifts already made stay counted whatever happens to the page; a hidden or closed page only takes no new ones.
 */
final class ChangeFundraiserStatus
{
    public function __construct(private readonly ActivityLog $activity) {}

    /**
     * @throws InvalidFundraiserTransition
     */
    public function handle(Fundraiser $fundraiser, FundraiserStatus $to): void
    {
        $from = $fundraiser->status;
        if (! $from->canTransitionTo($to)) {
            throw InvalidFundraiserTransition::between($from, $to);
        }

        $fundraiser->status = $to;
        $fundraiser->save();

        $action = match ($to) {
            FundraiserStatus::Live => $from === FundraiserStatus::Pending ? ActivityAction::FundraiserApproved : ActivityAction::FundraiserShown,
            FundraiserStatus::Hidden => ActivityAction::FundraiserHidden,
            FundraiserStatus::Closed, FundraiserStatus::Pending => ActivityAction::FundraiserClosed,
        };

        $this->activity->record($action, $fundraiser, [
            'title' => $fundraiser->title,
            'name' => $fundraiser->publicName(),
        ]);
    }
}
