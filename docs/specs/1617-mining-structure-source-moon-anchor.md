# #1617 — Mining ledger: structure column source, moon anchor, companion button label

Circuit: m. Front only, no migration, no endpoint, no scheduled task.

## Rules

1. The ledger table (`MiningEntriesTable`) receives `selectedStructureName` next to `selectedStructureId`. When a structure is selected, the Structure column header shows the label "Structure", the structure name (truncated by CSS, full name in `title`) and a router link "change" to `mining-ore-value`. When the name is empty, the header shows `#<id>`.
2. No structure selected: no Structure column, no link (unchanged).
3. `MiningTab` passes the name of `selectedStructure` from `useMiningValuationSettings`.
4. Ore value (`MiningOreValue`) stays the single place of the structure and export tax setting (`MiningValuationControls`). Settings > Mining no longer renders `MiningValuationControls`; it shows a hint and a router link to `mining-ore-value`. The market, side and form choices and the reprocessing profile stay in Settings.
5. Every "Linked moon →" link of `MiningOperationList` (operation card, archive row) targets `{ name: 'mining-moons', hash: '#extraction-<chunk id>' }`.
6. Each row of the moon chunk list (`MoonChunksTab`) carries `id="extraction-<extraction id>"`.
7. On arrival with a hash `#extraction-<id>`, `MiningMoons` waits for the extractions to load, then scrolls that row into view. No hash, or no matching row: nothing happens. The `?chunk=` query (open the creation modal) is unchanged.
8. The detach-companion button reads "Companion only" (EN) / "Compagnon seul" (FR); its `title` explanation is unchanged.

## Edge cases

- Structure name null on the profile: header `#<id>`, never a blank.
- The hash row is in a corporation folded or an exploded chunk still listed: scrolled like any other row.
- Hash of another page or unknown id: no scroll, no error.

## Out of scope

- Short-name algorithm for structures (CSS truncation only).
- Highlighting the target row.
- Export tax and valuation hint copy.

## Open decisions

- Settings loses its structure and export tax inputs: asked for by the issue ("Settings links to it"); recorded in the journal.
