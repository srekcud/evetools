<script setup lang="ts">
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import { useGroupProjectStore } from '@/stores/group-industry/project'

const { t } = useI18n()
const projectStore = useGroupProjectStore()

const effectivePercent = computed(() => projectStore.currentProject?.effectiveRawMaterialSafetyMarginPercent ?? null)
const setOnTheProject = computed(() => (projectStore.currentProject?.rawMaterialSafetyMarginPercent ?? null) !== null)
</script>

<template>
  <span
    v-if="effectivePercent !== null && effectivePercent > 0"
    data-testid="safety-margin-badge"
    class="rounded border px-1.5 py-0.5 text-xs"
    :class="setOnTheProject ? 'border-cyan-500/30 bg-cyan-500/10 text-cyan-300' : 'border-slate-700 bg-slate-800/60 text-slate-300'"
    :title="t('industry.config.safetyMarginHint')"
  >{{ setOnTheProject ? t('groupIndustry.safetyMargin.badgeProject', { percent: effectivePercent }) : t('groupIndustry.safetyMargin.badgeAccount', { percent: effectivePercent }) }}</span>
</template>
