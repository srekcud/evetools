import { ALERT_SETTINGS_STORAGE_KEY, DEFAULT_ALERT_SETTINGS, loadAlertSettings, saveAlertSettings } from '@/intel/alertSettings'

const LEGACY_SETTINGS = {
  soundEnabled: false,
  notificationEnabled: true,
  soundThresholdJumps: 5,
  notificationThresholdJumps: 2,
  countBridges: false,
}

beforeEach(() => {
  localStorage.clear()
})

describe('alert settings volume', () => {
  it('defaults to an audible volume', () => {
    expect(DEFAULT_ALERT_SETTINGS.soundVolume).toBeGreaterThanOrEqual(0.5)
    expect(DEFAULT_ALERT_SETTINGS.soundVolume).toBeLessThanOrEqual(1)
    expect(loadAlertSettings().soundVolume).toBe(DEFAULT_ALERT_SETTINGS.soundVolume)
  })

  it('keeps the settings stored before the volume existed and adds the default volume', () => {
    localStorage.setItem(ALERT_SETTINGS_STORAGE_KEY, JSON.stringify(LEGACY_SETTINGS))

    expect(loadAlertSettings()).toEqual({ ...LEGACY_SETTINGS, soundVolume: DEFAULT_ALERT_SETTINGS.soundVolume })
  })

  it('remembers the chosen volume with the other settings', () => {
    saveAlertSettings({ ...LEGACY_SETTINGS, soundVolume: 0.35 })

    expect(loadAlertSettings()).toEqual({ ...LEGACY_SETTINGS, soundVolume: 0.35 })
  })

  it('remembers a muted volume of zero', () => {
    saveAlertSettings({ ...LEGACY_SETTINGS, soundVolume: 0 })

    expect(loadAlertSettings().soundVolume).toBe(0)
  })

  it.each([5, -0.2, '0.5', null])('falls back to the default volume for the stored value %s and keeps the rest', stored => {
    localStorage.setItem(ALERT_SETTINGS_STORAGE_KEY, JSON.stringify({ ...LEGACY_SETTINGS, soundVolume: stored }))

    expect(loadAlertSettings()).toEqual({ ...LEGACY_SETTINGS, soundVolume: DEFAULT_ALERT_SETTINGS.soundVolume })
  })

  it('still resets to the defaults when the other settings are invalid', () => {
    localStorage.setItem(ALERT_SETTINGS_STORAGE_KEY, JSON.stringify({ ...LEGACY_SETTINGS, soundEnabled: 'yes', soundVolume: 0.3 }))

    expect(loadAlertSettings()).toEqual(DEFAULT_ALERT_SETTINGS)
  })
})
