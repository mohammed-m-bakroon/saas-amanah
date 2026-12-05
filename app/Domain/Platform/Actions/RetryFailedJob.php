<?php

namespace App\Domain\Platform\Actions;

use App\Domain\Platform\Enums\AdminActionType;
use App\Domain\Platform\Models\AdminAction;
use App\Models\User;
use DomainException;
use Illuminate\Queue\Failed\FailedJobProviderInterface;
use Laravel\Horizon\Contracts\JobRepository;
use Laravel\Horizon\Jobs\RetryFailedJob as HorizonRetry;

/**
 * Week 8: a Super Admin puts a failed background job back on the queue from the System health
 * page. Same as Horizon's Retry button; the job also leaves Laravel's failed_jobs table, so the
 * "Failed background jobs" check clears. Logged in the admin activity log.
 */
final class RetryFailedJob
{
    public function __construct(private JobRepository $jobs, private FailedJobProviderInterface $failer) {}

    /**
     * @return string the job's short name
     */
    public function handle(string $id, User $admin): string
    {
        $job = $this->jobs->findFailed($id);

        if ($job === null) {
            throw new DomainException('This failed job is no longer kept.');
        }

        (new HorizonRetry($id))->handle(app('queue'), $this->jobs);
        $this->failer->forget($id);

        $name = class_basename((string) ($job->name ?? ''));
        AdminAction::record(AdminActionType::JobRetried, $admin, null, ['job' => $name, 'queue' => (string) ($job->queue ?? '')]);

        return $name;
    }
}
