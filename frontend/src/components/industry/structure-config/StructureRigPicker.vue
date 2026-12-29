<script setup lang="ts">
import { toRef, useId } from 'vue'
import { useI18n } from 'vue-i18n'
import RigBonusLabels from '../RigBonusLabels.vue'
import { formatRigName } from '@/composables/structureTypes'
import { useStructureLabels } from '@/composables/useStructureLabels'
import { MAX_RIGS, MIN_RIG_QUERY_LENGTH, useStructureRigPicker } from '@/composables/useStructureRigPicker'

const props = defineProps<{
  structureType: string
}>()

const rigs = defineModel<string[]>('rigs', { required: true })

const { t } = useI18n()
const uid = useId()
const { formatTargetCategories, formatCategoryBonuses } = useStructureLabels()

const {
  rigSearchQuery,
  showRigDropdown,
  filteredRigs,
  selectedRigsInfo,
  canAddMoreRigs,
  resetRigSearch,
  addRig,
  removeRig,
  combobox,
} = useStructureRigPicker(toRef(props, 'structureType'), rigs)

const {
  inputAttributes: rigInputAttributes,
  listboxAttributes: rigListboxAttributes,
  statusMessage: rigStatusMessage,
  optionAttributes: rigOptionAttributes,
  isActive: isRigOptionActive,
  onKeydown: onRigKeydown,
  onBlur: onRigBlur,
} = combobox

defineExpose({ resetRigSearch })
</script>

<template>
  <div>
    <label :for="`${uid}-rig-search`" class="block text-xs text-slate-400 mb-2">
      {{ t('industry.structures.rigsLabel') }} - {{ rigs.length }}/{{ MAX_RIGS }}
    </label>

    <!-- Search Input -->
    <div class="relative">
      <input
        v-model="rigSearchQuery"
        v-bind="rigInputAttributes"
        :id="`${uid}-rig-search`"
        type="text"
        :placeholder="canAddMoreRigs ? t('industry.structures.searchRig') : t('industry.structures.maxRigsReached')"
        :disabled="!canAddMoreRigs"
        class="w-full px-3 py-2 bg-slate-900 border border-slate-600 rounded-lg text-slate-200 text-sm focus:outline-hidden focus:border-cyan-500 disabled:opacity-50 disabled:cursor-not-allowed"
        @focus="showRigDropdown = filteredRigs.length > 0"
        @blur="onRigBlur"
        @keydown="onRigKeydown"
        @input="showRigDropdown = true"
      />

      <!-- Dropdown -->
      <div
        v-if="showRigDropdown && filteredRigs.length > 0"
        v-bind="rigListboxAttributes"
        class="absolute z-10 mt-1 w-full bg-slate-800 border border-slate-600 rounded-lg shadow-lg max-h-60 overflow-y-auto"
        @mousedown.prevent
      >
        <div
          v-for="(rig, index) in filteredRigs"
          :key="rig.name"
          v-bind="rigOptionAttributes(index)"
          role="option"
          tabindex="-1"
          :aria-selected="isRigOptionActive(index)"
          @keydown.enter.self.stop.prevent="addRig(rig)"
          class="w-full px-3 py-2 hover:bg-slate-700 text-left cursor-pointer"
          :class="{ 'bg-slate-700': isRigOptionActive(index) }"
          @click="addRig(rig)"
        >
          <div class="flex items-center justify-between">
            <span class="text-sm text-slate-200">{{ formatRigName(rig.name) }}</span>
            <RigBonusLabels :rig="rig" class="ml-2" />
          </div>
          <div class="text-table-cell text-slate-500 mt-0.5">{{ formatTargetCategories(rig.targetCategories) }}</div>
          <div v-if="rig.categoryBonuses" class="text-table-cell text-emerald-400/80 mt-0.5">{{ t('industry.structures.categoryBonusMe', { bonuses: formatCategoryBonuses(rig.categoryBonuses) }) }}</div>
        </div>
      </div>
      <p role="status" class="sr-only">{{ rigStatusMessage }}</p>

      <!-- No results -->
      <div
        v-if="showRigDropdown && rigSearchQuery.length >= MIN_RIG_QUERY_LENGTH && filteredRigs.length === 0"
        class="absolute z-10 mt-1 w-full bg-slate-800 border border-slate-600 rounded-lg shadow-lg p-3 text-sm text-slate-400"
      >
        {{ t('industry.structures.noRigFound') }}
      </div>
    </div>

    <!-- Selected Rigs -->
    <div v-if="rigs.length > 0" class="mt-3 space-y-1">
      <div
        v-for="rigInfo in selectedRigsInfo"
        :key="rigInfo.name"
        class="bg-slate-900/50 rounded-lg px-3 py-2"
      >
        <div class="flex items-center justify-between">
          <div class="flex items-center gap-2 flex-1 min-w-0">
            <span class="text-sm text-slate-300 truncate">{{ formatRigName(rigInfo.name) }}</span>
            <RigBonusLabels :rig="rigInfo" class="shrink-0" />
          </div>
          <button
            @click="removeRig(rigInfo.name)"
            class="ml-2 p-1 text-slate-400 hover:text-red-400 hover:bg-slate-700 rounded-sm shrink-0"
            :title="t('industry.structures.removeRig')"
            :aria-label="t('industry.structures.removeRig')"
          >
            <svg aria-hidden="true" class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
            </svg>
          </button>
        </div>
        <div class="text-table-cell text-slate-500 mt-0.5">{{ formatTargetCategories(rigInfo.targetCategories) }}</div>
          <div v-if="rigInfo.categoryBonuses" class="text-table-cell text-emerald-400/80 mt-0.5">{{ t('industry.structures.categoryBonusMe', { bonuses: formatCategoryBonuses(rigInfo.categoryBonuses) }) }}</div>
      </div>
    </div>

    <p v-else class="mt-2 text-xs text-slate-500">
      {{ t('industry.structures.noRigsSelected') }}
    </p>
  </div>
</template>
