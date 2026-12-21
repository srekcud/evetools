# #1498 - PI Supply refill: rounding step and explanation of the figure

Issue #1498, circuit:m, group:pi-supply. Front only (stacked on #1497, same files). No API, no migration. Visual spec: mockup `.claude/tasks/goldar-suggestions-mockup-2026-12-21.html`, tab "#1497 · #1498 Remplissage".

## Context

A refill quantity is `daily consumption x days - projected stock`, rounded up to the unit (`planLaunchpadRefill`). Players load round multiples they know fit and do not know where the figure comes from. We add a rounding step setting and an explanation on hover. "From stock to character" and the copy of the load must use the rounded quantities and keep working otherwise.

## Rules

1. **Setting "Round to"**: a select next to the days field with three values: none (default), 100, 1,000. Local component state, like the number of days today (which is not stored in the browser): not persisted. A step constant list lives in `utils/planetarySupply.ts` (`SUPPLY_ROUNDING_STEPS`, none = 0).
2. **Computation** (`planLaunchpadRefill(launchpad, days, roundingStep = 0)`; same default on `buildSupplyGrid` and `planStockTransfers`, so every existing call and test is unchanged). Per launchpad, with the unrounded quantity `q` of each line as today:
   - none: quantities as today.
   - Round up: `q > 0` becomes the next multiple of the step (a multiple stays; `q = 0` stays 0). If the launchpad content after the fill, `sum((projectedStock + quantity) x volumePerUnit)` over its lines, then fits its capacity (`<= capacityM3`), keep the rounded-up quantities.
   - Otherwise (capacity blocks the round-up) round every line down to the previous multiple (a multiple stays). Rounded down never exceeds the unrounded quantity, so it always fits. A line that became 0 stays 0 and is marked.
   - Decision is per launchpad, never mixed per line. `balancedDays`, `capacityDays` and `limited` are unchanged (they describe the unrounded plan).
3. **Derived values use the rounded quantities**: `bringM3`, `autonomyDays` (`(projectedStock + quantity) / dailyRate`), the totals per product and `totalM3` of the grid, the multibuy copy, and the needs of `PiSupplyStockTransfer` (`planStockTransfers` takes the step and passes it to `buildSupplyGrid`; the tab passes the step to the block).
4. **Refill detail kept on each line** (new fields on `LaunchpadRefill.lines`, not breaking: existing tests read `quantity`/`typeId`): `dailyRate`, `projectedStock`, `unroundedQuantity` (today's quantity) and `rounding` = `'none'` (quantity equals the unrounded one), `'up'` (raised) or `'down'` (lowered). On the refill: `fillVolumeM3` (content after the fill, with the quantities finally kept) and `capacityM3` (null and unknown refill keep their null/empty values).
5. **Marker**: a cell whose line has `rounding = 'down'` shows a down arrow before the number, with a title saying the capacity blocks the round-up (`data-testid="pi-supply-rounded-down"`).
6. **Explanation on hover** (native `title` on the quantity cell, `data-testid` unchanged `pi-supply-cell`), built from the line: daily consumption per day x days (the balanced days, so the capacity cap is visible: when `limited`, say the days are capped by capacity) = need; the stock deduction when `projectedStock > 0`; the unrounded quantity; when `rounding` is not `'none'`, "rounded up/down to <quantity> (step <step>)"; then "Launchpad volume: <fill> m3 of <capacity>". With the step set to none and no stock, the title still shows the first part and the volume. Cells of an unknown launchpad have no title. Numbers formatted like the rest of the tab; texts in en and fr.
7. The "To bring" and "Autonomy" footer rows, the Total column and the "orange when limited" colour follow the rounded values.
8. Changing the step or the days recomputes everything; the character and tier filters keep working (#1497).

## Examples (become the red tests)

Reference launchpad of the fixtures: 4 feeds, 2,880 a day each, 0.19 m3 per unit, capacity 10,000 m3, empty stock.

| Case | Step | Days | Expected quantities (per feed) |
|---|---|---|---|
| None, today | none | 4 | 11,520 (unchanged) |
| Round up fits | 100 | 4 | 11,520 -> 11,600, rounding `'up'`, 4 x 11,600 x 0.19 = 8,816 m3 <= 10,000 |
| Round up to 1,000 | 1,000 | 4 | 11,520 -> 12,000, `'up'`, 4 x 12,000 x 0.19 = 9,120 m3 <= 10,000 |
| Capacity blocks | 1,000 | 7 | unrounded 13,158 (capped at 4.5687 d); up = 14,000 gives 10,640 m3 > 10,000: all lines down to 13,000, `'down'`, 9,880 m3 |
| A multiple stays | 1,000 | 4 | feed with projected stock 520: need 11,000 stays 11,000, `'none'` |
| Stock deducted | 100 | 4 | feed with projected stock 2,000: 9,520 -> 9,600 |
| Zero stays zero | 1,000 | 4 | feed whose need is covered by stock: 0, `'none'` |
| Autonomy | 1,000 | 4 | (0 + 12,000) / 2,880 = 4.1667 d |
| Totals | 100 | 4 | per-product total and `totalM3` = sums of the rounded lines of the known launchpads |
| Copy | 1,000 | 4 | multibuy text lists the rounded totals |
| Transfer block | 1,000 | 4 | recipients' needs are the rounded quantities; with step none they are exactly today's |
| Tooltip | 1,000 | 4 | contains "2,880", "4", "11,520", "12,000" and "9,120" and "10,000" |
| Marker | 1,000 | 7 | one down-arrow marker per cell of a blocked launchpad whose line moved; none at step none |
| Default | - | - | select shows "none" and the grid equals today's |

## Edge cases

- Unknown refill (capacity or a volume unknown): nothing rounded, cells "unknown", no fill volume.
- A step larger than the need (need 60, step 1,000): up gives 1,000 if it fits; blocked gives 0 marked.
- Line with `unroundedQuantity = 0`: stays 0, `'none'`.
- Invalid days: no grid, as today.

## Tests existing and affected

None contradicted: the default step keeps every current behaviour. `planetarySupply.spec.ts`, `piSupplyStockTransfer.spec.ts` and the #1497 grid specs stay green unchanged.

## Out of scope

- Persisting the step or the days in the browser.
- A per-launchpad or per-product step, other step values, rounding the volume capacity.
- Value column (#1499), API, store, `PiSupplyPendingBlocks`.

## Decisions (night mode)

- Per launchpad: round everything up if the whole launchpad fits, else everything down. Simple and predictable; mixed per line is left out.
- The step is a local, non-persisted setting, because the days field is not persisted either.
- The check uses projected stock plus the quantity against `capacityM3`, as the capacity cap of `planLaunchpadRefill` ignores other content of the launchpad.

## Glossary

No new term.
