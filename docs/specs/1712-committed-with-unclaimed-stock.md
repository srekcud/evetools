# #1712 - Committed and Estimated profit with unclaimed container stock

## Problem

`ProjectDistributionService::calculateDistribution` sets `totalProjectCost` to null as soon as one container stock line is unclaimed. The ISK band (`projectIskBand.ts`) reads Committed from it, so Committed and the profit that subtracts it show "—" for the whole production, although purchases, approved contributions and installations are known.

## Decision (night mode, D1)

Unclaimed stock is **flagged as pending, not valued**. No field in the database, no migration.
- A claimed line becomes a contribution whose value the owner sets; an unclaimed line has no value yet. Valuing it with an estimated price would invent a figure the settlement later replaces.
- `totalProjectCost` keeps its meaning (full cost, null while stock is unclaimed): settlement, margin, break-even, cost per unit and member shares do not change.
- A new field carries what is known.

## Rules

R1. `DistributionResult` and `ProjectDistributionResource` expose `committedCost: ?float`: the sum of the approved contributions, whether or not stock lines are unclaimed. It is null only when a contribution value is unknown (same rule as `sumOfValues`).
R2. When no stock line is unclaimed, `committedCost` equals `totalProjectCost`.
R3. `totalProjectCost`, `marginPercent`, `breakEven*`, `costPerUnit*`, member `sharePercent` / `profitPart` / `payoutTotal` are unchanged by this fix.
R4. Front, `Distribution` type: `committedCost?: number | null`. `committedOf` reads `committedCost` when the field is present, else `totalProjectCost` (older payload).
R5. `IskBandCell` gets `pendingStockLineCount: number` (default 0). The `committed` cell and the `profit` cell set it to the number of `unclaimedStockLines` of the distribution.
R6. Committed cell with unclaimed lines: amount = `committedCost`, `estimate: true` (dashed, a lower bound), note "+ {count} stock line not yet claimed" (plural form).
R7. Profit cell with unclaimed lines (awaiting sales: forecast profit - committed; sales started: net revenue - committed): amount computed with `committedCost`, `estimate: true`, `provisional` unchanged, note "before {count} unclaimed stock line(s)". The provisional label and note keep priority when products remain unsold, the pending count is still set.
R8. Personal use: the committed cell follows R6; the cost per unit cell is unchanged.
R9. Without unclaimed lines the band is identical to today (no pending note, `estimate: false` for Committed).
R10. `committedCost` null (unknown contribution) leaves Committed and Profit unknown, as today.
R11. i18n en/fr: `groupIndustry.iskBand.notes.committedPending`, `groupIndustry.iskBand.notes.profitPending` (plural).

## Examples

| Case | totalProjectCost | committedCost | Committed cell | Profit cell (awaiting sales, forecast profit 4 500) |
|---|---|---|---|---|
| Purchase 1 000, no stock line | 1 000 | 1 000 | 1 000, exact | 3 500, estimate |
| Purchase 1 000 + 1 unclaimed line | null | 1 000 | 1 000, estimate, pending 1 | 3 500, estimate, pending 1 |
| No contribution + 76 unclaimed lines | null | 0 | 0, estimate, pending 76 | 4 500, estimate, pending 76 |
| Contribution of unknown value + 1 unclaimed line | null | null | unknown | unknown |

## Edge cases

- Project not in progress / selling: `UnclaimedStockLines::of` returns `[]`, R9.
- Several unclaimed lines of the same type count as one line each (the list is per BOM line).

## Out of scope

- Valuing unclaimed stock at an estimated price (would need a price source per line; revisit if Sylvain wants a number rather than a flag).
- `FinancialSummary` / `DistributionTable` already show the unclaimed notice and keep `totalProjectCost`.
