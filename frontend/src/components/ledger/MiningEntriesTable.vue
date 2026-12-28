<script setup lang="ts">
import { ref, computed, nextTick } from 'vue'
import { useI18n } from 'vue-i18n'
import { useFormatters } from '@/composables/useFormatters'
import { useEveImages } from '@/composables/useEveImages'
import { useMiningPricing } from '@/composables/useMiningPricing'
import { useContextMenu } from '@/composables/useContextMenu'
import { useTypeNames } from '@/composables/useTypeNames'
import OpenInGameButton from '@/components/common/OpenInGameButton.vue'
import UnknownValue from '@/components/common/UnknownValue.vue'
import ValuationSourceLabel from '@/components/mining-module/ValuationSourceLabel.vue'
import type { MiningEntry } from '@/stores/ledger'
import MiningEntryMenu from './MiningEntryMenu.vue'

const props = defineProps<{
  entries: MiningEntry[]
  selectedStructureId: number | null
  selectedStructureName: string
}>()

const emit = defineEmits<{
  'update-usage': [id: string, usage: MiningEntry['usage']]
}>()

const { t } = useI18n()
const { formatIskShort, formatNumber, formatDate } = useFormatters()
const { getTypeIconUrl, onImageError } = useEveImages()
const { typeNameLabel } = useTypeNames()

const entriesRef = computed(() => props.entries)
const { getEntryValue } = useMiningPricing(entriesRef)

const UNKNOWN_YIELD_LABEL = '?'

function yieldPercentLabel(reprocessYield: number | null): string {
  return reprocessYield === null ? UNKNOWN_YIELD_LABEL : `${(reprocessYield * 100).toFixed(2)}%`
}

const structureHeaderName = computed(() => props.selectedStructureName === '' ? `#${props.selectedStructureId}` : props.selectedStructureName)

const sharedReprocessYield = computed(() => props.entries.find(entry => entry.reprocessYield !== null)?.reprocessYield ?? null)
const unknownYieldTitle = computed(() => t('ledger.mining.unknownYieldReason'))
const reprocessColumnTitle = computed(() => sharedReprocessYield.value === null ? unknownYieldTitle.value : t('ledger.mining.reprocessedColumnTitle', { yield: yieldPercentLabel(sharedReprocessYield.value) }))

// Context menu
const { menuPosition, activeMenuId: activeMenuEntryId, openMenu, closeMenu } = useContextMenu()

// Multi-select state
const selectedEntryIds = ref<Set<string>>(new Set())
const firstBulkAction = ref<HTMLButtonElement | null>(null)
const isMultiSelectMode = computed(() => selectedEntryIds.value.size > 0)

// Pagination
const currentPage = ref(1)
const itemsPerPage = 20

const totalPages = computed(() => Math.ceil(props.entries.length / itemsPerPage))
const paginatedEntries = computed(() => {
  const start = (currentPage.value - 1) * itemsPerPage
  return props.entries.slice(start, start + itemsPerPage)
})

function goToPage(page: number) {
  if (page >= 1 && page <= totalPages.value) {
    currentPage.value = page
    clearSelection()
  }
}

function toggleEntrySelection(entryId: string, event?: Event) {
  event?.stopPropagation()
  const newSet = new Set(selectedEntryIds.value)
  if (newSet.has(entryId)) {
    newSet.delete(entryId)
  } else {
    newSet.add(entryId)
  }
  selectedEntryIds.value = newSet
}

function selectAllEntries() {
  const pageIds = paginatedEntries.value.map(e => e.id)
  selectedEntryIds.value = new Set(pageIds)
}

function clearSelection() {
  selectedEntryIds.value = new Set()
  closeMenu()
}

function openEntryMenu(entry: MiningEntry, event: MouseEvent) {
  event.preventDefault()
  event.stopPropagation()

  if (activeMenuEntryId.value === entry.id) {
    clearSelection()
    return
  }

  if (isMultiSelectMode.value && !selectedEntryIds.value.has(entry.id)) {
    toggleEntrySelection(entry.id, event)
    return
  }

  if (!isMultiSelectMode.value) {
    selectedEntryIds.value = new Set([entry.id])
  }

  openMenu(entry.id, event)
}

function openEntryMenuFromStatus(entry: MiningEntry, event: MouseEvent) {
  const openedFromKeyboard = event.detail === 0
  openEntryMenu(entry, event)
  if (openedFromKeyboard) {
    nextTick(() => firstBulkAction.value?.focus())
  }
}

function handleSetUsage(usage: MiningEntry['usage']) {
  if (activeMenuEntryId.value) {
    emit('update-usage', activeMenuEntryId.value, usage)
    closeMenu({ restoreFocus: true })
  }
}

function setSelectedEntriesUsage(usage: MiningEntry['usage']) {
  for (const id of selectedEntryIds.value) {
    emit('update-usage', id, usage)
  }
  clearSelection()
}

function getUsageLabel(usage: MiningEntry['usage']): string {
  switch (usage) {
    case 'sold': return t('ledger.mining.usage.sold')
    case 'corp_project': return t('ledger.mining.usage.corpProject')
    case 'industry': return t('ledger.mining.usage.industry')
    default: return t('ledger.mining.usage.unknown')
  }
}

function getUsageColor(usage: MiningEntry['usage']): string {
  switch (usage) {
    case 'sold': return 'text-emerald-400'
    case 'corp_project': return 'text-amber-400'
    case 'industry': return 'text-blue-400'
    default: return 'text-slate-500'
  }
}

// Reset page when entries change from parent
defineExpose({ resetPage: () => { currentPage.value = 1 } })
</script>

<template>
  <!-- Multi-select action bar -->
  <div
    v-if="isMultiSelectMode"
    class="bg-slate-800 border border-cyan-500/30 rounded-xl p-4 flex items-center justify-between sticky top-0 z-10"
  >
    <div class="flex items-center gap-4">
      <span class="text-cyan-400 font-medium">{{ t('ledger.mining.nSelected', { count: selectedEntryIds.size }) }}</span>
      <button
        @click="selectAllEntries"
        class="text-sm text-slate-400 hover:text-white"
      >
        {{ t('ledger.mining.selectAll') }}
      </button>
      <button
        @click="clearSelection"
        class="text-sm text-slate-400 hover:text-white"
      >
        {{ t('common.actions.cancel') }}
      </button>
    </div>
    <div class="flex items-center gap-2">
      <span class="text-sm text-slate-400 mr-2">{{ t('ledger.mining.setAs') }} :</span>
      <button
        ref="firstBulkAction"
        data-testid="mining-bulk-sold"
        @click="setSelectedEntriesUsage('sold')"
        class="px-3 py-1.5 btn-success text-sm"
      >
        {{ t('ledger.mining.personal') }}
      </button>
      <button
        @click="setSelectedEntriesUsage('corp_project')"
        class="px-3 py-1.5 btn-warning text-sm"
      >
        {{ t('ledger.mining.corp') }}
      </button>
    </div>
  </div>

  <!-- Mining Entries Table -->
  <div class="bg-slate-900 rounded-xl border border-slate-800 overflow-hidden relative">
    <div class="px-6 py-4 border-b border-slate-800">
      <div class="flex items-center justify-between mb-2">
        <div class="flex items-center gap-3">
          <h3 class="text-lg font-semibold text-white">{{ t('ledger.mining.entries') }}</h3>
          <span class="text-xs text-slate-500">({{ t('ledger.mining.entriesCount', { count: entries.length, current: currentPage, total: totalPages }) }})</span>
        </div>
        <p class="text-xs text-slate-500">{{ t('ledger.mining.clickToChangeStatus') }}</p>
      </div>
    </div>
    <!-- Table -->
    <div class="overflow-x-auto">
      <table class="w-full">
        <thead class="bg-slate-900/50">
          <tr>
            <th class="px-4 py-3 w-10">
              <input
                type="checkbox"
                :aria-label="t('ledger.mining.selectAll')"
                :checked="selectedEntryIds.size === paginatedEntries.length && paginatedEntries.length > 0"
                :indeterminate="selectedEntryIds.size > 0 && selectedEntryIds.size < paginatedEntries.length"
                @change="selectedEntryIds.size === paginatedEntries.length ? clearSelection() : selectAllEntries()"
                class="w-4 h-4 rounded-sm border-slate-600 bg-slate-700 text-cyan-500 focus:ring-cyan-500 focus:ring-offset-slate-800"
              />
            </th>
            <th class="px-3 py-3 text-left text-xs font-medium text-slate-400 uppercase tracking-wider">{{ t('ledger.mining.date') }}</th>
            <th class="px-3 py-3 text-left text-xs font-medium text-slate-400 uppercase tracking-wider">{{ t('ledger.mining.type') }}</th>
            <th class="px-3 py-3 text-right text-xs font-medium text-slate-400 uppercase tracking-wider">{{ t('ledger.mining.qty') }}</th>
            <th class="px-3 py-3 text-right text-xs font-medium text-slate-400 uppercase tracking-wider" :title="t('ledger.mining.compressedColumnTitle')">{{ t('ledger.mining.compressedColumn') }}</th>
            <th class="px-3 py-3 text-right text-xs font-medium text-slate-400 uppercase tracking-wider" :title="reprocessColumnTitle">{{ t('ledger.mining.reprocessedColumn', { yield: yieldPercentLabel(sharedReprocessYield) }) }}</th>
            <th v-if="selectedStructureId" data-column="structure" class="px-3 py-3 text-right text-xs font-medium text-slate-400 uppercase tracking-wider" :title="t('ledger.mining.structureColumn.price')">
              <span class="block">{{ t('ledger.mining.structureColumn.label') }}</span>
              <span class="block max-w-40 ml-auto truncate normal-case tracking-normal text-slate-300" :title="selectedStructureName">{{ structureHeaderName }}</span>
              <router-link :to="{ name: 'mining-ore-value' }" :title="t('ledger.mining.structureColumn.changeTitle')" class="normal-case tracking-normal text-cyan-300 hover:text-cyan-200">{{ t('ledger.mining.structureColumn.change') }}</router-link>
            </th>
            <th class="px-3 py-3 text-right text-xs font-medium text-slate-400 uppercase tracking-wider">{{ t('ledger.mining.unitValue') }}</th>
            <th class="px-3 py-3 text-right text-xs font-medium text-slate-400 uppercase tracking-wider">{{ t('common.status.total') }}</th>
            <th class="px-3 py-3 text-left text-xs font-medium text-slate-400 uppercase tracking-wider">{{ t('ledger.mining.status') }}</th>
          </tr>
        </thead>
        <tbody class="divide-y divide-slate-800">
          <tr
            v-for="entry in paginatedEntries"
            :key="entry.id"
            class="entry-row hover:bg-slate-900/30 cursor-pointer transition-colors"
            :class="{
              'bg-slate-900/50': activeMenuEntryId === entry.id,
              'bg-cyan-900/20': selectedEntryIds.has(entry.id)
            }"
            @click="openEntryMenu(entry, $event)"
          >
            <td class="px-4 py-3 w-10" @click.stop>
              <input
                type="checkbox"
                :aria-label="typeNameLabel(entry.typeName, entry.typeId)"
                :checked="selectedEntryIds.has(entry.id)"
                @change="toggleEntrySelection(entry.id, $event)"
                class="w-4 h-4 rounded-sm border-slate-600 bg-slate-700 text-cyan-500 focus:ring-cyan-500 focus:ring-offset-slate-800"
              />
            </td>
            <td class="px-3 py-3 text-sm text-slate-300">{{ formatDate(entry.date) }}</td>
            <td class="px-3 py-3">
              <div class="flex items-center gap-2">
                <img
                  loading="lazy"
                  decoding="async"
                  width="20"
                  height="20"
                  :src="getTypeIconUrl(entry.typeId)"
                  :alt="typeNameLabel(entry.typeName, entry.typeId)"
                  class="w-5 h-5"
                  @error="onImageError"
                />
                <span class="text-sm text-white truncate max-w-[120px]" :title="typeNameLabel(entry.typeName, entry.typeId)">{{ typeNameLabel(entry.typeName, entry.typeId) }}</span>
                <OpenInGameButton type="market" :targetId="entry.typeId" />
              </div>
            </td>
            <td class="px-3 py-3 text-sm text-right text-slate-300">{{ formatNumber(entry.quantity, 0) }}</td>
            <td class="px-3 py-3 text-sm text-right">
              <span v-if="entry.compressedEquivalentPrice !== null" class="text-cyan-400" :title="t('ledger.mining.compressedUnitTitle', { name: entry.compressedTypeName, price: formatNumber(entry.compressedUnitPrice || 0, 0) })">
                {{ formatNumber(entry.compressedEquivalentPrice, 1) }}
              </span>
              <UnknownValue v-else />
            </td>
            <td class="px-3 py-3 text-sm text-right">
              <span v-if="entry.reprocessValue !== null" class="text-purple-400" :title="t('ledger.mining.reprocessedColumnTitle', { yield: yieldPercentLabel(entry.reprocessYield) })">
                {{ formatNumber(entry.reprocessValue, 2) }}
              </span>
              <UnknownValue v-else :reason="entry.reprocessYield === null ? unknownYieldTitle : undefined" />
            </td>
            <td v-if="selectedStructureId" class="px-3 py-3 text-sm text-right">
              <span v-if="entry.structureCompressedEquivalentPrice !== null" class="text-emerald-400" :title="t('ledger.mining.structureCompressedUnitTitle', { price: formatNumber(entry.structureCompressedUnitPrice, 0) })">
                {{ formatNumber(entry.structureCompressedEquivalentPrice, 1) }}
              </span>
              <span v-else-if="entry.structureUnitPrice !== null" class="text-slate-400">
                {{ formatNumber(entry.structureUnitPrice, 0) }}
              </span>
              <UnknownValue v-else />
            </td>
            <td data-column="unit-value" class="px-3 py-3 text-sm text-right">
              <div class="flex flex-col items-end gap-0.5">
                <span v-if="entry.unitValue === null" class="text-slate-500"><UnknownValue /></span>
                <span v-else class="text-slate-200">{{ formatNumber(entry.unitValue, 2) }}</span>
                <ValuationSourceLabel :source="entry.valuationSource" />
              </div>
            </td>
            <td class="px-3 py-3 text-sm text-right">
              <span v-if="getEntryValue(entry) === null" class="text-slate-500"><UnknownValue /></span>
              <span
                v-else-if="getEntryValue(entry) !== 0"
                class="font-medium text-cyan-400"
              >
                {{ formatIskShort(getEntryValue(entry)) }}
              </span>
              <span v-else class="text-slate-500">-</span>
            </td>
            <td class="px-3 py-3 text-sm">
              <button
                type="button"
                data-testid="mining-entry-status"
                :aria-label="`${t('ledger.mining.changeStatus')}: ${getUsageLabel(entry.usage)}`"
                :class="getUsageColor(entry.usage)"
                class="text-xs font-medium"
                @click.stop="openEntryMenuFromStatus(entry, $event)"
              >
                {{ getUsageLabel(entry.usage) }}
              </button>
            </td>
          </tr>
        </tbody>
      </table>
    </div>
    <div v-if="entries.length === 0" class="p-8 text-center text-slate-500">
      {{ t('ledger.mining.noData') }}
    </div>

    <!-- Pagination -->
    <div v-if="totalPages > 1" class="px-6 py-4 border-t border-slate-800 flex items-center justify-between">
      <div class="text-sm text-slate-400">
        {{ t('ledger.mining.pageRange', { from: (currentPage - 1) * itemsPerPage + 1, to: Math.min(currentPage * itemsPerPage, entries.length), total: entries.length }) }}
      </div>
      <div class="flex items-center gap-1">
        <button
          @click="goToPage(1)"
          :disabled="currentPage === 1"
          class="px-2 py-1 text-sm rounded-sm hover:bg-slate-700/50 disabled:opacity-30 disabled:cursor-not-allowed text-slate-400"
        >
          &lt;&lt;
        </button>
        <button
          @click="goToPage(currentPage - 1)"
          :disabled="currentPage === 1"
          class="px-2 py-1 text-sm rounded-sm hover:bg-slate-700/50 disabled:opacity-30 disabled:cursor-not-allowed text-slate-400"
        >
          &lt;
        </button>
        <template v-for="page in totalPages" :key="page">
          <button
            v-if="page === 1 || page === totalPages || (page >= currentPage - 1 && page <= currentPage + 1)"
            @click="goToPage(page)"
            :class="[
              'px-3 py-1 text-sm rounded-sm transition-colors',
              page === currentPage
                ? 'bg-cyan-600 text-white'
                : 'text-slate-400 hover:bg-slate-700/50'
            ]"
          >
            {{ page }}
          </button>
          <span
            v-else-if="page === currentPage - 2 || page === currentPage + 2"
            class="px-1 text-slate-500"
          >...</span>
        </template>
        <button
          @click="goToPage(currentPage + 1)"
          :disabled="currentPage === totalPages"
          class="px-2 py-1 text-sm rounded-sm hover:bg-slate-700/50 disabled:opacity-30 disabled:cursor-not-allowed text-slate-400"
        >
          &gt;
        </button>
        <button
          @click="goToPage(totalPages)"
          :disabled="currentPage === totalPages"
          class="px-2 py-1 text-sm rounded-sm hover:bg-slate-700/50 disabled:opacity-30 disabled:cursor-not-allowed text-slate-400"
        >
          &gt;&gt;
        </button>
      </div>
    </div>

    <!-- Contextual Menu -->
    <MiningEntryMenu
      v-if="activeMenuEntryId && !isMultiSelectMode"
      :entry-id="activeMenuEntryId"
      :position="menuPosition"
      @set-usage="handleSetUsage"
      @close="closeMenu({ restoreFocus: $event })"
    />
  </div>
</template>
