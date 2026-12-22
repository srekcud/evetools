# #1516 - PI Supply: optimize the refill up to a maximum duration per planet

Issue #1516, circuit:m, group:pi-supply. Front only: `frontend/src/utils/planetarySupply.ts`, `PiSupplyTab.vue`, i18n keys (en + fr), tests. No API, no migration, no endpoint.

## Context

The refill of a launchpad is `min(days, capacityDays)` balanced across its feeds (see `Remplissage équilibré de launchpad`). Because of the rounding step (#1498) the result stays below the capacity (up to one step per feed), and players try values by trial to fill a launchpad. The issue asks for a button that gives, for each launchpad, the largest refill that fits its capacity, up to a maximum duration. The existing duration field stays and acts as that maximum. `roundedQuantities` and the rule of #1498 are NOT touched (#1512 is a pending product decision): the optimization is a separate path, off by default, so no displayed amount changes until the button is used.

## Rules

1. **Button.** Next to the rounding select, a toggle button "Optimize" (`data-testid="pi-supply-optimize"`, `aria-pressed`). Off by default and after every load. While on, a short hint under the controls reads "Filled to capacity, up to {days} days per planet" (days = the duration field). It does not change the duration field, the rounding select or the tier and character filters; changing the duration or the step while it is on recomputes the grid in optimized mode. Clicking again returns to the manual rule. With invalid days the button is disabled.
2. **Optimized refill of a known launchpad** (`planOptimizedLaunchpadRefill(launchpad, maxDays, roundingStep)`, same return shape as `planLaunchpadRefill`, so the grid, totals, copy and stock-to-character block read it unchanged). Let `step = roundingStep` if > 0, else 1.
   1. `targetDays = min(maxDays, capacityDays)` (as today).
   2. Per feed, base quantity = `floor(max(0, floor(dailyRate * targetDays - projectedStock)) / step) * step`.
   3. Greedy fill: while a candidate exists, add one `step` to the candidate with the lowest autonomy `(projectedStock + quantity) / dailyRate` (ties: first feed in launchpad order). A candidate is a feed with `dailyRate > 0`, whose autonomy is strictly below `maxDays`, and such that the launchpad fill volume after the addition stays `<= capacityM3`.
   4. The fill volume (`fillVolumeM3`) never exceeds `capacityM3` when the projected stock alone does not already exceed it.
3. **Other fields.** `balancedDays`, `capacityDays`, `limited`, `bringM3`, `fillVolumeM3`, `capacityM3`, `autonomyDays` computed as in `planLaunchpadRefill`. `unroundedQuantity` is the plain unrounded quantity of the manual rule (`max(0, ceil(dailyRate * balancedDays - projectedStock))`); `rounding` is derived from it with the existing `roundingOf`.
4. **Unknown.** A launchpad with a null capacity or a feed with a null volume stays `unknown`, exactly as today (never 0).
5. **Grid.** `buildSupplyGrid(launchpads, days, roundingStep, optimized = false)`: when `optimized` is true each row uses the optimized refill; everything else (columns, totals, `totalM3`, `excludedCount`) is unchanged. With `false` the output is identical to today.
6. **Same arithmetic everywhere.** The copy of the load and the stock-to-character block read `grid.rows`, so they follow the optimized quantities with no change.

## Examples (become the red tests)

Launchpad `referenceLaunchpad`: 10 000 m3, four P1 feeds at 0.19 m3/unit, 2 880 units/day each, projected stock 0 (`capacityDays` 4.5687).

| Case | maxDays | step | Expected quantities (feeds 1..4) | fill m3 |
|---|---|---|---|---|
| Duration is the limit | 4 | 100 | 11 600 each (base 11 500, then +100 on each while autonomy < 4) | 8 816 |
| Capacity is the limit, coarse | 7 | 1000 | 13 000 each (base 13 000, +1 000 does not fit) | 9 880 |
| Capacity is the limit, fine | 7 | 100 | 13 200, 13 200, 13 100, 13 100 (base 13 100, two +100 left in 44 m3) | 9 994 |
| Finer never less than coarser | 7 | 100 vs 1000 | sum(100) = 52 600 >= sum(1000) = 52 000 | |
| No rounding | 7 | 0 | base 13 157 each (9 999.32 m3), then +1 on feeds 1, 2, 3 (9 999.89 m3); the fourth +1 would reach 10 000.08: 13 158, 13 158, 13 158, 13 157 | 9 999.89 |
| Max duration reached | 2 | 100 | base 5 700 (floor of 5 760), autonomy 1.98 < 2 so +100: 5 800 each, then autonomy 2.01 stops | 4 408 |
| Projected stock | 4 | 100 | feed 1 with projected stock 5 000, others 0: base 6 500 (floor of 6 520), autonomy 3.99 < 4 so +100 = 6 600 (autonomy 4.03, stops); other feeds 11 600 | |
| Feed without consumption | 4 | 100 | `dailyRate` 0: base 0, never a candidate | |
| Unknown capacity | any | any | `status: 'unknown'`, no lines | |
| Default off | any | any | `buildSupplyGrid` without the 4th argument equals today's output | |

## Edge cases

- `maxDays` above `capacityDays`: `limited` true, the capacity is the bound.
- Projected stock already above the base target: base quantity 0, the feed can still be a candidate only if its autonomy is below `maxDays`.
- Fill exactly equal to capacity is allowed.
- Floating point: compare the fill volume to the capacity with the same arithmetic as `volumeAfterFill`, no epsilon, no `?? 0`.
- Several launchpads on the same planet are optimized independently.

## Access and freshness

None: front only, same data as the grid (`/api/planetary/...` supply payload), already scoped to the user's characters. Stale launchpad data is flagged as today; the optimization does not hide it.

## Existing tests contradicted or reworked

None. `planetarySupply.spec.ts`, `planetarySupplyRounding.spec.ts` and `PiSupplyTab.spec.ts` keep passing because the optimization is off by default. A neighbour check is needed for tests that count buttons or controls of the Supply tab (`piSupply*.spec.ts`).

## Out of scope

- Changing `roundedQuantities` or the #1498 rule (#1512, pending decision).
- A per-planet duration input or per-row manual overrides.
- Persisting the toggle between visits.
- Any back-end change.

## Glossary

Add **Remplissage optimisé de launchpad** / *Optimized launchpad refill*: refill that, for a launchpad, takes the balanced quantities for `min(maximum duration, capacity days)` rounded down to the step, then adds steps to the feed with the lowest autonomy while the capacity and the maximum duration allow; opt-in toggle of the Supply tab (spec #1516). `planOptimizedLaunchpadRefill()`.

## Decisions (night mode, taken on the recommendation)

- Duration field = maximum duration (no second input).
- Separate planner path rather than a change of the #1498 rounding.
- Greedy fill by lowest autonomy rather than a closed form, because steps are discrete.
