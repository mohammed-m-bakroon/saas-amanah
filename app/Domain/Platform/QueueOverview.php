<?php

namespace App\Domain\Platform;

use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Laravel\Horizon\Contracts\JobRepository;
use Laravel\Horizon\Contracts\MetricsRepository;
use Throwable;

/**
 * Week 8: the background jobs part of the System health page, read from Horizon's Redis records
 * (the same data as /horizon): throughput, counts, the latest failed jobs and the latest jobs.
 */
final class QueueOverview
{
    /** Failed and recent jobs listed on the page. */
    public const LIST_SIZE = 5;

    /**
     * Null when the queue does not run on Redis (Horizon keeps no records then).
     *
     * @return array{reachable: bool, per_minute: int, recent: int, failed: int, pending: int,
     *     failed_jobs: list<array{id: string, name: string, queue: string, at: Carbon|null, error: string, retried: bool}>,
     *     recent_jobs: list<array{id: string, name: string, queue: string, at: Carbon|null, status: string}>}|null
     */
    public static function compute(): ?array
    {
        if (config('queue.connections.'.config('queue.default').'.driver') !== 'redis') {
            return null;
        }

        try {
            $jobs = app(JobRepository::class);

            return [
                'reachable' => true,
                'per_minute' => (int) app(MetricsRepository::class)->jobsProcessedPerMinute(),
                'recent' => (int) $jobs->countRecent(),
                'failed' => (int) $jobs->countFailed(),
                'pending' => (int) $jobs->countPending(),
                'failed_jobs' => collect($jobs->getFailed())->take(self::LIST_SIZE)->map(fn (object $job): array => [
                    'id' => (string) $job->id,
                    'name' => self::shortName($job->name ?? null),
                    'queue' => (string) ($job->queue ?? ''),
                    'at' => self::time($job->failed_at ?? null),
                    'error' => Str::limit(strtok((string) ($job->exception ?? ''), "\n") ?: '', 160),
                    'retried' => self::retries($job->retried_by ?? null) > 0,
                ])->values()->all(),
                'recent_jobs' => collect($jobs->getRecent())->take(self::LIST_SIZE)->map(fn (object $job): array => [
                    'id' => (string) $job->id,
                    'name' => self::shortName($job->name ?? null),
                    'queue' => (string) ($job->queue ?? ''),
                    'at' => self::time($job->completed_at ?? $job->failed_at ?? $job->reserved_at ?? null),
                    'status' => (string) ($job->status ?? 'pending'),
                ])->values()->all(),
            ];
        } catch (Throwable $e) {
            report($e);

            return ['reachable' => false, 'per_minute' => 0, 'recent' => 0, 'failed' => 0, 'pending' => 0, 'failed_jobs' => [], 'recent_jobs' => []];
        }
    }

    /**
     * "App\Domain\Donations\Jobs\ProcessDonationEvent" → "ProcessDonationEvent".
     */
    private static function shortName(mixed $name): string
    {
        return class_basename((string) $name) ?: __('Unknown job');
    }

    /**
     * Horizon stores times as Unix timestamps (with fractions).
     */
    private static function time(mixed $timestamp): ?Carbon
    {
        return is_numeric($timestamp) ? Carbon::createFromTimestamp((int) $timestamp) : null;
    }

    private static function retries(mixed $retriedBy): int
    {
        $list = is_string($retriedBy) ? json_decode($retriedBy, true) : null;

        return is_array($list) ? count($list) : 0;
    }
}
