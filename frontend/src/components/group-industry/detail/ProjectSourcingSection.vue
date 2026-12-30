<script setup lang="ts">
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import { lazySectionBody } from '@/components/group-industry/detail/lazySectionBody'
import ProjectSection from '@/components/group-industry/ProjectSection.vue'
import { useGroupProjectStore } from '@/stores/group-industry/project'

defineOptions({ inheritAttrs: false })

defineProps<{
  open: boolean
}>()

defineEmits<{ toggle: [] }>()

const { t } = useI18n()
const projectStore = useGroupProjectStore()
const materialsCount = computed(() => t('groupIndustry.detail.itemsCount', projectStore.materials.length))
const loadBody = () => import('@/components/group-industry/detail/ProjectSourcingBody.vue')
const ProjectSourcingBody = lazySectionBody(loadBody)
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
    </template>
    <ProjectSourcingBody v-bind="$attrs" />
  </ProjectSection>
</template>
