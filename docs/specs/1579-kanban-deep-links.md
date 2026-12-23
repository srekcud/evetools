# #1579 Deep links to the kanban card (Todo, station page, factory)

Front only. Source: `.claude/tasks/ux-audit-2026-12-23/industry.md` §3.1, §8.1, §8.2, §8.3, §10.1. No API, no migration, no new scope.

## Rules

1. `GroupIndustryDetail` reads `?card=<key>`. On arrival `selectedCardKey` starts at that key. Once the flow grid contains a card with that key the card is selected (`data-selected="true"`, detail panel open) and scrolled into view once (`scrollIntoView({ block: 'center' })`). A key that matches no card selects nothing and raises no error. A later close of the detail panel or a click on another card behaves as today.
2. Todo rows (`TodoPlaceGroup`) link to `industry-project` with a query by action code:

| Action code | Query |
|---|---|
| `launch_job`, `source_material` | `{ card: 'action:<action.id>' }` (the key `projectFlow.ts` gives to these cards) |
| `review_contributions` | `{ tab: 'contributions' }` |
| `review_join_requests` | `{ tab: 'members' }` |

   The mapping lives in a pure function `actionRouteOf(action)` in `utils/todoPlaces.ts`.
3. `ProjectFlowCard` gets `interactive` (boolean, default `false`). When false: no `role`, no `tabindex`, no `aria-pressed`, no `cursor-pointer`. When true: `role="button"`, `tabindex="0"`, `aria-pressed`, pointer. Click and key handlers (emitting `select`) are attached only when interactive. `ProjectFlowGrid` passes `interactive` on every card. `StationView` passes `interactive` and, on `select`, navigates to `industry-project` of the row's project with `query: { card: <card.expected?.cardKey ?? card.key> }`.
4. `StationView`: when `station.here === true` and `station.todo !== null`, the `station-todo` section is rendered right under the title row (before the tiles) and not at the bottom. Otherwise it stays at the bottom. One section is rendered, never both.
5. `StationView` back control (`station-back`): when `window.history.state.back` is a project page path (`/industry/projects/<id>`, nothing after the id), it is a button that calls `router.back()` and reads "Back to the project" (`groupIndustry.station.backToProject`, FR and EN). Otherwise it is the existing link to `industry-projects` reading "Projects".
6. `FactoryStationsTable`: when `station.locationId !== null` the station name is a `router-link` to `industry-station` (`params.locationId`), same cyan style, `data-testid="factory-station-link"`. When `locationId` is null the name stays plain text (no link, no placeholder id).

## Edge cases

- `?card=` and `?tab=` can coexist; neither overrides the other.
- Card in the `planning` flow view (grid not mounted): selection state is set, nothing is scrolled, no error.
- Expected twin cards on the station page link to the source card key (same as the project grid).

## Out of scope

- No change to Todo labels (#1606, #1608), to the card detail panel, or to the Todo API.
- Deep link to a section for codes other than the four above (none exist).

## Open decisions

None. Left as is: `useOptionalTabQuery` does not write `?card=` back to the URL when the player selects another card (no history entry per click).
