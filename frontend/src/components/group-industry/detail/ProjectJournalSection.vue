<script setup lang="ts">
import { useI18n } from 'vue-i18n'
import { lazySectionBody } from '@/components/group-industry/detail/lazySectionBody'
import ProjectSection from '@/components/group-industry/ProjectSection.vue'

defineOptions({ inheritAttrs: false })

defineProps<{
  open: boolean
}>()

defineEmits<{ toggle: [] }>()

const { t } = useI18n()
const loadBody = () => import('@/components/group-industry/detail/ProjectJournalBody.vue')
const ProjectJournalBody = lazySectionBody(loadBody)
</script>

<template>
  <ProjectSection
    section-key="journal"
    :open="open"
    :prefetch="loadBody"
    @toggle="$emit('toggle')"
  >
    <template #title>{{ t('groupIndustry.tabs.journal') }}</template>
    <ProjectJournalBody v-bind="$attrs" />
  </ProjectSection>
</template>
