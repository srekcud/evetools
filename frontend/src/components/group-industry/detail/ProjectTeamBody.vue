<script setup lang="ts">
import { useI18n } from 'vue-i18n'
import MemberTable from '@/components/group-industry/MemberTable.vue'
import PendingRequestsTable from '@/components/group-industry/PendingRequestsTable.vue'
import ShareLinkCard from '@/components/group-industry/ShareLinkCard.vue'
import { useGroupDistributionStore } from '@/stores/group-industry/distribution'
import type { GroupProject } from '@/stores/group-industry/types'

defineProps<{
  project: GroupProject
  projectId: string
  updated: boolean
  isOwnerOrAdmin: boolean
  isOwner: boolean
}>()

defineEmits<{
  left: []
}>()

const { t } = useI18n()
const distributionStore = useGroupDistributionStore()
</script>

<template>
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
</template>
