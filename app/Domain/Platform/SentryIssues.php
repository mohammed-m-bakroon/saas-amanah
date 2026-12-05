<?php

namespace App\Domain\Platform;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Week 8: the latest unresolved Sentry errors on the System health page, read through Sentry's API
 * with a read-only token (`SENTRY_API_TOKEN`, `SENTRY_ORG`, `SENTRY_PROJECT` in .env; off when one
 * is missing). Cached for a minute so the page never waits on Sentry twice in a row.
 */
final class SentryIssues
{
    public const OFF = 'off';

    public const ERROR = 'error';

    public const OK = 'ok';

    public const LIMIT = 5;

    public const CACHE_SECONDS = 60;

    /**
     * @return array{status: string, link: string|null, issues: list<array{id: string, title: string, culprit: string,
     *     level: string, count: int, users: int, last_seen: Carbon|null, url: string}>}
     */
    public static function latest(): array
    {
        $token = (string) config('services.sentry_api.token');
        $org = (string) config('services.sentry_api.org');
        $project = (string) config('services.sentry_api.project');

        if ($token === '' || $org === '' || $project === '') {
            return ['status' => self::OFF, 'link' => null, 'issues' => []];
        }

        $link = 'https://'.$org.'.sentry.io/issues/';

        return Cache::remember('platform.sentry.issues.'.md5($org.'/'.$project), self::CACHE_SECONDS, function () use ($token, $org, $project, $link): array {
            try {
                $response = Http::withToken($token)->acceptJson()->timeout(5)
                    ->get(self::apiUrl().'/api/0/projects/'.rawurlencode($org).'/'.rawurlencode($project).'/issues/', [
                        'query' => 'is:unresolved',
                        'statsPeriod' => '14d',
                        'sort' => 'date',
                    ])->throw();
            } catch (Throwable $e) {
                // Not report(): with Sentry itself down, reporting would only add noise.
                logger()->warning('Sentry issues could not be read: '.$e->getMessage());

                return ['status' => self::ERROR, 'link' => $link, 'issues' => []];
            }

            $issues = collect((array) $response->json())->filter(fn ($issue): bool => is_array($issue))
                ->take(self::LIMIT)
                ->map(fn (array $issue): array => [
                    'id' => (string) ($issue['shortId'] ?? $issue['id'] ?? ''),
                    'title' => (string) ($issue['title'] ?? ''),
                    'culprit' => (string) ($issue['culprit'] ?? ''),
                    'level' => (string) ($issue['level'] ?? 'error'),
                    'count' => (int) ($issue['count'] ?? 0),
                    'users' => (int) ($issue['userCount'] ?? 0),
                    'last_seen' => isset($issue['lastSeen']) ? Carbon::parse((string) $issue['lastSeen']) : null,
                    'url' => self::safeUrl($issue['permalink'] ?? null) ?? $link,
                ])->values()->all();

            return ['status' => self::OK, 'link' => $link, 'issues' => $issues];
        });
    }

    /**
     * `SENTRY_API_URL`, or the region of the DSN: an EU project's DSN host ends in
     * `.ingest.de.sentry.io` and its API lives on `https://de.sentry.io`.
     */
    public static function apiUrl(): string
    {
        $configured = (string) config('services.sentry_api.url');

        if ($configured !== '') {
            return rtrim($configured, '/');
        }

        $host = (string) parse_url((string) config('sentry.dsn'), PHP_URL_HOST);

        return preg_match('/\.ingest\.([a-z]{2})\.sentry\.io$/', $host, $match) === 1
            ? 'https://'.$match[1].'.sentry.io'
            : 'https://sentry.io';
    }

    /**
     * Only https links to sentry.io are printed on the page.
     */
    private static function safeUrl(mixed $url): ?string
    {
        if (! is_string($url) || parse_url($url, PHP_URL_SCHEME) !== 'https') {
            return null;
        }

        $host = (string) parse_url($url, PHP_URL_HOST);

        return $host === 'sentry.io' || str_ends_with($host, '.sentry.io') ? $url : null;
    }
}
