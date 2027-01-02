import type { FlyingVerdict } from '@/stores/industry/doctrines'

export const VERDICTS: FlyingVerdict[] = ['can_fly', 'unknown', 'cannot_fly']

export const VERDICT_BADGE_CLASSES: Record<FlyingVerdict, string> = {
  can_fly: 'bg-emerald-500/10 text-emerald-400 border-emerald-500/30',
  unknown: 'bg-amber-500/10 text-amber-300 border-amber-500/30',
  cannot_fly: 'bg-red-500/10 text-red-400 border-red-500/30',
}

export const VERDICT_COUNT_CLASSES: Record<FlyingVerdict, string> = {
  can_fly: 'text-emerald-400',
  unknown: 'text-amber-300',
  cannot_fly: 'text-red-400',
}
