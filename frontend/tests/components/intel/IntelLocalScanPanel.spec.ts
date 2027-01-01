import { flushPromises, mount } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { createI18n } from 'vue-i18n'
import IntelLocalScanPanel from '@/components/intel/IntelLocalScanPanel.vue'
import en from '@/i18n/locales/en.json'
import fr from '@/i18n/locales/fr.json'
import { apiRequest } from '@/services/api'
import { summaryOf } from '../../intel/pilotDangerFixtures'

vi.mock(import('@/services/api'), async importOriginal => ({
  ...(await importOriginal()),
  apiRequest: vi.fn(),
}))

const mockedApiRequest = vi.mocked(apiRequest)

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
})
