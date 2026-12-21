# #1497 - PI Supply refill grid transposed, grouped by tier, character filter

Issue #1497, circuit:m, group:pi-supply. Front only: `PiSupplyTab.vue`, its i18n keys (en + fr), tests. No API, no migration, no new endpoint.

## Context

The refill grid of the Supply tab has one row per launchpad and one column per product: too wide with many products, even with the tier filter. The mockup `.claude/tasks/goldar-suggestions-mockup-2026-12-21.html` (tab "#1497 · #1498 Remplissage") is the visual spec. Only the grid changes. The "From stock to character" block (`PiSupplyStockTransfer`) and the pending blocks keep their behaviour and tests.

## Rules

1. **Transposition.** The table has one column per launchpad (header: planet name, launchpad type name, then the character name when the colony is known, as today) and one row per product, plus a final Total column.
2. **Product rows.** A product is a type consumed by at least one visible launchpad. A cell is empty when the launchpad does not consume the product, "unknown" when the launchpad refill status is `unknown`, the quantity otherwise (formatted, 0 decimals). The product label keeps the icon, the name (or `#<typeId>` when the name is null) and the tier badge.
3. **Order.** Rows are grouped by tier in the order P1, P2, P3, P4, then a last group for products whose tier is unknown (catalog not loaded or type absent from it). Inside a group, rows are sorted by label (type name, `#<typeId>` when null), case-insensitive, locale-aware. Each non-empty group starts with a full-width header row: the tier label (`pi.tiers.<tier>`, as the badge title) for P1 to P4, and a "Tier unknown" label for the last group.
4. **Tier filter.** The existing `PiTierFilter` still filters the product rows (and so the groups). A group with no row left has no header.
5. **Character filter.** Next to the tier filter, a "Character" chip group: "All" plus one chip per distinct character owning a fed launchpad, sorted by name. One selection at a time, "All" by default. The filter hides the launchpad columns of the other characters. A character is identified by `characterId`; the chip shows `characterName`, truncated with the full name in `title` (long names must not break the layout). If the selected character no longer has a fed launchpad after a refetch, the selection falls back to "All". With a single character, the group is still shown.
6. **What the character filter changes.** Launchpad columns, product rows (a product consumed only by hidden launchpads disappears), the Total column, the "To bring" total, and the capacity warnings (only warnings of visible launchpads). It does not change the copy of the load (`pi-supply-copy`), the excluded-count message, nor `PiSupplyStockTransfer` and the pending blocks: those keep reading every launchpad, so their quantities and tests are unchanged.
7. **Footer rows.** "To bring" (m³ per launchpad, "unknown" when `bringM3` is null, total m³ in the Total column = sum of the known visible launchpads) and "Autonomy after refill" per launchpad (same content and orange colour as today: "unknown", "no consumption", `{value} d`, orange when `limited`). The Total column of the autonomy row is empty.
8. **Total column.** Per product row: sum of the quantities of the visible launchpads whose status is `known`; an unknown launchpad contributes nothing (as today, excluded launchpads stay out of the totals and are counted by the existing excluded message). A product consumed only by unknown launchpads shows an empty total.
9. **Empty and invalid states** are unchanged: invalid days, no fed launchpad, loading, error banner, incomplete banner.
10. Same data, same arithmetic: `buildSupplyGrid` is not modified (quantities, totals and `totalM3` stay computed there). The transposed view is built from `grid.rows` and `grid.columns`. A pure helper (in `frontend/src/utils/planetarySupply.ts` or a small util next to it) may hold the grouping and ordering so it is unit-tested without mounting.

## Examples (become the red tests)

Catalog tiers: Fertilizer P1, Coolant P2, Mechanical Parts P2, Plasmoids absent from the catalog. Launchpads: A (character One, planet Alpha, feeds Coolant + Fertilizer), B (character Two, planet Beta, feeds Mechanical Parts + Coolant + Plasmoids), C (character One, planet Gamma, unknown capacity, feeds Coolant).

| Case | State | Expected |
|---|---|---|
| Columns | no filter | 3 launchpad columns in `grid.rows` order, each with planet, launchpad type, character |
| Rows and order | no filter | group headers P1, P2, unknown; rows Fertilizer / Coolant, Mechanical Parts / Plasmoids |
| Alphabetical in a tier | no filter | Coolant before Mechanical Parts inside P2 |
| Cell | row Coolant, column A | A's quantity; row Fertilizer, column B: empty cell |
| Unknown launchpad | row Coolant, column C | "unknown", no number |
| Total | row Coolant | A + B quantities, C excluded |
| Footer m³ | "To bring" | per launchpad; C "unknown"; total = A + B |
| Tier filter | pick P2 | only the P2 header and its two rows; Fertilizer and Plasmoids rows gone |
| Tier filter hides a group | pick P1 | no P2 header |
| Character filter | pick Two | only column B; rows Mechanical Parts, Coolant, Plasmoids; Total = B only; Fertilizer row gone |
| Filter keeps the copy | pick Two, click copy | multibuy text still lists every launchpad total |
| Filter keeps the transfer block | pick Two | `PiSupplyStockTransfer` still receives all launchpads (same recipients as without the filter) |
| Warning scope | 7 days, pick Two | only B's capacity warning, if B is limited |
| Fall back | pick Two, refetch without B | selection is "All" |
| Long character name | 60-character name | chip and column header truncated, full name in `title` |
| Unknown tier everywhere | catalog null | one "Tier unknown" group, sorted by name, no error |

## Edge cases

- Same planet name for two colonies: columns told apart by the character line, as today (`key` stays `colonyId-pinId`).
- A type with a null name is sorted and shown as `#<typeId>`.
- No visible column after a filter combination: the table keeps its header and the Total column with no row; the existing empty state is not reused. Not reachable with the chips (each character has at least one fed launchpad), reachable with the tier filter: show the rows empty, no crash.
- Days invalid: no grid, as today.

## Existing tests contradicted or reworked

The structure of the grid changes, so these assertions are rewritten against the new structure with the same intent (never weakened):

- `PiSupplyTab.spec.ts`: "one row per launchpad" (becomes one column per launchpad), the total row tests, the unknown-row tests, `cellNumber` / `totalNumber` helpers (cell now addressed by type id and launchpad key), the capacity warning colour check (autonomy now in a footer row per launchpad).
- `piSupplyCharacter.spec.ts`: "names the character on each launchpad row" (the character is now in the column header).
- `piTierFilter.spec.ts`, block "tier filter on the launchpad table": the filter now hides product rows instead of columns.
- `piTierBadgeStockSupply.spec.ts`, block "tier badge on the supply grid": `headerOf` looked up the header of a product column; the badge is now in the product row.
- `PiSupplyPendingBlocks.spec.ts:202` and `piSupplyStockTransfer.spec.ts:174` count `pi-supply-row` as a launchpad count: they count launchpad columns instead.
- Unchanged and must stay green: every other test of `piSupplyStockTransfer.spec.ts`, `PiSupplyPendingBlocks.spec.ts`, `piSupplyHomeShortfall.spec.ts`, the `planetarySupply` util tests.

## Test ids (contract between tests and code)

`pi-supply-grid` (table, kept), `pi-supply-launchpad` (column header, `data-launchpad-key`), `pi-supply-row-character` (character line of a header, kept), `pi-supply-tier-group` (group header row, `data-tier`), `pi-supply-product-row` (`data-type-id`), `pi-supply-cell` (`data-type-id`, `data-launchpad-key`, kept), `pi-supply-total-cell` (`data-type-id`, kept), `pi-supply-bring` (per launchpad, `data-launchpad-key`, kept), `pi-supply-total-bring` (kept), `pi-supply-autonomy` (per launchpad, `data-launchpad-key`, kept), `pi-supply-character-filter` (group) with one button per chip carrying `data-character-id` (`all` for "All"), `aria-pressed`. `pi-supply-row` disappears.

## Out of scope

- Rounding (#1498) and value column (#1499): separate stacked branches. Nothing of them in this lot (no rounding field, no price).
- `PiSupplyStockTransfer`, `PiSupplyPendingBlocks`, `buildSupplyGrid`, `planLaunchpadRefill`, the API and the store.
- Persisting the filters (tier and character are session state, like the tier filter today).

## Decisions (night mode, recommendations kept)

- The character filter is display only for the grid and its totals; copy, transfer block and excluded count keep the whole set. Reason: the copy and the transfer block are the behaviour testers like, the issue says to leave the transfer block as is.
- Single-select character chips, not multi-select (mockup).
- Unknown-tier products form a last group instead of being hidden or mixed in.

## Glossary

No new term. "Launchpad", "refill", tier names (P1 to P4) already exist.
