<script setup lang="ts">
import { useI18n } from 'vue-i18n'
import MemberTable from '@/components/group-industry/MemberTable.vue'
import PendingRequestsTable from '@/components/group-industry/PendingRequestsTable.vue'
import ProjectSection from '@/components/group-industry/ProjectSection.vue'
import ShareLinkCard from '@/components/group-industry/ShareLinkCard.vue'
import { useGroupDistributionStore } from '@/stores/group-industry/distribution'
import type { GroupProject } from '@/stores/group-industry/types'

defineProps<{
  project: GroupProject
  projectId: string
  open: boolean
  updated: boolean
  isOwnerOrAdmin: boolean
  isOwner: boolean
}>()

defineEmits<{
  toggle: []
  left: []
}>()

const { t } = useI18n()
const distributionStore = useGroupDistributionStore()
</script>

<template>
  <ProjectSection
    section-key="members"
    :open="open"
    @toggle="$emit('toggle')"
  >
    <template #title>{{ t('groupIndustry.tabs.team') }}</template>
    <template #badge>
      <span class="ml-1.5 rounded px-1.5 py-0.5 text-xs font-medium normal-case tracking-normal bg-slate-700 text-slate-400">{{ project.membersCount }}</span>
    </template>
    <div class="relative rounded-xl" :class="{ 'hud-updated': updated }">
      <p class="mb-6 text-sm text-slate-400">
        {{ t('groupIndustry.detail.activeMembers', distributionStore.members.filter(m => m.status === 'accepted').length) }}
        <template v-if="distributionStore.members.filter(m => m.status === 'pending').length > 0">
          &middot; {{ t('groupIndustry.detail.pendingMembers', { count: distributionStore.members.filter(m => m.status === 'pending').length }) }}
        </template>
      </p>

      <MemberTable :project-id="projectId" :is-admin="isOwnerOrAdmin" :is-owner="isOwner" :owner-corporation-id="project.ownerCorporationId" @left="$emit('left')" />
      <PendingRequestsTable :project-id="projectId" :is-admin="isOwnerOrAdmin" />
      <ShareLinkCard v-if="project.shortLinkCode" :short-link-code="project.shortLinkCode" />
    </div>
  </ProjectSection>
</template>
