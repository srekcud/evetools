<script setup lang="ts">
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import { ACTIVITY_STYLES } from './companionActivityStyles'
import { SUPPLIES_SECTION, type CompanionPane, type CompanionSection } from './companionCollapsedSections'

const props = defineProps<{
  pane: CompanionPane
  group: CompanionSection
  count: number
  open: boolean
}>()

defineEmits<{
  toggle: []
}>()

const { t } = useI18n()

const labelKey = computed(() => props.group === SUPPLIES_SECTION ? 'groupIndustry.companion.supply.title' : `groupIndustry.companion.activityGroups.${props.group}`)
const textClass = computed(() => props.group === SUPPLIES_SECTION ? 'text-cyan-300' : ACTIVITY_STYLES[props.group].text)
</script>

<template>
  <button
    type="button"
    :data-testid="`companion-toggle-${pane}-${group}`"
    class="flex w-full items-center gap-1.5 text-left text-xs font-bold uppercase tracking-[0.14em]"
    :class="textClass"
    :aria-expanded="open"
    @click="$emit('toggle')"
  >
    <svg class="h-2 w-2 flex-shrink-0 text-slate-500 transition-transform" :class="open ? 'rotate-90' : ''" viewBox="0 0 10 10" fill="currentColor" aria-hidden="true"><path d="M3 1l5 4-5 4z" /></svg>
    <span>{{ t(labelKey) }}</span>
    <span class="font-mono font-normal normal-case tracking-normal text-slate-400">{{ count }}</span>
    <i class="h-px flex-1 bg-gradient-to-r from-current to-transparent opacity-30" aria-hidden="true" />
  </button>
</template>
