# 1572 — Asynchronous project setup

Issue #1572, option A. `POST /industry/projects/{projectId}/setup` took 3.8 s in production (V0.39, 3x Nomad), above the 2 s threshold.

## Rules

1. **Plan computation** (new glossary term): the background rebuild of a project's BOM after a setup. A project has a `planStatus`: `ready` (default), `computing`, `failed`, and a `planError` (nullable). It is not the lifecycle status (`ProjectStatus`), which does not change.
2. The setup validates synchronously what it validates today: input (422), access, completed project (400), station choices (`ProjectWorkStationChoices::apply`, 422).
3. When stations or blacklist change, or a computation is already running: the settings are saved, `planStatus` becomes `computing`, `planError` is cleared, `buildBom` is **not** called, a message `ComputeProjectPlan(projectId, requestId)` is sent to the `on_demand` transport **after the commit**, and the response is immediate: `{bomRebuilt: false, marketsApplied: null, planStatus: "computing"}`.
4. When neither changes and nothing is running (markets only, or nothing): unchanged synchronous path: `{bomRebuilt: false, marketsApplied: n, planStatus}`; `planStatus` is left as it is.
5. A pending computation stores: `requestId`, the previous stations and blacklist (those matching the current BOM), the requested markets.
6. The handler locks the project row, then: `buildBom(project, owner, refuseToDropWorkedLines: status != draft)`, applies the markets to the material lines, sets `ready`, drops the pending computation, commits, then publishes on `industry-project` to the accepted members (`BomLineMarkNotifier::notifyProjectChanged`).
7. Refusal (`\RuntimeException` from `buildBom`: worked line dropped, too many lines, missing data; or a market for a type no material line buys): nothing of the build is kept, the previous stations and blacklist are restored, `failed` with the exception message, published. The message is not retried. The BOM stays the previous one.
8. Any other error: the exception propagates (Messenger retries). When the message will not be retried any more: previous settings restored, `failed` with `planError = null`, published.
9. If the message cannot be sent, the previous settings are restored, `failed`, and the request answers 503.
10. While `computing`, `buildBom` refuses any other caller (`PlanComputationInProgress`, a `\RuntimeException`; HTTP 409 when not already turned into a 400 by the caller) without side effect.
11. A successful `buildBom` leaves `planStatus = ready` and `planError = null`.
12. `GET` project exposes `planStatus` and `planError`.
13. Front: while `computing`, the project page is read-only (content `inert`, navigation still works) and it reloads project, BOM, cockpit and flow on the `industry-project` event. The setup page redirects as soon as the POST answers. The banner (computing, failed) is **out of this lot**: mockup first, Sylvain validates.

## Examples

| # | Situation | Expected |
|---|---|---|
| 1 | Draft, setup with new stations | 200, `computing`, BOM unchanged, one message |
| 2 | Message of #1 handled | BOM rebuilt, markets applied, `ready`, no pending computation, one publication per accepted member |
| 3 | Markets only, no computation running | 200, `marketsApplied` = number of lines, no message |
| 4 | Second setup while computing (other stations) | new `requestId`; previous settings still those of the first request; markets merged, the later value wins |
| 5 | Message of the first request handled after #4 | nothing changes, nothing published |
| 6 | Second setup while computing with identical settings | a new message all the same |
| 7 | Same message handled twice | the second does nothing |
| 8 | Project deleted before handling | message acknowledged, no error, nothing published |
| 9 | Non-draft project, blacklist drops a line with a contribution | `failed`, `planError` names the refusal, blacklist restored, BOM unchanged |
| 10 | Market for a type the rebuilt plan does not buy | `failed`, settings restored, BOM unchanged |
| 11 | Unexpected error, last retry | `failed`, `planError` null, settings restored |
| 12 | `PATCH` project changing the blacklist while computing | 400 or 409, nothing changed |
| 13 | Successful setup after `failed` | `computing` then `ready`, `planError` null |

## Access

No new access rule. Setup: `assertAdminOrOwner`, `assertMayChoose`. The handler receives no user: it builds for the project owner, as today. `planStatus`/`planError`: accepted members, as the project itself.

## Existing tests changed on purpose

`SaveProjectSetupProcessorTest`, `ProjectSetupApiTest`: a setup that rebuilds now answers before the BOM changes; the rebuild assertions move after the message is handled, and a refusal is a `failed` status instead of a 400.

## Out of scope

Banner and error display (mockup first); a new transport or consumer; making other BOM-rebuilding endpoints asynchronous; `POST /industry/projects` (creation).

## Decisions (night mode)

- Transport `on_demand` (existing, user-triggered), no new service. Risk: a long asset sync queued before delays the computation.
- Migration adds three columns to `industry_projects`; no backfill (`ready` by default).
