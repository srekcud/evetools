export type IntelCompanionSizeKey = 'bar' | 'compact' | 'detail'

export const INTEL_COMPANION_WINDOW_SIZES: Record<IntelCompanionSizeKey, { width: number; height: number }> = {
  bar: { width: 1240, height: 72 },
  compact: { width: 360, height: 640 },
  detail: { width: 520, height: 760 },
}

export const DEFAULT_INTEL_COMPANION_SIZE: IntelCompanionSizeKey = 'compact'
export const INTEL_COMPANION_SIZE_STORAGE_KEY = 'intelCompanion.size'

function isSizeKey(value: string): value is IntelCompanionSizeKey {
  return Object.keys(INTEL_COMPANION_WINDOW_SIZES).includes(value)
}

export function recallIntelCompanionSize(): IntelCompanionSizeKey {
  try {
    const stored = localStorage.getItem(INTEL_COMPANION_SIZE_STORAGE_KEY)
    return stored !== null && isSizeKey(stored) ? stored : DEFAULT_INTEL_COMPANION_SIZE
  } catch {
    return DEFAULT_INTEL_COMPANION_SIZE
  }
}

export function rememberIntelCompanionSize(size: IntelCompanionSizeKey): void {
  try {
    localStorage.setItem(INTEL_COMPANION_SIZE_STORAGE_KEY, size)
  } catch {
    return
  }
}
