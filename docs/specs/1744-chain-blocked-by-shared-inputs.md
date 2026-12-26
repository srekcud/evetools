# #1744 : a job is blocked while any job producing one of its inputs is unfinished

## Rules

1. A job line of the component or product stage is `blocked` when no job of its own is in progress or delivered and at least one component line producing one of its recipe inputs is not `done`.
2. The producers of a job's inputs come from the recipe (`ChainRecipeIngredients::producedIngredientsOf()` of the job type), not from the single `parentTypeId` of the input line, so every consumer of a shared intermediate is blocked, not only its first consumer.
3. The existing parent-based dependency stays: a component whose `parentTypeId` points to a job still blocks that job.
4. Order of checks is unchanged: done, then active, then blocked, then material supply.
5. An input produced by several component lines blocks until all of them are done.

## Examples

| Lines | Statuses |
|---|---|
| Product consumes A and B; A and B both consume C; C listed under A only; C not done | C `todo`, A `blocked`, B `blocked`, product `blocked` |
| Same, C marked done for all its runs | C `done`, A `todo`, B `todo` |
| B already running | B `active` |

## Out of scope

Companion front code: it already shows the badge for every `blocked` node.
