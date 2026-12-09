<?php

namespace App\Domain\Billing;

use App\Domain\Billing\Enums\BillingInterval;
use App\Support\Money;
use InvalidArgumentException;

/**
 * One subscription plan from config/billing.php (FR-06).
 */
final readonly class Plan
{
    /**
     * @param  array<string, int|null>  $limits  null = unlimited
     * @param  array<string, bool>  $features  on/off features (e.g. peer_to_peer)
     */
    public function __construct(
        public string $key,
        public int $monthlyAmount,
        public int $yearlyAmount,
        public array $limits,
        public array $features = [],
    ) {}

    /**
     * @return list<self>
     */
    public static function all(): array
    {
        $plans = [];

        foreach ((array) config('billing.plans') as $key => $plan) {
            $plans[] = new self(
                (string) $key,
                (int) $plan['monthly'],
                (int) $plan['yearly'],
                (array) $plan['limits'],
                array_map('boolval', (array) ($plan['features'] ?? [])),
            );
        }

        return $plans;
    }

    public static function find(?string $key): ?self
    {
        foreach (self::all() as $plan) {
            if ($plan->key === $key) {
                return $plan;
            }
        }

        return null;
    }

    public static function findOrFail(string $key): self
    {
        return self::find($key) ?? throw new InvalidArgumentException("Unknown plan [$key].");
    }

    /**
     * The plan a Stripe product belongs to (product ids are fixed, see productId()).
     */
    public static function forProduct(?string $productId): ?self
    {
        foreach (self::all() as $plan) {
            if ($plan->productId() === $productId) {
                return $plan;
            }
        }

        return null;
    }

    public static function currency(): string
    {
        return strtolower((string) config('billing.currency'));
    }

    public function name(): string
    {
        return match ($this->key) {
            'starter' => __('Starter'),
            'pro' => __('Pro'),
            'enterprise' => __('Enterprise'),
            default => ucfirst($this->key),
        };
    }

    public function amount(BillingInterval $interval): int
    {
        return $interval === BillingInterval::Yearly ? $this->yearlyAmount : $this->monthlyAmount;
    }

    public function formattedAmount(BillingInterval $interval): string
    {
        return Money::format($this->amount($interval), strtoupper(self::currency()));
    }

    public function limit(string $name): ?int
    {
        return $this->limits[$name] ?? null;
    }

    /**
     * An on/off feature of the plan; unknown features are off.
     */
    public function allows(string $feature): bool
    {
        return $this->features[$feature] ?? false;
    }

    public function productId(): string
    {
        return config('billing.product_prefix').'_'.$this->key;
    }

    public function lookupKey(BillingInterval $interval): string
    {
        return $this->productId().'_'.$interval->value;
    }
}
