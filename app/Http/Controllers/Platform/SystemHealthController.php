<?php

namespace App\Http\Controllers\Platform;

use App\Domain\Platform\SystemHealth;
use Illuminate\Contracts\View\View;

/**
 * FR-24 / Week 8: System health page of the admin panel.
 */
class SystemHealthController
{
    public function __invoke(): View
    {
        $checks = SystemHealth::checks();

        return view('platform.health', ['checks' => $checks, 'overall' => SystemHealth::overall($checks)]);
    }
}
