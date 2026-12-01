<?php

namespace App\Domain\Billing\Models;

use App\Domain\Tenancy\Concerns\BelongsToTenant;
use Laravel\Cashier\Subscription as CashierSubscription;

/**
 * Cashier's subscription, owned by a charity (tenant_id) and scoped like every
 * other tenant table. Webhooks bind the charity before Cashier touches it.
 *
 * @property int $tenant_id
 */
class Subscription extends CashierSubscription
{
    use BelongsToTenant;
}
