<script setup lang="ts">
import { computed, ref, useId } from 'vue'
import { useI18n } from 'vue-i18n'
import { useIndustryStore } from '@/stores/industry'
import type { CorporationStructure, StructureSearchResult } from '@/stores/industry'
import LoadingSpinner from '@/components/common/LoadingSpinner.vue'
import { useStructureEsiSearch } from '@/composables/useStructureEsiSearch'

defineProps<{
  corporationStructuresLoaded: boolean
}>()

const emit = defineEmits<{
  corporationStructureSelected: [structure: CorporationStructure]
  searchResultSelected: [result: StructureSearchResult]
}>()

const { t } = useI18n()
const uid = useId()
const store = useIndustryStore()

const selectedCorpStructure = ref<CorporationStructure | null>(null)

const importedLocationIds = computed(() => new Set(
  store.structures.flatMap(s => (s.locationId ? [s.locationId] : [])),
))

function isAlreadyImported(locationId: number): boolean {
  return importedLocationIds.value.has(locationId)
}

function corporationStructureOptionLabel(struct: CorporationStructure): string {
  const parts = [
    struct.locationName,
    `(${struct.solarSystemName || t('industry.structures.unknownSystem')})`,
  ]
  if (struct.sharedConfig) parts.push(`- ${t('industry.structures.rigsConfigured')}`)
  if (isAlreadyImported(struct.locationId)) parts.push(`- ${t('industry.structures.alreadyImportedTag')}`)
  return parts.join(' ')
}

function corporationOwnerSuffix(result: StructureSearchResult): string {
  return result.isCorporationOwned ? ` - ${t('industry.structures.corpStructure')}` : ''
}

function onCorpStructureSelected() {
  if (selectedCorpStructure.value) {
    emit('corporationStructureSelected', selectedCorpStructure.value)
    selectedCorpStructure.value = null
  }
}

const {
  esiSearchQuery,
  esiSearchResults,
  isSearchingEsi,
  showEsiSearchDropdown,
  esiSearchError,
  esiSearchIncomplete,
  onEsiSearchInput,
  selectEsiSearchResult,
  combobox,
} = useStructureEsiSearch(result => emit('searchResultSelected', result))

const {
  inputAttributes: esiInputAttributes,
  listboxAttributes: esiListboxAttributes,
  statusMessage: esiStatusMessage,
  optionAttributes: esiOptionAttributes,
  isActive: isEsiOptionActive,
  onKeydown: onEsiKeydown,
  onBlur: onEsiBlur,
} = combobox
</script>

<template>
  <div>
    <label :for="`${uid}-corp-structure`" class="block text-xs text-slate-400 mb-1">{{ t('industry.structures.corpStructures') }}</label>
    <div v-if="!corporationStructuresLoaded" class="text-xs text-slate-500">
      {{ t('common.status.loading') }}
    </div>
    <div v-else-if="store.corporationStructures.length === 0" class="text-xs text-slate-500 bg-slate-900/50 rounded-lg p-2 border border-slate-700">
      {{ t('industry.structures.noCorpStructures') }}
    </div>
    <template v-else>
      <select
        v-model="selectedCorpStructure"
        :id="`${uid}-corp-structure`"
        @change="onCorpStructureSelected"
        class="w-full px-3 py-2 bg-slate-900 border border-slate-600 rounded-lg text-slate-200 text-sm focus:outline-hidden focus:border-cyan-500"
      >
        <option :value="null">-- {{ t('industry.structures.selectStructure') }} --</option>
        <option
          v-for="struct in store.corporationStructures"
          :key="struct.locationId"
          :value="struct"
          :class="{ 'text-slate-500': isAlreadyImported(struct.locationId) }"
        >
          {{ corporationStructureOptionLabel(struct) }}
        </option>
      </select>
      <p class="text-xs text-slate-500 mt-1">
        {{ t('industry.structures.selectOrCustom') }}
      </p>
    </template>

    <!-- ESI Search -->
    <div class="mt-3 relative">
      <label :for="`${uid}-esi-search`" class="block text-xs text-slate-400 mb-1">{{ t('industry.structures.searchByNameEsi') }}</label>
      <input
        v-model="esiSearchQuery"
        v-bind="esiInputAttributes"
        :id="`${uid}-esi-search`"
        type="text"
        :placeholder="t('industry.structures.searchStructure')"
        @input="onEsiSearchInput"
        @focus="showEsiSearchDropdown = esiSearchResults.length > 0"
        @blur="onEsiBlur"
        @keydown="onEsiKeydown"
        class="w-full px-3 py-2 bg-slate-900 border border-slate-600 rounded-lg text-slate-200 text-sm focus:outline-hidden focus:border-cyan-500"
      />
      <div v-if="isSearchingEsi" class="absolute right-3 top-7">
        <LoadingSpinner size="sm" class="text-slate-400" />
      </div>

      <!-- ESI Search Dropdown -->
      <div
        v-if="showEsiSearchDropdown && esiSearchResults.length > 0"
        v-bind="esiListboxAttributes"
        class="absolute z-10 mt-1 w-full bg-slate-800 border border-slate-600 rounded-lg shadow-lg max-h-60 overflow-y-auto"
        @mousedown.prevent
      >
        <div
          v-for="(result, index) in esiSearchResults"
          :key="result.locationId"
          v-bind="esiOptionAttributes(index)"
          role="option"
          tabindex="-1"
          :aria-selected="isEsiOptionActive(index)"
          @keydown.enter.self.stop.prevent="selectEsiSearchResult(result)"
          class="w-full px-3 py-2 hover:bg-slate-700 text-left cursor-pointer"
          :class="{ 'opacity-50': isAlreadyImported(result.locationId), 'bg-slate-700': isEsiOptionActive(index) }"
          @click="selectEsiSearchResult(result)"
        >
          <div class="text-sm text-slate-200">
            {{ result.isCorporationOwned ? `★ ${result.locationName}` : result.locationName }}
            <span v-if="result.solarSystemName" class="text-slate-400">({{ result.solarSystemName }})</span>
            <span v-if="isAlreadyImported(result.locationId)" class="text-table-cell text-slate-400">- {{ t('industry.structures.alreadyImportedTag') }}</span>
          </div>
          <div class="text-xs text-slate-500">
            {{ result.structureType ? result.structureType.charAt(0).toUpperCase() + result.structureType.slice(1) : t('industry.structures.genericType') }}
            {{ corporationOwnerSuffix(result) }}
          </div>
        </div>
      </div>
      <p role="status" class="sr-only">{{ esiStatusMessage }}</p>

      <!-- ESI Search Error -->
      <div v-if="esiSearchError" class="mt-1 text-body text-amber-400">
        {{ esiSearchError }}
      </div>
      <div v-else-if="esiSearchIncomplete" class="mt-1 text-body text-amber-400">
        {{ t('industry.structures.searchIncomplete') }}
      </div>
    </div>
  </div>
</template>
