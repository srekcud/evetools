import { trackEvent } from '@/analytics/trackEvent'
import { defineStore } from 'pinia'
import { ref, watch } from 'vue'
import type { IntelMapRange } from '@/types/intel'

export const INTEL_COMPANION_CHARACTER_STORAGE_KEY = 'intelCompanionCharacter'
export const INTEL_COMPANION_RANGE_STORAGE_KEY = 'intelCompanionRange'

const DEFAULT_RANGE_JUMPS: IntelMapRange = 3
const ALLOWED_RANGES: readonly IntelMapRange[] = [2, 3, 5, 8]

function recallCharacterId(): number | null {
  try {
    const stored = localStorage.getItem(INTEL_COMPANION_CHARACTER_STORAGE_KEY)
    if (stored === null) return null
    const characterId = Number(stored)
    return Number.isInteger(characterId) && characterId > 0 ? characterId : null
  } catch {
    return null
  }
}

function rememberCharacterId(characterId: number | null): void {
  try {
    if (characterId === null) localStorage.removeItem(INTEL_COMPANION_CHARACTER_STORAGE_KEY)
    else localStorage.setItem(INTEL_COMPANION_CHARACTER_STORAGE_KEY, String(characterId))
  } catch {
    return
  }
}

function recallRange(): IntelMapRange {
  try {
    const stored = localStorage.getItem(INTEL_COMPANION_RANGE_STORAGE_KEY)
    const range = ALLOWED_RANGES.find(candidate => String(candidate) === stored)
    return range ?? DEFAULT_RANGE_JUMPS
  } catch {
    return DEFAULT_RANGE_JUMPS
  }
}

function rememberRange(range: IntelMapRange): void {
  try {
    localStorage.setItem(INTEL_COMPANION_RANGE_STORAGE_KEY, String(range))
  } catch {
    return
  }
}

export const useIntelCompanionStore = defineStore('intelCompanion', () => {
  const isOpen = ref(false)
  const selectedCharacterId = ref<number | null>(recallCharacterId())
  const rangeJumps = ref<IntelMapRange>(recallRange())

  watch(selectedCharacterId, rememberCharacterId)
  watch(rangeJumps, rememberRange)

  function open(): void {
    isOpen.value = true
    trackEvent('intel_companion_opened', {})
  }

  function close(): void {
    isOpen.value = false
  }

  return { isOpen, selectedCharacterId, rangeJumps, open, close }
})
