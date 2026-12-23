# #1594 — UnknownValue in Mining, PI and Market

Front only, no migration, no endpoint. Source: `.claude/tasks/ux-audit-2026-12-23/other-modules.md` ("Inconnu et zéro confondus"). Component: `components/common/UnknownValue.vue` (amber `?` box, tooltip and screen-reader text, optional `reason`).

## Rules

1. An absent value (null, no price, no data) renders `UnknownValue`; a real zero renders an explicit `0` in the cell's own format. A dash, `—`, `---`, `--`, `N/A` or a bare `?` never stands for either.
2. `PiProductionTable`: a tier without products shows `0` for volume and ISK per day; an item with no inputs shows `0` consumed; an ISK value of 0 is formatted, not dashed. The share of a tier is `UnknownValue` when the total ISK per day is not positive, `0.0%` for a zero tier of a positive total.
3. `MiningEntriesTable`: compressed price, reprocess value and structure price columns show `UnknownValue` for null (reprocess value keeps the unknown-yield tooltip as `reason` when the yield is null) and `0` for a real zero.
4. `MiningTab` / `MiningStatsCards`: the main system is `UnknownValue` when there is no entry (`name: string | null`).
5. `PiPlannerRanking`: output, planets, trend, margin and weekly purchases show `UnknownValue` when null; the margin keeps `pi.planner.ranking.status.costUnknown` as `reason`. `data-state` attributes unchanged.
6. `MoonChunksTab`: no countdown (exploded chunk) shows `UnknownValue` with the reason `ledger.mining.moonChunks.noCountdown`.
7. `MarketResultsTable` Jita sell, Jita buy and spread (`formatIsk(null)` rendered `---`), and `PriceComparisonTable` Jita sell/buy, spreads and differences: `UnknownValue` for null, never `---`, `--` or `N/A`.
8. `PlanetaryInteraction` colony filter chips: a null count shows `UnknownValue` (the `data-count` attribute keeps `?`).
9. `AppraisalResultsTable` footer: the two `--` cells show `UnknownValue`.

## Examples

| Cell | Input | Rendered |
|---|---|---|
| PI tier volume | no product | `0` |
| PI tier share | total 0 | `?Unknown value` |
| Mining reprocess | null, yield null | `?` with the unknown-yield tooltip |
| Mining reprocess | 0 | `0.00` |
| Moon countdown | exploded | `?` with `noCountdown` |
| Price comparison Jita sell | null | `?Unknown value` |

## Out of scope

Other dashes of `AppraisalResultsTable` rows (locked by `missingVolume.spec.ts`, `priceSourceLabels.spec.ts`), `MarketTypeDetail` `---` for change 30d (locked by `marketTypeDetailChange30d.spec.ts`), hard-coded French strings and jargon of the ledger columns, `useFormatters.formatIsk(null)` returning `---`, backend zero-for-missing-price in PI production.

## Open decisions

None. A PI production value of 0 cannot be told from a missing price on the front: noted for Sylvain.
