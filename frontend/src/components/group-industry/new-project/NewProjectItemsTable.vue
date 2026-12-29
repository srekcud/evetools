<script setup lang="ts">
import DataTable from '@/components/common/DataTable.vue'
import { computed, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { useEveImages } from '@/composables/useEveImages'
import { useFormatters } from '@/composables/useFormatters'
import { useGroupProjectReferencesStore } from '@/stores/group-industry/projectReferences'
import { useProductRelicsStore } from '@/stores/group-industry/productRelics'
import type { ProfitMarginRelic } from '@/stores/industry/types'
import type { ProjectReferenceRow } from '@/stores/group-industry/types'
import type { ProjectItem } from '@/components/group-industry/new-project/newProjectItem'

const items = defineModel<ProjectItem[]>('items', { required: true })

const { t } = useI18n()
const { getTypeIconUrl, onImageError } = useEveImages()
const { formatIskFull, formatNumber, formatDate } = useFormatters()
const referencesStore = useGroupProjectReferencesStore()
const relicsStore = useProductRelicsStore()

const totalRuns = computed(() =>
  items.value.reduce((sum, item) => sum + item.runs, 0)
)

watch(
  () => items.value.map(item => item.typeId),
  typeIds => {
    for (const typeId of typeIds) {
      if (typeId > 0) void relicsStore.fetchRelics(typeId)
    }
  },
  { immediate: true },
)

function relicsOf(productTypeId: number): ProfitMarginRelic[] {
  return relicsStore.relicsOf(productTypeId)
}

function relicLabel(relic: ProfitMarginRelic): string {
  return t('industry.margins.relicOption', {
    name: relic.name ?? t('common.unknownName'),
    probability: relic.baseProbability == null ? t('industry.inventionUnknown.label') : `${(relic.baseProbability * 100).toFixed(1)}%`,
    runs: relic.runs,
  })
}

function onRelicChange(item: ProjectItem, event: Event) {
  item.inventionSourceTypeId = Number((event.target as HTMLSelectElement).value)
}

function referencesOf(productTypeId: number): ProjectReferenceRow[] {
  const reference = referencesStore.referenceOf(productTypeId)
  return reference === undefined ? [] : [reference]
}

function referenceCostLabel(unitCost: number | null): string {
  return t('groupIndustry.modals.newProject.reference.unitCost', {
    value: unitCost === null ? t('groupIndustry.modals.newProject.reference.unknown') : formatIskFull(unitCost),
  })
}

function referenceMarginLabel(marginPercent: number | null): string {
  return t('groupIndustry.modals.newProject.reference.margin', {
    value: marginPercent === null ? t('groupIndustry.modals.newProject.reference.unknown') : `${formatNumber(marginPercent, 1)} %`,
  })
}

function removeItem(index: number) {
  items.value.splice(index, 1)
}
</script>

<template>
  <div>
    <!-- Empty state -->
    <div v-if="items.length === 0" class="bg-slate-800/30 rounded-xl border border-dashed border-slate-700 p-8 text-center">
      <svg class="w-8 h-8 mx-auto text-slate-500 mb-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M20 7l-8-4-8 4m16 0l-8 4m8-4v10l-8 4m0-10L4 7m8 4v10M4 7v10l8 4" />
      </svg>
      <p class="text-sm text-slate-500">{{ t('groupIndustry.modals.newProject.noItems') }}</p>
      <p class="text-xs text-slate-500 mt-1">{{ t('groupIndustry.modals.newProject.noItemsHint') }}</p>
    </div>

    <!-- Filled table -->
    <div v-else class="bg-slate-800/30 rounded-xl border border-slate-700 overflow-hidden">
      <DataTable>
        <table class="w-full text-sm">
          <thead>
            <tr class="text-xs text-slate-500 uppercase tracking-wider border-b border-slate-700">
              <th class="text-left py-2 px-3 w-8"></th>
              <th class="text-left py-2 px-3">{{ t('groupIndustry.modals.newProject.columnItem') }}</th>
              <th class="text-center py-2 px-2 w-16">ME</th>
              <th class="text-center py-2 px-2 w-16">TE</th>
              <th class="text-center py-2 px-2 w-20">{{ t('groupIndustry.modals.newProject.columnRuns') }}</th>
              <th class="text-center py-2 px-3 w-10"></th>
            </tr>
          </thead>
          <tbody class="divide-y divide-slate-700/50">
            <template
              v-for="(item, index) in items"
              :key="`${item.typeName}-${index}`"
            >
            <tr class="hover:bg-slate-800/30">
              <td class="py-2 px-3">
                <div class="w-8 h-8 rounded bg-slate-800 border border-slate-700 overflow-hidden">
                  <img
                    loading="lazy"
                    decoding="async"
                    v-if="item.typeId > 0"
                    :src="getTypeIconUrl(item.typeId, 32)"
                    :alt="item.typeName"
                    class="w-full h-full"
                    @error="onImageError"
                  />
                </div>
              </td>
              <td class="py-2 px-3 text-slate-200">
                <div class="flex items-center gap-2 min-w-0">
                  <span class="truncate" :title="item.typeName">{{ item.typeName }}</span>
                  <span
                    v-if="item.blueprintSource"
                    :data-testid="`item-blueprint-source-${item.typeId}`"
                    :data-blueprint-source="item.blueprintSource"
                    :title="t(`groupIndustry.modals.newProject.blueprintSource.${item.blueprintSource}Hint`)"
                    :class="[
                      'shrink-0 text-xs font-semibold px-1.5 py-0.5 rounded whitespace-nowrap',
                      item.blueprintSource === 'owned' ? 'bg-emerald-500/10 text-emerald-400' : 'bg-amber-500/10 text-amber-400',
                    ]"
                  >{{ t(`groupIndustry.modals.newProject.blueprintSource.${item.blueprintSource}`) }}</span>
                </div>
                <p
                  v-if="item.inventionDecryptorTypeId !== undefined"
                  :data-testid="`item-decryptor-${item.typeId}`"
                  class="mt-1 text-xs text-slate-500"
                >{{ t('groupIndustry.modals.newProject.inventionDecryptor', { name: item.inventionDecryptorName ?? item.inventionDecryptorTypeId }) }}</p>
                <label v-if="relicsOf(item.typeId).length > 0" class="mt-1 flex items-center gap-1 text-xs text-slate-500">{{ t('industry.margins.relicLabel') }}:
                  <select
                    :data-testid="`item-relic-select-${item.typeId}`"
                    class="min-w-0 bg-slate-800 border border-slate-700 rounded-sm text-slate-200 px-1.5 py-0.5"
                    :value="item.inventionSourceTypeId ?? relicsOf(item.typeId)[0].typeId"
                    @change="onRelicChange(item, $event)"
                  >
                    <option v-for="relic in relicsOf(item.typeId)" :key="relic.typeId" :value="relic.typeId">{{ relicLabel(relic) }}</option>
                  </select>
                </label>
              </td>
              <td class="py-2 px-2 text-center">
                <input
                  v-model.number="item.meLevel"
                  :aria-label="`${item.typeName} ME`"
                  type="number"
                  min="0"
                  max="10"
                  class="w-12 bg-slate-900 border border-slate-700 rounded px-1.5 py-1 text-xs text-slate-200 font-mono text-center focus:border-cyan-500 focus:outline-none"
                />
              </td>
              <td class="py-2 px-2 text-center">
                <input
                  v-model.number="item.teLevel"
                  :aria-label="`${item.typeName} TE`"
                  type="number"
                  min="0"
                  max="20"
                  class="w-12 bg-slate-900 border border-slate-700 rounded px-1.5 py-1 text-xs text-slate-200 font-mono text-center focus:border-cyan-500 focus:outline-none"
                />
              </td>
              <td class="py-2 px-2 text-center">
                <input
                  v-model.number="item.runs"
                  :aria-label="`${item.typeName} ${t('groupIndustry.modals.newProject.columnRuns')}`"
                  type="number"
                  min="1"
                  class="w-16 bg-slate-900 border border-slate-700 rounded px-1.5 py-1 text-xs text-slate-200 font-mono text-center focus:border-cyan-500 focus:outline-none"
                  style="font-variant-numeric: tabular-nums;"
                />
              </td>
              <td class="py-2 px-3 text-center">
                <button
                  class="text-slate-500 hover:text-red-400 transition-colors"
                  :title="t('common.actions.delete')"
                  @click="removeItem(index)"
                  :aria-label="t('common.actions.delete')"
                >
                  <svg aria-hidden="true" class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
                  </svg>
                </button>
              </td>
            </tr>
            <tr
              v-for="reference in referencesOf(item.typeId)"
              :key="reference.projectId"
              data-testid="project-reference"
              class="bg-slate-900/40"
            >
              <td></td>
              <td colspan="5" class="pb-2 px-3 text-xs text-slate-400">
                <span class="uppercase tracking-wider text-cyan-400">{{ t('groupIndustry.modals.newProject.reference.label') }}</span>
                &middot; {{ formatDate(reference.completedAt) }}
                &middot; {{ referenceCostLabel(reference.unitCost) }}
                &middot; {{ referenceMarginLabel(reference.marginPercent) }}
              </td>
            </tr>
            </template>
          </tbody>
        </table>
      </DataTable>
      <p v-if="relicsStore.error !== null" data-testid="product-relics-error" class="px-3 py-2 text-xs text-slate-500 border-t border-slate-700">
        {{ relicsStore.error }}
      </p>
      <p v-if="referencesStore.error !== null" data-testid="project-reference-error" class="px-3 py-2 text-xs text-slate-500 border-t border-slate-700">
        {{ referencesStore.error }}
      </p>
      <!-- Table Footer -->
      <div class="px-3 py-2 border-t border-slate-700 flex items-center justify-between">
        <span class="text-xs text-slate-400 font-medium">
          {{ t('groupIndustry.modals.newProject.itemsCount', items.length) }} &middot; {{ totalRuns }} {{ t('groupIndustry.modals.newProject.totalRuns') }}
        </span>
      </div>
    </div>
  </div>
</template>
