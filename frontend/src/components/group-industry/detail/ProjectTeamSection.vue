<script setup lang="ts">
import { useI18n } from 'vue-i18n'
import { lazySectionBody } from '@/components/group-industry/detail/lazySectionBody'
import ProjectSection from '@/components/group-industry/ProjectSection.vue'
import type { GroupProject } from '@/stores/group-industry/types'

defineOptions({ inheritAttrs: false })

defineProps<{
  open: boolean
  project: GroupProject
}>()

defineEmits<{ toggle: [] }>()

const { t } = useI18n()
const loadBody = () => import('@/components/group-industry/detail/ProjectTeamBody.vue')
const ProjectTeamBody = lazySectionBody(loadBody)
</script>

<template>
  <ProjectSection
    section-key="members"
    :open="open"
    :prefetch="loadBody"
    @toggle="$emit('toggle')"
  >
    <template #title>{{ t('groupIndustry.tabs.team') }}</template>
    <template #badge>
      <span class="ml-1.5 rounded px-1.5 py-0.5 text-xs font-medium normal-case tracking-normal bg-slate-700 text-slate-400">{{ project.membersCount }}</span>
    </template>
    <ProjectTeamBody v-bind="{ ...$attrs, project }" />
  </ProjectSection>
</template>
