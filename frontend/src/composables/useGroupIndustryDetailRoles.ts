import { computed, type Ref } from 'vue'
import type { GroupProject } from '@/stores/group-industry/types'

export function useGroupIndustryDetailRoles(project: Readonly<Ref<GroupProject | null>>) {
  const isOwnerOrAdmin = computed(() =>
    project.value?.myRole === 'owner' || project.value?.myRole === 'admin'
  )
  const isOwner = computed(() => project.value?.myRole === 'owner')
  const isAcceptedMember = computed(() => project.value?.myStatus === 'accepted')
  const isCompleted = computed(() => project.value?.status === 'completed')
  const canRecordSales = computed(() => isOwnerOrAdmin.value || isAcceptedMember.value)
  const showSettlementBlock = computed(() => (
    (project.value?.status === 'selling' || project.value?.status === 'completed') && project.value?.personalUse !== true
  ))

  return { isOwnerOrAdmin, isOwner, isAcceptedMember, isCompleted, canRecordSales, showSettlementBlock }
}
