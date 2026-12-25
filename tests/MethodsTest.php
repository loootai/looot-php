<?php

declare(strict_types=1);

namespace Looot\Tests;

use Looot\FallbackOptions;
use Looot\Looot;
use Looot\Prefer;
use Looot\RunStatus;

/** Every client method: route, verb, query, body, auth and the typed answer. */
final class MethodsTest extends TestCase
{
    public function testPublicCatalogSendsFiltersWithoutAuth(): void
    {
        $this->http->json(200, [
            'items' => [[
                'catalogItemId' => 'anysite-api-emails-verify',
                'providerId' => 'anysite',
                'capabilities' => ['people_email_verify'],
                'parameters' => [],
                'price' => ['state' => 'known', 'amountMicros' => 143880, 'currency' => 'USD', 'unit' => 'call'],
            ]],
            'nextCursor' => 'c2',
        ]);
        $page = $this->client()->publicCatalog(capability: 'people_email_verify', limit: 1, text: 'verify', operationId: 'op1');

        self::assertSame('/v1/public-catalog', $this->path());
        self::assertSame(['text' => 'verify', 'capability' => 'people_email_verify', 'operationId' => 'op1', 'limit' => '1'], $this->http->lastQuery());
        self::assertFalse($this->http->last()->hasHeader('Authorization'));
        self::assertSame('c2', $page->nextCursor);
        self::assertSame(143880, $page->items[0]->price?->amountMicros);
        self::assertTrue($page->items[0]->price?->isKnown());
    }

    public function testPublicCatalogItemIsFreeAndEncoded(): void
    {
        $this->http->json(200, ['catalogItemId' => 'icypeas-email-verify', 'providerId' => 'icypeas', 'price' => ['state' => 'unknown', 'reason' => 'no data']]);
        $item = $this->client(token: '')->publicCatalogItem('icypeas-email-verify');

        self::assertSame('/v1/public-catalog/icypeas-email-verify', $this->path());
        self::assertSame('icypeas', $item->providerId);
        self::assertFalse($item->price?->isKnown());
    }

    public function testComparePublicCatalogPostsIdsWithoutAuth(): void
    {
        $this->http->json(200, ['items' => [['catalogItemId' => 'a'], ['catalogItemId' => 'b']], 'priceComparison' => ['state' => 'comparable']]);
        $result = $this->client()->comparePublicCatalog(['a', 'b']);

        self::assertSame('POST', $this->http->last()->getMethod());
        self::assertSame('/v1/public-catalog/compare', $this->path());
        self::assertSame(['catalogItemIds' => ['a', 'b']], $this->http->lastBody());
        self::assertFalse($this->http->last()->hasHeader('Authorization'));
        self::assertCount(2, $result->items);
        self::assertSame('comparable', $result->priceComparison['state'] ?? null);
    }

    public function testSearchReturnsTypedRows(): void
    {
        $this->http->json(200, [
            'query' => 'verify an email',
            'total' => 7,
            'nextOffset' => 5,
            'endpoints' => [['endpointId' => 'icypeas-email-verify', 'capability' => 'people.email.verify', 'estimatedPrice' => 0.0019, 'priceBasis' => 'perCall', 'access' => 'runs_now', 'works' => ['rate' => 0.98]]],
            'newField' => 'kept',
        ]);
        $result = $this->client()->search('verify an email', limit: 5, offset: 0, verified: false);

        self::assertSame(['q' => 'verify an email', 'limit' => '5', 'offset' => '0', 'verified' => 'false'], $this->http->lastQuery());
        self::assertSame(7, $result->total);
        self::assertSame(5, $result->nextOffset);
        self::assertSame('icypeas-email-verify', $result->endpoints[0]->endpointId);
        self::assertSame(0.0019, $result->endpoints[0]->estimatedPrice);
        self::assertSame('kept', $result['newField'], 'unknown keys stay reachable');
    }

    public function testInspect(): void
    {
        $this->http->json(200, [
            'endpoint' => ['id' => 'parity-tomba-companies-enrich', 'price' => ['estimateFormula' => '$0.0089 / call'], 'effectClassification' => 'read'],
            'inputSchema' => ['type' => 'object', 'properties' => ['domain' => ['type' => 'string']]],
        ]);
        $op = $this->client()->inspect('parity-tomba-companies-enrich');

        self::assertSame('GET', $this->http->last()->getMethod());
        self::assertSame('/v1/operations/parity-tomba-companies-enrich', $this->path());
        self::assertSame('parity-tomba-companies-enrich', $op->endpointId());
        self::assertFalse($op->isEffectful());
        self::assertSame('object', $op->inputSchema['type'] ?? null);
    }

    public function testRunWithOwnKeyWaitTrueOutputAndFallbackTrue(): void
    {
        $this->http->json(201, ['runId' => 'run_000028', 'status' => 'completed', 'result' => ['raw' => '...'], 'actualCost' => 0.0019, 'error' => null, 'pricing' => ['finalChargeMicros' => 1900]]);
        $run = $this->client()->run('icypeas-email-verify', ['email' => 'jane.doe@example.com'], idempotencyKey: 'verify-jane-doe-1', wait: true, fallback: true, output: ['fields' => ['email']]);

        self::assertSame(['wait' => 'true'], $this->http->lastQuery());
        self::assertSame([
            'endpointId' => 'icypeas-email-verify',
            'input' => ['email' => 'jane.doe@example.com'],
            'idempotencyKey' => 'verify-jane-doe-1',
            'fallback' => true,
            'output' => ['fields' => ['email']],
        ], $this->http->lastBody());
        self::assertTrue($run->isSuccess());
        self::assertTrue($run->isTerminal());
        self::assertSame(1900, $run->finalChargeMicros());
        self::assertNull($run->error);
    }

    public function testRunWithoutWaitSendsNoQueryAndEncodesEmptyInputAsObject(): void
    {
        $this->http->json(201, ['runId' => 'run_5', 'status' => 'queued', 'estimatedCost' => 0.0019, 'reservationId' => 'res_1']);
        $run = $this->client()->run('some-endpoint', []);

        self::assertSame('', $this->http->last()->getUri()->getQuery());
        self::assertStringContainsString('"input":{}', (string) $this->http->last()->getBody());
        self::assertArrayNotHasKey('fallback', $this->http->lastBody());
        self::assertSame('queued', $run->status);
        self::assertSame(RunStatus::Queued, $run->statusEnum());
        self::assertFalse($run->isTerminal());
        self::assertSame('res_1', $run->reservationId);
    }

    public function testRunAcceptsFallbackOptions(): void
    {
        $this->http->json(201, ['runId' => 'run_6', 'status' => 'queued']);
        $this->client()->run('x', ['a' => 1], fallback: new FallbackOptions(maxAttempts: 2, maxCostUsd: 0.05, prefer: Prefer::Reliable, exclude: ['hunter'], stopAtFirstMiss: true));

        self::assertSame(['maxAttempts' => 2, 'maxCostUsd' => 0.05, 'prefer' => 'reliable', 'exclude' => ['hunter'], 'stopAtFirstMiss' => true], $this->http->lastBody()['fallback']);
    }

    public function testRunJobWithoutPreferOrFallbackSendsNoFallback(): void
    {
        $this->http->json(201, ['runId' => 'r', 'status' => 'queued']);
        $this->client()->runJob('people.email.find', ['first_name' => 'Jane', 'last_name' => 'Doe', 'domain' => 'example.com'], idempotencyKey: 'lead-4821-email');

        $body = $this->http->lastBody();
        self::assertArrayNotHasKey('fallback', $body);
        self::assertSame('lead-4821-email', $body['idempotencyKey']);
    }

    public function testRunJobPreferWithFallbackTrueSendsPreferObject(): void
    {
        $this->http->json(201, ['runId' => 'r', 'status' => 'queued']);
        $this->client()->runJob('people.email.verify', ['email' => 'jane.doe@example.com'], prefer: Prefer::Cheapest, fallback: true);
        self::assertSame(['prefer' => 'cheapest'], $this->http->lastBody()['fallback']);
    }

    public function testRunJobPreferWithFallbackFalseKeepsFallbackOff(): void
    {
        $this->http->json(201, ['runId' => 'r', 'status' => 'queued']);
        $this->client()->runJob('people.email.verify', ['email' => 'jane.doe@example.com'], prefer: Prefer::Cheapest, fallback: false);
        self::assertSame(['enabled' => false, 'prefer' => 'cheapest'], $this->http->lastBody()['fallback']);
    }

    public function testRunJobMergesPreferIntoFallbackOptionsAndPassesOutput(): void
    {
        $this->http->json(201, [
            'runId' => 'run_1',
            'status' => 'completed',
            'outcome' => 'hit',
            'requestedJob' => ['id' => 'job:people.email.verify', 'pickedEndpointId' => 'icypeas-email-verify'],
            'route' => ['servedBy' => 'icypeas-email-verify', 'outcome' => 'hit', 'chargedUsd' => 0.0019, 'capped' => false, 'attempts' => [['n' => 1, 'ms' => 380]], 'skipped' => []],
        ]);
        $run = $this->client()->runJob('people.email.verify', ['email' => 'jane.doe@example.com'], prefer: 'fastest', fallback: new FallbackOptions(maxAttempts: 4, prefer: 'cheapest'), output: ['mode' => 'x']);

        $body = $this->http->lastBody();
        self::assertSame(['maxAttempts' => 4, 'prefer' => 'fastest'], $body['fallback']);
        self::assertSame(['mode' => 'x'], $body['output']);
        self::assertSame('icypeas-email-verify', $run->route?->servedBy);
        self::assertSame(0.0019, $run->route?->chargedUsd);
        self::assertSame(380, $run->route?->attempts[0]['ms']);
        self::assertSame('hit', $run->outcomeEnum()?->value);
    }

    public function testGetRunWithFieldsAndMaxItems(): void
    {
        $this->http->json(200, ['runId' => 'run_1', 'status' => 'completed', 'trimmed' => true]);
        $run = $this->client()->getRun('run_1', fields: ['email', 'company.name'], maxItems: 10);

        self::assertSame('/v1/runs/run_1', $this->path());
        self::assertSame(['fields' => 'email,company.name', 'max_items' => '10'], $this->http->lastQuery());
        self::assertTrue($run['trimmed']);
    }

    public function testListRuns(): void
    {
        $this->http->json(200, [
            'nextCursor' => 'run_9',
            'runs' => [['runId' => 'run_06', 'endpointId' => 'linkup-search', 'status' => 'completed', 'actualCost' => 0.005, 'error' => null]],
        ]);
        $list = $this->client()->listRuns(status: RunStatus::Completed, capability: 'web.search', limit: 5, includeResult: false);

        self::assertSame('/v1/runs', $this->path());
        self::assertSame(['status' => 'completed', 'capability' => 'web.search', 'limit' => '5', 'includeResult' => 'false'], $this->http->lastQuery());
        self::assertSame('run_9', $list->nextCursor);
        self::assertSame(0.005, $list->runs[0]->actualCost);
        self::assertNull($list->runs[0]->error);
    }

    public function testCancelRunPostsWithNoBody(): void
    {
        $this->http->json(200, ['runId' => 'run_1', 'status' => 'stopped']);
        $run = $this->client()->cancelRun('run_1');

        self::assertSame('POST', $this->http->last()->getMethod());
        self::assertSame('/v1/runs/run_1/cancel', $this->path());
        self::assertSame('', (string) $this->http->last()->getBody());
        self::assertFalse($this->http->last()->hasHeader('Content-Type'));
        self::assertSame('stopped', $run->status);
    }

    public function testRunAttempts(): void
    {
        $this->http->json(200, ['attempts' => [['providerId' => 'hunter', 'status' => 'succeeded', 'costMicros' => 12250]]]);
        $attempts = $this->client()->runAttempts('run_1');

        self::assertSame('/v1/runs/run_1/attempts', $this->path());
        self::assertSame(12250, $attempts->attempts[0]['costMicros']);
    }

    public function testBalanceAndTopUpLink(): void
    {
        $this->http->json(200, [
            'workspaceId' => 'ws_1',
            'currency' => 'USD',
            'available' => 94.628918,
            'reserved' => 0,
            'topUpLink' => ['minimumUsd' => 5, 'suggestedUsd' => 5, 'checkoutUrl' => null, 'dashboardUrl' => 'https://looot.ai/usage?top_up=1', 'reason' => 'balance_sufficient'],
        ]);
        $balance = $this->client()->balance();

        self::assertSame('/v1/balance', $this->path());
        self::assertSame(94.628918, $balance->available);
        self::assertSame(0.0, $balance->reserved);
        self::assertTrue($balance->covers(0.05));
        self::assertFalse($balance->covers(100.0));
        self::assertSame(5.0, $balance->topUpLink?->minimumUsd);
        self::assertNull($balance->topUpLink?->checkoutUrl);
        self::assertSame('https://looot.ai/usage?top_up=1', $balance->topUpLink?->url());
    }

    public function testDiscover(): void
    {
        $this->http->json(200, ['candidates' => [['endpointId' => 'parity-tomba-companies-enrich', 'access' => 'runs_now']], 'meta' => ['mode' => 'auto']]);
        $result = $this->client()->discover('enrich a company from its domain', mode: 'auto', prefer: Prefer::Balanced, maxPrice: 0.05, extra: ['allowedProviders' => ['tomba', 'hunter']]);

        self::assertSame('/v1/discover', $this->path());
        self::assertSame('query=enrich%20a%20company%20from%20its%20domain&mode=auto&prefer=balanced&maxPrice=0.05&allowedProviders=tomba&allowedProviders=hunter', $this->http->last()->getUri()->getQuery());
        self::assertSame('parity-tomba-companies-enrich', $result->candidates[0]->endpointId);
        self::assertSame('auto', $result->meta['mode'] ?? null);
    }

    public function testCatalogEndpoints(): void
    {
        $this->http->json(200, ['endpoints' => [['endpointId' => 'a']], 'nextCursor' => null, 'facets' => ['providers' => []]]);
        $page = $this->client()->catalogEndpoints(capability: 'company.enrich', limit: 20, facets: true);

        self::assertSame('/v1/catalog/endpoints', $this->path());
        self::assertSame(['capability' => 'company.enrich', 'limit' => '20', 'facets' => 'true'], $this->http->lastQuery());
        self::assertNull($page->nextCursor);
        self::assertSame('a', $page->endpoints[0]->endpointId);
        self::assertSame([], $page->facets['providers'] ?? null);
    }

    public function testWhoamiTopUpsAndLedger(): void
    {
        $this->http
            ->json(200, ['workspaceId' => 'ws_1', 'membershipId' => 'm_1', 'role' => 'owner'])
            ->json(200, ['topUps' => [['amountMicros' => 20000000, 'status' => 'succeeded']]])
            ->json(200, ['entries' => [['entryId' => 'e1']], 'nextCursor' => 'e1']);
        $client = $this->client();

        self::assertSame('owner', $client->whoami()->role);
        self::assertSame('/v1/whoami', $this->path());
        self::assertSame(20000000, $client->listTopUps()->topUps[0]['amountMicros']);
        self::assertSame('/v1/top-ups', $this->path());
        $ledger = $client->ledger(limit: 10, cursor: 'e0');
        self::assertSame('/v1/ledger', $this->path());
        self::assertSame(['limit' => '10', 'cursor' => 'e0'], $this->http->lastQuery());
        self::assertSame('e1', $ledger->nextCursor);
        self::assertCount(1, $ledger->entries);
    }

    public function testCapabilityRequest(): void
    {
        $this->http->json(201, ['requestId' => 'cr_1', 'title' => 'TikTok comments', 'status' => 'open']);
        $req = $this->client()->capabilityRequest('TikTok comments', 'Comments on a TikTok video', desiredInputs: ['videoUrl']);

        self::assertSame('POST', $this->http->last()->getMethod());
        self::assertSame('/v1/capability-requests', $this->path());
        $body = $this->http->lastBody();
        self::assertSame('TikTok comments', $body['title']);
        self::assertSame(['videoUrl'], $body['desiredInputs']);
        self::assertArrayNotHasKey('desiredOutputs', $body);
        self::assertStringStartsWith('sdk-', $body['idempotencyKey']);
        self::assertSame('cr_1', $req->requestId);
    }

    public function testDownloadMediaReturnsBytesWithAuth(): void
    {
        $this->http->queue(new \GuzzleHttp\Psr7\Response(200, ['Content-Type' => 'image/png'], "\x89PNG"));
        $media = $this->client()->downloadMedia('/v1/runs/run_1/media');

        self::assertSame('/v1/runs/run_1/media', $this->path());
        self::assertSame('Bearer ' . self::TOKEN, $this->http->last()->getHeaderLine('Authorization'));
        self::assertSame("\x89PNG", $media->body);
        self::assertSame('image/png', $media->contentType);
    }

    public function testDownloadMediaRefusesAnotherHost(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->client()->downloadMedia('//evil.example.com/x');
    }

    public function testWaitForRunPollsUntilTerminalWithBackoff(): void
    {
        $this->http
            ->json(200, ['runId' => 'r', 'status' => 'queued'])
            ->json(200, ['runId' => 'r', 'status' => 'running'])
            ->json(200, ['runId' => 'r', 'status' => 'pending_provider'])
            ->json(200, ['runId' => 'r', 'status' => 'completed']);
        $run = $this->client()->waitForRun('r');

        self::assertSame('completed', $run->status);
        self::assertSame([1.0, 2.0, 4.0], $this->sleeps);
    }

    public function testWaitForRunReturnsLastRunAtTimeout(): void
    {
        $this->http->json(200, ['status' => 'running'])->json(200, ['status' => 'running']);
        $run = $this->client()->waitForRun('r', timeoutSeconds: 0.5);

        self::assertSame('running', $run->status);
        self::assertSame([0.5], $this->sleeps);
    }

    public function testIterRunsFollowsCursorUntilNull(): void
    {
        $this->http
            ->json(200, ['runs' => [['runId' => 'a'], ['runId' => 'b']], 'nextCursor' => 'b'])
            ->json(200, ['runs' => [['runId' => 'c']], 'nextCursor' => null]);
        $ids = array_map(static fn ($r) => $r->runId, iterator_to_array($this->client()->iterRuns(pageSize: 2), false));

        self::assertSame(['a', 'b', 'c'], $ids);
        self::assertSame(['limit' => '2', 'cursor' => 'b'], $this->http->lastQuery());
    }

    public function testIterPublicCatalogAndIterSearch(): void
    {
        $this->http
            ->json(200, ['items' => [['catalogItemId' => 'x']], 'nextCursor' => 'n'])
            ->json(200, ['items' => [['catalogItemId' => 'y']], 'nextCursor' => null])
            ->json(200, ['endpoints' => [['endpointId' => 'e1']], 'nextOffset' => 1])
            ->json(200, ['endpoints' => [['endpointId' => 'e2']], 'nextOffset' => null]);
        $client = $this->client();

        $items = array_map(static fn ($i) => $i->catalogItemId, iterator_to_array($client->iterPublicCatalog(capability: 'people_email_verify'), false));
        self::assertSame(['x', 'y'], $items);
        $rows = array_map(static fn ($r) => $r->endpointId, iterator_to_array($client->iterSearch('email', pageSize: 1), false));
        self::assertSame(['e1', 'e2'], $rows);
        self::assertSame(['q' => 'email', 'limit' => '1', 'offset' => '1'], $this->http->lastQuery());
    }

    public function testHeadersOnEveryRequest(): void
    {
        $this->http->json(200, [])->json(200, []);
        $client = $this->client(agent: 'Claude Code');
        $client->balance();

        $req = $this->http->last();
        self::assertSame('application/json', $req->getHeaderLine('Accept'));
        self::assertSame('looot-php/' . Looot::VERSION . ' php/' . PHP_VERSION, $req->getHeaderLine('User-Agent'));
        self::assertSame('Claude Code', $req->getHeaderLine('X-Looot-Agent'));
        self::assertFalse($req->hasHeader('Content-Type'), 'never Content-Type on a GET');

        $this->client()->catalogOverview();
        self::assertFalse($this->http->last()->hasHeader('X-Looot-Agent'), 'no agent header unless the caller sets one');
    }

    public function testBaseUrlOverrideStripsTrailingSlashes(): void
    {
        $this->http->json(200, []);
        $this->client(baseUrl: 'http://localhost:8787///')->catalogOverview();
        self::assertSame('http://localhost:8787/v1/catalog/overview', (string) $this->http->last()->getUri());
    }

    public function testDefaults(): void
    {
        self::assertSame('https://api.looot.ai', Looot::DEFAULT_BASE_URL);
        self::assertSame(75.0, Looot::DEFAULT_TIMEOUT_SECONDS);
        self::assertMatchesRegularExpression('/^\d+\.\d+\.\d+$/', Looot::VERSION);
        self::assertNotSame(Looot::newIdempotencyKey(), Looot::newIdempotencyKey());
    }
}
