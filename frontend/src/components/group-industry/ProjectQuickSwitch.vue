<script setup lang="ts">
import { computed, ref, useTemplateRef } from 'vue'
import { useEventListener } from '@vueuse/core'
import { useI18n } from 'vue-i18n'
import type { ProjectChoice } from './projectChoices'

const props = defineProps<{
  projects: ProjectChoice[]
  currentProjectId: string
}>()

const emit = defineEmits<{
  select: [projectId: string]
}>()

const { t } = useI18n()

const root = useTemplateRef<HTMLElement>('root')
const open = ref(false)

const hasOtherProject = computed(() => props.projects.some(choice => choice.id !== props.currentProjectId))

useEventListener(document, 'click', (event: MouseEvent) => {
  if (root.value !== null && event.target instanceof Node && !root.value.contains(event.target)) open.value = false
})

useEventListener(document, 'keydown', (event: KeyboardEvent) => {
  if (event.key === 'Escape') open.value = false
})

function pick(projectId: string): void {
  open.value = false
  emit('select', projectId)
}
</script>

<template>
  <div
    v-if="hasOtherProject"
    ref="root"
    data-testid="project-quick-switch"
    class="relative"
  >
    <button
      type="button"
      data-testid="project-quick-switch-toggle"
      :aria-label="t('groupIndustry.detail.projectSwitch')"
      :title="t('groupIndustry.detail.projectSwitch')"
      aria-haspopup="true"
      :aria-expanded="open"
      class="flex items-center border px-1.5 py-0.5 transition-colors"
      :class="open ? 'border-cyan-400 text-cyan-400' : 'border-slate-700 text-slate-400 hover:bg-slate-800 hover:text-slate-200'"
      @click="open = !open"
    >
      <svg aria-hidden="true" class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 9l4-4 4 4m0 6l-4 4-4-4" /></svg>
    </button>
    <div
      v-if="open"
      role="group"
      :aria-label="t('groupIndustry.detail.projectSwitch')"
      class="absolute left-0 top-full z-20 mt-1 flex max-h-72 w-72 max-w-[80vw] flex-col overflow-y-auto border border-slate-700 bg-slate-900 shadow-lg"
    >
      <button
        v-for="choice in projects"
        :key="choice.id"
        type="button"
        data-testid="project-quick-switch-choice"
        :disabled="choice.id === currentProjectId"
        :aria-current="choice.id === currentProjectId ? 'true' : undefined"
        :title="choice.name"
        class="truncate px-3 py-1.5 text-left text-sm"
        :class="choice.id === currentProjectId ? 'text-cyan-400' : 'text-slate-300 hover:bg-slate-800'"
        @click="pick(choice.id)"
      >{{ choice.name }}</button>
    </div>
  </div>
</template>
