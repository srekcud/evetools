import { defineStore } from 'pinia'
import { ref } from 'vue'
import type { IntelMapRange } from '@/types/intel'

export const INTEL_COMPANION_CHARACTER_STORAGE_KEY = 'intelCompanionCharacter'
export const INTEL_COMPANION_RANGE_STORAGE_KEY = 'intelCompanionRange'

export const useIntelCompanionStore = defineStore('intelCompanion', () => {
  const isOpen = ref(false)
  const selectedCharacterId = ref<number | null>(null)
  const rangeJumps = ref<IntelMapRange>(2)

  function open(): void {
    return
  }

  function close(): void {
    return
  }

  return { isOpen, selectedCharacterId, rangeJumps, open, close }
})
