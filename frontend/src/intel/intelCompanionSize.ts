export type IntelCompanionSizeKey = 'bar' | 'compact' | 'detail'

export const INTEL_COMPANION_WINDOW_SIZES: Record<IntelCompanionSizeKey, { width: number; height: number }> = {
  bar: { width: 0, height: 0 },
  compact: { width: 0, height: 0 },
  detail: { width: 0, height: 0 },
}

export const DEFAULT_INTEL_COMPANION_SIZE: IntelCompanionSizeKey = 'bar'
export const INTEL_COMPANION_SIZE_STORAGE_KEY = 'intelCompanion.size'

export function recallIntelCompanionSize(): IntelCompanionSizeKey {
  return DEFAULT_INTEL_COMPANION_SIZE
}

export function rememberIntelCompanionSize(size: IntelCompanionSizeKey): void {
  void size
}
