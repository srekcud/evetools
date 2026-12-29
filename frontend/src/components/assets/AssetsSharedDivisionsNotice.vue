<script setup lang="ts">
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import { useFormatters } from '@/composables/useFormatters'
import { usePilotName } from '@/composables/usePilotName'
import type { CorpAssetVisibility } from '@/types'

const props = defineProps<{
  visibility: CorpAssetVisibility
}>()

const { t } = useI18n()
const { formatDate } = useFormatters()
const { pilotName } = usePilotName()

const sharedDivisionNames = computed(() =>
  props.visibility.accessibleDivisions
    .map(num => props.visibility.allDivisions[num])
    .filter((name): name is string => name != null)
    .sort((a, b) => a.localeCompare(b)),
)
</script>

<template>
  <div class="bg-slate-900 rounded-lg border border-slate-800 px-4 py-3">
    <div class="flex items-center gap-3">
      <svg class="w-5 h-5 text-cyan-500 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z" />
      </svg>
      <div class="flex-1 min-w-0">
        <div class="flex flex-wrap items-center gap-x-3 gap-y-1">
          <span class="text-sm font-medium text-slate-200">{{ t('assets.visibility.sharedDivisions') }}</span>
          <div class="flex flex-wrap gap-1.5">
            <span
              v-for="name in sharedDivisionNames"
              :key="name"
              class="inline-flex px-2 py-0.5 rounded text-xs font-medium bg-cyan-500/10 text-cyan-400 border border-cyan-500/20"
            >
              {{ name }}
            </span>
          </div>
        </div>
        <p v-if="visibility.updatedAt" class="text-xs text-slate-500 mt-1">
          {{ t('assets.visibility.configuredBy', { name: pilotName(visibility.configuredByName) }) }}
          <span> &mdash; {{ formatDate(visibility.updatedAt, { withTime: true }) }}</span>
        </p>
      </div>
    </div>
  </div>
</template>
