import { enableAutoUnmount, flushPromises, mount, type VueWrapper } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { createI18n } from 'vue-i18n'
import en from '@/i18n/locales/en.json'
import fr from '@/i18n/locales/fr.json'
import DoctrineLossesPanel from '@/components/industry/DoctrineLossesPanel.vue'
import { apiRequest } from '@/services/api'
import { LOSSES, LOSSES_OUTSIDE_EVERY_DOCTRINE, LOSSES_PATH, RESTOCK } from '../../doctrineLossesFixtures'
import { expectedMessage } from '../../expectedMessage'
import { present } from '../../present'

vi.mock(import('@/services/api'), async importOriginal => ({
  ...(await importOriginal()),
  apiRequest: vi.fn(),
}))

enableAutoUnmount(afterEach)

const READ_BUTTON = '[data-testid="doctrine-losses-read"]'
const PERIOD = '[data-testid="doctrine-losses-period"]'
const LOSS_ROWS = '[data-testid="doctrine-loss-row"]'
const CHARACTER_ROWS = '[data-testid="doctrine-losses-character"]'
const RESTOCK_BUTTON = '[data-testid="doctrine-losses-restock"]'
const RESTOCKED_LINES = '[data-testid="doctrine-losses-restocked-line"]'

function mountPanel(locale: 'en' | 'fr' = 'en'): VueWrapper {
  setActivePinia(createPinia())
  return mount(DoctrineLossesPanel, { global: { plugins: [createI18n({ legacy: false, locale, messages: { en, fr } })] } })
}

function serve(losses: unknown, restock: unknown = RESTOCK): void {
  vi.mocked(apiRequest).mockReset()
  vi.mocked(apiRequest).mockImplementation(((endpoint: string, options?: RequestInit) => {
    if (options?.method === 'POST' && endpoint === `${LOSSES_PATH}/restock`) {
      return restock instanceof Error ? Promise.reject(restock) : Promise.resolve(restock)
    }
    if (endpoint.startsWith(LOSSES_PATH)) {
      return losses instanceof Error ? Promise.reject(losses) : Promise.resolve(losses)
    }
    return new Promise(() => {})
  }) as never)
}

async function readLosses(wrapper: VueWrapper): Promise<void> {
  await wrapper.get(READ_BUTTON).trigger('click')
  await flushPromises()
}

describe('doctrine losses panel', () => {
  it('reads nothing until the user asks, because each read costs ESI calls', async () => {
    serve(LOSSES)

    mountPanel()
    await flushPromises()

    expect(apiRequest).not.toHaveBeenCalled()
  })

  it('reads the chosen period when the button is pressed', async () => {
    serve(LOSSES)
    const wrapper = mountPanel()
    await wrapper.get(PERIOD).setValue('30')

    await readLosses(wrapper)

    expect(apiRequest).toHaveBeenCalledExactlyOnceWith(`${LOSSES_PATH}?days=30`)
  })

  it('lists each lost hull with its count, its doctrines, and marks a hull outside every doctrine as not restocked', async () => {
    serve(LOSSES)
    const wrapper = mountPanel()

    await readLosses(wrapper)

    const rows = wrapper.findAll(LOSS_ROWS)
    expect(rows.map(row => [row.attributes('data-in-doctrine'), ...row.findAll('th, td').map(cell => cell.text())])).toEqual([
      ['true', 'Rifter', '2', 'Rifter wing'],
      ['false', 'Crucifier', '1', expectedMessage('en', 'industry.doctrines.losses.outsideDoctrines')],
    ])
  })

  it('says for every character whether it was read, with a count only when it was read and a hint otherwise', async () => {
    serve(LOSSES)
    const wrapper = mountPanel()

    await readLosses(wrapper)

    const characters = wrapper.findAll(CHARACTER_ROWS)
    expect(characters.map(row => row.attributes('data-status'))).toEqual(['read', 'partial', 'missing_scope', 'unavailable'])
    expect(characters[0].text()).toContain('2 lost')
    expect(characters[2].text()).not.toContain('lost')
    expect(characters[2].text()).toContain(expectedMessage('en', 'industry.doctrines.losses.statusHint.missing_scope'))
    expect(characters[3].text()).toContain(expectedMessage('en', 'industry.doctrines.losses.statusHint.unavailable'))
    expect(characters[1].text()).toContain(expectedMessage('en', 'industry.doctrines.losses.statusHint.partial'))
  })

  it('shows the hull id when the name is unknown instead of a blank', async () => {
    serve(LOSSES_OUTSIDE_EVERY_DOCTRINE)
    const wrapper = mountPanel()

    await readLosses(wrapper)

    expect(wrapper.get(LOSS_ROWS).text()).toContain('#2161')
  })

  it('offers no restock when every lost hull is outside the doctrines', async () => {
    serve(LOSSES_OUTSIDE_EVERY_DOCTRINE)
    const wrapper = mountPanel()

    await readLosses(wrapper)

    expect(wrapper.find(RESTOCK_BUTTON).exists()).toBe(false)
  })

  it('says so when the period holds no loss', async () => {
    serve({ days: 7, hulls: [], characters: LOSSES.characters.slice(0, 1) })
    const wrapper = mountPanel()

    await readLosses(wrapper)

    expect(wrapper.get('[data-testid="doctrine-losses-empty"]').text()).toBe(expectedMessage('en', 'industry.doctrines.losses.none'))
    expect(wrapper.find(RESTOCK_BUTTON).exists()).toBe(false)
  })

  it('raises the targets for the period that was read, lists them and blocks a second click', async () => {
    serve(LOSSES)
    const wrapper = mountPanel()
    await readLosses(wrapper)

    await wrapper.get(RESTOCK_BUTTON).trigger('click')
    await flushPromises()

    const restockCall = present(vi.mocked(apiRequest).mock.calls.find(([endpoint]) => endpoint === `${LOSSES_PATH}/restock`))
    expect(JSON.parse(String(present(restockCall[1]).body))).toEqual({ days: 7 })
    expect(wrapper.findAll(RESTOCKED_LINES).map(line => line.text())).toEqual(['Rifter: +2, target 5'])
    expect(wrapper.get(RESTOCK_BUTTON).attributes('disabled')).toBeDefined()
  })

  it('shows the error of a refused restock and keeps the button usable', async () => {
    serve(LOSSES, new Error('No loss of a doctrine hull in the period.'))
    const wrapper = mountPanel()
    await readLosses(wrapper)

    await wrapper.get(RESTOCK_BUTTON).trigger('click')
    await flushPromises()

    expect(wrapper.get('[data-testid="doctrine-losses-restock-error"]').text()).toContain('No loss of a doctrine hull in the period.')
    expect(wrapper.get(RESTOCK_BUTTON).attributes('disabled')).toBeUndefined()
  })

  it('shows the error when the losses cannot be read, not an empty list', async () => {
    serve(new Error('ESI unavailable'))
    const wrapper = mountPanel()

    await readLosses(wrapper)

    expect(wrapper.get('[data-testid="doctrine-losses-error"]').text()).toContain('ESI unavailable')
    expect(wrapper.find(LOSS_ROWS).exists()).toBe(false)
    expect(wrapper.find('[data-testid="doctrine-losses-empty"]').exists()).toBe(false)
  })

  it('renders in French', async () => {
    serve(LOSSES)
    const wrapper = mountPanel('fr')

    await readLosses(wrapper)

    expect(wrapper.text()).toContain(expectedMessage('fr', 'industry.doctrines.losses.restock'))
    expect(wrapper.text()).toContain('2 perdues')
  })
})
