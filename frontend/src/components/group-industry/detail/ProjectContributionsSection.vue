<script setup lang="ts">
import { useI18n } from 'vue-i18n'
import ContributionTable from '@/components/group-industry/ContributionTable.vue'
import ProjectSection from '@/components/group-industry/ProjectSection.vue'

defineProps<{
  projectId: string
  open: boolean
  updated: boolean
  isOwnerOrAdmin: boolean
  isCompleted: boolean
  pendingContributionCount: number | null
}>()

const emit = defineEmits<{
  toggle: []
  contribute: []
}>()

const { t } = useI18n()
</script>

<template>
  <ProjectSection
    section-key="contributions"
    :open="open"
    @toggle="emit('toggle')"
  >
    <template #title>{{ t('groupIndustry.tabs.contributions') }}</template>
    <template v-if="pendingContributionCount !== null && pendingContributionCount > 0" #badge>
      <span class="ml-1.5 rounded px-1.5 py-0.5 text-xs font-medium normal-case tracking-normal bg-amber-500/15 text-amber-400">{{ pendingContributionCount }}</span>
    </template>
    <div class="relative rounded-xl" :class="{ 'hud-updated': updated }">
      <ContributionTable :project-id="projectId" :is-admin="isOwnerOrAdmin">
        <template #actions>
          <button
            v-if="!isCompleted"
            @click="emit('contribute')"
            class="px-4 py-2.5 btn-primary text-sm flex items-center gap-2 hover:-translate-y-px"
          >
            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4" />
            </svg>
            {{ t('groupIndustry.detail.addContribution') }}
          </button>
        </template>
      </ContributionTable>
    </div>
  </ProjectSection>
</template>
