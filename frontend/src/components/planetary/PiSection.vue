<script setup lang="ts">
import { ref } from 'vue'
import ProjectSection from '@/components/group-industry/ProjectSection.vue'
import { readPiSectionOpen, writePiSectionOpen } from '@/components/planetary/piSectionCollapse'

const props = defineProps<{
  tab: string
  sectionKey: string
}>()

const open = ref<boolean>(readPiSectionOpen(localStorage, props.tab, props.sectionKey))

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
