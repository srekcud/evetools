# #1591 Keyboard access to context menus, popovers and hover-only information

Front only. Perimeter fixed by the decision of 2026-12-23: accessibility does not change the visible design (no new button, no new style). ARIA, focus, keyboard and screen reader text only.

## Rules

1. `useContextMenu.openMenu` accepts a keyboard-triggered event (`clientX = 0`, `clientY = 0`, the Menu key or Shift+F10 fires `contextmenu` with these values): the position then comes from the bounding rect of `event.currentTarget` (left, bottom), clamped in the viewport like a pointer position. A pointer event keeps its current position.
2. `useContextMenu` remembers the element focused when the menu opens. While a menu is open, Escape closes it and gives the focus back to that element. Closing by outside click does not move the focus. The Escape listener is removed when the menu closes and on unmount.
3. `MiningEntryMenu` is a `role="menu"` with `aria-label` (existing "Change status" text) and three `role="menuitem"` buttons. On mount the first item takes the focus. ArrowDown / ArrowUp move between items (wrapping), Home / End go to the ends, Escape and Tab emit `close`.
4. `MiningEntriesTable`: the row that opens the menu is the element that gets the focus back (rule 2); nothing else changes in the table.
5. Faction BPC popover (`BatchScanTab`): the badge button gets `aria-haspopup="dialog"`, `aria-expanded` (true only while its popover is open) and `aria-controls` pointing to the popover id; the popover is `role="dialog"` with an accessible name (the existing price label). Opening it puts the focus in the price input. Escape closes it and gives the focus back to the badge button. Outside click behaviour is unchanged.
6. New `components/common/HudTooltip.vue`: a `<button type="button">` trigger (renders its default slot, unstyled apart from the classes passed by the caller) and a `role="tooltip"` panel (named slot `content`, or prop `text`). The trigger has `aria-describedby` pointing to the panel. The panel opens on hover and on focus, closes on blur, on mouse leave and on Escape, and stays open while the pointer is on the panel. The panel is not rendered while closed.
7. `SkillsConfig` sync info icon and `StockpileColumn` location breakdown use `HudTooltip`. The breakdown is shown for every item that has at least one location (as today). The panels keep their current classes, so the look is the same; the triggers keep their current look (icon, dotted underline).
8. Market category pills keep their look. Each pill gets `aria-keyshortcuts="Delete"` and an `aria-describedby` to an `sr-only` hint "Right click or press Delete to hide this category" (en + fr key `market.categoryHideHint`). Delete on a focused pill toggles the exclusion like the right click does. The right click is unchanged.

## Not done (needs Sylvain)

- The "⋯" trigger button of the mining menu and the visible "hide" button of the market pills are new visible controls: not added (2026-12-23 decision). The mining entry menu is today hidden by the multi-select mode that a row click triggers; this issue does not change that.
- The `title` attributes of truncated names (`MiningSiteDetail`, `MiningOperationDetail`) are CSS truncation only: the full text is already in the DOM for assistive tech. Turning them into tab stops adds focusable elements: left as is.

## Examples

| Case | Expected |
|---|---|
| Menu key on a focused row (clientX 0, clientY 0), rect left 100 bottom 300 | menu position x 100, y 308 |
| Menu open, Escape | menu closed, focus on the row |
| Menu open, click elsewhere | menu closed, focus unchanged |
| Menu item focused, ArrowDown on the last | first item focused |
| BPC popover open, Escape | popover removed, `aria-expanded="false"`, focus on the badge |
| Tooltip trigger focused | panel rendered, `aria-describedby` = panel id |
| Tooltip open, Escape | panel removed, focus stays on the trigger |
| Pill focused, Delete | category excluded |
