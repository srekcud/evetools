import { threatBlindReason } from '@/intel/threatBlind'
import type { StoredReport } from '@/stores/intelReports'
import { K7_MDS, MJ_5F9 } from './chatLogFixtures'
import { MINUTE_MS, NOW_MS, reportOf } from './intelFixtures'

function storedOf(report: ReturnType<typeof reportOf>, source: StoredReport['source']): StoredReport {
  return { ...report, source }
}

describe('threat blind reason', () => {
  it('is null while the reader is reading, even without any report', () => {
    expect(threatBlindReason('reading', [], NOW_MS)).toBeNull()
  })

  it.each([
    ['unsupported', 'unsupported'],
    ['idle', 'none'],
    ['needs-permission', 'permission'],
    ['error', 'error'],
    ['stopped', 'stopped'],
  ] as const)('names the cause when the reader is %s and no report was received', (state, reason) => {
    expect(threatBlindReason(state, [], NOW_MS)).toBe(reason)
  })

  it('is null when the reader reads nothing but a relay report is still fresh', () => {
    const relayed = storedOf(reportOf(K7_MDS, 10 * MINUTE_MS, { status: 'clear' }), 'relay')

    expect(threatBlindReason('idle', [relayed], NOW_MS)).toBeNull()
  })

  it('ignores an expired relay report and a local report when the reader reads nothing', () => {
    const expiredRelay = storedOf(reportOf(K7_MDS, 31 * MINUTE_MS), 'relay')
    const freshLocal = storedOf(reportOf(MJ_5F9, 2 * MINUTE_MS), 'local')

    expect(threatBlindReason('needs-permission', [expiredRelay, freshLocal], NOW_MS)).toBe('permission')
  })
})
