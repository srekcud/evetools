import { jobInputOutside, jobLocationCheck, jobLocationUnknownReasons } from '@/components/group-industry/jobLocationCheck'
import type { JobLocation, JobLocations } from '@/stores/group-industry/types'

function side(status: JobLocation['status'], unknownReason: string | null = null): JobLocation {
  return { locationId: 1_049_000_000_001, kind: 'container', name: 'ISHTAR-319', divisionName: null, status, unknownReason }
}

function locations(blueprint: JobLocation, output: JobLocation, blueprintConsumed = true): JobLocations {
  return { blueprint, output, blueprintConsumed }
}

describe('jobLocationCheck', () => {
  it.each([
    ['both sides inside', side('inside'), side('inside'), 'ok'],
    ['blueprint outside and output inside', side('outside'), side('inside'), 'ok'],
    ['output outside and blueprint inside', side('inside'), side('outside'), 'output-outside'],
    ['both sides outside', side('outside'), side('outside'), 'output-outside'],
    ['output outside and blueprint unknown', side('unknown', 'no_director'), side('outside'), 'output-outside'],
    ['output unknown and blueprint inside', side('inside'), side('unknown', 'location_missing'), 'unknown'],
    ['output unknown and blueprint outside', side('outside'), side('unknown', 'location_missing'), 'unknown'],
    ['blueprint unknown and output inside', side('unknown', 'no_director'), side('inside'), 'unknown'],
  ])('%s', (_label, blueprint, output, expected) => {
    expect(jobLocationCheck(locations(blueprint, output))).toBe(expected)
  })
})

describe('jobLocationUnknownReasons', () => {
  it('lists each unknown reason once and ignores sides that are known', () => {
    const reasons = jobLocationUnknownReasons(locations(side('unknown', 'no_director'), side('unknown', 'no_director')))

    expect(reasons).toEqual(['no_director'])
    expect(jobLocationUnknownReasons(locations(side('outside'), side('inside')))).toEqual([])
  })
})

describe('jobInputOutside', () => {
  it.each([
    ['input in another container', { ...side('outside'), kind: 'container' as const }, side('inside'), true],
    ['input in a hangar', { ...side('outside'), kind: 'hangar' as const, name: 'Jita 4-4' }, side('inside'), true],
    ['input in the project container', side('inside'), side('outside'), false],
    ['input unknown and output outside', side('unknown', 'no_director'), side('outside'), false],
  ])('%s', (_label, blueprint, output, expected) => {
    expect(jobInputOutside(locations(blueprint, output))).toBe(expected)
  })

  it('never flags the input of a job that does not consume its blueprint', () => {
    expect(jobInputOutside(locations(side('outside'), side('inside'), false))).toBe(false)
    expect(jobInputOutside(locations({ ...side('outside'), kind: 'hangar' }, side('inside'), false))).toBe(false)
  })
})
