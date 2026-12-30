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
const loadBody = () => import('@/components/group-industry/detail/ProjectInventionBody.vue')
const ProjectInventionBody = lazySectionBody(loadBody)
</script>

<template>
  <ProjectSection
    section-key="invention"
    :open="open"
    :prefetch="loadBody"
    @toggle="$emit('toggle')"
  >
    <template #title>{{ t('groupIndustry.tabs.invention') }}</template>
    <ProjectInventionBody v-bind="$attrs" />
  </ProjectSection>
</template>
