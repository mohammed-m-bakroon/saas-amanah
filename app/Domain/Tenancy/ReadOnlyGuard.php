<?php

namespace App\Domain\Tenancy;

use App\Domain\Platform\Inspection;
use App\Domain\Tenancy\Attributes\AllowedWhenReadOnly;
use Livewire\Component;
use ReflectionAttribute;
use ReflectionClass;
use ReflectionMethod;
use Symfony\Component\HttpKernel\Exception\HttpException;

use function Livewire\on;

/**
 * FR-10: while the bound charity is read-only, Livewire actions are refused with 423 (Locked)
 * before they run, so pages still load and show everything but nothing can be changed.
 * Every dashboard change goes through a Livewire action; the browser shows a translated
 * message (resources/js/livewire-errors.js). Allowed: components/actions marked
 * #[AllowedWhenReadOnly], and Livewire's own `$set`/`$refresh`/`_startUpload`… helpers,
 * which store nothing by themselves.
 *
 * FR-24: while a Super Admin views a charity (Inspection), only actions marked as storing
 * nothing and Livewire's `$` helpers run; uploads, billing and exports are refused too.
 * The public demo charity follows the same rule for everyone.
 */
final class ReadOnlyGuard
{
    public const STATUS = 423;

    public function __construct(
        private readonly TenantManager $tenants,
        private readonly Inspection $inspection,
    ) {}

    public function register(): void
    {
        on('call', function (Component $component, string $method): void {
            if ($this->inspection->active() && ! $this->allowsWhileInspecting($component, $method)) {
                throw new HttpException(self::STATUS, 'Platform admins can only look at a charity.');
            }

            if ($this->tenants->current()?->isDemo() && ! $this->allowsWhileInspecting($component, $method)) {
                throw new HttpException(self::STATUS, 'This is a demo charity: changes are turned off.');
            }

            if ($this->tenants->current()?->isReadOnly() && ! $this->allows($component, $method)) {
                throw new HttpException(self::STATUS, 'This charity is read-only.');
            }
        });
    }

    private function allows(Component $component, string $method): bool
    {
        if (str_starts_with($method, '$') || str_starts_with($method, '_')) {
            return true;
        }

        return $this->attributes($component, $method) !== [];
    }

    private function allowsWhileInspecting(Component $component, string $method): bool
    {
        if (str_starts_with($method, '$')) {
            return true;
        }

        $attributes = $this->attributes($component, $method);

        return $attributes !== [] && collect($attributes)->every(fn (AllowedWhenReadOnly $attribute): bool => $attribute->storesNothing);
    }

    /**
     * The #[AllowedWhenReadOnly] attributes on the component class and on the action.
     *
     * @return list<AllowedWhenReadOnly>
     */
    private function attributes(Component $component, string $method): array
    {
        $found = (new ReflectionClass($component))->getAttributes(AllowedWhenReadOnly::class);

        if (method_exists($component, $method)) {
            $found = [...$found, ...(new ReflectionMethod($component, $method))->getAttributes(AllowedWhenReadOnly::class)];
        }

        return array_map(fn (ReflectionAttribute $attribute): AllowedWhenReadOnly => $attribute->newInstance(), $found);
    }
}
