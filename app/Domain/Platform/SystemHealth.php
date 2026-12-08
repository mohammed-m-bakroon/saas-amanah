<?php

namespace App\Domain\Platform;

use App\Console\Commands\BackupDatabase;
use App\Domain\Donations\Models\WebhookEvent;
use Illuminate\Console\Scheduling\Event as ScheduledTask;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Number;
use Laravel\Horizon\Contracts\MasterSupervisorRepository;
use Throwable;

/**
 * FR-24 / Week 8: is the machinery behind donations and billing working? Failed queued jobs,
 * Stripe donation events stuck unprocessed, the queue backlog, and whether each daily task ran.
 *
 * Scheduled tasks report in through recordTask() (a ScheduledTaskFinished listener); the last
 * run is kept in the cache, so a task that never reports shows "not run yet".
 */
final class SystemHealth
{
    public const OK = 'ok';

    public const WARNING = 'warning';

    public const PROBLEM = 'problem';

    /** A donation event still unprocessed after this many minutes is stuck. */
    public const STUCK_MINUTES = 15;

    /** More waiting jobs than this means the worker is behind or stopped. */
    public const QUEUE_BACKLOG = 100;

    /** A daily task is late after this many hours. */
    public const TASK_LATE_HOURS = 26;

    /**
     * The daily tasks of routes/console.php that must report in.
     *
     * @return array<string, string> command => what it does
     */
    public static function tasks(): array
    {
        return [
            'billing:check-access' => __('Read-only check of trials and missing payments'),
            'reporting:refresh-summaries' => __('Dashboard donation summaries'),
            'exports:prune' => __('Deleting expired donation exports'),
            'backup:database' => __('Database backup'),
            'demo:seed' => __('Demo charity rebuild'),
        ];
    }

    /**
     * @return list<array{key: string, label: string, status: string, value: string, help: string|null}>
     */
    public static function checks(): array
    {
        return array_values(array_filter([
            self::failedJobs(), self::stuckWebhooks(), self::queue(), self::workers(), ...self::scheduledTasks(),
        ]));
    }

    /**
     * @param  list<array{status: string}>  $checks
     */
    public static function overall(array $checks): string
    {
        $statuses = array_column($checks, 'status');

        return match (true) {
            in_array(self::PROBLEM, $statuses, true) => self::PROBLEM,
            in_array(self::WARNING, $statuses, true) => self::WARNING,
            default => self::OK,
        };
    }

    /**
     * Called when a scheduled task finishes (AppServiceProvider).
     */
    public static function recordTask(ScheduledTask $task): void
    {
        $name = self::taskName($task);
        if ($name === null) {
            return;
        }

        Cache::forever(self::cacheKey($name), [
            'at' => now()->toIso8601String(),
            'ok' => in_array($task->exitCode, [null, 0], true),
        ]);
    }

    /**
     * "billing:check-access" from "'/usr/bin/php' 'artisan' billing:check-access".
     */
    public static function taskName(ScheduledTask $task): ?string
    {
        foreach (array_keys(self::tasks()) as $name) {
            if (str_contains((string) $task->command, $name)) {
                return $name;
            }
        }

        return null;
    }

    private static function cacheKey(string $task): string
    {
        return 'platform.schedule.'.$task;
    }

    /**
     * @return array{key: string, label: string, status: string, value: string, help: string|null}
     */
    private static function failedJobs(): array
    {
        $count = DB::table('failed_jobs')->count();
        $latest = $count > 0 ? DB::table('failed_jobs')->max('failed_at') : null;

        return [
            'key' => 'failed_jobs',
            'label' => __('Failed background jobs'),
            'status' => $count > 0 ? self::PROBLEM : self::OK,
            'value' => $count > 0
                ? trans_choice(':count failed, last :when|:count failed, last :when', $count, ['when' => Carbon::parse((string) $latest)->diffForHumans()])
                : __('None'),
            'help' => $count > 0 ? __('Receipts, exports or donation events may be missing. See them with `sail artisan queue:failed`, retry with `sail artisan queue:retry all`.') : null,
        ];
    }

    /**
     * @return array{key: string, label: string, status: string, value: string, help: string|null}
     */
    private static function stuckWebhooks(): array
    {
        $stuck = WebhookEvent::query()->whereNull('processed_at')
            ->where('created_at', '<', now()->subMinutes(self::STUCK_MINUTES))->count();
        $last = WebhookEvent::query()->max('created_at');

        return [
            'key' => 'webhooks',
            'label' => __('Stripe donation events'),
            'status' => $stuck > 0 ? self::PROBLEM : self::OK,
            'value' => $stuck > 0
                ? trans_choice(':count not processed|:count not processed', $stuck)
                : ($last !== null ? __('All processed · last received :when', ['when' => Carbon::parse((string) $last)->diffForHumans()]) : __('None received yet')),
            'help' => $stuck > 0 ? __('Donations from these events are not recorded yet. Is the queue worker running?') : null,
        ];
    }

    /**
     * @return array{key: string, label: string, status: string, value: string, help: string|null}
     */
    private static function queue(): array
    {
        try {
            $waiting = Queue::size();
        } catch (Throwable $e) {
            report($e);

            return [
                'key' => 'queue', 'label' => __('Queue'), 'status' => self::PROBLEM,
                'value' => __('Not reachable'), 'help' => __('Background jobs cannot be queued. Check Redis.'),
            ];
        }

        return [
            'key' => 'queue',
            'label' => __('Queue'),
            'status' => $waiting > self::QUEUE_BACKLOG ? self::WARNING : self::OK,
            'value' => trans_choice(':count job waiting|:count jobs waiting', $waiting),
            'help' => $waiting > self::QUEUE_BACKLOG ? __('The queue worker is behind or stopped.') : null,
        ];
    }

    /**
     * NFR-09: are Horizon's workers running? Only when jobs really go through Redis (not the
     * sync queue of tests or a quick local setup).
     *
     * @return array{key: string, label: string, status: string, value: string, help: string|null}|null
     */
    private static function workers(): ?array
    {
        if (config('queue.connections.'.config('queue.default').'.driver') !== 'redis') {
            return null;
        }

        try {
            $masters = app(MasterSupervisorRepository::class)->all();
        } catch (Throwable $e) {
            report($e);
            $masters = null;
        }

        $paused = collect($masters ?? [])->contains(fn (object $master): bool => ($master->status ?? '') === 'paused');

        [$status, $value, $help] = match (true) {
            $masters === null => [self::PROBLEM, __('Not reachable'), __('Background jobs cannot be queued. Check Redis.')],
            $masters === [] => [self::PROBLEM, __('Not running'), __('Receipts, exports and donation events wait until it runs. Locally: `sail artisan horizon`; in production a process monitor keeps it running.')],
            $paused => [self::WARNING, __('Paused'), __('Continue it with `sail artisan horizon:continue`.')],
            default => [self::OK, __('Running'), null],
        };

        return ['key' => 'workers', 'label' => __('Queue workers (Horizon)'), 'status' => $status, 'value' => $value, 'help' => $help];
    }

    /**
     * @return list<array{key: string, label: string, status: string, value: string, help: string|null}>
     */
    private static function scheduledTasks(): array
    {
        $checks = [];
        foreach (self::tasks() as $name => $label) {
            /** @var array{at?: string, ok?: bool}|null $run */
            $run = Cache::get(self::cacheKey($name));

            if ($name === 'backup:database') {
                $checks[] = self::backup($label, $run);

                continue;
            }

            $at = isset($run['at']) ? Carbon::parse($run['at']) : null;

            [$status, $value] = match (true) {
                $at === null => [self::WARNING, __('Not run yet')],
                ($run['ok'] ?? true) === false => [self::PROBLEM, __('Failed :when', ['when' => $at->diffForHumans()])],
                $at->lt(now()->subHours(self::TASK_LATE_HOURS)) => [self::WARNING, __('Late · last run :when', ['when' => $at->diffForHumans()])],
                default => [self::OK, __('Ran :when', ['when' => $at->diffForHumans()])],
            };

            $checks[] = [
                'key' => 'task:'.$name,
                'label' => $label,
                'status' => $status,
                'value' => $value,
                'help' => $status === self::OK ? null : __('Is the scheduler running? Locally: `sail artisan schedule:work`; in production a cron runs `schedule:run` every minute.'),
            ];
        }

        return $checks;
    }

    /**
     * The backup is judged by the newest file on the backup disk, so a backup run by hand counts
     * too; a scheduled run that failed after that file was written is still a problem.
     *
     * @param  array{at?: string, ok?: bool}|null  $run  the scheduler's last report
     * @return array{key: string, label: string, status: string, value: string, help: string|null}
     */
    private static function backup(string $label, ?array $run): array
    {
        $newest = null;
        $size = 0;

        try {
            $disk = Storage::disk((string) config('filesystems.backup_disk'));
            foreach ($disk->files(BackupDatabase::FOLDER) as $file) {
                if (! str_ends_with($file, '.sql.gz')) {
                    continue;
                }

                $modified = $disk->lastModified($file);
                if ($newest === null || $modified > $newest) {
                    [$newest, $size] = [$modified, $disk->size($file)];
                }
            }
        } catch (Throwable $e) {
            report($e);

            return ['key' => 'task:backup:database', 'label' => $label, 'status' => self::PROBLEM,
                'value' => __('Not reachable'), 'help' => __('The backup storage cannot be read. Check BACKUP_DISK.')];
        }

        $at = $newest !== null ? Carbon::createFromTimestamp($newest) : null;
        $failedAt = ($run['ok'] ?? true) === false && isset($run['at']) ? Carbon::parse($run['at']) : null;

        [$status, $value] = match (true) {
            $failedAt !== null && ($at === null || $failedAt->gt($at)) => [self::PROBLEM, __('Failed :when', ['when' => $failedAt->diffForHumans()])],
            $at === null => [self::WARNING, __('No backup yet')],
            $at->lt(now()->subHours(self::TASK_LATE_HOURS)) => [self::WARNING, __('Late · last backup :when', ['when' => $at->diffForHumans()])],
            default => [self::OK, __('Last backup :when · :size', ['when' => $at->diffForHumans(), 'size' => Number::fileSize($size, precision: 1)])],
        };

        return [
            'key' => 'task:backup:database',
            'label' => $label,
            'status' => $status,
            'value' => $value,
            'help' => $status === self::OK ? null : __('Run one now with `sail artisan backup:database`. Every night the scheduler runs it (locally `sail artisan schedule:work`; in production a cron).'),
        ];
    }
}
