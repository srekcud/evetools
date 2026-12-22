import { defineStore } from 'pinia'
import { ref, watch } from 'vue'

export const PI_COMPANION_CHARACTER_STORAGE_KEY = 'piCompanionCharacter'

function recallCharacterId(): number | null {
  try {
    const stored = localStorage.getItem(PI_COMPANION_CHARACTER_STORAGE_KEY)
    if (stored === null) return null
    const characterId = Number(stored)
    return Number.isInteger(characterId) && characterId > 0 ? characterId : null
  } catch {
    return null
  }
}

function rememberCharacterId(characterId: number | null): void {
  try {
    if (characterId === null) localStorage.removeItem(PI_COMPANION_CHARACTER_STORAGE_KEY)
    else localStorage.setItem(PI_COMPANION_CHARACTER_STORAGE_KEY, String(characterId))
  } catch {
    return
  }
}

export const usePiCompanionStore = defineStore('piCompanion', () => {
  const isOpen = ref(false)
  const selectedCharacterId = ref<number | null>(recallCharacterId())

  watch(selectedCharacterId, rememberCharacterId)

  function open(): void {
    isOpen.value = true
  }

  function close(): void {
    isOpen.value = false
  }

  return { isOpen, selectedCharacterId, open, close }
})
