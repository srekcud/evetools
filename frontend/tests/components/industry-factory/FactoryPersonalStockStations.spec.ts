import { enableAutoUnmount, flushPromises, type VueWrapper } from '@vue/test-utils'
import FactoryPersonalStock from '@/components/industry-factory/FactoryPersonalStock.vue'
import { callsTo, FailedAnswer, type BackendCall } from '../../backendStub'
import { CONTAINERS_URL } from '../../industryFactoryFixtures'
import { mountFactory } from './mountFactory'

enableAutoUnmount(afterEach)

const STATIONS_URL = '/api/industry/settings/personal-stock-stations'
const BLOCK = '[data-testid="factory-stations"]'
const OPTION = '[data-testid="factory-station-option"]'
const UNKNOWN = '[data-testid="factory-station-unknown"]'
const AMARR_ID = 60_008_494
const JITA_ID = 60_003_760
const RENS_ID = 60_004_588
const EMPTIED_STRUCTURE_ID = 1_030_000_000_123
const AMARR = { locationId: AMARR_ID, locationName: 'Amarr VIII (Oris) - Emperor Family Academy', systemName: 'Amarr' }
const JITA = { locationId: JITA_ID, locationName: 'Jita IV - Moon 4 - Caldari Navy Assembly Plant', systemName: 'Jita' }
const RENS = { locationId: RENS_ID, locationName: 'Rens VI - Moon 8 - Brutor Tribe Treasury', systemName: 'Rens' }
const UNNAMED = { locationId: EMPTIED_STRUCTURE_ID, locationName: null, systemName: null }

function savedStations(locationIds: number[], choices: unknown[]) {
  return { locationIds, choices }
}

function echoingPatch(choices: unknown[]) {
  return (call: BackendCall) => savedStations((call.body as { locationIds: number[] }).locationIds, choices)
}

async function mountStations(answers: Record<string, unknown>) {
  return mountFactory(FactoryPersonalStock, { answers: { [`GET ${CONTAINERS_URL}`]: [], ...answers } })
}

function optionNamed(wrapper: VueWrapper, name: string) {
  const option = wrapper.findAll(OPTION).find(candidate => candidate.text().includes(name))
  if (option === undefined) throw new Error(`No station option named ${name}`)
  return option
}

function checkboxOf(wrapper: VueWrapper, name: string) {
  return optionNamed(wrapper, name).get('input[type="checkbox"]')
}

describe('FactoryPersonalStock stations', () => {
  it('lists every station of the assets with its system and checks the saved ones', async () => {
    const { wrapper } = await mountStations({ [`GET ${STATIONS_URL}`]: savedStations([JITA_ID], [AMARR, JITA, RENS]) })

    expect(wrapper.findAll(OPTION)).toHaveLength(3)
    expect(optionNamed(wrapper, AMARR.locationName).text()).toContain('Amarr')
    expect(optionNamed(wrapper, RENS.locationName).text()).toContain('Rens')
    expect((checkboxOf(wrapper, JITA.locationName).element as HTMLInputElement).checked).toBe(true)
    expect((checkboxOf(wrapper, AMARR.locationName).element as HTMLInputElement).checked).toBe(false)
    expect((checkboxOf(wrapper, RENS.locationName).element as HTMLInputElement).checked).toBe(false)
  })

  it('sends the complete list with a PATCH when a station is checked', async () => {
    const { wrapper, calls } = await mountStations({
      [`GET ${STATIONS_URL}`]: savedStations([JITA_ID], [AMARR, JITA, RENS]),
      [`PATCH ${STATIONS_URL}`]: echoingPatch([AMARR, JITA, RENS]),
    })

    await checkboxOf(wrapper, RENS.locationName).setValue(true)
    await flushPromises()

    expect(callsTo(calls, 'PATCH', STATIONS_URL).map(call => call.body)).toEqual([{ locationIds: [JITA_ID, RENS_ID] }])
    expect((checkboxOf(wrapper, RENS.locationName).element as HTMLInputElement).checked).toBe(true)
  })

  it('sends an empty list when the last checked station is unchecked', async () => {
    const { wrapper, calls } = await mountStations({
      [`GET ${STATIONS_URL}`]: savedStations([AMARR_ID], [AMARR, JITA]),
      [`PATCH ${STATIONS_URL}`]: echoingPatch([AMARR, JITA]),
    })

    await checkboxOf(wrapper, AMARR.locationName).setValue(false)
    await flushPromises()

    expect(callsTo(calls, 'PATCH', STATIONS_URL).map(call => call.body)).toEqual([{ locationIds: [] }])
    expect((checkboxOf(wrapper, AMARR.locationName).element as HTMLInputElement).checked).toBe(false)
  })

  it('shows a saved station without a name as an unknown location with its id, checked', async () => {
    const { wrapper } = await mountStations({
      [`GET ${STATIONS_URL}`]: savedStations([EMPTIED_STRUCTURE_ID], [JITA, UNNAMED]),
    })

    const unknown = wrapper.get(UNKNOWN)
    expect(unknown.text()).toMatch(/unknown location/i)
    expect(unknown.text()).toContain(String(EMPTIED_STRUCTURE_ID))
    expect((unknown.get('input[type="checkbox"]').element as HTMLInputElement).checked).toBe(true)
    expect(wrapper.findAll(OPTION)).toHaveLength(1)
  })

  it('shows an alert and puts the box back in its state when the PATCH is refused', async () => {
    const { wrapper } = await mountStations({
      [`GET ${STATIONS_URL}`]: savedStations([JITA_ID], [AMARR, JITA]),
      [`PATCH ${STATIONS_URL}`]: new FailedAnswer(422),
    })
    expect(wrapper.find(`${BLOCK} [role="alert"]`).exists()).toBe(false)

    await checkboxOf(wrapper, AMARR.locationName).setValue(true)
    await flushPromises()

    expect(wrapper.get(`${BLOCK} [role="alert"]`).text()).not.toBe('')
    expect((checkboxOf(wrapper, AMARR.locationName).element as HTMLInputElement).checked).toBe(false)
    expect((checkboxOf(wrapper, JITA.locationName).element as HTMLInputElement).checked).toBe(true)
  })
})
