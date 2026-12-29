<script setup lang="ts">
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import type { StructureBonusPreview } from '@/stores/industry'
import { isEngineeringComplexType, isRefineryType } from '@/composables/structureTypes'

const props = defineProps<{
  preview: StructureBonusPreview | null
  failed: boolean
  structureType: string
}>()

const { t } = useI18n()

const isRefinery = computed(() => isRefineryType(props.structureType))
const isEngineeringComplex = computed(() => isEngineeringComplexType(props.structureType))

function previewTimeBonus(key: 'manufacturingTimeBonus' | 'reactionTimeBonus'): string {
  const preview = props.preview
  if (!preview) return '…'
  const bonus = preview[key]
  return bonus === null ? t('industry.structures.hullToSpecify.previewValue') : `-${bonus}%`
}
</script>

<template>
  <div class="bg-slate-900/50 rounded-lg p-3 border border-slate-700">
    <p class="text-body text-slate-400 mb-2">{{ t('industry.structures.bonusPreview') }}</p>
    <div class="space-y-2">
      <div v-if="isEngineeringComplex" class="flex flex-wrap gap-4">
        <div>
          <span class="text-xs text-slate-500">{{ t('industry.structures.previewBonus.meManufacturing') }}</span>
          <span class="text-sm text-emerald-400 ml-1">{{ preview ? `-${preview.manufacturingMaterialBonus}%` : '…' }}</span>
        </div>
        <div>
          <span class="text-xs text-slate-500">{{ t('industry.structures.previewBonus.teManufacturing') }}</span>
          <span class="text-sm text-amber-400 ml-1">{{ previewTimeBonus('manufacturingTimeBonus') }}</span>
        </div>
      </div>
      <div v-if="isRefinery" class="flex flex-wrap gap-4">
        <div>
          <span class="text-xs text-slate-500">{{ t('industry.structures.previewBonus.meReactions') }}</span>
          <span class="text-sm text-emerald-400 ml-1">{{ preview ? `-${preview.reactionMaterialBonus}%` : '…' }}</span>
        </div>
        <div>
          <span class="text-xs text-slate-500">{{ t('industry.structures.previewBonus.teReactions') }}</span>
          <span class="text-sm text-amber-400 ml-1">{{ previewTimeBonus('reactionTimeBonus') }}</span>
        </div>
      </div>
      <div v-if="structureType === 'station'" class="text-slate-500 text-sm">
        {{ t('industry.structures.npcNoBonus') }}
      </div>
      <p v-if="failed" class="text-sm text-amber-400">
        {{ t('industry.structures.bonusPreviewUnavailable') }}
      </p>
    </div>
  </div>
</template>
