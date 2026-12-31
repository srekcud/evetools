<script setup lang="ts">
import { computed, toRef } from 'vue'
import { useI18n } from 'vue-i18n'
import { lazySectionBody } from '@/components/group-industry/detail/lazySectionBody'
import ProjectSection from '@/components/group-industry/ProjectSection.vue'
import { useContainerStationsFeed } from '@/composables/useContainerStationsFeed'
import { useSourcingToAct } from '@/composables/useSourcingToAct'
import { useGroupProjectStore } from '@/stores/group-industry/project'
import type { GroupProject } from '@/stores/group-industry/types'

defineOptions({ inheritAttrs: false })

const props = defineProps<{
  open: boolean
  project: GroupProject
  projectId: string
}>()

defineEmits<{ toggle: [] }>()

const { t } = useI18n()
const projectStore = useGroupProjectStore()
const materialsCount = computed(() => t('groupIndustry.detail.itemsCount', projectStore.materials.length))
const loadBody = () => import('@/components/group-industry/detail/ProjectSourcingBody.vue')
const ProjectSourcingBody = lazySectionBody(loadBody)

useContainerStationsFeed(toRef(props, 'projectId'), computed(() => props.project.containerNames), toRef(props, 'open'))
const { rowCount: toActCount } = useSourcingToAct()
</script>

<template>
  <ProjectSection
    section-key="bom"
    :open="open"
    :prefetch="loadBody"
    @toggle="$emit('toggle')"
  >
    <template #title>{{ t('groupIndustry.tabs.sourcing') }}</template>
    <template #badge>
      <span class="ml-1.5 rounded px-1.5 py-0.5 text-xs font-medium normal-case tracking-normal bg-slate-700 text-slate-400">{{ materialsCount }}</span>
      <span
        v-if="toActCount > 0"
        data-testid="sourcing-to-act-badge"
        class="ml-1.5 rounded border border-amber-500/45 bg-amber-500/15 px-1.5 py-0.5 text-xs font-medium normal-case tracking-normal text-amber-300"
      >{{ t('groupIndustry.sourcingToAct.badge', { count: toActCount }) }}</span>
    </template>
    <ProjectSourcingBody v-bind="$attrs" :project="project" :project-id="projectId" />
  </ProjectSection>
</template>
