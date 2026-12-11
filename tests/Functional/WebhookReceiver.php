<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use Symfony\Component\HttpClient\Response\MockResponse;
use Symfony\Contracts\HttpClient\ResponseInterface;

final class WebhookReceiver
{
    /** @var list<array{method: string, url: string, headers: array<string, string>, body: string}> */
    private static array $requests = [];

    /** @var list<int> */
    private static array $statuses = [];

    public static function reset(): void
    {
        self::$requests = [];
        self::$statuses = [];
    }

    public static function respondWith(int ...$statuses): void
    {
        self::$statuses = array_values($statuses);
    }

    /**
     * @phpstan-impure
     *
     * @return list<array{method: string, url: string, headers: array<string, string>, body: string}>
     */
    public static function requests(): array
    {
        return self::$requests;
    }

    /**
     * @param array<string, mixed> $options
     */
    public function __invoke(string $method, string $url, array $options = []): ResponseInterface
    {
        $headers = [];
        $normalized = $options['normalized_headers'] ?? [];
        foreach (\is_array($normalized) ? $normalized : [] as $name => $values) {
            $first = \is_array($values) ? reset($values) : '';
            $line = \is_string($first) ? $first : '';
            $headers[(string) $name] = trim(substr($line, (int) strpos($line, ':') + 1));
        }
        $body = $options['body'] ?? '';

        self::$requests[] = ['method' => $method, 'url' => $url, 'headers' => $headers, 'body' => \is_string($body) ? $body : ''];

        return new MockResponse('', ['http_code' => array_shift(self::$statuses) ?? 200]);
    }
}
