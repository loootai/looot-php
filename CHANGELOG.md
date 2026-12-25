# Changelog

## Unreleased

- `runJob(prefer: ..., fallback: false)` keeps fallback off. It used to turn it on.
- A cloned client keeps its token.
- The README says that `waitForRun` returns an unfinished run when its timeout passes.

## 0.1.0 - unreleased

First release.

- `Looot\Looot` client with the 12 core methods of the looot SDK contract: `catalogOverview`,
  `publicCatalog`, `publicCatalogItem`, `search`, `inspect`, `run`, `runJob`, `getRun`,
  `listRuns`, `cancelRun`, `runAttempts`, `balance`.
- Extended methods: `discover`, `catalogEndpoints`, `comparePublicCatalog`, `whoami`,
  `listTopUps`, `ledger`, `capabilityRequest`, `downloadMedia`.
- Helpers: `waitForRun`, `iterRuns`, `iterPublicCatalog`, `iterSearch`.
- Typed response models that keep every unknown field (`toArray()`, array access).
- `LoootError` with `status`, `errorCode`, `requestId`, `retryable`, `retryHint`,
  `retryAfterSeconds`, `topUp` and `body`. Network failures and timeouts become `LoootError`
  with status 0.
- Retries on 429, retryable 503 and network failures, 2 by default, same idempotency key.
- `sdk-<uuid v4>` idempotency keys when the caller gives none.
- `User-Agent: looot-php/<version> php/<version>` and an optional `X-Looot-Agent`.
- Token from the constructor, `LOOOT_TOKEN` or `LOOOT_API_KEY`.
