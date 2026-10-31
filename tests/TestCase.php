<?php

declare(strict_types=1);

namespace Looot\Tests;

use Looot\Looot;
use Looot\Tests\Support\MockHttpClient;

abstract class TestCase extends \PHPUnit\Framework\TestCase
{
    protected const TOKEN = 'test-token-not-real';

    protected MockHttpClient $http;
    /** @var list<float> */
    protected array $sleeps = [];

    protected function setUp(): void
    {
        $this->http = new MockHttpClient();
        $this->sleeps = [];
        foreach (['LOOOT_TOKEN', 'LOOOT_API_KEY'] as $name) {
            putenv($name);
            unset($_ENV[$name], $_SERVER[$name]);
        }
    }

    /** A client on the mock transport. Pass token: '' for no token. */
    protected function client(?string $token = self::TOKEN, string $baseUrl = Looot::DEFAULT_BASE_URL, int $maxRetries = 2, ?string $agent = null): Looot
    {
        return new Looot(
            token: $token,
            baseUrl: $baseUrl,
            maxRetries: $maxRetries,
            agent: $agent,
            httpClient: $this->http,
            sleep: function (float $s): void {
                $this->sleeps[] = $s;
            },
        );
    }

    protected function path(): string
    {
        return $this->http->last()->getUri()->getPath();
    }
}
