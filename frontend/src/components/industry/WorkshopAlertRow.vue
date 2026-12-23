<script setup lang="ts">
import { useI18n } from 'vue-i18n'
import type { WorkshopAlert, WorkshopAlertSeverity } from '@/composables/useWorkshopAlerts'

const props = defineProps<{ alert: WorkshopAlert }>()

const SEVERITY_DOT_CLASSES: Record<WorkshopAlertSeverity, string> = {
  warning: 'bg-amber-400',
  info: 'bg-cyan-400',
}

const { t } = useI18n()

const ACTIVATION_KEYS = ['Enter', ' ']

function run(): void {
  props.alert.action?.()
}

function runOnKey(event: KeyboardEvent): void {
  if (!ACTIVATION_KEYS.includes(event.key)) return
  event.preventDefault()
  run()
}
</script>

<template>
  <div
    :data-severity="alert.severity"
    class="flex items-center gap-3 px-4 py-3"
    :class="alert.action ? 'cursor-pointer hover:bg-slate-800/50' : ''"
    :role="alert.action ? 'button' : undefined"
    :tabindex="alert.action ? 0 : undefined"
    v-on="alert.action ? { click: run, keydown: runOnKey } : {}"
  >
    <span
      class="inline-block h-2.5 w-2.5 shrink-0 rounded-full"
      :class="SEVERITY_DOT_CLASSES[alert.severity]"
      :title="t(`industry.workshop.queue.severity.${alert.severity}`)"
    >
      <span class="sr-only">{{ t(`industry.workshop.queue.severity.${alert.severity}`) }}</span>
    </span>
    <div class="min-w-0 flex-1">
      <p class="break-words font-medium text-slate-100">{{ alert.title }}</p>
      <p class="break-words text-sm text-slate-400">{{ alert.description }}</p>
    </div>
    <svg
      v-if="alert.action"
      data-testid="workshop-alert-chevron"
      aria-hidden="true"
      class="h-4 w-4 shrink-0 text-slate-500"
      fill="none"
      stroke="currentColor"
      viewBox="0 0 24 24"
    >
      <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7" />
    </svg>
  </div>
</template>
