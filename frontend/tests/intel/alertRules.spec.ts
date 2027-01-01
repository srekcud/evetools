import { shouldAlert, shouldRelayAlert, type AlertSettings } from '@/intel/alertRules'
import { K7_MDS, MJ_5F9 } from './chatLogFixtures'
import { MINUTE_MS, NOW_MS, SECOND_MS, reportOf } from './intelFixtures'

const SETTINGS: AlertSettings = {
  soundEnabled: true,
  notificationEnabled: true,
  soundThresholdJumps: 3,
  notificationThresholdJumps: 5,
}

const NO_PREVIOUS_ALERT = new Map<number, number>()

describe('alert rules', () => {
  it('alerts only on a hostile report with a character within the threshold, with distinct sound and notification thresholds', () => {
    const hostile = reportOf(K7_MDS, 5 * SECOND_MS)
    const clear = reportOf(K7_MDS, 5 * SECOND_MS, { status: 'clear' })
    const decide = (jumps: (number | null)[], settings: AlertSettings = SETTINGS) => shouldAlert(hostile, jumps, settings, NO_PREVIOUS_ALERT, NOW_MS)

    expect(decide([2])).toEqual({ sound: true, notification: true })
    expect(decide([3])).toEqual({ sound: true, notification: true })
    expect(decide([null, 4])).toEqual({ sound: false, notification: true })
    expect(decide([5, 9])).toEqual({ sound: false, notification: true })
    expect(decide([6, 7])).toEqual({ sound: false, notification: false })
    expect(decide([null])).toEqual({ sound: false, notification: false })
    expect(decide([])).toEqual({ sound: false, notification: false })
    expect(shouldAlert(clear, [0], SETTINGS, NO_PREVIOUS_ALERT, NOW_MS)).toEqual({ sound: false, notification: false })
    expect(decide([1], { ...SETTINGS, soundEnabled: false })).toEqual({ sound: false, notification: true })
    expect(decide([1], { ...SETTINGS, notificationEnabled: false })).toEqual({ sound: true, notification: false })
    expect(decide([1], { ...SETTINGS, soundThresholdJumps: 1, notificationThresholdJumps: 0 })).toEqual({ sound: true, notification: false })
  })

  it('alerts at most once per system and per 60 seconds', () => {
    const hostile = reportOf(K7_MDS, 2 * SECOND_MS)
    const decideAfter = (lastAlertAtMs: number, system = K7_MDS.id) =>
      shouldAlert(hostile, [1], SETTINGS, new Map([[system, lastAlertAtMs]]), NOW_MS)

    expect(decideAfter(NOW_MS - 59 * SECOND_MS)).toEqual({ sound: false, notification: false })
    expect(decideAfter(NOW_MS - 61 * SECOND_MS)).toEqual({ sound: true, notification: true })
    expect(decideAfter(NOW_MS - 10 * MINUTE_MS)).toEqual({ sound: true, notification: true })
    expect(decideAfter(NOW_MS - 5 * SECOND_MS, MJ_5F9.id)).toEqual({ sound: true, notification: true })
  })
})

describe('remote alert rules', () => {
  const hostile = reportOf(K7_MDS, 2 * SECOND_MS)
  const due = (
    jumps: (number | null)[],
    lastRelayAtMs?: number,
    report = hostile,
    settings: AlertSettings = SETTINGS,
  ) => shouldRelayAlert(report, jumps, settings, lastRelayAtMs === undefined ? NO_PREVIOUS_ALERT : new Map([[report.system.id, lastRelayAtMs]]), NOW_MS)

  it('relays a hostile report within the notification threshold whatever the local sound and notification switches', () => {
    expect(due([3])).toBe(true)
    expect(due([5, 9])).toBe(true)
    expect(due([6, 7])).toBe(false)
    expect(due([null])).toBe(false)
    expect(due([])).toBe(false)
    expect(due([1], undefined, hostile, { ...SETTINGS, soundEnabled: false, notificationEnabled: false })).toBe(true)
  })

  it('never relays a clear report', () => {
    expect(due([0], undefined, reportOf(K7_MDS, 2 * SECOND_MS, { status: 'clear' }))).toBe(false)
  })

  it('relays at most once per system and per 60 seconds', () => {
    expect(due([1], NOW_MS - 59 * SECOND_MS)).toBe(false)
    expect(due([1], NOW_MS - 61 * SECOND_MS)).toBe(true)
    expect(due([1], NOW_MS - 5 * SECOND_MS, reportOf(MJ_5F9, 2 * SECOND_MS))).toBe(false)
    expect(shouldRelayAlert(reportOf(MJ_5F9, 2 * SECOND_MS), [1], SETTINGS, new Map([[K7_MDS.id, NOW_MS - 5 * SECOND_MS]]), NOW_MS)).toBe(true)
  })
})
