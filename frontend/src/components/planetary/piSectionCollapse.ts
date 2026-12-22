const STORAGE_KEY_PREFIX = 'pi-section-'
const COLLAPSED_VALUE = 'closed'
const EXPANDED_VALUE = 'open'

export function piSectionStorageKey(tab: string, section: string): string {
  return `${STORAGE_KEY_PREFIX}${tab}-${section}`
}

export function readPiSectionOpen(storage: Pick<Storage, 'getItem'>, tab: string, section: string): boolean {
  try {
    return storage.getItem(piSectionStorageKey(tab, section)) !== COLLAPSED_VALUE
  } catch {
    return true
  }
}

export function writePiSectionOpen(storage: Pick<Storage, 'setItem'>, tab: string, section: string, open: boolean): void {
  try {
    storage.setItem(piSectionStorageKey(tab, section), open ? EXPANDED_VALUE : COLLAPSED_VALUE)
  } catch {
    return
  }
}
