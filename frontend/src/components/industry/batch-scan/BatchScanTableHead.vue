<script setup lang="ts">
import { useI18n } from 'vue-i18n'
import type { SortKey } from '@/composables/useBatchScanResults'

const props = defineProps<{
  sortKey: SortKey
  sortAsc: boolean
  allVisibleSelected: boolean
}>()

const emit = defineEmits<{
  sort: [key: SortKey]
  toggleAll: []
}>()

const { t } = useI18n()

function sortAriaOf(key: SortKey): 'ascending' | 'descending' | 'none' {
  if (props.sortKey !== key) return 'none'
  return props.sortAsc ? 'ascending' : 'descending'
}
</script>

<template>
  <thead>
    <tr class="border-b border-slate-700 text-slate-400 text-xs uppercase tracking-wider">
      <th class="text-center py-2.5 px-2 w-8">
        <input
          type="checkbox"
          class="accent-cyan-500 cursor-pointer"
          :checked="allVisibleSelected"
          :aria-label="t('industry.scanner.batch.selectAllRows')"
          data-testid="scan-select-all"
          @click.stop="emit('toggleAll')"
        />
      </th>
      <th class="text-center py-2.5 px-2 w-8">{{ t('industry.scanner.batch.rank') }}</th>
      <th class="text-left py-2.5 px-3 w-10"></th>
      <th class="text-left py-2.5 px-3" :aria-sort="sortAriaOf('typeName')">
        <button type="button" class="select-none uppercase tracking-wider hover:text-slate-200" @click="emit('sort', 'typeName')">
          {{ t('industry.scanner.batch.itemName') }}
          <svg class="w-3 h-3 inline ml-0.5 opacity-30" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 16V4m0 0L3 8m4-4l4 4m6 0v12m0 0l4-4m-4 4l-4-4" /></svg>
        </button>
      </th>
      <th class="text-center py-2.5 px-2" :aria-sort="sortAriaOf('categoryLabel')">
        <button type="button" class="select-none uppercase tracking-wider hover:text-slate-200" @click="emit('sort', 'categoryLabel')">
          {{ t('industry.scanner.batch.category') }}
        </button>
      </th>
      <th class="text-right py-2.5 px-3" :aria-sort="sortAriaOf('marginPercent')">
        <button type="button" class="select-none uppercase tracking-wider hover:text-slate-200" @click="emit('sort', 'marginPercent')">
          {{ t('industry.scanner.batch.marginPercent') }}
          <svg class="w-3 h-3 inline ml-0.5 opacity-30" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 16V4m0 0L3 8m4-4l4 4m6 0v12m0 0l4-4m-4 4l-4-4" /></svg>
        </button>
      </th>
      <th class="text-right py-2.5 px-3" :aria-sort="sortAriaOf('profitPerUnit')">
        <button type="button" class="select-none uppercase tracking-wider hover:text-slate-200" @click="emit('sort', 'profitPerUnit')">
          {{ t('industry.scanner.batch.profitUnit') }}
        </button>
      </th>
      <th class="text-right py-2.5 px-3" :aria-sort="sortAriaOf('dailyVolume')">
        <button type="button" class="select-none uppercase tracking-wider hover:text-slate-200" @click="emit('sort', 'dailyVolume')">
          {{ t('industry.scanner.batch.dailyVol') }}
        </button>
      </th>
      <th class="text-right py-2.5 px-3" :aria-sort="sortAriaOf('iskPerDay')">
        <button type="button" class="select-none uppercase tracking-wider hover:text-slate-200" @click="emit('sort', 'iskPerDay')">
          <span class="text-cyan-400">{{ t('industry.scanner.batch.estIskDay') }}</span>
          <svg v-if="sortKey === 'iskPerDay'" class="w-3 h-3 inline ml-0.5 text-cyan-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" :d="sortAsc ? 'M5 10l7-7m0 0l7 7m-7-7v18' : 'M19 14l-7 7m0 0l-7-7m7 7V3'" />
          </svg>
        </button>
      </th>
      <th class="text-right py-2.5 px-3" :aria-sort="sortAriaOf('materialCost')">
        <button type="button" class="select-none uppercase tracking-wider hover:text-slate-200" @click="emit('sort', 'materialCost')">
          {{ t('industry.scanner.batch.matCost') }}
        </button>
      </th>
      <th class="text-right py-2.5 px-3" :aria-sort="sortAriaOf('exportCost')">
        <button type="button" class="select-none uppercase tracking-wider hover:text-slate-200" @click="emit('sort', 'exportCost')">
          {{ t('industry.scanner.batch.exportCost') }}
        </button>
      </th>
      <th class="text-right py-2.5 px-3" :aria-sort="sortAriaOf('importCost')">
        <button type="button" class="select-none uppercase tracking-wider hover:text-slate-200" @click="emit('sort', 'importCost')">
          {{ t('industry.scanner.batch.importCost') }}
        </button>
      </th>
      <th class="text-right py-2.5 px-3" :aria-sort="sortAriaOf('sellPrice')">
        <button type="button" class="select-none uppercase tracking-wider hover:text-slate-200" @click="emit('sort', 'sellPrice')">
          {{ t('industry.scanner.batch.sellPrice') }}
        </button>
      </th>
      <th class="text-center py-2.5 px-2">{{ t('industry.scanner.batch.me') }}</th>
      <th class="text-center py-2.5 px-3">{{ t('industry.scanner.batch.activity') }}</th>
    </tr>
  </thead>
</template>
