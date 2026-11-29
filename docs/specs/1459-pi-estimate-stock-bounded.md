# #1459 — PI revenue estimate: factories fed by stock only produce while the stock lasts

## Problem

`PlanetaryProductionCalculator::resolveRunRates` gives an input a coverage of 1.0 as soon as the colony holds one unit of it. The Revenue estimate (`daily ISK x days`) therefore counts a factory fed by imported stock at 100 % for the whole period.

## Rules

1. The Revenue estimate is computed by a new `PlanetaryProductionCalculator::calculatePeriodIsk(colonies, days)`; `calculateProduction` gains an optional `periodDays` (default null).
2. With a period, the coverage of an input of a factory that has stock of it is `min(1, supply / demand + stock / (demand x days))`: local supply keeps feeding the factory, the stock of the last reading feeds it for `stock / daily shortfall` days, then production stops. Without local supply this is `stock / (demand x days)`: a factory runs `stock / demand` days of the period and is nil afterwards.
3. Coverage from local supply alone (no stock of the input) is unchanged. An extractor or factory of the colony that covers the whole daily demand keeps the factory at 100 %.
4. Without `periodDays`, nothing changes: the production tab, the dashboard stats, the profit grid and `calculateAutonomyDays` keep their behaviour.
5. An input with no stock and no local supply keeps coverage 0 (not a default plausible value). An output without price stays without value, as today.
6. The estimate per character (`estimate.contributors`) and `estimate.periodIsk` use the period figure; `estimate.dailyIsk` stays the current daily rate.
7. The screen says under the estimate that it assumes no restocking of the inputs (en and fr).

## Examples (factory: 40 inputs and 5 outputs per hourly cycle, so 960 inputs and 120 outputs a day; output at 1,000,000 ISK)

| Case | Stock of the input | Period | Output counted per day |
|---|---|---|---|
| 1 unit in stock | 1 | 90 days | 120 x 1 / (960 x 90), 1,388.89 ISK a day |
| Stock for half the period | 43,200 | 90 days | half of 120, 60,000,000 ISK a day |
| Stock for the whole period | 86,400 | 90 days | full rate, 120,000,000 ISK a day |
| Local extraction covers the demand, 1 unit in stock | 1 | 90 days | full rate (unchanged) |
| Without period | 1 | none | full rate (unchanged) |

## Out of scope

Valuation (Jita sell, no fees) and time frame (causes 2 and 3 of the investigation); the split by tier of the player; the production profit per day, which keeps the steady-state rates.

## Decisions

With partial local supply, the local supply keeps feeding the factory after the stock is gone (conservation of inputs), instead of dropping to nil; it is the same as the nil rule when the colony has no supply of the input.
