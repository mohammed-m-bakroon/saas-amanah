<?php

namespace App\Http\Controllers\Platform;

use App\Domain\Platform\Actions\RetryFailedJob;
use App\Domain\Platform\QueueOverview;
use App\Domain\Platform\SentryIssues;
use App\Domain\Platform\SystemHealth;
use App\Models\User;
use DomainException;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/**
 * FR-24 / Week 8: System health page of the admin panel = the checks, the background jobs
 * (Horizon) and the latest errors (Sentry) on one page.
 */
class SystemHealthController
{
    public function __invoke(): View
    {
        $checks = SystemHealth::checks();

        return view('platform.health', [
            'checks' => $checks,
            'overall' => SystemHealth::overall($checks),
            'queue' => QueueOverview::compute(),
            'sentry' => SentryIssues::latest(),
        ]);
    }

    public function retry(Request $request, string $job, RetryFailedJob $retry): RedirectResponse
    {
        Gate::authorize('administer-platform');

        /** @var User $admin */
        $admin = $request->user();

        try {
            $name = $retry->handle($job, $admin);
        } catch (DomainException) {
            return redirect()->route('admin.health')->with('error', __('This failed job is no longer kept.'));
        }

        return redirect()->route('admin.health')->with('status', __(':job was put back on the queue.', ['job' => $name]));
    }
}
