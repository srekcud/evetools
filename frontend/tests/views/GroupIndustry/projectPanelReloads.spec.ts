import { EVERY_PROJECT_PANEL, panelsToReloadOn, type ProjectPanel } from '@/views/GroupIndustry/groupProjectRefreshes'

const NINE_PANELS: ProjectPanel[] = ['chain', 'courier', 'mineralPlan', 'planning', 'purchases', 'reactionSteps', 'research', 'sourcing', 'stockProposal']

function sortedPanelsOn(actions: string[]): ProjectPanel[] {
  return [...panelsToReloadOn(actions)].sort()
}

describe('panelsToReloadOn', () => {
  it('reloads no panel for actions that touch neither sales, fees, settlement nor the stock a panel shows', () => {
    expect({
      saleRecorded: panelsToReloadOn(['sale_recorded']),
      salesFeesAndMember: panelsToReloadOn(['sale_updated', 'fees_updated', 'member_joined']),
    }).toEqual({ saleRecorded: [], salesFeesAndMember: [] })
  })

  it('reloads the courier, planning and purchases panels when a station transfer changes', () => {
    expect(sortedPanelsOn(['station_transfer_changed'])).toEqual(['courier', 'planning', 'purchases'])
  })

  it('reloads the union of the panels of a batch without listing a panel twice', () => {
    expect(sortedPanelsOn(['line_reserved', 'station_transfer_changed'])).toEqual(['courier', 'planning', 'purchases', 'sourcing'])
  })

  it('reloads the nine panels when a contribution is approved', () => {
    expect({ approved: sortedPanelsOn(['contribution_approved']), everyPanel: [...EVERY_PROJECT_PANEL].sort() }).toEqual({
      approved: NINE_PANELS,
      everyPanel: NINE_PANELS,
    })
  })

  it('reloads the nine panels as soon as one action of the batch is unknown', () => {
    expect(sortedPanelsOn(['sale_recorded', 'an_unknown_action'])).toEqual(NINE_PANELS)
  })

  it('reloads no panel for an empty batch', () => {
    expect(panelsToReloadOn([])).toEqual([])
  })
})
