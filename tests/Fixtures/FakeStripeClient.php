<?php

namespace Tests\Fixtures;

use RuntimeException;
use Stripe\HttpClient\ClientInterface;
use Stripe\Util\CaseInsensitiveArray;

/**
 * Stands in for Stripe's HTTP client, so tests run Cashier's and stripe-php's real code
 * without the network. Routes are "method /path" => response body, or a callable that
 * receives the request params. A response ['status' => 404, 'body' => [...]] sets the code
 * (and an optional 'headers' => [...] adds response headers, e.g. Stripe-Notice).
 * Any call without a route fails the test.
 */
final class FakeStripeClient implements ClientInterface
{
    /** @var list<array{route: string, params: array<string, mixed>, account: string|null}> account = Stripe-Account header (Connect) */
    public array $requests = [];

    /**
     * @param  array<string, array<string, mixed>|callable(array<string, mixed>): array<string, mixed>>  $routes
     */
    public function __construct(private array $routes) {}

    /**
     * @param  string  $method
     * @param  string  $absUrl
     * @param  array<int, string>  $headers
     * @param  array<string, mixed>  $params
     * @param  bool  $hasFile
     * @param  string  $apiMode
     * @param  int|null  $maxNetworkRetries
     * @return array{0: string, 1: int, 2: CaseInsensitiveArray}
     */
    public function request($method, $absUrl, $headers, $params, $hasFile, $apiMode = 'v1', $maxNetworkRetries = null): array
    {
        $route = strtolower($method).' '.parse_url($absUrl, PHP_URL_PATH);
        $account = null;
        foreach ($headers as $header) {
            if (str_starts_with(strtolower($header), 'stripe-account:')) {
                $account = trim(substr($header, strlen('stripe-account:')));
            }
        }
        $this->requests[] = ['route' => $route, 'params' => $params, 'account' => $account];

        $response = $this->routes[$route] ?? throw new RuntimeException("Unexpected Stripe call: $route");
        if (is_callable($response)) {
            $response = $response($params);
        }

        $full = isset($response['status'], $response['body']);
        $status = $full ? (int) $response['status'] : 200;
        $body = $full ? $response['body'] : $response;
        $headers = $full && is_array($response['headers'] ?? null) ? $response['headers'] : [];

        return [(string) json_encode($body), $status, new CaseInsensitiveArray(['request-id' => 'req_test', ...$headers])];
    }

    /**
     * Params of the last call to a route, or null when it was never called.
     *
     * @return array<string, mixed>|null
     */
    public function sent(string $route): ?array
    {
        $calls = array_values(array_filter($this->requests, fn (array $request): bool => $request['route'] === $route));

        return $calls === [] ? null : $calls[count($calls) - 1]['params'];
    }

    /**
     * The connected account (Stripe-Account header) of the last call to a route.
     */
    public function accountOf(string $route): ?string
    {
        $calls = array_values(array_filter($this->requests, fn (array $request): bool => $request['route'] === $route));

        return $calls === [] ? null : $calls[count($calls) - 1]['account'];
    }

    public function count(string $route): int
    {
        return count(array_filter($this->requests, fn (array $request): bool => $request['route'] === $route));
    }
}
