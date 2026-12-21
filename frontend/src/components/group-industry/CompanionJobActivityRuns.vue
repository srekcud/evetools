<script setup lang="ts">
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import type { BomItem } from '@/stores/group-industry/types'
import { activityGroupOf } from './companionTasks'

const props = defineProps<{ item: BomItem }>()

const { t } = useI18n()

const activityText = computed(() => {
  const group = activityGroupOf(props.item)
  return group === 'unknown' || group === 'material' ? null : t(`groupIndustry.companion.activities.${group}`)
})
</script>

<template>
  <template v-if="activityText !== null">{{ activityText }}</template>
  <template v-else><span data-unknown="true" class="font-sans italic text-slate-500">{{ t('common.unknownValue') }}</span></template>
  &middot;
  <template v-if="item.runs !== null">{{ t('groupIndustry.companion.runs', { runs: item.runs }, item.runs) }}</template>
  <template v-else><span data-unknown="true" class="font-sans italic text-slate-500">{{ t('common.unknownValue') }}</span></template>
</template>
