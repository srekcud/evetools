<script setup lang="ts">
import { useI18n } from 'vue-i18n'
import { lazySectionBody } from '@/components/group-industry/detail/lazySectionBody'
import ProjectSection from '@/components/group-industry/ProjectSection.vue'

defineOptions({ inheritAttrs: false })

defineProps<{
  open: boolean
  pendingContributionCount: number | null
}>()

defineEmits<{ toggle: [] }>()

const { t } = useI18n()
const loadBody = () => import('@/components/group-industry/detail/ProjectContributionsBody.vue')
const ProjectContributionsBody = lazySectionBody(loadBody)
</script>

<template>
  <ProjectSection
    section-key="contributions"
    :open="open"
    :prefetch="loadBody"
    @toggle="$emit('toggle')"
  >
    <template #title>{{ t('groupIndustry.tabs.contributions') }}</template>
    <template v-if="pendingContributionCount !== null && pendingContributionCount > 0" #badge>
      <span class="ml-1.5 rounded px-1.5 py-0.5 text-xs font-medium normal-case tracking-normal bg-amber-500/15 text-amber-400">{{ pendingContributionCount }}</span>
    </template>
    <ProjectContributionsBody v-bind="$attrs" />
  </ProjectSection>
</template>
