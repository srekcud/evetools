import { reactive, ref } from 'vue'
import type { LocationQuery } from 'vue-router'
import { useGroupIndustryDetailTabs } from '@/composables/useGroupIndustryDetailTabs'
import type { GroupProject } from '@/stores/group-industry/types'
import { nyxProject } from '../views/GroupIndustry/projectCockpitFixtures'
import { mountComposable } from './mountComposable'

const route = reactive<{ query: LocationQuery }>({ query: {} })
const routerReplace = vi.fn()

vi.mock(import('vue-router'), async importOriginal => ({
  ...(await importOriginal()),
  useRoute: (() => route) as never,
  useRouter: (() => ({ replace: routerReplace })) as never,
  onBeforeRouteUpdate: (() => undefined) as never,
}))

interface TabsSetup {
  project: GroupProject
  workedOnAlone?: boolean
  teamUnknown?: boolean
  query?: LocationQuery
}

function mountTabs({ project, workedOnAlone = false, teamUnknown = false, query = {} }: TabsSetup) {
  route.query = query
  return mountComposable(() => useGroupIndustryDetailTabs({
    project: ref(project),
    isWorkedOnAlone: ref(workedOnAlone),
    isTeamUnknownOnSoloProject: ref(teamUnknown),
  })).result
}

beforeEach(() => {
  routerReplace.mockReset()
})

describe('useGroupIndustryDetailTabs', () => {
  it('lists every tab of the status for a shared project', () => {
    const tabs = mountTabs({ project: nyxProject('in_progress') })

    expect(tabs.orderedTabs.value).toEqual(expect.arrayContaining(['bom', 'contributions', 'distribution', 'sales', 'chain', 'journal', 'members']))
  })

  it('hides the team tabs while the project is worked on alone', () => {
    const tabs = mountTabs({ project: nyxProject('in_progress'), workedOnAlone: true })

    expect(tabs.orderedTabs.value).not.toContain('contributions')
    expect(tabs.orderedTabs.value).not.toContain('members')
  })

  it('hides the sales tab on a personal use project and the invention tab when invention is excluded', () => {
    const tabs = mountTabs({ project: nyxProject('in_progress', 'owner', { personalUse: true, excludesInvention: true }) })

    expect(tabs.orderedTabs.value).not.toContain('sales')
    expect(tabs.orderedTabs.value).not.toContain('invention')
  })

  it('ignores an opened tab that is hidden', () => {
    const tabs = mountTabs({ project: nyxProject('in_progress'), workedOnAlone: true, query: { tab: 'members' } })

    expect(tabs.activeTab.value).toBeNull()
  })

  it('closes the open section when it is toggled again and opens another one otherwise', () => {
    const tabs = mountTabs({ project: nyxProject('in_progress'), query: { tab: 'bom' } })
    expect(tabs.activeTab.value).toBe('bom')

    tabs.toggleSection('sales')
    expect(tabs.activeTab.value).toBe('sales')

    tabs.toggleSection('sales')
    expect(tabs.activeTab.value).toBeNull()
  })
})
