<script setup lang="ts">
import { useI18n } from 'vue-i18n'
import { INTEL_COMPANION_WINDOW_SIZES, type IntelCompanionSizeKey } from '@/intel/intelCompanionSize'

defineProps<{ size: IntelCompanionSizeKey }>()
const emit = defineEmits<{ 'set-size': [size: IntelCompanionSizeKey] }>()

const { t } = useI18n()
const sizeKeys = Object.keys(INTEL_COMPANION_WINDOW_SIZES) as IntelCompanionSizeKey[]
</script>

<template>
  <div role="group" :aria-label="t('intelCompanion.sizeGroup')" class="flex flex-shrink-0 gap-0.5">
    <button
      v-for="key in sizeKeys"
      :key="key"
      type="button"
      class="border px-1.5 py-px font-display text-[11px] uppercase tracking-wider"
      :class="key === size ? 'border-cyan-400/60 text-cyan-400' : 'border-slate-700 text-slate-400 hover:bg-slate-800'"
      :aria-pressed="key === size"
      :aria-label="t(`intelCompanion.sizes.${key}`)"
      :title="t(`intelCompanion.sizes.${key}`)"
      :data-testid="`intel-companion-size-${key}`"
      @click="emit('set-size', key)"
    >{{ t(`intelCompanion.sizesShort.${key}`) }}</button>
  </div>
</template>
