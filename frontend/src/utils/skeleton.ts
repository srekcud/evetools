export const SKELETON_MAX_COUNT = 8
export const SKELETON_DEFAULT_ROWS = 6
export const SKELETON_DEFAULT_CARDS = 3
export const SKELETON_REVEAL_DELAY_MS = 150

export interface SkeletonColumn {
  label: string
  kind?: 'lead' | 'thumb' | 'value'
  align?: 'start' | 'end'
  width?: string
  cellClass?: string
}

export function skeletonCount(lastKnownCount: number | undefined, fallback: number): number {
  if (lastKnownCount === undefined || !Number.isInteger(lastKnownCount) || lastKnownCount < 1) return fallback
  return Math.min(lastKnownCount, SKELETON_MAX_COUNT)
}
