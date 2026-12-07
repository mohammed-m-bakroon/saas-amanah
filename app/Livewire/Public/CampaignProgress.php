<?php

namespace App\Livewire\Public;

use App\Domain\Campaigns\Models\Campaign;
use App\Domain\Donations\Models\Donation;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * FR-13 on the public donation pages: the raised amount and progress bar, refreshed while the
 * page is visible, so a donor sees their gift arrive. Reads the stored total, never a SUM.
 */
class CampaignProgress extends Component
{
    #[Locked]
    public int $campaignId;

    public function mount(Campaign $campaign): void
    {
        $this->campaignId = $campaign->id;
    }

    public function render(): View
    {
        return view('livewire.public.campaign-progress', [
            'campaign' => Campaign::query()->findOrFail($this->campaignId),
            'gifts' => Donation::query()->where('campaign_id', $this->campaignId)->count(),
        ]);
    }
}
