# 1596 — One Synchronise button and DataFreshness in module headers

Front only. Issue: refactor(ui): one Synchronise button and DataFreshness in module headers, wrapping toolbars.

## Rules

1. New shared `components/common/SyncButton.vue`: a `btn-secondary` button, `type="button"`, `data-testid="sync-button"`, props `loading`, `disabled`, optional `label` and `title`. Default label `common.actions.sync` ("Sync"), `common.actions.syncing` while `loading`; `label` overrides the text when given (used by the Assets cooldown). Disabled while `loading` or `disabled`. The refresh icon spins only while `loading`. The click is a native click (no emit).
2. Replace the five header buttons with `SyncButton`: PI (`views/PlanetaryInteraction.vue`), Mining (`components/ledger/MiningTab.vue`), PVE (`components/ledger/PveTab.vue`), Contracts (`components/assets/ContractsTab.vue`), Assets (`views/Assets.vue`). No header keeps `common.actions.refresh` for these buttons.
3. `DataFreshness` accepts four more sources: `pi-colonies`, `mining`, `pve`, `assets` (labels under `common.dataFreshness.sources`, EN and FR). PI, Mining, PVE and Assets show it in their header in place of the ad-hoc "last sync" line, fed by their own last sync date.
4. Expected intervals follow the scheduler: PI 1800 s, Mining 3600 s, PVE 3600 s. Assets are synced on demand, so `expectedInterval` becomes `number | null`; with `null` and a readable date the level is the new `manual` (neutral slate colour, date still shown); with no readable date the level stays `unknown` and the label shows "unknown date".
5. Contracts has no last-sync date in its payload: `SyncButton` only, no freshness line (decision logged).
6. Every header bar that carries these buttons gets `flex-wrap` and `gap-3`: PI header, Mining header, PVE header and its button group, Assets action bar, Contracts toolbar.
7. PVE toolbar: exactly one primary action, "Add expense" (`btn-primary`). "Scan purchases" becomes `btn-secondary`. "Ammo" becomes an icon-only `btn-secondary` button with `aria-label` = `pve.configAmmo` ("Configure ammo") and no visible text. The success-coloured Refresh button is replaced by `SyncButton`.
8. No i18n key, route, setting or screen is removed (old keys like `pve.lastSync` stay).
9. Direction: EVE HUD, AA contrast, no new decorative animation.

## Examples

| Surface | Before | After |
|---|---|---|
| PI header | cyan primary "Sync" + relative "Last sync 5min ago" | secondary "Sync" + `Planetary colonies · 5min ago` |
| Mining header | amber "Refresh" + absolute date | secondary "Sync" + `Mining · 1h ago` |
| PVE header, never synced | emerald "Refresh" + amber "Never synced" | secondary "Sync" + `PVE · unknown date` |
| Assets, 12 min ago | primary "Refresh" + "Synced 12min ago" | secondary "Sync" + `Assets · 12min ago` (neutral colour) |
| Assets, cooldown | disabled "Refresh available at HH:MM" | disabled SyncButton with that label |

## Edge cases

- Assets cooldown label and the syncing label keep working; the button stays disabled while refreshing, loading or blocked.
- The freshness line stays visible when the date is unknown.

## Out of scope

Heure EVE vs local time (separate audit item), other modules' headers, removing now-unused i18n keys.

## Open decisions

Contracts label: it refetches the list (no ESI call) but takes the shared "Sync" label for consistency. Sylvain may prefer "Refresh" there.
