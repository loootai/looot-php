<?php

declare(strict_types=1);

namespace Looot\Tests;

use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Psr7\Response;
use Looot\Looot;
use Looot\LoootError;
use Looot\Tests\Support\MockHttpClient;

/** Error paths, retries, token handling and the rule that the token never leaks. */
final class ErrorsTest extends TestCase
{
    private function catch(callable $fn): LoootError
    {
        try {
            $fn();
        } catch (LoootError $e) {
            return $e;
        }
        self::fail('expected LoootError');
    }

    public function testNonJsonErrorBodyUsesFallbackCodeMessageAndHeaderRequestId(): void
    {
        $this->http->queue(new Response(502, ['x-request-id' => 'req_hdr'], '<html>bad gateway</html>'));
        $e = $this->catch(fn () => $this->client()->balance());

        self::assertSame(502, $e->status);
        self::assertSame('http_502', $e->errorCode);
        self::assertSame('GET /v1/balance failed with HTTP 502', $e->getMessage());
        self::assertSame('req_hdr', $e->requestId);
        self::assertSame('<html>bad gateway</html>', $e->body);
        self::assertFalse($e->retryable);
    }

    public function testValidationErrorIsNotRetried(): void
    {
        $this->http->json(400, ['error' => ['code' => 'validation_error', 'message' => 'limit must be at most 200', 'requestId' => 'req_2']]);
        $e = $this->catch(fn () => $this->client()->search('x', limit: 999));

        self::assertSame('validation_error', $e->errorCode);
        self::assertFalse($e->retryable);
        self::assertCount(1, $this->http->requests);
        self::assertSame([], $this->sleeps);
    }

    public function testBodyRetryableAndRetryHintWin(): void
    {
        $this->http->json(409, ['error' => ['code' => 'idempotency_conflict', 'message' => 'm', 'requestId' => 'r', 'retryable' => true, 'retryHint' => 'Use a new key.']]);
        $e = $this->catch(fn () => $this->client()->run('x', ['a' => 1], idempotencyKey: 'k'));

        self::assertTrue($e->retryable);
        self::assertSame('Use a new key.', $e->retryHint);
        self::assertCount(1, $this->http->requests, '409 is never retried, whatever the body says');
    }

    public function test429IsRetriedWithRetryAfterAndTheSameKey(): void
    {
        $this->http
            ->json(429, ['error' => ['code' => 'too_many_inflight_runs', 'message' => 'slow down', 'requestId' => 'r1']], ['retry-after' => '3'])
            ->json(201, ['runId' => 'run_1', 'status' => 'completed']);
        $run = $this->client()->run('x', ['a' => 1]);

        self::assertSame('run_1', $run->runId);
        self::assertCount(2, $this->http->requests);
        self::assertSame([3.0], $this->sleeps);
        $keys = array_map(static fn ($r) => json_decode((string) $r->getBody(), true)['idempotencyKey'], $this->http->requests);
        self::assertSame($keys[0], $keys[1], 'a retry reuses the idempotency key');
    }

    public function testRetryAfterFromBodyIsCappedAt30Seconds(): void
    {
        $this->http
            ->json(503, ['error' => ['code' => 'catalog_loading', 'message' => 'warming up', 'requestId' => 'r'], 'retryAfterSeconds' => 120])
            ->json(200, ['revision' => '1']);
        $this->client()->catalogOverview();
        self::assertSame([30.0], $this->sleeps);
    }

    public function testRetryableErrorsGiveUpAfterMaxRetriesWithBackoff(): void
    {
        $body = ['error' => ['code' => 'storage_busy', 'message' => 'busy', 'requestId' => 'r']];
        $this->http->json(503, $body)->json(503, $body)->json(503, $body);
        $e = $this->catch(fn () => $this->client()->balance());

        self::assertSame('storage_busy', $e->errorCode);
        self::assertTrue($e->retryable);
        self::assertCount(3, $this->http->requests);
        self::assertSame([0.5, 1.0], $this->sleeps);
    }

    public function testBillingUnavailableIsNotRetried(): void
    {
        $this->http->json(503, ['error' => ['code' => 'billing_unavailable', 'message' => 'down', 'requestId' => 'r']]);
        $e = $this->catch(fn () => $this->client()->balance());

        self::assertFalse($e->retryable);
        self::assertCount(1, $this->http->requests);
    }

    public function testInternalErrorIsRetryableButNotAutoRetried(): void
    {
        $this->http->json(500, ['error' => ['code' => 'internal_error', 'message' => 'oops', 'requestId' => 'r']]);
        $e = $this->catch(fn () => $this->client()->balance());

        self::assertTrue($e->retryable);
        self::assertCount(1, $this->http->requests);
    }

    public function testMaxRetriesZeroTurnsRetriesOff(): void
    {
        $this->http->json(429, ['error' => ['code' => 'run_rate_limited', 'message' => 'm', 'requestId' => 'r']], ['retry-after' => '1']);
        $e = $this->catch(fn () => $this->client(maxRetries: 0)->balance());

        self::assertSame(429, $e->status);
        self::assertSame(1.0, $e->retryAfterSeconds);
        self::assertCount(1, $this->http->requests);
    }

    public function testNetworkFailureBecomesLoootErrorAndIsRetried(): void
    {
        $req = new Request('GET', 'https://api.looot.ai/v1/balance');
        $this->http
            ->queue(new ConnectException('Could not resolve host: api.looot.ai', $req))
            ->json(200, ['available' => 1]);
        self::assertSame(1.0, $this->client()->balance()->available);
        self::assertSame([0.5], $this->sleeps);
    }

    public function testTimeoutHasItsOwnCode(): void
    {
        $req = new Request('GET', 'https://api.looot.ai/v1/balance');
        $this->http->queue(new ConnectException('cURL error 28: Operation timed out after 75000 milliseconds', $req));
        $e = $this->catch(fn () => $this->client(maxRetries: 0)->balance());

        self::assertSame(0, $e->status);
        self::assertSame('timeout', $e->errorCode);
        self::assertTrue($e->retryable);
        self::assertNotNull($e->retryHint);
    }

    public function testNetworkErrorCode(): void
    {
        $req = new Request('GET', 'https://api.looot.ai/v1/balance');
        $this->http->queue(new ConnectException('Connection refused', $req));
        $e = $this->catch(fn () => $this->client(maxRetries: 0)->balance());
        self::assertSame('network_error', $e->errorCode);
    }

    public function testTokenFromLoootTokenEnvTrimmed(): void
    {
        putenv('LOOOT_TOKEN=  env-token-value  ');
        $this->http->json(200, []);
        (new Looot(httpClient: $this->http))->balance();
        self::assertSame('Bearer env-token-value', $this->http->last()->getHeaderLine('Authorization'));
    }

    public function testTokenFromLoootApiKeyEnvWhenLoootTokenUnset(): void
    {
        putenv('LOOOT_API_KEY=api-key-value');
        $this->http->json(200, []);
        (new Looot(httpClient: $this->http))->balance();
        self::assertSame('Bearer api-key-value', $this->http->last()->getHeaderLine('Authorization'));
    }

    public function testConstructorTokenBeatsEnv(): void
    {
        putenv('LOOOT_TOKEN=env-token-value');
        $this->http->json(200, []);
        (new Looot('ctor-token-value', httpClient: $this->http))->balance();
        self::assertSame('Bearer ctor-token-value', $this->http->last()->getHeaderLine('Authorization'));
    }

    public function testExplicitEmptyTokenDoesNotFallBackToEnv(): void
    {
        putenv('LOOOT_TOKEN=env-token-value');
        $e = $this->catch(fn () => (new Looot('', httpClient: $this->http))->inspect('x'));
        self::assertSame('missing_token', $e->errorCode);
        self::assertSame('GET /v1/operations/x needs a token: set LOOOT_TOKEN or pass token', $e->getMessage());
        self::assertCount(0, $this->http->requests);
    }

    public function testCloneKeepsTheTokenAfterTheOriginalIsGone(): void
    {
        $this->http->json(200, []);
        $client = $this->client();
        $copy = clone $client;
        unset($client);
        $copy->balance();
        self::assertSame('Bearer ' . self::TOKEN, $this->http->last()->getHeaderLine('Authorization'));
        self::assertStringNotContainsString(self::TOKEN, print_r($copy, true));
    }

    public function testFreeRoutesNeverSendTheToken(): void
    {
        $this->http->json(200, [])->json(200, [])->json(200, [])->json(200, []);
        $client = $this->client();
        $client->catalogOverview();
        $client->publicCatalog();
        $client->publicCatalogItem('x');
        $client->comparePublicCatalog(['a', 'b']);
        foreach ($this->http->requests as $req) {
            self::assertFalse($req->hasHeader('Authorization'), (string) $req->getUri());
        }
    }

    public function testTokenNeverAppearsInDumpsOrErrors(): void
    {
        $secret = 'super-secret-token-123';
        $this->http->json(401, ['error' => ['code' => 'unauthorized', 'message' => 'bad token', 'requestId' => 'r']]);
        $client = new Looot($secret, httpClient: $this->http);
        $e = $this->catch(fn () => $client->balance());

        self::assertStringNotContainsString($secret, print_r($client, true));
        // A fresh client: the mock HTTP client above keeps the sent requests, Authorization included.
        $fresh = new Looot($secret, httpClient: new MockHttpClient());
        self::assertStringNotContainsString($secret, var_export($fresh, true));
        self::assertStringNotContainsString($secret, print_r((array) $fresh, true));
        self::assertStringNotContainsString($secret, (string) $e);
        self::assertStringNotContainsString($secret, print_r($e, true));
        self::assertSame('unauthorized', $e->errorCode);
    }

    public function testAgentLongerThan64CharactersIsRefused(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        new Looot('t', agent: str_repeat('a', 65), httpClient: $this->http);
    }
}
