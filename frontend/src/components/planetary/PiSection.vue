<script setup lang="ts">
import { ref, watch } from 'vue'
import ProjectSection from '@/components/group-industry/ProjectSection.vue'
import { readPiSectionOpen, writePiSectionOpen } from '@/components/planetary/piSectionCollapse'

const props = defineProps<{
  tab: string
  sectionKey: string
  autoCollapse?: boolean
}>()

const open = ref<boolean>(props.autoCollapse !== true && readPiSectionOpen(localStorage, props.tab, props.sectionKey))

watch(() => props.autoCollapse, collapse => {
  open.value = collapse !== true && readPiSectionOpen(localStorage, props.tab, props.sectionKey)
})

function toggle(): void {
  open.value = !open.value
  writePiSectionOpen(localStorage, props.tab, props.sectionKey, open.value)
}
</script>

<template>
  <div>
    <ProjectSection :section-key="`${tab}-${sectionKey}`" :open="open" class="rounded-xl" @toggle="toggle">
      <template #title><slot name="title" /></template>
      <template #badge><slot name="badge" /></template>
      <slot />
    </ProjectSection>
  </div>
</template>
