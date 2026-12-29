import { computed, ref, type Ref } from 'vue'
import { useGroupDistributionStore } from '@/stores/group-industry/distribution'
import type { GroupProject } from '@/stores/group-industry/types'

const MINIMUM_TEAM_SIZE = 2

export function useGroupIndustryDetailMembers(project: Readonly<Ref<GroupProject | null>>) {
  const distributionStore = useGroupDistributionStore()
  const membersLoaded = ref(false)

  async function loadMembers(id: string): Promise<void> {
    await distributionStore.fetchMembers(id)
    membersLoaded.value = distributionStore.membersError === null && Array.isArray(distributionStore.members)
  }

  const isWorkedOnAlone = computed(() => {
    const current = project.value
    if (!membersLoaded.value || !current) return false
    const hasPendingMember = distributionStore.members.some(member => member.status === 'pending')
    const pendingContributions = current.pendingContributionCount
    const hasContributionToReview = typeof pendingContributions === 'number' && pendingContributions > 0
    return current.membersCount < MINIMUM_TEAM_SIZE && !hasPendingMember && !hasContributionToReview
  })

  const isTeamUnknownOnSoloProject = computed(() =>
    !membersLoaded.value && distributionStore.membersError === null && project.value?.solo === true
  )

  return { membersLoaded, loadMembers, isWorkedOnAlone, isTeamUnknownOnSoloProject }
}
