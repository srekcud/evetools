import { flushPromises, mount } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { createI18n } from 'vue-i18n'
import IntelLocalScanPanel from '@/components/intel/IntelLocalScanPanel.vue'
import en from '@/i18n/locales/en.json'
import fr from '@/i18n/locales/fr.json'
import { apiRequest } from '@/services/api'
import { cardOf, summaryOf } from '../../intel/pilotDangerFixtures'

vi.mock(import('@/services/api'), async importOriginal => ({
  ...(await importOriginal()),
  apiRequest: vi.fn(),
}))

const mockedApiRequest = vi.mocked(apiRequest)

const CARD_PATH = '/intel/pilots/card?characterId='

const CARDS_BY_ID: Record<number, Parameters<typeof cardOf>[1]> = {
  9001: { hints: ['interdictor'], hotdrop: { state: 'ready', retryAfterSeconds: null, hints: ['cyno'], unknownHints: [] } },
  9002: { hints: [], hotdrop: { state: 'ready', retryAfterSeconds: null, hints: ['capital'], unknownHints: [] } },
}

const RESOLVED = [
  { name: 'Aria Voss', characterId: 9001, corporationId: 2001, corporationName: 'Hollow Order', allianceId: 3001, allianceName: 'Pale Accord' },
  { name: 'Bran Teller', characterId: 9002, corporationId: 2002, corporationName: 'Kestrel Works', allianceId: 3001, allianceName: 'Pale Accord' },
]

function mountPanel(locale: 'en' | 'fr' = 'en') {
  setActivePinia(createPinia())
  const i18n = createI18n({ legacy: false, locale, messages: { en, fr } })
  return mount(IntelLocalScanPanel, { global: { plugins: [i18n] } })
}

async function paste(wrapper: ReturnType<typeof mountPanel>, text: string) {
  await wrapper.get('textarea').setValue(text)
  await wrapper.get('button').trigger('click')
  await flushPromises()
}

beforeEach(() => {
  mockedApiRequest.mockReset()
  mockedApiRequest.mockImplementation(async (path: string) => {
    if (path === '/intel/pilots/resolve') return { id: 'resolve', pilots: RESOLVED }
    if (path.startsWith(CARD_PATH)) return cardOf(Number(path.replace(CARD_PATH, '')), CARDS_BY_ID[Number(path.replace(CARD_PATH, ''))] ?? {})
    return {
      id: 'pilot-danger',
      retryAfterSeconds: null,
      pilots: [summaryOf(9001, { score: 72, level: 'high' }), summaryOf(9002, { score: 30, level: 'low' })],
    }
  })
})

describe('local scan panel', () => {
  it('groups the pasted pilots by alliance with their count and highest danger, and counts the unrecognised one as unknown', async () => {
    const wrapper = mountPanel()

    await paste(wrapper, 'Aria Voss\nBran Teller\nGhost Pilot')

    const alliances = wrapper.findAll('[data-testid="intel-local-scan-alliance"]')
    expect(alliances).toHaveLength(1)
    expect(alliances[0].text()).toContain('Pale Accord')
    expect(alliances[0].findAll('[data-testid="intel-local-scan-corporation"]')).toHaveLength(2)
    expect(alliances[0].get('[data-testid="intel-danger-score"]').text()).toContain('72')
    expect(wrapper.get('[data-testid="intel-local-scan-summary"]').text()).toBe('3 pilots pasted · unknown: 1')
    expect(wrapper.get('[data-testid="intel-local-scan-unresolved"]').text()).toContain('Ghost Pilot')
  })

  it('keeps the rate button disabled while nothing is pasted', () => {
    const wrapper = mountPanel()

    expect(wrapper.get('button').attributes('disabled')).toBeDefined()
  })

  it('empties the text and the result on clear', async () => {
    const wrapper = mountPanel()
    await paste(wrapper, 'Aria Voss')

    await wrapper.findAll('button')[1].trigger('click')

    expect(wrapper.find('[data-testid="intel-local-scan-alliance"]').exists()).toBe(false)
    expect((wrapper.get('textarea').element as HTMLTextAreaElement).value).toBe('')
  })

  it('shows the failure of the resolution', async () => {
    mockedApiRequest.mockRejectedValue(new Error('EVE API down'))
    const wrapper = mountPanel()

    await paste(wrapper, 'Aria Voss')

    expect(wrapper.get('[role="alert"]').text()).toBe('The pasted list could not be resolved: EVE API down')
  })

  it('says when no pasted name is recognised', async () => {
    mockedApiRequest.mockResolvedValue({ id: 'resolve', pilots: [] })
    const wrapper = mountPanel()

    await paste(wrapper, 'Ghost Pilot')

    expect(wrapper.text()).toContain('Nobody recognised in this list.')
    expect(wrapper.get('[data-testid="intel-local-scan-summary"]').text()).toBe('1 pilot pasted · unknown: 1')
  })

  it('reads in French', async () => {
    const wrapper = mountPanel('fr')

    await paste(wrapper, 'Aria Voss\nGhost Pilot')

    expect(wrapper.get('[data-testid="intel-local-scan-summary"]').text()).toBe('2 pilotes collés · inconnus : 1')
  })

  it('reads the markers of one corporation only when asked and shows them on its row', async () => {
    const wrapper = mountPanel()
    await paste(wrapper, 'Aria Voss\nBran Teller')
    expect(wrapper.find('[data-testid="intel-local-scan-marker"]').exists()).toBe(false)
    expect(mockedApiRequest.mock.calls.filter(call => call[0].startsWith(CARD_PATH))).toHaveLength(0)

    const hollowOrder = wrapper.findAll('[data-testid="intel-local-scan-corporation"]')[0]
    await hollowOrder.get('[data-testid="intel-local-scan-read-markers"]').trigger('click')
    await flushPromises()

    expect(mockedApiRequest.mock.calls.filter(call => call[0].startsWith(CARD_PATH)).map(call => call[0])).toEqual([`${CARD_PATH}9001`])
    expect(hollowOrder.findAll('[data-testid="intel-local-scan-marker"]').map(marker => marker.text())).toEqual(['Cyno · 1', 'Interdictor · 1'])
    expect(wrapper.findAll('[data-testid="intel-local-scan-corporation"]')[1].find('[data-testid="intel-local-scan-marker"]').exists()).toBe(false)
  })

  it('reads the pilots of every corporation of an alliance and shows the union of their markers on the alliance row', async () => {
    const wrapper = mountPanel()
    await paste(wrapper, 'Aria Voss\nBran Teller')

    const alliance = wrapper.get('[data-testid="intel-local-scan-alliance"]')
    await alliance.get('tr [data-testid="intel-local-scan-read-markers"]').trigger('click')
    await flushPromises()

    expect(mockedApiRequest.mock.calls.filter(call => call[0].startsWith(CARD_PATH)).map(call => call[0])).toEqual([`${CARD_PATH}9001`, `${CARD_PATH}9002`])
    const allianceRow = alliance.get('tr')
    expect(allianceRow.findAll('[data-testid="intel-local-scan-marker"]').map(marker => marker.text())).toEqual(['Cyno · 1', 'Capital · 1', 'Interdictor · 1'])
    expect(allianceRow.text()).toContain('2 of 2 read')
  })

  it('leaves the rating of the scan unchanged once the markers are read', async () => {
    const wrapper = mountPanel()
    await paste(wrapper, 'Aria Voss\nBran Teller')

    await wrapper.get('[data-testid="intel-local-scan-read-markers"]').trigger('click')
    await flushPromises()

    expect(wrapper.get('[data-testid="intel-local-scan-alliance"] [data-testid="intel-danger-score"]').text()).toContain('72')
    expect(wrapper.get('[data-testid="intel-local-scan-summary"]').text()).toBe('2 pilots pasted · unknown: 0')
  })

  it('disables every markers button while a group is being read', async () => {
    let releaseSheet: (card: unknown) => void = () => undefined
    mockedApiRequest.mockImplementation(async (path: string) => {
      if (path === '/intel/pilots/resolve') return { id: 'resolve', pilots: RESOLVED }
      if (path.startsWith(CARD_PATH)) return new Promise(resolve => { releaseSheet = resolve })
      return { id: 'pilot-danger', retryAfterSeconds: null, pilots: [summaryOf(9001, { score: 72, level: 'high' }), summaryOf(9002, { score: 30, level: 'low' })] }
    })
    const wrapper = mountPanel()
    await paste(wrapper, 'Aria Voss\nBran Teller')

    await wrapper.findAll('[data-testid="intel-local-scan-corporation"]')[0].get('[data-testid="intel-local-scan-read-markers"]').trigger('click')

    const buttons = wrapper.findAll('[data-testid="intel-local-scan-read-markers"]')
    expect(buttons.every(button => button.attributes('disabled') !== undefined)).toBe(true)
    expect(wrapper.get('[data-testid="intel-local-scan-corporation"] [role="status"]').text()).toBe('Reading 0 of 1...')
    releaseSheet(cardOf(9001))
    await flushPromises()
    expect(wrapper.findAll('[data-testid="intel-local-scan-read-markers"]').some(button => button.attributes('disabled') !== undefined)).toBe(false)
  })

  it('says when zKillboard paused the read and lets the user retry', async () => {
    mockedApiRequest.mockImplementation(async (path: string) => {
      if (path === '/intel/pilots/resolve') return { id: 'resolve', pilots: RESOLVED }
      if (path.startsWith(CARD_PATH)) {
        return cardOf(9001, { state: 'unavailable', retryAfterSeconds: 60, score: null, level: null, hints: [], hotdrop: { state: 'unavailable', retryAfterSeconds: 60, hints: [], unknownHints: [] } })
      }
      return { id: 'pilot-danger', retryAfterSeconds: null, pilots: [summaryOf(9001), summaryOf(9002)] }
    })
    const wrapper = mountPanel()
    await paste(wrapper, 'Aria Voss\nBran Teller')

    const hollowOrder = wrapper.findAll('[data-testid="intel-local-scan-corporation"]')[0]
    await hollowOrder.get('[data-testid="intel-local-scan-read-markers"]').trigger('click')
    await flushPromises()

    expect(hollowOrder.get('[role="alert"]').text()).toBe('zKillboard is paused, try again in 60 s.')
    expect(hollowOrder.get('[data-testid="intel-local-scan-read-markers"]').text()).toBe('Retry')
    expect(hollowOrder.find('[data-testid="intel-local-scan-marker"]').exists()).toBe(false)
  })

  it('tells how many pilots could not be ruled out for a cyno', async () => {
    mockedApiRequest.mockImplementation(async (path: string) => {
      if (path === '/intel/pilots/resolve') return { id: 'resolve', pilots: RESOLVED }
      if (path.startsWith(CARD_PATH)) return cardOf(9001, { hints: [], hotdrop: { state: 'ready', retryAfterSeconds: null, hints: [], unknownHints: ['cyno', 'covert_cyno'] } })
      return { id: 'pilot-danger', retryAfterSeconds: null, pilots: [summaryOf(9001), summaryOf(9002)] }
    })
    const wrapper = mountPanel()
    await paste(wrapper, 'Aria Voss\nBran Teller')

    const hollowOrder = wrapper.findAll('[data-testid="intel-local-scan-corporation"]')[0]
    await hollowOrder.get('[data-testid="intel-local-scan-read-markers"]').trigger('click')
    await flushPromises()

    expect(hollowOrder.text()).toContain('1 pilot without enough data to rule out a cyno')
    expect(hollowOrder.text()).not.toContain('No marker')
  })

  it('reads the markers in French', async () => {
    const wrapper = mountPanel('fr')
    await paste(wrapper, 'Aria Voss')

    const hollowOrder = wrapper.get('[data-testid="intel-local-scan-corporation"]')
    expect(hollowOrder.get('[data-testid="intel-local-scan-read-markers"]').text()).toBe('Lire les repères')
    await hollowOrder.get('[data-testid="intel-local-scan-read-markers"]').trigger('click')
    await flushPromises()

    expect(hollowOrder.findAll('[data-testid="intel-local-scan-marker"]').map(marker => marker.text())).toEqual(['Cyno · 1', 'Interdicteur · 1'])
  })
})
