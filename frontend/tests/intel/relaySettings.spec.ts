import { RELAY_SETTINGS_STORAGE_KEY, loadRelaySettings, saveRelaySettings } from '@/intel/relaySettings'

beforeEach(() => {
  localStorage.clear()
})

describe('intel relay settings', () => {
  it('shares nothing and receives by default, also when the stored value is unusable, and gives back what was saved', () => {
    expect(RELAY_SETTINGS_STORAGE_KEY).toBe('intel.relay')
    expect(loadRelaySettings()).toEqual({ share: false, receive: true })

    const unusableValues = ['not json', 'null', '"share"', '{"share":"yes","receive":true}', '{"share":true}', '{"receive":false}']
    const loaded = unusableValues.map(stored => {
      localStorage.setItem(RELAY_SETTINGS_STORAGE_KEY, stored)
      return loadRelaySettings()
    })
    expect(loaded).toEqual(unusableValues.map(() => ({ share: false, receive: true })))

    saveRelaySettings({ share: true, receive: false })
    expect(localStorage.getItem('intel.relay')).toBe('{"share":true,"receive":false}')
    expect(loadRelaySettings()).toEqual({ share: true, receive: false })
  })
})
