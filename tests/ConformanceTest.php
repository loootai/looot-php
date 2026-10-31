<?php

declare(strict_types=1);

namespace Looot\Tests;

use Looot\LoootError;
use Looot\Model\Run;
use Looot\Prefer;

/** The eight conformance tests every looot SDK ships (contract section 12). */
final class ConformanceTest extends TestCase
{
    public function test1CatalogOverviewSendsTopicAndNoAuthorization(): void
    {
        $this->http->json(200, ['revision' => '1', 'topic' => 'email', 'matchCount' => 1, 'jobs' => [['id' => 'people.email.find', 'cheapestPerCall' => 0.003598]]]);
        $overview = $this->client()->catalogOverview(topic: 'email');

        self::assertSame('/v1/catalog/overview', $this->path());
        self::assertSame(['topic' => 'email'], $this->http->lastQuery());
        self::assertFalse($this->http->last()->hasHeader('Authorization'));
        self::assertSame('people.email.find', $overview->jobs[0]->id);
        self::assertSame(0.003598, $overview->jobs[0]->cheapestPerCall);
    }

    public function test2SearchSendsBearerMapsParamsAndDropsUnset(): void
    {
        $this->http->json(200, ['query' => 'verify an email', 'total' => 0, 'endpoints' => [], 'nextOffset' => null]);
        $this->client()->search('verify an email', prefer: Prefer::Cheapest, maxPriceMicros: 5000, keyless: true);

        self::assertSame('Bearer ' . self::TOKEN, $this->http->last()->getHeaderLine('Authorization'));
        self::assertSame('/v1/catalog/search', $this->path());
        self::assertSame(
            ['q' => 'verify an email', 'keyless' => 'true', 'maxPriceMicros' => '5000', 'prefer' => 'cheapest'],
            $this->http->lastQuery(),
        );
        self::assertStringNotContainsString('limit', $this->http->last()->getUri()->getQuery());
    }

    public function test3TokenRouteWithNoTokenRaisesMissingTokenAndSendsNothing(): void
    {
        try {
            $this->client(token: '')->balance();
            self::fail('expected LoootError');
        } catch (LoootError $e) {
            self::assertSame(401, $e->status);
            self::assertSame('missing_token', $e->errorCode);
            self::assertSame('GET /v1/balance needs a token: set LOOOT_TOKEN or pass token', $e->getMessage());
        }
        self::assertCount(0, $this->http->requests);
    }

    public function test4RunJobPostsJobIdWaitInQueryAndMergesPreferIntoFallback(): void
    {
        $this->http->json(201, ['runId' => 'run_1', 'status' => 'completed', 'outcome' => 'hit']);
        $run = $this->client()->runJob('people.email.verify', ['email' => 'jane.doe@example.com'], prefer: 'cheapest', fallback: ['maxAttempts' => 3], wait: 20);

        self::assertSame('POST', $this->http->last()->getMethod());
        self::assertSame('/v1/runs', $this->path());
        self::assertSame(['wait' => '20'], $this->http->lastQuery());
        $body = $this->http->lastBody();
        self::assertSame('job:people.email.verify', $body['endpointId']);
        self::assertSame(['maxAttempts' => 3, 'prefer' => 'cheapest'], $body['fallback']);
        self::assertArrayNotHasKey('wait', $body);
        self::assertSame('run_1', $run->runId);
    }

    public function test5RunKeepsExplicitFallbackAndGeneratesSdkKey(): void
    {
        $this->http->json(201, ['runId' => 'run_2', 'status' => 'queued']);
        $this->client()->run('icypeas-email-verify', ['email' => 'jane.doe@example.com'], fallback: ['maxAttempts' => 2, 'maxCostUsd' => 0.05]);

        $body = $this->http->lastBody();
        self::assertSame(['maxAttempts' => 2, 'maxCostUsd' => 0.05], $body['fallback']);
        self::assertMatchesRegularExpression('/^sdk-[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/', $body['idempotencyKey']);
        self::assertSame('application/json', $this->http->last()->getHeaderLine('Content-Type'));
    }

    public function test6A402BecomesLoootErrorWithCodeAndRequestId(): void
    {
        $this->http->json(402, [
            'error' => ['code' => 'insufficient_balance', 'message' => 'Not enough credit.', 'requestId' => 'req_1'],
            'topUp' => ['checkoutUrl' => 'https://checkout.example.com/s', 'dashboardUrl' => 'https://looot.ai/usage?top_up=1'],
        ]);
        try {
            $this->client()->runJob('people.email.find', ['domain' => 'example.com']);
            self::fail('expected LoootError');
        } catch (LoootError $e) {
            self::assertSame(402, $e->status);
            self::assertSame('insufficient_balance', $e->errorCode);
            self::assertSame('req_1', $e->requestId);
            self::assertFalse($e->retryable);
            self::assertSame('https://checkout.example.com/s', $e->topUp?->checkoutUrl);
            self::assertSame('https://looot.ai/usage?top_up=1', $e->topUp?->dashboardUrl);
            self::assertNotNull($e->retryHint);
        }
        self::assertCount(1, $this->http->requests, 'a 402 is never retried');
    }

    public function test7A201FailedRunComesBackAsARun(): void
    {
        $this->http->json(201, [
            'runId' => 'run_3',
            'status' => 'failed',
            'error' => ['code' => 'validation_error', 'message' => 'unknown job', 'retryable' => false, 'retryHint' => 'Pick a job from catalogOverview.'],
            'result' => ['code' => 'unknown_job'],
            'actualCost' => 0,
        ]);
        $run = $this->client()->runJob('nope.job', ['x' => 1]);

        self::assertInstanceOf(Run::class, $run);
        self::assertSame('failed', $run->status);
        self::assertTrue($run->isFailed());
        self::assertFalse($run->isSuccess());
        self::assertSame('validation_error', $run->error?->code);
        self::assertSame('Pick a job from catalogOverview.', $run->error?->retryHint);
        self::assertSame(0.0, $run->actualCost);
    }

    public function test8PathSegmentsAreEncoded(): void
    {
        $this->http->json(200, ['runId' => 'a/b', 'status' => 'completed']);
        $this->client()->getRun('a/b');
        self::assertSame('/v1/runs/a%2Fb', $this->path());

        $this->http->json(200, ['endpoint' => ['id' => 'x']]);
        $this->client()->inspect('job:people.email.find');
        self::assertSame('/v1/operations/job%3Apeople.email.find', $this->path());
    }
}
