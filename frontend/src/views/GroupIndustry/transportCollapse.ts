const STORAGE_KEY_PREFIX = 'group-industry-transport-'
const COLLAPSED_VALUE = 'closed'
const EXPANDED_VALUE = 'open'

export function transportCollapsedStorageKey(projectId: string): string {
  return `${STORAGE_KEY_PREFIX}${projectId}`
}

export function readTransportCollapsed(storage: Pick<Storage, 'getItem'>, projectId: string): boolean {
  try {
    return storage.getItem(transportCollapsedStorageKey(projectId)) === COLLAPSED_VALUE
  } catch {
    return false
  }
}

export function writeTransportCollapsed(storage: Pick<Storage, 'setItem'>, projectId: string, collapsed: boolean): void {
  try {
    storage.setItem(transportCollapsedStorageKey(projectId), collapsed ? COLLAPSED_VALUE : EXPANDED_VALUE)
  } catch {
    return
  }
}
