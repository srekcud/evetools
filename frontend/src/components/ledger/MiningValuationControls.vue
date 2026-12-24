<script setup lang="ts">
import { ref } from 'vue'
import { useI18n } from 'vue-i18n'
import FormField from '@/components/common/FormField.vue'
import { VOLUME_UNIT } from '@/composables/useFormatters'
import LoadingSpinner from '@/components/common/LoadingSpinner.vue'
import StructureSearch from '@/components/common/StructureSearch.vue'
import { useAuthStore } from '@/stores/auth'
import type { SelectedStructure } from '@/composables/useMiningValuationSettings'

interface StructureSearchResult {
  id: number
  name: string
  typeId: number | null
}

const MIN_QUERY_LENGTH = 2

const props = defineProps<{
  structure: SelectedStructure
  exportTax: number
}>()

const emit = defineEmits<{
  select: [structure: SelectedStructure]
  clear: []
  'update:exportTax': [value: number]
}>()

const { t } = useI18n()
const authStore = useAuthStore()

const isSyncingStructure = ref(false)
const hasSyncFailed = ref(false)

async function searchStructures(query: string): Promise<StructureSearchResult[]> {
  const response = await fetch(`/api/shopping-list/search-structures?q=${encodeURIComponent(query)}`, {
    headers: {
      'Authorization': `Bearer ${authStore.token}`,
      'Accept': 'application/json',
    },
  })
  if (!response.ok) {
    throw new Error(`Structure search failed with status ${response.status}`)
  }
  return (await response.json() as { results: StructureSearchResult[] }).results
}

function selectStructure(structure: StructureSearchResult) {
  emit('select', { id: structure.id, name: structure.name })
}

function clearStructure() {
  emit('clear')
}

async function syncStructureMarket() {
  if (!props.structure.id) return
  isSyncingStructure.value = true
  hasSyncFailed.value = false
  try {
    const response = await fetch('/api/shopping-list/sync-structure-market', {
      method: 'POST',
      headers: {
        'Content-Type': 'application/json',
        'Authorization': `Bearer ${authStore.token}`,
        'Accept': 'application/json',
      },
      body: JSON.stringify({ structureId: props.structure.id }),
    })
    if (!response.ok) throw new Error('Sync failed')
  } catch {
    hasSyncFailed.value = true
  } finally {
    isSyncingStructure.value = false
  }
}

function onExportTaxInput(event: Event) {
  const value = parseFloat((event.target as HTMLInputElement).value)
  if (!isNaN(value)) emit('update:exportTax', value)
}

function onExportTaxBlur(event: Event) {
  (event.target as HTMLInputElement).value = props.exportTax.toFixed(0)
}
</script>

<template>
  <div class="flex flex-wrap items-center gap-x-4 gap-y-2">
    <FormField :label="`${t('ledger.mining.exportTax')} :`" inline>
      <template #default="{ id, describedBy, invalid }">
        <input
          :id="id"
          :aria-describedby="describedBy"
          :aria-invalid="invalid"
          type="number"
          :value="exportTax.toFixed(0)"
          min="0"
          step="100"
          class="w-20 bg-slate-800/50 border border-slate-600 rounded-lg px-2 py-2 text-sm text-slate-200 text-right focus:outline-hidden focus:border-cyan-500/50"
          :title="t('ledger.mining.exportTaxTooltip')"
          @change="onExportTaxInput"
          @blur="onExportTaxBlur"
        />
        <span class="text-xs text-slate-500">ISK/{{ VOLUME_UNIT }}</span>
      </template>
    </FormField>

    <div class="flex min-w-0 items-center gap-2">
      <span class="text-xs text-slate-500">{{ t('ledger.mining.structureLabel') }} :</span>
      <StructureSearch
        class="min-w-0"
        :search="searchStructures"
        :item-key="result => result.id"
        :item-label="result => result.name"
        :label="t('ledger.mining.structureLabel')"
        :placeholder="structure.id ? structure.name : 'C-J6MT - 1st Taj Mahgoon (defaut)'"
        :title="structure.id ? structure.name : undefined"
        :min-length="MIN_QUERY_LENGTH"
        :input-class="[
          'w-full max-w-80 sm:w-80 rounded-lg pl-3 pr-10 py-2 text-sm truncate focus:outline-hidden',
          structure.id
            ? 'bg-slate-800/50 border-2 border-cyan-500/50 text-cyan-400 placeholder-cyan-400'
            : 'bg-slate-800/50 border border-slate-600 text-slate-200 placeholder-slate-400 focus:border-cyan-500/50'
        ]"
        list-class="absolute z-50 top-full left-0 right-0 mt-1 bg-slate-800 border border-slate-600 rounded-lg shadow-xl max-h-60 overflow-y-auto"
        option-class="w-full px-3 py-2 text-left text-sm text-slate-200 hover:bg-slate-700/50 first:rounded-t-lg last:rounded-b-lg cursor-pointer"
        @select="selectStructure"
      >
        <template #adornments="{ query, isSearching, reset }">
          <div class="absolute right-2 top-1/2 -translate-y-1/2 flex items-center">
            <LoadingSpinner v-if="isSearching" size="sm" class="text-cyan-400" />
            <button
              v-else-if="structure.id || query"
              type="button"
              class="text-slate-400 hover:text-slate-200"
              :title="t('industry.shoppingTab.resetToDefault')"
              :aria-label="t('industry.shoppingTab.resetToDefault')"
              @click="clearStructure(); reset()"
            >
              <svg aria-hidden="true" class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
              </svg>
            </button>
          </div>
        </template>
      </StructureSearch>
      <button
        v-if="structure.id"
        :disabled="isSyncingStructure"
        class="px-2 py-2 bg-slate-700 hover:bg-slate-600 rounded-lg text-slate-300 text-sm disabled:opacity-50"
        :title="t('ledger.mining.syncStructure')"
        :aria-label="t('ledger.mining.syncStructure')"
        @click="syncStructureMarket"
      >
        <svg aria-hidden="true" :class="['w-4 h-4', isSyncingStructure ? 'animate-spin' : '']" fill="none" stroke="currentColor" viewBox="0 0 24 24">
          <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"/>
        </svg>
      </button>
    </div>
    <p v-if="hasSyncFailed" role="alert" class="w-full text-xs text-red-300">{{ t('ledger.mining.syncStructureFailed') }}</p>
  </div>
</template>
