import { enableAutoUnmount, flushPromises, mount, type VueWrapper } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { createI18n } from 'vue-i18n'
import en from '@/i18n/locales/en.json'
import fr from '@/i18n/locales/fr.json'
import DoctrinesTab from '@/components/industry/DoctrinesTab.vue'
import type { FleetDoctrine, FleetDoctrineSummary } from '@/stores/industry/doctrines'
import { apiRequest } from '@/services/api'
import { expectedMessage } from '../../expectedMessage'
import {
  MERLIN_WING,
  MERLIN_WING_SUMMARY,
  RIFTER_WING,
  RIFTER_WING_AFTER_SKILLS_SYNC,
  RIFTER_WING_ID,
  RIFTER_WING_SUMMARY,
} from '../../doctrineFixtures'
import { present } from '../../present'

vi.mock(import('@/services/api'), async importOriginal => ({
  ...(await importOriginal()),
  apiRequest: vi.fn(),
}))

enableAutoUnmount(afterEach)

const DOCTRINES_PATH = '/industry/doctrines'
const SKILLS_SYNC_PATH = '/industry/character-skills/sync'
const PASTE = '[Rifter, Fit A]\n200mm AutoCannon I, EMP S\nWarrior I x5'

const DOCTRINE_ROWS = '[data-testid="doctrine-row"]'
const DETAIL = '[data-testid="doctrine-detail"]'
const VERDICT_CELLS = '[data-testid="pilot-verdict"]'
const GAP_ROWS = '[data-testid="pilot-gap"]'
const SYNC_HINT = '[data-testid="doctrine-sync-hint"]'
const SYNC_BUTTON = '[data-testid="doctrine-sync-skills"]'
const LOAD_ERROR = '[data-testid="doctrines-load-error"]'
const FORM_ERROR = '[data-testid="doctrine-form-error"]'

interface Served {
  summaries: FleetDoctrineSummary[] | Error
  details: Record<string, FleetDoctrine[]>
  created?: FleetDoctrine | Error
}

function mockApi(served: Served): void {
  vi.mocked(apiRequest).mockReset()
  vi.mocked(apiRequest).mockImplementation(((endpoint: string, options?: RequestInit) => {
    const method = options?.method ?? 'GET'
    if (method === 'GET' && endpoint === DOCTRINES_PATH) {
      return served.summaries instanceof Error ? Promise.reject(served.summaries) : Promise.resolve(served.summaries)
    }
    if (method === 'GET' && endpoint.startsWith(`${DOCTRINES_PATH}/`)) {
      const sequence = served.details[endpoint.slice(DOCTRINES_PATH.length + 1)]
      const next = sequence.length > 1 ? sequence.shift() : sequence[0]
      return Promise.resolve(next)
    }
    if (method === 'POST' && endpoint === DOCTRINES_PATH) {
      return served.created instanceof Error ? Promise.reject(served.created) : Promise.resolve(served.created)
    }
    if (method === 'POST' && endpoint === SKILLS_SYNC_PATH) return Promise.resolve({ characters: [], failedCharacters: [] })
    return new Promise(() => {})
  }) as never)
}

async function mountTab(served: Served, locale: 'en' | 'fr' = 'en'): Promise<VueWrapper> {
  mockApi(served)
  setActivePinia(createPinia())
  const i18n = createI18n({ legacy: false, locale, messages: { en, fr } })
  const wrapper = mount(DoctrinesTab, { global: { plugins: [i18n] } })
  await flushPromises()
  return wrapper
}

async function openDoctrine(wrapper: VueWrapper, name: string): Promise<void> {
  const row = present(wrapper.findAll(DOCTRINE_ROWS).find(candidate => candidate.text().includes(name)), `the row of ${name}`)
  await row.get('[data-testid="doctrine-open"]').trigger('click')
  await flushPromises()
}

function verdictsOf(wrapper: VueWrapper): string[] {
  return wrapper.findAll(VERDICT_CELLS)
    .map(cell => `${present(cell.attributes('data-pilot'))} / ${present(cell.attributes('data-fit'))} / ${present(cell.attributes('data-verdict'))}`)
    .sort()
}

function verdictCell(wrapper: VueWrapper, pilot: string, fit: string) {
  return wrapper.get(`${VERDICT_CELLS}[data-pilot="${pilot}"][data-fit="${fit}"]`)
}

function gapsOf(wrapper: VueWrapper): string[][] {
  return wrapper.findAll(GAP_ROWS).map(gap => [
    present(gap.attributes('data-skill-id')),
    present(gap.attributes('data-required-level')),
    present(gap.attributes('data-held-level')),
  ])
}

describe('doctrines tab', () => {
  it('lists the doctrines of the user by name in the order of the server', async () => {
    const wrapper = await mountTab({ summaries: [RIFTER_WING_SUMMARY, MERLIN_WING_SUMMARY], details: {} })

    const names = wrapper.findAll(DOCTRINE_ROWS).map(row => row.get('[data-testid="doctrine-name"]').text())

    expect(names).toEqual(['Rifter wing', 'Merlin wing'])
  })

  it('shows the verdict of every character for every fit of the opened doctrine', async () => {
    const wrapper = await mountTab({ summaries: [RIFTER_WING_SUMMARY], details: { [RIFTER_WING_ID]: [RIFTER_WING] } })

    await openDoctrine(wrapper, 'Rifter wing')

    expect(verdictsOf(wrapper)).toEqual([
      'Aria Solberg / Fit A / can_fly',
      'Aria Solberg / Fit B / unknown',
      'Brann Holt / Fit A / cannot_fly',
      'Brann Holt / Fit B / unknown',
      'Cleo Vance / Fit A / unknown',
      'Cleo Vance / Fit B / unknown',
    ])
    expect(wrapper.findAll('[data-testid="fit-header"]').map(header => header.text())).toEqual([
      expect.stringContaining('Fit A'),
      expect.stringContaining('Fit B'),
    ])
  })

  it('lists the known gaps of a character who cannot fly with the required and the held level', async () => {
    const wrapper = await mountTab({ summaries: [RIFTER_WING_SUMMARY], details: { [RIFTER_WING_ID]: [RIFTER_WING] } })
    await openDoctrine(wrapper, 'Rifter wing')

    await verdictCell(wrapper, 'Brann Holt', 'Fit A').trigger('click')

    expect(gapsOf(wrapper)).toEqual([['3300', '3', '2'], ['3436', '2', '0']])
    expect(wrapper.get('[data-testid="pilot-gaps"]').text()).toContain('Gunnery')
  })

  it('shows an unknown held level as unknown and not as zero', async () => {
    const wrapper = await mountTab({ summaries: [RIFTER_WING_SUMMARY], details: { [RIFTER_WING_ID]: [RIFTER_WING] } })
    await openDoctrine(wrapper, 'Rifter wing')

    await verdictCell(wrapper, 'Cleo Vance', 'Fit A').trigger('click')

    expect(gapsOf(wrapper)).toEqual([['3330', '1', 'unknown'], ['3300', '3', 'unknown'], ['3436', '2', 'unknown']])
    expect(wrapper.get(GAP_ROWS).text()).toContain(expectedMessage('en', 'common.unknownValue'))
  })

  it('lists the names a fit could not resolve', async () => {
    const wrapper = await mountTab({ summaries: [RIFTER_WING_SUMMARY], details: { [RIFTER_WING_ID]: [RIFTER_WING] } })

    await openDoctrine(wrapper, 'Rifter wing')

    expect(wrapper.findAll('[data-testid="fit-unresolved"]').map(unresolved => unresolved.text())).toEqual([
      expect.stringContaining('Imaginary Module I'),
    ])
  })

  it('tells that the skills of a character are unknown and synchronises them, then reads the doctrine again', async () => {
    const wrapper = await mountTab({
      summaries: [RIFTER_WING_SUMMARY],
      details: { [RIFTER_WING_ID]: [RIFTER_WING, RIFTER_WING_AFTER_SKILLS_SYNC] },
    })
    await openDoctrine(wrapper, 'Rifter wing')
    expect(wrapper.find(SYNC_HINT).exists()).toBe(true)

    await wrapper.get(SYNC_BUTTON).trigger('click')
    await flushPromises()

    expect(apiRequest).toHaveBeenCalledWith(SKILLS_SYNC_PATH, { method: 'POST', body: '{}' })
    expect(vi.mocked(apiRequest).mock.calls.filter(([endpoint]) => endpoint === `${DOCTRINES_PATH}/${RIFTER_WING_ID}`)).toHaveLength(2)
    expect(verdictCell(wrapper, 'Cleo Vance', 'Fit A').attributes('data-verdict')).toBe('can_fly')
    expect(wrapper.find(SYNC_HINT).exists()).toBe(false)
  })

  it('offers no skills synchronisation when every verdict is known', async () => {
    const wrapper = await mountTab({ summaries: [MERLIN_WING_SUMMARY], details: { [MERLIN_WING.id]: [MERLIN_WING] } })

    await openDoctrine(wrapper, 'Merlin wing')

    expect(wrapper.find(DETAIL).exists()).toBe(true)
    expect(wrapper.find(SYNC_HINT).exists()).toBe(false)
  })

  it('posts the name and the paste of the form and shows the created doctrine', async () => {
    const wrapper = await mountTab({ summaries: [], details: {}, created: RIFTER_WING })

    await wrapper.get('[data-testid="doctrine-name"]').setValue('Rifter wing')
    await wrapper.get('[data-testid="doctrine-eft"]').setValue(PASTE)
    await wrapper.get('[data-testid="doctrine-form"]').trigger('submit')
    await flushPromises()

    const [endpoint, options] = present(vi.mocked(apiRequest).mock.calls.find(([called, init]) => called === DOCTRINES_PATH && init?.method === 'POST'))
    expect(endpoint).toBe(DOCTRINES_PATH)
    expect(JSON.parse(String(present(options).body))).toEqual({ name: 'Rifter wing', eft: PASTE })
    expect(wrapper.find(DETAIL).exists()).toBe(true)
    expect(verdictsOf(wrapper)).toContain('Aria Solberg / Fit A / can_fly')
  })

  it('shows the refusal of the server under the form and keeps what was typed', async () => {
    const wrapper = await mountTab({ summaries: [], details: {}, created: new Error('Hull "Nonexistent Hull" not found') })

    await wrapper.get('[data-testid="doctrine-name"]').setValue('Rifter wing')
    await wrapper.get('[data-testid="doctrine-eft"]').setValue(PASTE)
    await wrapper.get('[data-testid="doctrine-form"]').trigger('submit')
    await flushPromises()

    expect(wrapper.get(FORM_ERROR).text()).toContain('Hull "Nonexistent Hull" not found')
    expect((wrapper.get('[data-testid="doctrine-eft"]').element as HTMLTextAreaElement).value).toBe(PASTE)
  })

  it('shows the error of the server instead of an empty list when the doctrines cannot be read', async () => {
    const wrapper = await mountTab({ summaries: new Error('Doctrines unavailable'), details: {} })

    expect(wrapper.get(LOAD_ERROR).text()).toContain('Doctrines unavailable')
    expect(wrapper.findAll(DOCTRINE_ROWS)).toHaveLength(0)
  })
})
