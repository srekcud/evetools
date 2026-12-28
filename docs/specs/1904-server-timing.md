# 1904 Server-Timing header for admins

## Context
Production read times cannot be explained from outside the server. Every `/api/*` response sent to an admin must say where the time went.

## Rules
1. The header is added to the main request of every path starting with `/api/`, errors included.
2. It is sent only when the authenticated user passes `AdminChecker::isAdmin()` (the rule of the admin endpoints). Anonymous callers and other users never get it.
3. Format, numbers and fixed words only (public repository, no player data, no URL, no SQL):
   `total;dur=812.4, sql;dur=530.1;desc="944 queries", esi;dur=120.0;desc="3 calls", esi-cache;desc="12 hits", other;dur=162.3`
   Durations are milliseconds with one decimal.
4. `total`: from the start of the request in the kernel to the response event.
5. `sql`: time and number of statements sent through the DBAL connection (`query`, `exec`, prepared `execute`, `beginTransaction`, `commit`, `rollBack`), failed ones included. A `prepare` alone is timed but not counted.
6. `esi`: every network request of `EsiClient`, 304 revalidations, retries and concurrent batches included. The duration is the wall time PHP is blocked on ESI (sending, waiting for status, headers or body) plus the rate-limit pauses of `EsiClient`. Concurrent requests are not added twice.
7. `esi-cache`: `getWithCache()` answers served from the fresh cache item, with no network request.
8. `other`: `total - sql - esi`, never negative.
9. Counters start at zero at each request and implement `ResetInterface`.
10. The admin lookup happens after the figures are taken, so it is not part of them.

## Outside the header
EVE SSO token refresh (`TokenManager`) and other outgoing HTTP calls (zKillboard, Discord) are part of `other`.

## Design
- `App\Service\Timing\RequestTiming`: the per-request counters.
- DBAL middleware (autoconfigured `doctrine.middleware`).
- `HttpClientInterface` decorator and `ClockInterface` decorator, injected into `EsiClient` only.
- Event subscriber on `kernel.request` and `kernel.response`.

## Tests
Admin gets the header with the shape of rule 3; non-admin and anonymous do not; SQL count on a known set of statements; ESI calls, cache hits and pauses on a known `EsiClient` scenario; a second request does not carry the counts of the first.
