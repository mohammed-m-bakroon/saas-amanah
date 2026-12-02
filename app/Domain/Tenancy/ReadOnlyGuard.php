<?php

namespace App\Domain\Tenancy;

use App\Domain\Tenancy\Attributes\AllowedWhenReadOnly;
use Livewire\Component;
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
 */
final class ReadOnlyGuard
{
    public const STATUS = 423;

    public function __construct(private readonly TenantManager $tenants) {}

    public function register(): void
    {
        on('call', function (Component $component, string $method): void {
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

        if ((new ReflectionClass($component))->getAttributes(AllowedWhenReadOnly::class) !== []) {
            return true;
        }

        return method_exists($component, $method)
            && (new ReflectionMethod($component, $method))->getAttributes(AllowedWhenReadOnly::class) !== [];
    }
}
