import { defineStore } from 'pinia'
import { computed, ref } from 'vue'

export const COMPANION_CHECKS_STORAGE_KEY = 'piCompanionChecks'

export const usePiCompanionChecksStore = defineStore('piCompanionChecks', () => {
  const keys = ref<string[]>([])
  const checkedKeys = computed<ReadonlySet<string>>(() => new Set(keys.value))

  function isChecked(key: string): boolean {
    void key
    return false
  }

  function toggle(key: string): void {
    void key
  }

  function retain(validKeys: readonly string[]): void {
    void validKeys
  }

  return { checkedKeys, isChecked, toggle, retain }
})
