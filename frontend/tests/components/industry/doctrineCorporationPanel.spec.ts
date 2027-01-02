import { enableAutoUnmount, flushPromises, mount, type VueWrapper } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { createI18n } from 'vue-i18n'
import en from '@/i18n/locales/en.json'
import fr from '@/i18n/locales/fr.json'
import DoctrineCorporationPanel from '@/components/industry/DoctrineCorporationPanel.vue'
import { apiRequest } from '@/services/api'
import {
  BOARD,
  BOARD_NOBODY_SHARES,
  BOARD_SHARING,
  BOARD_WITHOUT_CORPORATION,
  CORPORATION_BOARD_PATH,
  CORPORATION_DOCTRINE_ID,
  SETTINGS_PATH,
} from '../../doctrineCorporationFixtures'
import { expectedMessage } from '../../expectedMessage'
import { present } from '../../present'

vi.mock(import('@/services/api'), async importOriginal => ({
  ...(await importOriginal()),
  apiRequest: vi.fn(),
}))

enableAutoUnmount(afterEach)

const SHARE_CHECKBOX = '[data-testid="doctrine-corporation-share"]'
const VERDICT_CELLS = '[data-testid="corporation-verdict"]'
const GAP_ROWS = '[data-testid="corporation-gap"]'
const GAPS_DETAIL = '[data-testid="corporation-gaps"]'
const BOARDS = '[data-testid="doctrine-corporation-board"]'
const EMPTY = '[data-testid="doctrine-corporation-empty"]'
const NO_CORPORATION = '[data-testid="doctrine-corporation-no-corporation"]'
const LOAD_ERROR = '[data-testid="doctrine-corporation-error"]'
const SAVE_ERROR = '[data-testid="doctrine-corporation-save-error"]'

type Reply = unknown

function mountPanel(props: { fitIds?: string[] } = {}, locale: 'en' | 'fr' = 'en'): VueWrapper {
  setActivePinia(createPinia())
  return mount(DoctrineCorporationPanel, {
    props: { doctrineId: CORPORATION_DOCTRINE_ID, fitIds: props.fitIds ?? ['fit-a'] },
    global: { plugins: [createI18n({ legacy: false, locale, messages: { en, fr } })] },
  })
}

function serve(boards: Reply[], settings: Reply = {}): void {
  const remaining = [...boards]
  vi.mocked(apiRequest).mockReset()
  vi.mocked(apiRequest).mockImplementation(((endpoint: string, options?: RequestInit) => {
    if (endpoint === SETTINGS_PATH && options?.method === 'PATCH') {
      return settings instanceof Error ? Promise.reject(settings) : Promise.resolve(settings)
    }
    if (endpoint === CORPORATION_BOARD_PATH) {
      const reply = remaining.length > 1 ? remaining.shift() : remaining[0]
      return reply instanceof Error ? Promise.reject(reply) : Promise.resolve(reply)
    }
    return new Promise(() => {})
  }) as never)
}

function boardCalls(): number {
  return vi.mocked(apiRequest).mock.calls.filter(([endpoint]) => endpoint === CORPORATION_BOARD_PATH).length
}

describe('doctrine corporation panel', () => {
  it('reads the corporation board of the doctrine when it opens', async () => {
    serve([BOARD])

    mountPanel()
    await flushPromises()

    expect(apiRequest).toHaveBeenCalledExactlyOnceWith(CORPORATION_BOARD_PATH)
  })

  it('shows each sharing character with its verdict under the name of its corporation', async () => {
    serve([BOARD])
    const wrapper = mountPanel()
    await flushPromises()

    expect(wrapper.get(BOARDS).text()).toContain('Rifter Enthusiasts')
    expect(wrapper.findAll(VERDICT_CELLS).map(cell => [cell.attributes('data-pilot'), cell.attributes('data-verdict')])).toEqual([
      ['Able Pilot', 'can_fly'],
      ['Fresh Pilot', 'unknown'],
      ['Green Pilot', 'cannot_fly'],
    ])
  })

  it('lists only the missing skills of a pilot, with the required level and never a held level', async () => {
    serve([BOARD])
    const wrapper = mountPanel()
    await flushPromises()

    await wrapper.findAll(VERDICT_CELLS)[2].trigger('click')

    expect(wrapper.findAll(GAP_ROWS).map(row => [row.attributes('data-skill-id'), row.attributes('data-required-level'), row.findAll('span').map(span => span.text())])).toEqual([
      ['3300', '3', ['Gunnery', 'required 3']],
      ['9900001', '2', ['#9900001', 'required 2']],
    ])
    expect(wrapper.get(GAPS_DETAIL).text()).not.toContain(expectedMessage('en', 'industry.doctrines.gaps.held'))
  })

  it('tells an unknown pilot apart from one that cannot fly instead of listing skills', async () => {
    serve([BOARD])
    const wrapper = mountPanel()
    await flushPromises()

    await wrapper.findAll(VERDICT_CELLS)[1].trigger('click')

    expect(wrapper.findAll(GAP_ROWS)).toHaveLength(0)
    expect(wrapper.get(GAPS_DETAIL).text()).toContain(expectedMessage('en', 'industry.doctrines.corporation.unknownHint'))
  })

  it('reflects the opt-in of the user in the checkbox', async () => {
    serve([BOARD_SHARING])
    const wrapper = mountPanel()
    await flushPromises()

    expect((wrapper.get(SHARE_CHECKBOX).element as HTMLInputElement).checked).toBe(true)
  })

  it('starts unchecked for a user who never opted in', async () => {
    serve([BOARD])
    const wrapper = mountPanel()
    await flushPromises()

    expect((wrapper.get(SHARE_CHECKBOX).element as HTMLInputElement).checked).toBe(false)
  })

  it('saves the opt-in with a PATCH of the settings and reads the board again', async () => {
    serve([BOARD, BOARD_SHARING])
    const wrapper = mountPanel()
    await flushPromises()

    await wrapper.get(SHARE_CHECKBOX).setValue(true)
    await flushPromises()

    const patch = present(vi.mocked(apiRequest).mock.calls.find(([endpoint, options]) => endpoint === SETTINGS_PATH && options?.method === 'PATCH'))
    expect(JSON.parse(String(present(patch[1]).body))).toEqual({ shareSkillsWithCorporation: true })
    expect(boardCalls()).toBe(2)
    expect((wrapper.get(SHARE_CHECKBOX).element as HTMLInputElement).checked).toBe(true)
  })

  it('can withdraw the opt-in', async () => {
    serve([BOARD_SHARING, BOARD])
    const wrapper = mountPanel()
    await flushPromises()

    await wrapper.get(SHARE_CHECKBOX).setValue(false)
    await flushPromises()

    const patch = present(vi.mocked(apiRequest).mock.calls.find(([endpoint, options]) => endpoint === SETTINGS_PATH && options?.method === 'PATCH'))
    expect(JSON.parse(String(present(patch[1]).body))).toEqual({ shareSkillsWithCorporation: false })
  })

  it('shows the error of a refused save and does not read the board again', async () => {
    serve([BOARD], new Error('Settings could not be saved.'))
    const wrapper = mountPanel()
    await flushPromises()

    await wrapper.get(SHARE_CHECKBOX).setValue(true)
    await flushPromises()

    expect(wrapper.get(SAVE_ERROR).text()).toContain('Settings could not be saved.')
    expect(boardCalls()).toBe(1)
  })

  it('says so when no member of the corporation shares their skills', async () => {
    serve([BOARD_NOBODY_SHARES])
    const wrapper = mountPanel()
    await flushPromises()

    expect(wrapper.get(EMPTY).text()).toBe(expectedMessage('en', 'industry.doctrines.corporation.nobodyShares'))
    expect(wrapper.find(VERDICT_CELLS).exists()).toBe(false)
  })

  it('says so when the user has no character in a player corporation', async () => {
    serve([BOARD_WITHOUT_CORPORATION])
    const wrapper = mountPanel()
    await flushPromises()

    expect(wrapper.get(NO_CORPORATION).text()).toBe(expectedMessage('en', 'industry.doctrines.corporation.noCorporation'))
    expect(wrapper.find(BOARDS).exists()).toBe(false)
  })

  it('shows the load error with a retry that reads the board again', async () => {
    serve([new Error('Board unavailable'), BOARD])
    const wrapper = mountPanel()
    await flushPromises()
    expect(wrapper.get(LOAD_ERROR).text()).toContain('Board unavailable')

    await wrapper.get(`${LOAD_ERROR} button`).trigger('click')
    await flushPromises()

    expect(wrapper.find(LOAD_ERROR).exists()).toBe(false)
    expect(wrapper.findAll(VERDICT_CELLS)).toHaveLength(3)
  })

  it('reads the board again when the fits of the doctrine change', async () => {
    serve([BOARD])
    const wrapper = mountPanel({ fitIds: ['fit-a'] })
    await flushPromises()

    await wrapper.setProps({ fitIds: ['fit-a', 'fit-b'] })
    await flushPromises()

    expect(boardCalls()).toBe(2)
  })

  it('renders in French', async () => {
    serve([BOARD])
    const wrapper = mountPanel({}, 'fr')
    await flushPromises()

    expect(wrapper.text()).toContain(expectedMessage('fr', 'industry.doctrines.corporation.title'))
    expect(wrapper.findAll(VERDICT_CELLS)[0].text()).toBe(expectedMessage('fr', 'industry.doctrines.verdict.can_fly'))
  })
})
