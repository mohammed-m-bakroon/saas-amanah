<?php

namespace App\Livewire\Tenant;

use App\Domain\Donations\Contracts\PaymentGateway;
use App\Domain\Donations\Exceptions\PaymentGatewayError;
use App\Domain\Tenancy\Models\Tenant;
use App\Domain\Tenancy\TenantManager;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Component;

/**
 * FR-19: the Owner connects the charity's own Stripe account, where donations are paid.
 * Stripe hosts the onboarding; back on this page the account's state is read again from Stripe.
 *
 * @property-read Tenant $tenant
 */
#[Layout('components.layouts.dashboard')]
class Payments extends Component
{
    public ?string $error = null;

    /** Stripe sent the Owner back because the setup link had expired. */
    public bool $linkExpired = false;

    public function mount(PaymentGateway $gateway): void
    {
        $this->authorize('managePayments', $this->tenant);

        $this->linkExpired = request()->query('stripe') === 'refresh';

        // Until donations are on, ask Stripe for news (back from onboarding, or still under review).
        if ($this->tenant->stripe_account_id !== null && ! $this->tenant->acceptsDonations()) {
            try {
                $gateway->syncAccount($this->tenant);
            } catch (PaymentGatewayError $e) {
                report($e);
            }
        }
    }

    #[Computed]
    public function tenant(): Tenant
    {
        return app(TenantManager::class)->current() ?? abort(404);
    }

    public function connect(PaymentGateway $gateway): void
    {
        $tenant = $this->tenant;
        $this->authorize('managePayments', $tenant);
        $this->reset('error');

        $user = auth()->user();
        if (! $user instanceof User) {
            abort(403);
        }

        try {
            $url = $gateway->onboardingUrl(
                $tenant,
                $user,
                returnUrl: route('tenant.payments', ['stripe' => 'return']),
                refreshUrl: route('tenant.payments', ['stripe' => 'refresh']),
            );
        } catch (PaymentGatewayError $e) {
            report($e);
            $this->error = __('Stripe is not available right now. Please try again in a few minutes.');

            return;
        }

        $this->redirect($url);
    }

    public function render(): View
    {
        return view('livewire.tenant.payments', [
            'state' => $this->state(),
        ])->title(__('Payments'));
    }

    /**
     * Where the connection stands, with what to say and which button to show.
     *
     * @return array{key: 'none'|'incomplete'|'review'|'ready', tone: 'success'|'warning'|'primary', icon: string, title: string, body: string, button: string|null}
     */
    private function state(): array
    {
        $tenant = $this->tenant;

        if ($tenant->stripe_account_id === null) {
            return ['key' => 'none', 'tone' => 'primary', 'icon' => 'credit-card',
                'title' => __('Connect Stripe to accept donations'),
                'body' => __('Donations are paid straight into your charity’s own Stripe account. Setting it up takes about 10 minutes: Stripe asks for your charity’s details and bank account.'),
                'button' => __('Connect Stripe')];
        }

        if ($tenant->acceptsDonations()) {
            return ['key' => 'ready', 'tone' => 'success', 'icon' => 'check-circle',
                'title' => __('Your charity can accept donations'),
                'body' => $tenant->stripe_payouts_enabled
                    ? __('Donations go straight to your Stripe account, and Stripe pays them out to your bank.')
                    : __('Donations go straight to your Stripe account. Stripe still needs some details before it can pay them out to your bank.'),
                'button' => $tenant->stripe_payouts_enabled ? null : __('Add the missing details')];
        }

        if ($tenant->stripe_details_submitted) {
            return ['key' => 'review', 'tone' => 'warning', 'icon' => 'clock',
                'title' => __('Stripe is checking your details'),
                'body' => __('This usually takes a few minutes, sometimes a day or two. If Stripe needs anything else, you can add it here.'),
                'button' => __('Continue setup')];
        }

        return ['key' => 'incomplete', 'tone' => 'warning', 'icon' => 'warning',
            'title' => __('Finish setting up Stripe'),
            'body' => __('You started connecting Stripe but did not finish. Continue where you left off.'),
            'button' => __('Continue setup')];
    }
}
