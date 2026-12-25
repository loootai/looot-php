<?php

declare(strict_types=1);

namespace Looot;

use GuzzleHttp\Client as GuzzleClient;
use GuzzleHttp\Psr7\HttpFactory;
use Looot\Model\Balance;
use Looot\Model\CapabilityRequest;
use Looot\Model\CatalogOverview;
use Looot\Model\CompareResult;
use Looot\Model\DiscoverResult;
use Looot\Model\EndpointPage;
use Looot\Model\LedgerPage;
use Looot\Model\MediaDownload;
use Looot\Model\Operation;
use Looot\Model\PublicCatalogItem;
use Looot\Model\PublicCatalogPage;
use Looot\Model\Run;
use Looot\Model\RunAttempts;
use Looot\Model\RunList;
use Looot\Model\RunSummary;
use Looot\Model\SearchResult;
use Looot\Model\SearchRow;
use Looot\Model\TopUpList;
use Looot\Model\Whoami;
use Psr\Http\Client\ClientExceptionInterface;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestFactoryInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\StreamFactoryInterface;

/**
 * Client for the looot REST API.
 *
 * Browsing the catalog overview and the public catalog needs no token. Everything else needs an
 * agent token or API key: pass $token, or set LOOOT_TOKEN (LOOOT_API_KEY is read as a second choice).
 * A failed run comes back as a Run; only non-2xx answers, a missing token and transport failures throw LoootError.
 */
final class Looot
{
    public const VERSION = '0.1.0';
    public const DEFAULT_BASE_URL = 'https://api.looot.ai';
    public const DEFAULT_TIMEOUT_SECONDS = 75.0;
    public const DEFAULT_MAX_RETRIES = 2;

    private const MAX_RETRY_WAIT_SECONDS = 30.0;

    /** Tokens by $tokenKey, kept outside the object so var_export, serialize and dump() never see them. */
    private static ?\WeakMap $tokens = null;
    /** An empty object that only identifies the token. A clone shares it, so a clone keeps the token. */
    private readonly object $tokenKey;
    private readonly string $baseUrl;
    private readonly ClientInterface $http;
    private readonly RequestFactoryInterface $requestFactory;
    private readonly StreamFactoryInterface $streamFactory;
    /** @var callable(float): void */
    private $sleep;

    /**
     * @param string|null $token Agent token or API key. Null reads LOOOT_TOKEN, then LOOOT_API_KEY. An explicit "" means no token.
     * @param string $baseUrl Override for a local or staging gateway.
     * @param float $timeout Per-request timeout in seconds for the default Guzzle client. 75 s covers a 60 s wait.
     * @param int $maxRetries Retries on 429, retryable 503 and transport failures, with the same idempotency key. 0 turns them off.
     * @param string|null $agent Your app or agent name, sent as X-Looot-Agent for usage analytics. At most 64 characters.
     * @param ClientInterface|null $httpClient Any PSR-18 client. Defaults to Guzzle with $timeout.
     * @param callable(float): void|null $sleep Called with seconds between retries and polls. For tests.
     */
    public function __construct(
        #[\SensitiveParameter] ?string $token = null,
        string $baseUrl = self::DEFAULT_BASE_URL,
        float $timeout = self::DEFAULT_TIMEOUT_SECONDS,
        private readonly int $maxRetries = self::DEFAULT_MAX_RETRIES,
        private readonly ?string $agent = null,
        ?ClientInterface $httpClient = null,
        ?RequestFactoryInterface $requestFactory = null,
        ?StreamFactoryInterface $streamFactory = null,
        ?callable $sleep = null,
    ) {
        if ($token === null) {
            $token = self::env('LOOOT_TOKEN') ?? self::env('LOOOT_API_KEY');
        }
        $token = $token === null ? null : trim($token);
        self::$tokens ??= new \WeakMap();
        $this->tokenKey = new \stdClass();
        self::$tokens[$this->tokenKey] = $token === '' ? null : $token;
        $this->baseUrl = rtrim($baseUrl, '/');
        if ($agent !== null && strlen($agent) > 64) {
            throw new \InvalidArgumentException('agent must be at most 64 characters.');
        }
        if ($maxRetries < 0) {
            throw new \InvalidArgumentException('maxRetries must be 0 or more.');
        }
        $this->http = $httpClient ?? new GuzzleClient(['timeout' => $timeout, 'connect_timeout' => min(10.0, $timeout)]);
        $factory = new HttpFactory();
        $this->requestFactory = $requestFactory ?? $factory;
        $this->streamFactory = $streamFactory ?? $factory;
        $this->sleep = $sleep ?? static function (float $seconds): void {
            usleep((int) round($seconds * 1_000_000));
        };
    }

    /** Keeps the token out of var_dump and print_r. */
    public function __debugInfo(): array
    {
        return ['baseUrl' => $this->baseUrl, 'hasToken' => $this->token() !== null, 'maxRetries' => $this->maxRetries, 'agent' => $this->agent];
    }

    /** The User-Agent this client sends: looot-php/<version> php/<version>. */
    public static function userAgent(): string
    {
        return 'looot-php/' . self::VERSION . ' php/' . PHP_VERSION;
    }

    // ---- free catalog, no token ----

    /**
     * GET /v1/catalog/overview. Free, no token. Categories, platforms and jobs with counts and cheapest prices.
     *
     * @param string|null $depth summary (default), platforms, jobs or full.
     * @param string|null $topic Matching jobs, at most 25.
     */
    public function catalogOverview(?string $depth = null, ?string $category = null, ?string $platform = null, ?string $topic = null): CatalogOverview
    {
        return CatalogOverview::from($this->request('GET', '/v1/catalog/overview', [
            'depth' => $depth, 'category' => $category, 'platform' => $platform, 'topic' => $topic,
        ], auth: false));
    }

    /**
     * GET /v1/public-catalog. Free, no token. Published items with parameters and price.
     *
     * @param string|null $capability Job id with dots turned into underscores: people_email_verify.
     * @param int|null $limit 1 to 100, default 25.
     */
    public function publicCatalog(
        ?string $q = null,
        ?string $capability = null,
        ?string $category = null,
        ?string $provider = null,
        ?string $operationId = null,
        ?int $limit = null,
        ?string $cursor = null,
        ?string $text = null,
    ): PublicCatalogPage {
        return PublicCatalogPage::from($this->request('GET', '/v1/public-catalog', [
            'q' => $q, 'text' => $text, 'capability' => $capability, 'category' => $category,
            'provider' => $provider, 'operationId' => $operationId, 'limit' => $limit, 'cursor' => $cursor,
        ], auth: false));
    }

    /** GET /v1/public-catalog/{catalogItemId}. Free, no token. */
    public function publicCatalogItem(string $catalogItemId): PublicCatalogItem
    {
        return PublicCatalogItem::from($this->request('GET', '/v1/public-catalog/' . self::segment($catalogItemId), auth: false));
    }

    /**
     * POST /v1/public-catalog/compare. Free, no token.
     *
     * @param list<string> $catalogItemIds 2 to 20 ids.
     */
    public function comparePublicCatalog(array $catalogItemIds): CompareResult
    {
        return CompareResult::from($this->request('POST', '/v1/public-catalog/compare', body: ['catalogItemIds' => array_values($catalogItemIds)], auth: false));
    }

    // ---- catalog, token ----

    /**
     * GET /v1/catalog/search. Free, needs catalog.read. Ranked search across every provider.
     *
     * @param string|null $capability Job id with dots: people.email.find.
     * @param int|null $limit 1 to 200.
     * @param int|null $maxPriceMicros Price cap in millionths of a dollar.
     */
    public function search(
        ?string $q = null,
        ?int $limit = null,
        ?int $offset = null,
        ?string $category = null,
        ?string $platform = null,
        ?string $provider = null,
        ?string $capability = null,
        ?bool $keyless = null,
        ?bool $verified = null,
        ?bool $mock = null,
        ?int $maxPriceMicros = null,
        Prefer|string|null $prefer = null,
    ): SearchResult {
        return SearchResult::from($this->request('GET', '/v1/catalog/search', [
            'q' => $q, 'limit' => $limit, 'offset' => $offset, 'category' => $category, 'platform' => $platform,
            'provider' => $provider, 'capability' => $capability, 'keyless' => $keyless, 'verified' => $verified,
            'mock' => $mock, 'maxPriceMicros' => $maxPriceMicros, 'prefer' => $prefer,
        ]));
    }

    /**
     * GET /v1/discover. Free, needs catalog.read. Up to 5 candidates for a plain-words ask.
     *
     * @param string|null $mode For example auto.
     * @param float|null $maxPrice USD.
     * @param array<string, mixed> $extra Other discover query fields (ranking, minimumScore, allowedProviders, ...).
     */
    public function discover(
        ?string $query = null,
        ?string $mode = null,
        ?string $capability = null,
        ?string $category = null,
        ?string $provider = null,
        Prefer|string|null $prefer = null,
        ?float $maxPrice = null,
        ?int $resultLimit = null,
        ?string $detail = null,
        ?bool $includeUnavailable = null,
        array $extra = [],
    ): DiscoverResult {
        return DiscoverResult::from($this->request('GET', '/v1/discover', [
            'query' => $query, 'mode' => $mode, 'capability' => $capability, 'category' => $category,
            'provider' => $provider, 'prefer' => $prefer, 'maxPrice' => $maxPrice, 'resultLimit' => $resultLimit,
            'detail' => $detail, 'includeUnavailable' => $includeUnavailable,
        ] + $extra));
    }

    /**
     * GET /v1/catalog/endpoints. Free, needs catalog.read. Cursor-paged listing; facets: true adds counts.
     *
     * @param int|null $limit 1 to 5000.
     */
    public function catalogEndpoints(
        ?string $capability = null,
        ?string $category = null,
        ?string $platform = null,
        ?string $provider = null,
        ?bool $keyless = null,
        ?bool $verified = null,
        ?bool $mock = null,
        ?int $maxPriceMicros = null,
        ?int $limit = null,
        ?string $cursor = null,
        ?bool $facets = null,
        ?bool $includeUnavailable = null,
    ): EndpointPage {
        return EndpointPage::from($this->request('GET', '/v1/catalog/endpoints', [
            'capability' => $capability, 'category' => $category, 'platform' => $platform, 'provider' => $provider,
            'keyless' => $keyless, 'verified' => $verified, 'mock' => $mock, 'maxPriceMicros' => $maxPriceMicros,
            'limit' => $limit, 'cursor' => $cursor, 'facets' => $facets, 'includeUnavailable' => $includeUnavailable,
        ]));
    }

    /** GET /v1/operations/{endpointId}. Free, needs a token. Takes an endpoint id, not job:<id>. */
    public function inspect(string $endpointId): Operation
    {
        return Operation::from($this->request('GET', '/v1/operations/' . self::segment($endpointId)));
    }

    // ---- runs ----

    /**
     * POST /v1/runs. Paid. Holds the estimated cost, runs, settles.
     *
     * A returned run is not success: read $run->status, $run->outcome and $run->error.
     *
     * @param array<string, mixed>|object $input Validated against the endpoint's own schema.
     * @param string|null $idempotencyKey Generated as sdk-<uuid> when null. Build your own from your record to retry safely.
     * @param int|bool|null $wait Seconds 0 to 60, or true for 20. Null returns at once as queued or running.
     * @param FallbackOptions|array<string, mixed>|bool|null $fallback true turns fallback on with the defaults.
     * @param array<string, mixed>|null $output Output selection pin.
     */
    public function run(
        string $endpointId,
        array|object $input,
        ?string $idempotencyKey = null,
        int|bool|null $wait = null,
        FallbackOptions|array|bool|null $fallback = null,
        ?array $output = null,
    ): Run {
        $body = [
            'endpointId' => $endpointId,
            'input' => self::asJsonObject($input),
            'idempotencyKey' => $idempotencyKey ?? self::newIdempotencyKey(),
        ];
        if ($fallback !== null) {
            $body['fallback'] = $fallback instanceof FallbackOptions ? self::asJsonObject($fallback->toArray()) : (is_array($fallback) ? self::asJsonObject($fallback) : $fallback);
        }
        if ($output !== null) {
            $body['output'] = self::asJsonObject($output);
        }
        return Run::from($this->request('POST', '/v1/runs', ['wait' => $wait], $body));
    }

    /**
     * POST /v1/runs with endpointId job:<job>. Paid. looot picks the provider.
     *
     * $prefer goes into fallback.prefer, which turns fallback on. Without $prefer and $fallback a job run does not fall back.
     * With fallback: false it stays off and $prefer only ranks the providers.
     *
     * @param string $job A job id from catalogOverview() or a search row's capability, for example people.email.find.
     * @param array<string, mixed>|object $input
     * @param FallbackOptions|array<string, mixed>|bool|null $fallback
     * @param int|bool|null $wait Seconds 0 to 60, or true for 20.
     * @param array<string, mixed>|null $output
     */
    public function runJob(
        string $job,
        array|object $input,
        Prefer|string|null $prefer = null,
        FallbackOptions|array|bool|null $fallback = null,
        int|bool|null $wait = null,
        ?string $idempotencyKey = null,
        ?array $output = null,
    ): Run {
        if ($prefer !== null) {
            $preferValue = $prefer instanceof Prefer ? $prefer->value : $prefer;
            $base = $fallback instanceof FallbackOptions ? $fallback->toArray() : (is_array($fallback) ? $fallback : ($fallback === false ? ['enabled' => false] : []));
            $fallback = $base;
            $fallback['prefer'] = $preferValue;
        }
        return $this->run('job:' . $job, $input, $idempotencyKey, $wait, $fallback, $output);
    }

    /**
     * GET /v1/runs/{runId}. Status, result, cost and error.
     *
     * @param list<string>|null $fields Dotted paths of result to keep.
     * @param int|null $maxItems Cap every list in the result, 1 to 10000. The charge does not change.
     */
    public function getRun(string $runId, ?array $fields = null, ?int $maxItems = null): Run
    {
        return Run::from($this->request('GET', '/v1/runs/' . self::segment($runId), [
            'fields' => $fields === null ? null : implode(',', $fields),
            'max_items' => $maxItems,
        ]));
    }

    /**
     * GET /v1/runs. Run history, newest first.
     *
     * @param RunStatus|string|null $status
     * @param string|null $capability Job id with dots.
     * @param int|null $limit 1 to 50, default 20.
     * @param bool|null $includeResult Full run records in place of summaries.
     */
    public function listRuns(
        RunStatus|string|null $status = null,
        ?string $capability = null,
        ?int $limit = null,
        ?string $cursor = null,
        ?bool $includeResult = null,
    ): RunList {
        return RunList::from($this->request('GET', '/v1/runs', [
            'status' => $status, 'capability' => $capability, 'limit' => $limit, 'cursor' => $cursor, 'includeResult' => $includeResult,
        ]));
    }

    /** POST /v1/runs/{runId}/cancel. Returns the run as it is now; a settled run comes back unchanged. */
    public function cancelRun(string $runId): Run
    {
        return Run::from($this->request('POST', '/v1/runs/' . self::segment($runId) . '/cancel'));
    }

    /** GET /v1/runs/{runId}/attempts. Every attempt with its receipt and cost. */
    public function runAttempts(string $runId): RunAttempts
    {
        return RunAttempts::from($this->request('GET', '/v1/runs/' . self::segment($runId) . '/attempts'));
    }

    /**
     * Polls getRun() until the run reaches a terminal status or $timeoutSeconds passes, waiting 1 s
     * and backing off to 5 s. Returns the last run seen; check $run->isTerminal().
     */
    public function waitForRun(string $runId, float $timeoutSeconds = 120.0, float $intervalSeconds = 1.0, float $maxIntervalSeconds = 5.0): Run
    {
        $waited = 0.0;
        $interval = $intervalSeconds;
        while (true) {
            $run = $this->getRun($runId);
            if ($run->isTerminal() || $waited >= $timeoutSeconds) {
                return $run;
            }
            $step = min($interval, $timeoutSeconds - $waited);
            ($this->sleep)($step);
            $waited += $step;
            $interval = min($interval * 2, $maxIntervalSeconds);
        }
    }

    /**
     * GET <downloadPath> for a run whose result.media.downloadPath is set. Needs a token.
     *
     * @param string $downloadPath A gateway path starting with /, from Run::mediaDownloadPath().
     */
    public function downloadMedia(string $downloadPath): MediaDownload
    {
        if (!str_starts_with($downloadPath, '/') || str_starts_with($downloadPath, '//')) {
            throw new \InvalidArgumentException('downloadPath must be a gateway path that starts with a single /.');
        }
        $response = $this->send('GET', $downloadPath, [], null, true, 'application/octet-stream, */*');
        return new MediaDownload((string) $response->getBody(), $response->getHeaderLine('content-type') ?: null);
    }

    // ---- account ----

    /** GET /v1/balance. Needs usage.read. Reading the balance never opens a payment session. */
    public function balance(): Balance
    {
        return Balance::from($this->request('GET', '/v1/balance'));
    }

    /** GET /v1/whoami. Needs organizations.read. */
    public function whoami(): Whoami
    {
        return Whoami::from($this->request('GET', '/v1/whoami'));
    }

    /** GET /v1/top-ups. Needs usage.read. To pay, show balance()->topUpLink->url(). */
    public function listTopUps(): TopUpList
    {
        return TopUpList::from($this->request('GET', '/v1/top-ups'));
    }

    /**
     * GET /v1/ledger. Needs usage.read. Newest first.
     *
     * @param int|null $limit 1 to 50, default 20.
     */
    public function ledger(?int $limit = null, ?string $cursor = null): LedgerPage
    {
        return LedgerPage::from($this->request('GET', '/v1/ledger', ['limit' => $limit, 'cursor' => $cursor]));
    }

    /**
     * POST /v1/capability-requests. Ask for a provider or job the catalog does not cover yet.
     *
     * @param list<string>|null $desiredInputs Fields the endpoint should take.
     * @param list<string>|null $desiredOutputs Fields it should return.
     * @param string|null $idempotencyKey Generated when null; pass a stable one so a retry is not a second ask.
     */
    public function capabilityRequest(
        string $title,
        string $description,
        ?array $desiredInputs = null,
        ?array $desiredOutputs = null,
        ?string $idempotencyKey = null,
    ): CapabilityRequest {
        $body = array_filter([
            'title' => $title,
            'description' => $description,
            'desiredInputs' => $desiredInputs,
            'desiredOutputs' => $desiredOutputs,
            'idempotencyKey' => $idempotencyKey ?? self::newIdempotencyKey(),
        ], static fn ($v) => $v !== null);
        return CapabilityRequest::from($this->request('POST', '/v1/capability-requests', body: $body));
    }

    // ---- iterators ----

    /**
     * Every run, newest first, following nextCursor until null.
     *
     * @return \Generator<int, RunSummary>
     */
    public function iterRuns(RunStatus|string|null $status = null, ?string $capability = null, ?int $pageSize = null): \Generator
    {
        $cursor = null;
        do {
            $page = $this->listRuns($status, $capability, $pageSize, $cursor);
            yield from $page->runs;
            $cursor = $page->nextCursor;
        } while ($cursor !== null);
    }

    /**
     * Every public catalog item matching the filters, following nextCursor until null.
     *
     * @return \Generator<int, PublicCatalogItem>
     */
    public function iterPublicCatalog(?string $q = null, ?string $capability = null, ?string $category = null, ?string $provider = null, ?int $pageSize = null): \Generator
    {
        $cursor = null;
        do {
            $page = $this->publicCatalog($q, $capability, $category, $provider, null, $pageSize, $cursor);
            yield from $page->items;
            $cursor = $page->nextCursor;
        } while ($cursor !== null);
    }

    /**
     * Every search row, following nextOffset until null.
     *
     * @return \Generator<int, SearchRow>
     */
    public function iterSearch(?string $q = null, ?string $capability = null, Prefer|string|null $prefer = null, ?int $pageSize = null): \Generator
    {
        $offset = null;
        do {
            $page = $this->search($q, $pageSize, $offset, capability: $capability, prefer: $prefer);
            yield from $page->endpoints;
            $offset = $page->endpoints === [] ? null : $page->nextOffset;
        } while ($offset !== null);
    }

    // ---- transport ----

    /** A new idempotency key: sdk- followed by a UUID v4. */
    public static function newIdempotencyKey(): string
    {
        $b = random_bytes(16);
        $b[6] = chr((ord($b[6]) & 0x0f) | 0x40);
        $b[8] = chr((ord($b[8]) & 0x3f) | 0x80);
        $h = bin2hex($b);
        return sprintf('sdk-%s-%s-%s-%s-%s', substr($h, 0, 8), substr($h, 8, 4), substr($h, 12, 4), substr($h, 16, 4), substr($h, 20));
    }

    /**
     * Sends one call with retries and returns the decoded JSON.
     *
     * @param array<string, mixed> $query
     * @param array<string, mixed>|null $body
     */
    private function request(string $method, string $path, array $query = [], ?array $body = null, bool $auth = true): mixed
    {
        $response = $this->send($method, $path, $query, $body, $auth, 'application/json');
        return self::decode((string) $response->getBody());
    }

    /**
     * @param array<string, mixed> $query
     * @param array<string, mixed>|null $body
     */
    private function send(string $method, string $path, array $query, ?array $body, bool $auth, string $accept): ResponseInterface
    {
        if ($auth && $this->token() === null) {
            throw new LoootError(401, 'missing_token', "{$method} {$path} needs a token: set LOOOT_TOKEN or pass token", retryHint: 'Create a token at looot.ai and set LOOOT_TOKEN.');
        }
        $url = $this->baseUrl . $path . self::queryString($query);
        $payload = $body === null ? null : json_encode($body, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR | JSON_PRESERVE_ZERO_FRACTION);

        for ($attempt = 0; ; $attempt++) {
            try {
                return $this->sendOnce($method, $url, $path, $payload, $auth, $accept);
            } catch (LoootError $e) {
                if ($attempt >= $this->maxRetries || !self::shouldRetry($e)) {
                    throw $e;
                }
                $wait = $e->retryAfterSeconds ?? 0.5 * (2 ** $attempt);
                ($this->sleep)(min(max($wait, 0.0), self::MAX_RETRY_WAIT_SECONDS));
            }
        }
    }

    private function sendOnce(string $method, string $url, string $path, ?string $payload, bool $auth, string $accept): ResponseInterface
    {
        $request = $this->requestFactory->createRequest($method, $url)
            ->withHeader('Accept', $accept)
            ->withHeader('User-Agent', self::userAgent());
        if ($auth) {
            $request = $request->withHeader('Authorization', 'Bearer ' . $this->token());
        }
        if ($this->agent !== null) {
            $request = $request->withHeader('X-Looot-Agent', $this->agent);
        }
        if ($payload !== null) {
            $request = $request->withHeader('Content-Type', 'application/json')
                ->withBody($this->streamFactory->createStream($payload));
        }

        try {
            $response = $this->http->sendRequest($request);
        } catch (ClientExceptionInterface $e) {
            $text = strtolower($e->getMessage());
            $isTimeout = str_contains($text, 'timed out') || str_contains($text, 'timeout') || str_contains($text, 'curl error 28');
            throw new LoootError(
                0,
                $isTimeout ? 'timeout' : 'network_error',
                "{$method} {$path} could not reach looot: " . self::redact($e->getMessage(), $this->token()),
                retryable: true,
                retryHint: 'Check the network and send the same request again with the same idempotency key.',
            );
        }

        $status = $response->getStatusCode();
        if ($status >= 200 && $status < 300) {
            return $response;
        }
        $headers = [];
        foreach (['x-request-id', 'retry-after'] as $name) {
            if ($response->hasHeader($name)) {
                $headers[$name] = $response->getHeaderLine($name);
            }
        }
        throw LoootError::fromResponse($method, $path, $status, self::decode((string) $response->getBody()), $headers);
    }

    /** Retries 429, the retryable 503 codes and transport failures. Never another 4xx. */
    private static function shouldRetry(LoootError $e): bool
    {
        return $e->status === 0
            || $e->status === 429
            || ($e->status === 503 && in_array($e->errorCode, LoootError::RETRYABLE_503_CODES, true));
    }

    /** @param array<string, mixed> $query */
    private static function queryString(array $query): string
    {
        $parts = [];
        foreach ($query as $key => $value) {
            if ($value === null) {
                continue;
            }
            foreach (is_array($value) ? $value : [$value] as $v) {
                if ($v === null) {
                    continue;
                }
                $v = match (true) {
                    is_bool($v) => $v ? 'true' : 'false',
                    $v instanceof \BackedEnum => (string) $v->value,
                    is_float($v) => rtrim(rtrim(sprintf('%.10F', $v), '0'), '.'),
                    default => (string) $v,
                };
                $parts[] = rawurlencode((string) $key) . '=' . rawurlencode($v);
            }
        }
        return $parts === [] ? '' : '?' . implode('&', $parts);
    }

    /** Percent-encodes one path segment, so job:x or a/b cannot change the path. */
    private static function segment(string $value): string
    {
        return rawurlencode($value);
    }

    /** Makes an empty PHP array encode as a JSON object, not []. */
    private static function asJsonObject(array|object $value): array|object
    {
        return $value === [] ? new \stdClass() : $value;
    }

    private static function decode(string $raw): mixed
    {
        if ($raw === '') {
            return null;
        }
        try {
            return json_decode($raw, true, 512, JSON_THROW_ON_ERROR | JSON_BIGINT_AS_STRING);
        } catch (\JsonException) {
            return $raw;
        }
    }

    private function token(): ?string
    {
        return self::$tokens[$this->tokenKey] ?? null;
    }

    private static function redact(string $text, ?string $token): string
    {
        return $token === null ? $text : str_replace($token, '[redacted]', $text);
    }

    private static function env(string $name): ?string
    {
        $v = getenv($name);
        if ($v === false) {
            $v = $_ENV[$name] ?? $_SERVER[$name] ?? null;
        }
        if (!is_string($v)) {
            return null;
        }
        $v = trim($v);
        return $v === '' ? null : $v;
    }
}
