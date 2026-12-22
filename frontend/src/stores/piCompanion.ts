import { defineStore } from 'pinia'
import { ref } from 'vue'

export const PI_COMPANION_CHARACTER_STORAGE_KEY = 'piCompanionCharacter'

export const usePiCompanionStore = defineStore('piCompanion', () => {
  const isOpen = ref(false)
  const selectedCharacterId = ref<number | null>(null)

  function open(): void {
    return
  }

  function close(): void {
    return
  }

  return { isOpen, selectedCharacterId, open, close }
})
