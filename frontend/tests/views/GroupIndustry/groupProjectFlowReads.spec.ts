import { flowReadsFor, type FlowRead } from '@/views/GroupIndustry/groupProjectRefreshes'

const STOCK_READS: FlowRead[] = ['stationQuantities', 'transportLegs', 'placeActions']
const EVERY_FLOW_READ: FlowRead[] = ['stationQuantities', 'transportLegs', 'placeActions', 'sales', 'distribution']

function sorted(reads: FlowRead[]): FlowRead[] {
  return [...reads].sort()
}

describe('flowReadsFor', () => {
  it.each([
    ['sale_recorded', ['sales', 'distribution']],
    ['sale_updated', ['sales', 'distribution']],
    ['sale_deleted', ['sales', 'distribution']],
    ['fees_updated', ['distribution']],
    ['contribution_valued', ['distribution']],
    ['member_joined', []],
    ['member_accepted', []],
    ['member_left', []],
    ['transfer_received', []],
    ['structure_access_changed', ['placeActions']],
    ['station_transfer_changed', STOCK_READS],
    ['line_reserved', STOCK_READS],
    ['contribution_submitted', [...STOCK_READS, 'distribution']],
    ['contribution_approved', [...STOCK_READS, 'distribution']],
    ['contribution_synced', [...STOCK_READS, 'distribution']],
    ['unclaimed_stock_allocated', [...STOCK_READS, 'distribution']],
    ['surplus_stored', [...STOCK_READS, 'distribution']],
    ['jobs_detected', [...STOCK_READS, 'distribution']],
    ['jobs_finished', [...STOCK_READS, 'distribution']],
    ['line_blueprint_changed', [...STOCK_READS, 'distribution']],
    ['status_changed', EVERY_FLOW_READ],
  ] as Array<[string, FlowRead[]]>)('reads %s then', (action, expected) => {
    expect(sorted(flowReadsFor([action]))).toEqual(sorted(expected))
  })

  it('reads everything for an action it does not know', () => {
    expect(sorted(flowReadsFor(['an_action_added_later']))).toEqual(sorted(EVERY_FLOW_READ))
  })

  it('merges the reads of several coalesced actions without repeating one', () => {
    expect(sorted(flowReadsFor(['sale_recorded', 'station_transfer_changed', 'sale_updated']))).toEqual(
      sorted([...STOCK_READS, 'sales', 'distribution']),
    )
  })

  it('reads nothing for no action', () => {
    expect(flowReadsFor([])).toEqual([])
  })
})
