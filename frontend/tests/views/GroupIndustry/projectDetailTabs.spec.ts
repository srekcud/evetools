import type { GroupProjectStatus } from '@/stores/group-industry/types'
import { COMING_SOON_TABS, DETAIL_TABS, sectionOrderOfStatus } from '@/views/GroupIndustry/projectDetailTabs'

describe('project detail tabs', () => {
  it('orders the tabs by the cockpit flow from the team to the journal', () => {
    expect([...DETAIL_TABS]).toEqual(['members', 'bom', 'contributions', 'invention', 'chain', 'sales', 'distribution', 'journal'])
  })

  it('exposes the journal and the invention as working tabs, with no per-character planning tab and keeps no coming soon tab', () => {
    expect({
      planningIsATab: (DETAIL_TABS as string[]).includes('planning'),
      journalIsAWorkingTab: (DETAIL_TABS as string[]).includes('journal'),
      inventionIsAWorkingTab: (DETAIL_TABS as string[]).includes('invention'),
      comingSoonTabs: [...COMING_SOON_TABS] as string[],
    }).toEqual({
      planningIsATab: false,
      journalIsAWorkingTab: true,
      inventionIsAWorkingTab: true,
      comingSoonTabs: [],
    })
  })

  it.each<GroupProjectStatus>(['draft', 'published', 'in_progress', 'selling', 'completed'])('orders every detail tab exactly once for the %s status', (status) => {
    expect([...sectionOrderOfStatus(status)].sort()).toEqual([...DETAIL_TABS].sort())
  })

  it('puts the sourcing first while the project is being drafted', () => {
    expect(sectionOrderOfStatus('draft')[0]).toBe('bom')
  })

  it('puts the supply chain first while the project is in progress', () => {
    expect(sectionOrderOfStatus('in_progress')[0]).toBe('chain')
  })

  it('puts the sales before the distribution and the sourcing last while the project is selling', () => {
    const order = sectionOrderOfStatus('selling')

    expect({
      salesBeforeDistribution: order.indexOf('sales') < order.indexOf('distribution'),
      lastSection: order[order.length - 1],
    }).toEqual({ salesBeforeDistribution: true, lastSection: 'bom' })
  })

  it('gives the start phase order to draft and published, the production order to in progress and the sale order to selling and completed', () => {
    expect({
      draft: sectionOrderOfStatus('draft'),
      published: sectionOrderOfStatus('published'),
      inProgress: sectionOrderOfStatus('in_progress'),
      selling: sectionOrderOfStatus('selling'),
      completed: sectionOrderOfStatus('completed'),
    }).toEqual({
      draft: ['bom', 'contributions', 'members', 'invention', 'chain', 'distribution', 'sales', 'journal'],
      published: ['bom', 'contributions', 'members', 'invention', 'chain', 'distribution', 'sales', 'journal'],
      inProgress: ['chain', 'bom', 'contributions', 'invention', 'journal', 'members', 'sales', 'distribution'],
      selling: ['sales', 'distribution', 'journal', 'contributions', 'chain', 'members', 'invention', 'bom'],
      completed: ['sales', 'distribution', 'journal', 'contributions', 'chain', 'members', 'invention', 'bom'],
    })
  })
})
