<script setup lang="ts">
import { useI18n } from 'vue-i18n'
import ProjectInvention from '@/components/group-industry/ProjectInvention.vue'
import ProjectSection from '@/components/group-industry/ProjectSection.vue'

defineProps<{
  projectId: string
  open: boolean
  canEdit: boolean
}>()

const emit = defineEmits<{
  toggle: []
  applied: []
}>()

const { t } = useI18n()
</script>

<template>
  <ProjectSection
    section-key="invention"
    :open="open"
    @toggle="emit('toggle')"
  >
    <template #title>{{ t('groupIndustry.tabs.invention') }}</template>
    <div class="relative rounded-xl">
      <ProjectInvention
        :project-id="projectId"
        :can-edit="canEdit"
        @applied="emit('applied')"
      />
    </div>
  </ProjectSection>
</template>
