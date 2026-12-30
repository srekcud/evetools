import { flushPromises, mount, type VueWrapper } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { createI18n } from 'vue-i18n'
import en from '@/i18n/locales/en.json'
import NewProjectModal from '@/components/group-industry/NewProjectModal.vue'
import { apiRequest } from '@/services/api'
import { present } from '../../present'

vi.mock(import('@/services/api'), async importOriginal => ({
  ...(await importOriginal()),
  apiRequest: vi.fn(),
}))

const RATES_ENDPOINT = '/industry/line-rental-rates'
const SABRE = { typeId: 22456, typeName: 'Sabre', isT2: false }
const PLAYER_RATES = {
  component_t1: 250,
  module_t1: 10_000,
  ship_t1: 100_000,
  module_t2: 100_000,
  ship_t2: 2_500_000,
  capital_t1: 25_000,
  capital_t2: 125_000,
  location_factor: 1_000_000,
}
const BLOCKED_REASON = '[data-testid="create-blocked-reason"]'
const NO_PRODUCT_REASON = 'Add at least one product to create the project.'
const INVALID_RATE_REASON = 'Fix the invalid rental rate before creating the project.'
const INVALID_RATE_MESSAGE = 'Enter a rate of 0 or more.'

function mountModal(): VueWrapper {
  setActivePinia(createPinia())
  vi.mocked(apiRequest).mockReset()
  vi.mocked(apiRequest).mockImplementation(async endpoint => {
    if (endpoint === RATES_ENDPOINT) return { id: 'rates', rates: PLAYER_RATES }
    if (endpoint.startsWith('/industry/blueprints')) return { corporationState: 'ready', blueprints: [] }
    if (endpoint === '/industry/blacklist') return { categories: [], groupIds: [], items: [] }
    if (endpoint.startsWith('/industry/search')) return { results: [SABRE] }
    return { id: 'group-project-created' }
  })
  return mount(NewProjectModal, {
    global: { plugins: [createI18n({ legacy: false, locale: 'en', messages: { en } })], stubs: { teleport: true } },
    props: { show: true },
  })
}

function buttonLabelled(wrapper: VueWrapper, label: string) {
  return present(wrapper.findAll('button').find(candidate => candidate.text() === label))
}

function createButton(wrapper: VueWrapper) {
  return buttonLabelled(wrapper, 'Create Project')
}

async function addSabreByBulkPaste(wrapper: VueWrapper) {
  await buttonLabelled(wrapper, 'Bulk Paste').trigger('click')
  await wrapper.get('textarea').setValue('Sabre 4 8 x20')
  await buttonLabelled(wrapper, 'Parse & Add').trigger('click')
  await flushPromises()
}

async function openRentalOverride(wrapper: VueWrapper) {
  await buttonLabelled(wrapper, 'Override for this project').trigger('click')
  await flushPromises()
}

function rateInput(wrapper: VueWrapper, label: string) {
  return wrapper.get(`input[aria-label="${label}"]`)
}

describe('NewProjectModal keeps the essentials (issue 1611)', () => {
  it('leaves the advanced settings to the setup and the project page and says so', async () => {
    const wrapper = mountModal()
    await flushPromises()

    expect(wrapper.find('[data-testid="project-outside-favorite"]').exists()).toBe(false)
    expect(wrapper.find('[data-testid="project-minimum-outside-saving"]').exists()).toBe(false)
    expect(wrapper.find('[data-testid="project-exclude-invention"]').exists()).toBe(false)
    expect(wrapper.get('[data-testid="new-project-advanced-hint"]').text()).toContain('set in the next steps and on the project page')
  })

  it('labels ME, TE and runs above their fields and drops the separate legend', () => {
    const wrapper = mountModal()

    const labelled = ['ME 0-10', 'TE 0-20', 'Runs'].map(text => {
      const label = present(wrapper.findAll('label').find(candidate => candidate.text() === text))
      return wrapper.find(`#${label.attributes('for')}`).exists()
    })

    expect(labelled).toEqual([true, true, true])
    expect(wrapper.find('[data-testid="new-project-item-me"]').attributes('placeholder')).toBeUndefined()
    expect(wrapper.find('[data-testid="new-project-item-te"]').attributes('title')).toBeUndefined()
    expect(wrapper.findAll('span').filter(span => span.text() === 'Item')).toHaveLength(0)
  })
})

describe('NewProjectModal explains a disabled Create (issue 1611)', () => {
  it('says a product is missing under the disabled Create button while the list is empty', async () => {
    const wrapper = mountModal()
    await flushPromises()

    expect(createButton(wrapper).attributes('disabled')).toBeDefined()
    expect(wrapper.get(BLOCKED_REASON).text()).toBe(NO_PRODUCT_REASON)
  })

  it('shows no reason and enables Create once a product is in the list', async () => {
    const wrapper = mountModal()
    await addSabreByBulkPaste(wrapper)

    expect(createButton(wrapper).attributes('disabled')).toBeUndefined()
    expect(wrapper.find(BLOCKED_REASON).exists()).toBe(false)
  })

  it('keeps Create enabled with a product selected but not yet added', async () => {
    const wrapper = mountModal()
    const vm = wrapper.vm as unknown as { selectSearchResult: (result: typeof SABRE) => void }
    vm.selectSearchResult(SABRE)
    await flushPromises()

    expect(createButton(wrapper).attributes('disabled')).toBeUndefined()
    expect(wrapper.find(BLOCKED_REASON).exists()).toBe(false)
  })
})

describe('NewProjectModal line rental rates (issue 1611)', () => {
  it('uses numeric inputs that start at zero', async () => {
    const wrapper = mountModal()
    await flushPromises()
    await openRentalOverride(wrapper)

    const input = rateInput(wrapper, 'Ship T1')

    expect([input.attributes('type'), input.attributes('min'), input.attributes('step')]).toEqual(['number', '0', '1'])
  })

  it('flags a negative rate inline, describes the field by the message and blocks Create with a reason', async () => {
    const wrapper = mountModal()
    await addSabreByBulkPaste(wrapper)
    await openRentalOverride(wrapper)

    await rateInput(wrapper, 'Ship T1').setValue('-5')

    const message = wrapper.get('[data-testid="line-rental-rate-error-ship_t1"]')
    expect(message.text()).toBe(INVALID_RATE_MESSAGE)
    expect(rateInput(wrapper, 'Ship T1').attributes('aria-invalid')).toBe('true')
    expect(rateInput(wrapper, 'Ship T1').attributes('aria-describedby')).toBe(message.attributes('id'))
    expect(createButton(wrapper).attributes('disabled')).toBeDefined()
    expect(wrapper.get(BLOCKED_REASON).text()).toBe(INVALID_RATE_REASON)
  })

  it('treats an emptied rate as invalid', async () => {
    const wrapper = mountModal()
    await addSabreByBulkPaste(wrapper)
    await openRentalOverride(wrapper)

    await rateInput(wrapper, 'Component T1').setValue('')

    expect(wrapper.get('[data-testid="line-rental-rate-error-component_t1"]').text()).toBe(INVALID_RATE_MESSAGE)
    expect(createButton(wrapper).attributes('disabled')).toBeDefined()
  })

  it('shows the missing product before an invalid rate and re-enables Create once the rate is fixed', async () => {
    const wrapper = mountModal()
    await flushPromises()
    await openRentalOverride(wrapper)
    await rateInput(wrapper, 'Ship T1').setValue('-5')

    expect(wrapper.get(BLOCKED_REASON).text()).toBe(NO_PRODUCT_REASON)

    await addSabreByBulkPaste(wrapper)
    expect(wrapper.get(BLOCKED_REASON).text()).toBe(INVALID_RATE_REASON)

    await rateInput(wrapper, 'Ship T1').setValue('95000')
    expect(wrapper.find('[data-testid="line-rental-rate-error-ship_t1"]').exists()).toBe(false)
    expect(wrapper.find(BLOCKED_REASON).exists()).toBe(false)
    expect(createButton(wrapper).attributes('disabled')).toBeUndefined()
  })
})
