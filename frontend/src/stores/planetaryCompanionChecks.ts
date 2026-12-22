import { defineStore } from 'pinia'
import { computed, ref } from 'vue'

export const COMPANION_CHECKS_STORAGE_KEY = 'piCompanionChecks'

function recallKeys(): string[] {
  try {
    const stored = localStorage.getItem(COMPANION_CHECKS_STORAGE_KEY)
    if (stored === null) return []
    const parsed: unknown = JSON.parse(stored)
    return Array.isArray(parsed) ? parsed.filter((key): key is string => typeof key === 'string') : []
  } catch {
    return []
  }
}

function rememberKeys(keys: readonly string[]): void {
  try {
    if (keys.length === 0) localStorage.removeItem(COMPANION_CHECKS_STORAGE_KEY)
    else localStorage.setItem(COMPANION_CHECKS_STORAGE_KEY, JSON.stringify(keys))
  } catch {
    return
  }
}

export const usePiCompanionChecksStore = defineStore('piCompanionChecks', () => {
  const keys = ref<string[]>(recallKeys())
  const checkedKeys = computed<ReadonlySet<string>>(() => new Set(keys.value))

  function isChecked(key: string): boolean {
    return checkedKeys.value.has(key)
  }

  function toggle(key: string): void {
    keys.value = isChecked(key) ? keys.value.filter(checked => checked !== key) : [...keys.value, key]
    rememberKeys(keys.value)
  }

  function retain(validKeys: readonly string[]): void {
    const valid = new Set(validKeys)
    const kept = keys.value.filter(key => valid.has(key))
    if (kept.length === keys.value.length) return
    keys.value = kept
    rememberKeys(keys.value)
  }

  return { checkedKeys, isChecked, toggle, retain }
})
