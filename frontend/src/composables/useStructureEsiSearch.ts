import { ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { useIndustryStore } from '@/stores/industry'
import type { StructureSearchResult } from '@/stores/industry'
import { useCombobox } from '@/composables/useCombobox'

const MIN_SEARCH_LENGTH = 3
const SEARCH_DEBOUNCE_MS = 500

export function useStructureEsiSearch(onResultSelected: (result: StructureSearchResult) => void) {
  const { t } = useI18n()
  const store = useIndustryStore()

  const esiSearchQuery = ref('')
  const esiSearchResults = ref<StructureSearchResult[]>([])
  const isSearchingEsi = ref(false)
  const showEsiSearchDropdown = ref(false)
  const esiSearchError = ref<string | null>(null)
  const esiSearchIncomplete = ref(false)
  let searchTimeout: number | undefined

  function onEsiSearchInput() {
    clearTimeout(searchTimeout)
    esiSearchError.value = null
    esiSearchIncomplete.value = false
    if (esiSearchQuery.value.length < MIN_SEARCH_LENGTH) {
      esiSearchResults.value = []
      showEsiSearchDropdown.value = false
      return
    }
    searchTimeout = window.setTimeout(async () => {
      isSearchingEsi.value = true
      const result = await store.searchStructures(esiSearchQuery.value)
      esiSearchResults.value = result.structures
      esiSearchError.value = result.error || null
      esiSearchIncomplete.value = result.incomplete === true
      showEsiSearchDropdown.value = result.structures.length > 0
      isSearchingEsi.value = false
    }, SEARCH_DEBOUNCE_MS) // Increased debounce to reduce API calls
  }

  function selectEsiSearchResult(result: StructureSearchResult) {
    onResultSelected(result)
    esiSearchQuery.value = ''
    esiSearchResults.value = []
    showEsiSearchDropdown.value = false
  }

  const combobox = useCombobox({
    items: esiSearchResults,
    isOpen: showEsiSearchDropdown,
    label: () => t('industry.structures.searchByNameEsi'),
    onSelect: selectEsiSearchResult,
  })

  return {
    esiSearchQuery,
    esiSearchResults,
    isSearchingEsi,
    showEsiSearchDropdown,
    esiSearchError,
    esiSearchIncomplete,
    onEsiSearchInput,
    selectEsiSearchResult,
    combobox,
  }
}
