import { shouldAlert, type AlertSettings } from '@/intel/alertRules'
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
