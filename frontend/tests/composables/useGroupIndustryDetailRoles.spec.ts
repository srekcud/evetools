import { ref } from 'vue'
import { useGroupIndustryDetailRoles } from '@/composables/useGroupIndustryDetailRoles'
import type { GroupProject } from '@/stores/group-industry/types'
import { nyxProject } from '../views/GroupIndustry/projectCockpitFixtures'
import { mountComposable } from './mountComposable'

function rolesOf(project: GroupProject | null) {
  return mountComposable(() => useGroupIndustryDetailRoles(ref(project))).result
}

describe('useGroupIndustryDetailRoles', () => {
  it('lets an owner and an admin manage the project', () => {
    expect(rolesOf(nyxProject('in_progress', 'owner')).isOwnerOrAdmin.value).toBe(true)
    expect(rolesOf(nyxProject('in_progress', 'admin')).isOwnerOrAdmin.value).toBe(true)
    expect(rolesOf(nyxProject('in_progress', 'member')).isOwnerOrAdmin.value).toBe(false)
  })

  it('lets an accepted member record sales without managing the project', () => {
    const roles = rolesOf(nyxProject('selling', 'member'))

    expect(roles.isOwner.value).toBe(false)
    expect(roles.isAcceptedMember.value).toBe(true)
    expect(roles.canRecordSales.value).toBe(true)
  })

  it('shows the settlement block only for selling and completed shared projects', () => {
    expect(rolesOf(nyxProject('selling')).showSettlementBlock.value).toBe(true)
    expect(rolesOf(nyxProject('completed')).showSettlementBlock.value).toBe(true)
    expect(rolesOf(nyxProject('in_progress')).showSettlementBlock.value).toBe(false)
    expect(rolesOf(nyxProject('selling', 'owner', { personalUse: true })).showSettlementBlock.value).toBe(false)
  })

  it('reports no role while the project is not loaded', () => {
    const roles = rolesOf(null)

    expect(roles.isOwnerOrAdmin.value).toBe(false)
    expect(roles.isCompleted.value).toBe(false)
  })
})
