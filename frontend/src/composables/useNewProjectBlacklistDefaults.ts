import { ref, type Ref } from 'vue'
import { useBlacklistStore } from '@/stores/industry/blacklist'

type BlacklistCategory = {
  id: string
  checked: boolean
}

const BLACKLIST_CATEGORY_IDS = [
  'advanced_components',
  'capital_components',
  'advanced_capital_components',
  'hybrid_components',
  'fuel_blocks',
  'tools',
  'simple_reactions',
  'complex_reactions',
  'hybrid_reactions',
  'biochem_reactions',
]

export function useNewProjectBlacklistDefaults(excludesInvention: Ref<boolean>, excludesInventionChosen: Ref<boolean>) {
  const blacklistStore = useBlacklistStore()

  const blacklistCategories = ref<BlacklistCategory[]>(BLACKLIST_CATEGORY_IDS.map(id => ({ id, checked: false })))
  const blacklistDefaultsUnavailable = ref(false)

  async function applyBlacklistDefaults() {
    blacklistDefaultsUnavailable.value = false
    try {
      await blacklistStore.fetchBlacklist()
    } catch {
      blacklistDefaultsUnavailable.value = true
      return
    }
    const settingsCategories = blacklistStore.blacklist?.categories
    if (settingsCategories === undefined) {
      blacklistDefaultsUnavailable.value = true
      return
    }
    if (!excludesInventionChosen.value) {
      excludesInvention.value = blacklistStore.blacklist?.excludeInvention === true
    }
    const blacklistedKeys = new Set(settingsCategories.filter(category => category.blacklisted).map(category => category.key))
    blacklistCategories.value.forEach(cat => {
      cat.checked = blacklistedKeys.has(cat.id)
    })
  }

  function reset() {
    blacklistDefaultsUnavailable.value = false
    blacklistCategories.value.forEach(cat => {
      cat.checked = false
    })
  }

  return { blacklistCategories, blacklistDefaultsUnavailable, applyBlacklistDefaults, reset }
}
