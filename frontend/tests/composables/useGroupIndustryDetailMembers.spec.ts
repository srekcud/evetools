import { ref } from 'vue'
import { useGroupIndustryDetailMembers } from '@/composables/useGroupIndustryDetailMembers'
import { apiRequest } from '@/services/api'
import type { GroupMember, GroupProject } from '@/stores/group-industry/types'
import { nyxProject, PROJECT_ID } from '../views/GroupIndustry/projectCockpitFixtures'
import { mountComposable } from './mountComposable'

vi.mock(import('@/services/api'), async importOriginal => ({
  ...(await importOriginal()),
  apiRequest: vi.fn(),
}))

const MEMBERS_PATH = `/industry/projects/${PROJECT_ID}/members`

function memberOf(status: GroupMember['status']): GroupMember {
  return { id: `member-${status}`, status } as GroupMember
}

function mountMembers(project: GroupProject) {
  return mountComposable(() => useGroupIndustryDetailMembers(ref(project))).result
}

beforeEach(() => {
  vi.mocked(apiRequest).mockReset()
})

describe('useGroupIndustryDetailMembers', () => {
  it('treats a one-member project without pending request as worked on alone once the team is loaded', async () => {
    vi.mocked(apiRequest).mockResolvedValue([memberOf('accepted')])
    const team = mountMembers(nyxProject('in_progress', 'owner', { membersCount: 1 }))
    expect(team.isWorkedOnAlone.value).toBe(false)

    await team.loadMembers(PROJECT_ID)

    expect(vi.mocked(apiRequest)).toHaveBeenCalledWith(MEMBERS_PATH)
    expect(team.membersLoaded.value).toBe(true)
    expect(team.isWorkedOnAlone.value).toBe(true)
  })

  it('is not worked on alone while a join request is pending', async () => {
    vi.mocked(apiRequest).mockResolvedValue([memberOf('accepted'), memberOf('pending')])
    const team = mountMembers(nyxProject('in_progress', 'owner', { membersCount: 1 }))

    await team.loadMembers(PROJECT_ID)

    expect(team.isWorkedOnAlone.value).toBe(false)
  })

  it('is not worked on alone while a contribution waits for review', async () => {
    vi.mocked(apiRequest).mockResolvedValue([memberOf('accepted')])
    const team = mountMembers(nyxProject('in_progress', 'owner', { membersCount: 1, pendingContributionCount: 2 }))

    await team.loadMembers(PROJECT_ID)

    expect(team.isWorkedOnAlone.value).toBe(false)
  })

  it('keeps the team unknown on a solo project until the members are loaded, and after a failed load', async () => {
    vi.mocked(apiRequest).mockRejectedValue(new Error('offline'))
    const team = mountMembers(nyxProject('in_progress', 'owner', { solo: true }))
    expect(team.isTeamUnknownOnSoloProject.value).toBe(true)

    await team.loadMembers(PROJECT_ID)

    expect(team.membersLoaded.value).toBe(false)
    expect(team.isTeamUnknownOnSoloProject.value).toBe(false)
  })
})
