import type { PlacedAction } from '@/stores/group-industry/types'

export interface ActionRow {
  key: string
  action: PlacedAction
  count: number
  members: PlacedAction[]
}

function identityOf(action: PlacedAction): string {
  return JSON.stringify([
    action.projectId,
    action.typeId,
    action.activityType,
    action.place.kind,
    action.place.locationId,
    action.place.unknownReason,
    action.quantity,
    action.here,
    action.access,
    action.jobs,
    action.reservedByOthers,
  ])
}

export function identicalActionRows(actions: readonly PlacedAction[]): ActionRow[] {
  const rows: ActionRow[] = []
  const rowsByIdentity = new Map<string, ActionRow>()
  for (const action of actions) {
    const identity = action.code === 'launch_job' ? identityOf(action) : null
    const known = identity === null ? undefined : rowsByIdentity.get(identity)
    if (known !== undefined) {
      known.members.push(action)
      known.count += 1
      continue
    }
    const row: ActionRow = { key: action.id, action, count: 1, members: [action] }
    rows.push(row)
    if (identity !== null) rowsByIdentity.set(identity, row)
  }
  return rows
}

export function openActionRowCount(actions: readonly PlacedAction[]): number {
  return identicalActionRows(actions).length
}
