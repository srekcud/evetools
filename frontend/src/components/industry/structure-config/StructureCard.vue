<script setup lang="ts">
import { ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { useIndustryStore } from '@/stores/industry'
import type { StructureConfig } from '@/stores/industry'
import { ApiError } from '@/services/api'
import { formatRigName, hullsOf, securityLabels } from '@/composables/structureTypes'
import { useStructureLabels } from '@/composables/useStructureLabels'

const props = defineProps<{
  structure: StructureConfig
}>()

defineEmits<{
  edit: []
  delete: []
}>()

const { t } = useI18n()
const store = useIndustryStore()
const { structureTypeLabels, formatFacilityTaxRate } = useStructureLabels()

const hullPick = ref('')
const hullError = ref<string | null>(null)

function isPositive(bonus: number | null): boolean {
  return bonus !== null && bonus > 0
}

async function applyHull() {
  const hull = hullPick.value
  if (!hull) return
  hullError.value = null
  try {
    await store.updateStructure(props.structure.id, { structureType: hull as StructureConfig['structureType'] })
  } catch (e) {
    hullError.value = e instanceof ApiError ? e.message : t('industry.structures.saveError')
  }
}
</script>

<template>
  <div class="bg-slate-800/50 rounded-lg p-4 border border-slate-700 hover:border-slate-600">
    <div class="flex items-start justify-between">
      <div class="flex-1">
        <div class="flex items-center gap-2">
          <h4 class="text-sm font-medium text-slate-200">{{ structure.name }}</h4>
          <span
            v-if="structure.isCorporationStructure"
            class="px-1.5 py-0.5 bg-cyan-900/50 text-cyan-400 text-xs rounded-sm border border-cyan-700/50"
          >
            {{ t('industry.structures.corpBadge') }}
          </span>
        </div>
        <p class="text-xs text-slate-500 mt-1">
          {{ structureTypeLabels[structure.structureType] }} -
          {{ securityLabels[structure.securityType] }}
        </p>
        <p class="text-xs text-slate-500 mt-1">
          {{ t('industry.structures.facilityTax') }}
          <span v-if="structure.facilityTaxRate != null" class="text-slate-300">{{ formatFacilityTaxRate(structure.facilityTaxRate) }}</span>
          <span
            v-else-if="structure.structureType !== 'station'"
            :data-testid="`facility-tax-warning-${structure.id}`"
            class="font-medium text-amber-400"
          >{{ t('industry.structures.facilityTaxNotSet') }}</span>
          <span v-else class="italic">{{ t('industry.structures.facilityTaxNotSet') }}</span>
        </p>
        <div class="flex flex-wrap gap-x-4 gap-y-1 mt-2">
          <template v-if="structure.manufacturingMaterialBonus > 0 || isPositive(structure.manufacturingTimeBonus)">
            <div>
              <span class="text-xs text-slate-500">{{ t('industry.structures.cardBonus.meManufacturing') }}</span>
              <span class="text-sm text-emerald-400 ml-1">-{{ structure.manufacturingMaterialBonus }}%</span>
            </div>
            <div v-if="structure.manufacturingTimeBonus !== null">
              <span class="text-xs text-slate-500">{{ t('industry.structures.cardBonus.teManufacturing') }}</span>
              <span class="text-sm text-amber-400 ml-1">-{{ structure.manufacturingTimeBonus }}%</span>
            </div>
          </template>
          <template v-if="structure.reactionMaterialBonus > 0 || isPositive(structure.reactionTimeBonus)">
            <div>
              <span class="text-xs text-slate-500">{{ t('industry.structures.cardBonus.meReactions') }}</span>
              <span class="text-sm text-emerald-400 ml-1">-{{ structure.reactionMaterialBonus }}%</span>
            </div>
            <div v-if="structure.reactionTimeBonus !== null">
              <span class="text-xs text-slate-500">{{ t('industry.structures.cardBonus.teReactions') }}</span>
              <span class="text-sm text-amber-400 ml-1">-{{ structure.reactionTimeBonus }}%</span>
            </div>
          </template>
        </div>
        <div
          v-if="structure.hullToSpecify"
          :data-testid="`hull-to-specify-warning-${structure.id}`"
          class="mt-2 rounded-lg border border-amber-500/40 bg-amber-500/10 p-2"
        >
          <p class="text-sm font-medium text-amber-400">{{ t('industry.structures.hullToSpecify.title') }}</p>
          <p class="text-xs text-amber-300">{{ t('industry.structures.hullToSpecify.hint') }}</p>
          <div class="mt-2 flex flex-wrap items-center gap-2">
            <select
              v-model="hullPick"
              :data-testid="`hull-to-specify-select-${structure.id}`"
              :aria-label="t('industry.structures.hullToSpecify.pick')"
              class="rounded-sm border border-slate-600 bg-slate-900 px-2 py-1 text-xs text-slate-200"
            >
              <option value="">{{ t('industry.structures.hullToSpecify.pick') }}</option>
              <option v-for="hull in hullsOf(structure)" :key="hull" :value="hull">{{ structureTypeLabels[hull] }}</option>
            </select>
            <button
              type="button"
              :data-testid="`hull-to-specify-apply-${structure.id}`"
              :disabled="!hullPick"
              class="rounded-sm bg-amber-500/20 px-2 py-1 text-xs text-amber-300 hover:bg-amber-500/30 disabled:opacity-50"
              @click="applyHull"
            >
              {{ t('industry.structures.hullToSpecify.apply') }}
            </button>
          </div>
          <p v-if="hullError" class="mt-1 text-xs text-red-400">{{ hullError }}</p>
        </div>
        <div v-if="structure.rigs.length > 0" class="mt-2 flex flex-wrap gap-1">
          <span
            v-for="rig in structure.rigs"
            :key="rig"
            class="px-2 py-0.5 bg-slate-700 text-slate-300 text-xs rounded-sm"
          >
            {{ formatRigName(rig) }}
          </span>
        </div>
      </div>
      <div class="flex items-center gap-2">
        <button
          @click="$emit('edit')"
          class="p-1.5 text-slate-400 hover:text-slate-200 hover:bg-slate-700 rounded-sm"
          :title="t('common.actions.edit')"
          :aria-label="t('common.actions.edit')"
        >
          <svg aria-hidden="true" class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z" />
          </svg>
        </button>
        <button
          @click="$emit('delete')"
          class="p-1.5 text-slate-400 hover:text-red-400 hover:bg-slate-700 rounded-sm"
          :title="t('common.actions.delete')"
          :aria-label="t('common.actions.delete')"
        >
          <svg aria-hidden="true" class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16" />
          </svg>
        </button>
      </div>
    </div>
  </div>
</template>
