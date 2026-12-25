# looot for PHP

[![License](https://img.shields.io/github/license/loootai/looot-php)](LICENSE) [![Docs](https://img.shields.io/badge/docs-docs.looot.ai-12A06A)](https://docs.looot.ai)

The official PHP client for the [looot](https://looot.ai) API. looot is one gateway to many data
providers (email find and verify, company enrichment, SERP data, social profiles, web scraping)
with one token, one prepaid balance and one run contract.

PHP 8.1 or newer. It speaks PSR-18, so any HTTP client works. Guzzle 7 is the default.

> Status: 0.1.0, MIT. The package is not on Packagist yet. Until it is, install from GitHub (below).

## Install

```bash
composer require looot/looot-php
```

Before the Packagist release, add the GitHub repo first:

```bash
composer config repositories.looot vcs https://github.com/loootai/looot-php
composer require looot/looot-php:dev-main
```

## Quickstart

Create an agent token at [looot.ai](https://looot.ai) (Settings, Agent tokens) and export it as
`LOOOT_TOKEN`. This finds a work email. It is a paid run, so it checks the balance first.

```php
$looot = new Looot\Looot();                       // reads LOOOT_TOKEN
$balance = $looot->balance();
if ($balance->available < 0.05) {
    exit("Add credit: {$balance->topUpLink?->url()}\n");
}
$run = $looot->runJob('people.email.find',
    ['first_name' => 'Jane', 'last_name' => 'Doe', 'domain' => 'example.com'],
    fallback: true, wait: 20);
echo "{$run->status} {$run->outcome}\n";
print_r($run->normalized['fields'] ?? $run->result);
```

`fallback: true` lets looot try the next provider when one misses. `wait: 20` blocks up to 20
seconds. Past that the run comes back `queued`; call `$looot->waitForRun($run->runId)`. It does not
throw when its own timeout passes: it returns the last run seen, so check `$run->isTerminal()`.

Browsing the catalog is free and needs no token:

```php
foreach ((new Looot\Looot(''))->catalogOverview(topic: 'email')->jobs as $job) {
    echo $job->id, ' ', $job->cheapestPerCall, "\n";
}
```

More in [examples/](examples).

## A run is not an exception

`run()` and `runJob()` return a `Run` whatever happened. A refused job, a provider error or a
miss is a normal answer. Read `status`, `outcome` and `error`:

```php
if ($run->isFailed()) {
    echo $run->error->code, ': ', $run->error->retryHint, "\n";   // show retryHint as is
} elseif ($run->outcome === 'miss') {
    echo "Nothing found. actualCost says what it cost.\n";
}
```

A completed run can still be a `miss`. `$run->error->retryable` means a new run with a new
idempotency key may succeed.

## Errors

Every non-2xx answer, a missing token and a network failure throw `Looot\LoootError`:

| Property | What it holds |
| --- | --- |
| `status` | HTTP status, `0` for a network failure or timeout |
| `errorCode` | `insufficient_balance`, `forbidden`, `missing_token`, `timeout` and the rest |
| `getMessage()` | the gateway's message |
| `requestId` | quote it when you report a problem |
| `retryable` | true when the same request may succeed later |
| `retryHint` | one sentence on what to do next |
| `retryAfterSeconds` | from the body or the `retry-after` header |
| `topUp` | on a 402, `checkoutUrl` and `dashboardUrl` to add credit |
| `body` | the decoded body |

PHP keeps `Exception::$code` for an int, so the gateway code is `errorCode`.

```php
try {
    $run = $looot->runJob('people.email.verify', ['email' => 'jane.doe@example.com']);
} catch (Looot\LoootError $e) {
    if ($e->errorCode === 'insufficient_balance') {
        echo "Add credit: {$e->topUp?->url()}\n";      // then run again with a new key
    }
}
```

Codes and fixes: [REST errors](https://docs.looot.ai/errors/rest-errors) and
[run errors](https://docs.looot.ai/errors/run-errors).

## Retries and idempotency

The client retries a 429, a retryable 503 (`catalog_loading`, `storage_busy`,
`storage_uncertain`, `runtime_bridge_timeout`) and a network failure. It tries 2 more times by
default, waits `retry-after` (at most 30 s) or 0.5 s then 1 s, and resends the same idempotency
key, so a retried run is never paid twice. It never retries any other 4xx. Set `maxRetries: 0`
to turn retries off.

Every run sends an `idempotencyKey`. The client makes one (`sdk-<uuid>`) when you pass none.
Build your own from your record (`lead-4821-email`) so a crashed worker replays the old run
instead of paying again. After a failed run or a 402, use a new key. See
[idempotency](https://docs.looot.ai/concepts/idempotency).

## Options

```php
$looot = new Looot\Looot(
    token: 'cs_ms_...',                 // else LOOOT_TOKEN, then LOOOT_API_KEY
    baseUrl: 'https://api.looot.ai',    // a local or staging gateway
    timeout: 75.0,                      // seconds, covers a 60 s wait
    maxRetries: 2,
    agent: 'my-app',                    // sent as X-Looot-Agent for usage analytics, at most 64 chars
    httpClient: $anyPsr18Client,        // your own client controls its own timeout
);
```

An explicit empty token (`new Looot\Looot('')`) means no token, and the environment is not
read. The token never appears in an error message, `var_dump`, `var_export`, `print_r` or `dump()`.

Each request sends `User-Agent: looot-php/0.1.0 php/<version>`.

## Methods

Every method returns a typed model. Each model also keeps the full JSON: `$model->toArray()`,
`$model['newField']`, so fields the gateway adds later stay reachable.

| Method | HTTP | Token | Cost |
| --- | --- | --- | --- |
| `catalogOverview(depth, category, platform, topic)` | `GET /v1/catalog/overview` | no | free |
| `publicCatalog(q, capability, category, provider, operationId, limit, cursor, text)` | `GET /v1/public-catalog` | no | free |
| `publicCatalogItem(catalogItemId)` | `GET /v1/public-catalog/{id}` | no | free |
| `comparePublicCatalog(catalogItemIds)` | `POST /v1/public-catalog/compare` | no | free |
| `search(q, limit, offset, category, platform, provider, capability, keyless, verified, mock, maxPriceMicros, prefer)` | `GET /v1/catalog/search` | `catalog.read` | free |
| `discover(query, mode, capability, ...)` | `GET /v1/discover` | `catalog.read` | free |
| `catalogEndpoints(capability, ..., limit, cursor, facets)` | `GET /v1/catalog/endpoints` | `catalog.read` | free |
| `inspect(endpointId)` | `GET /v1/operations/{endpointId}` | yes | free |
| `run(endpointId, input, idempotencyKey, wait, fallback, output)` | `POST /v1/runs` | `runs.execute` | paid |
| `runJob(job, input, prefer, fallback, wait, idempotencyKey, output)` | `POST /v1/runs` with `job:<id>` | `runs.execute` | paid |
| `getRun(runId, fields, maxItems)` | `GET /v1/runs/{runId}` | `runs.read` | free |
| `listRuns(status, capability, limit, cursor, includeResult)` | `GET /v1/runs` | `runs.read` | free |
| `cancelRun(runId)` | `POST /v1/runs/{runId}/cancel` | `runs.execute` | free |
| `runAttempts(runId)` | `GET /v1/runs/{runId}/attempts` | `runs.read` | free |
| `waitForRun(runId, timeoutSeconds)` | polls `getRun` from 1 s up to 5 s; at the timeout (120 s by default) returns the run as it stands, so check `isTerminal()` | `runs.read` | free |
| `downloadMedia(downloadPath)` | `GET <result.media.downloadPath>` | yes | free |
| `balance()` | `GET /v1/balance` | `usage.read` | free |
| `whoami()` | `GET /v1/whoami` | `organizations.read` | free |
| `listTopUps()` | `GET /v1/top-ups` | `usage.read` | free |
| `ledger(limit, cursor)` | `GET /v1/ledger` | `usage.read` | free |
| `capabilityRequest(title, description, desiredInputs, desiredOutputs)` | `POST /v1/capability-requests` | yes | free |
| `iterRuns()`, `iterPublicCatalog()`, `iterSearch()` | follow the cursor or offset to the end | as above | free |

Use named arguments: `$looot->search('verify an email', prefer: Looot\Prefer::Cheapest, keyless: true)`.

`runJob` puts `prefer` in `fallback.prefer`, which turns fallback on. Without `prefer` and
`fallback` a job run does not fall back, and `fallback: false` keeps it off with `prefer` set. Take job ids from `catalogOverview()` or a search row's
`capability`; never make one up. Common ones: `people.email.find`, `people.email.verify`,
`people.phone.find`, `company.enrich`, `google.serp.organic`, `web.scrape.markdown`.

`fallback` takes `true`, an array, or `new Looot\FallbackOptions(maxAttempts: 2, maxCostUsd: 0.05)`.

There is no top-up method: an agent token cannot pay. Show the user
`balance()->topUpLink->url()` or the 402 error's `topUp->url()`.

## Run status and outcome

`Run::$status` and `Run::$outcome` are strings, so a value added later never breaks your code.
`$run->statusEnum()` and `$run->outcomeEnum()` map the known ones to `Looot\RunStatus` and
`Looot\RunOutcome`. `$run->isTerminal()` tells you when to stop polling. See
[outcomes](https://docs.looot.ai/concepts/outcomes).

## Tests

```bash
composer install
composer test          # mocked HTTP, no network
composer test:live     # free public routes only, plus search when LOOOT_TOKEN is set
```

No test calls a paid route.

## Docs

- [API reference](https://docs.looot.ai/reference)
- [Jobs](https://docs.looot.ai/concepts/jobs) and [fallback](https://docs.looot.ai/concepts/fallback)
- [SDKs](https://docs.looot.ai/sdks)
- [looot.ai](https://looot.ai)

## License

MIT. See [LICENSE](LICENSE).
