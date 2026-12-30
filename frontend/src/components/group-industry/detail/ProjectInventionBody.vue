<script setup lang="ts">
import ProjectInvention from '@/components/group-industry/ProjectInvention.vue'

defineProps<{
  projectId: string
  canEdit: boolean
}>()

const emit = defineEmits<{
  applied: []
}>()
</script>

<template>
  <div class="relative rounded-xl">
    <ProjectInvention
      :project-id="projectId"
      :can-edit="canEdit"
      @applied="emit('applied')"
    />
  </div>
</template>
