# #1587 — Keyboard access for clickable rows and cells

Front only, no migration, no endpoint. Source: `.claude/tasks/ux-audit-2026-12-23/accessibility.md` C2. Models already in the code: `MiningOperationList.vue` and `MiningSiteHistory.vue` (name in a `router-link` with `@click.stop`, row click kept).

## Rules

1. A row click stays as a mouse convenience. Every row or cell that reacts to a click also holds a native control (button, radio, `router-link`) that does the same thing and is reachable with Tab, Enter and Space. The control carries `@click.stop` so the action runs once.
2. `MarketResultsTable`: the type name is a `<button type="button">` emitting `select` with the type id; the open-in-game button stays outside it.
3. `PiProductionTable`: the tier label is a button with `aria-expanded` (`true` when the tier is open) toggling the tier.
4. `BatchScanTab`: the type name is a button that does what the row click does (margins navigation intent). Each sortable header holds a button toggling the sort and the `th` carries `aria-sort` (`ascending`, `descending`, `none`).
5. `MiningEntriesTable`: the Status cell is a button (same look as the status label today, no chevron, accessible name `ledger.mining.changeStatus: <status>`) that does what the row click does: selects the entry and shows the selection bar with its usage actions. Activated from the keyboard (click with `detail` 0), it moves the focus to the first usage action of the bar; a mouse click leaves the focus alone. `MiningEntryMenu` is not touched: it is never rendered today because the row click puts the entry in selection mode, which hides it (decision, see journal).
6. `ProjectSetupSourcing`: the radios are reachable with Tab (no `tabindex="-1"`), share one `name` per row, and choose on `change`. The cell click stays.
7. `DistributionTable`: the pilot name and the show/hide breakdown line form one button with `aria-expanded`.
8. `InventionOptionsPanel`: each row holds a native radio, visually hidden, with the existing circle kept as decoration (one shared `name`, accessible name = decryptor name, or the "none" label), checked for the selected option, emitting `select-decryptor` on `change`.
9. `ProjectsOverviewTable`: the project name is a `router-link` to `industry-project` (middle click and Ctrl+click work, a link is announced); the row no longer carries `tabindex` or `keydown.enter`; the row click still emits `open`.
10. `ProjectSetupStepBar`: the steps are an `<ol>` of `<li>`, the active one has `aria-current="step"`; the nav is named by `groupIndustry.setup.stepBarLabel` (en and fr).
11. Static check `tests/architecture/clickableElementsAreKeyboardReachable.spec.ts`: no `tr`, `td`, `th`, `div`, `span`, `li`, `p`, `section` or `article` of `src/**/*.vue` has a click handler unless it has a `role`, a key listener, or contains a `button`, `a`, `router-link`, `input`, `select` or `textarea`. A bare `@click.stop` (no handler) does not count.

## Examples

| Component | Input | Result |
|---|---|---|
| PiProductionTable | Tab to the P2 button, Enter | tier opens, `aria-expanded="true"` |
| InventionOptionsPanel | change on the radio of "Optimized Attainment" | emits `select-decryptor` with that option |
| ProjectsOverviewTable | project name | `<a href="/industry/projects/<id>">` |
| MiningEntriesTable | click on the status button | entry selected once (the row handler does not run twice) |

## Edge cases

- A tier without products keeps its row and button (expanding shows nothing, as today).
- Sort buttons keep the existing sort icons.

## Out of scope

Making `MiningEntryMenu` render (dead code since the selection mode hides it), modal backdrops (they have a `role`), any visual change (look kept: no chevron, no new hover or colour; the decryptor radio is a visually hidden native radio over the same circle).
