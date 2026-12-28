import { enableAutoUnmount, flushPromises, mount, type VueWrapper } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { createI18n } from 'vue-i18n'
import en from '@/i18n/locales/en.json'
import IndustrySettings from '@/components/industry/IndustrySettings.vue'
import IndustrySlotsSection from '@/components/industry/IndustrySlotsSection.vue'
import Industry from '@/views/Industry.vue'
import { useAdminStore } from '@/stores/admin'
import { apiRequest, ValidationError } from '@/services/api'
import { present } from '../present'

vi.mock(import('vue-router'), async importOriginal => ({
  ...(await importOriginal()),
  useRoute: vi.fn(() => ({ query: {} })) as never,
  useRouter: vi.fn(() => ({ replace: vi.fn(), push: vi.fn() })) as never,
}))

vi.mock(import('@/services/api'), async importOriginal => ({
  ...(await importOriginal()),
  apiRequest: vi.fn(),
}))

const SETTINGS_URL = '/industry/settings'
const MAX_JOB_DURATION_LABEL = 'Max job duration'
const STORED_MAX_JOB_DURATION_DAYS = 4
const ENTERED_MAX_JOB_DURATION_DAYS = 3.5
const MINIMUM_MAX_JOB_DURATION_DAYS = 0.5

let storedDays = STORED_MAX_JOB_DURATION_DAYS
let savedBodies: unknown[] = []
let refuseSave = false

function serveSettings() {
  vi.mocked(apiRequest).mockImplementation(async (url: string, options?: RequestInit) => {
    if (url !== SETTINGS_URL) return {}
    if (options?.method !== 'PATCH') return { maxJobDurationDays: storedDays }
    if (refuseSave) {
      throw new ValidationError({ '@type': 'ConstraintViolationList', status: 422, violations: [], description: '', detail: '' })
    }
    const body = JSON.parse(String(options.body))
    savedBodies.push(body)
    storedDays = body.maxJobDurationDays
    return { maxJobDurationDays: storedDays }
  })
}

const stubbedChildren = {
  MainLayout: { template: '<div><slot /></div>' },
  IndustryModuleTabs: true,
  teleport: true,
  ErrorBanner: true,
  ProductSearch: true,
  BlacklistConfig: true,
  StructureConfig: true,
  SkillsConfig: true,
  FeesConfig: true,
  IndustryDashboard: true,
  IndustryWorkshop: true,
  IndustrySlotsSection: true,
  ProfitMarginTab: true,
  BatchScanTab: true,
  BuyVsBuildTab: true,
  PivotAdvisorTab: true,
  StockpileDashboard: true,
}

async function mountWithConfigPanelOpen(): Promise<VueWrapper> {
  const i18n = createI18n({ legacy: false, locale: 'en', messages: { en } })
  const wrapper = mount(Industry, { props: { page: 'production' }, global: { plugins: [i18n], stubs: stubbedChildren } })
  await flushPromises()
  wrapper.findComponent(IndustrySlotsSection).vm.$emit('open-config', 'fees')
  await flushPromises()
  return wrapper
}

function maxJobDurationInput(wrapper: VueWrapper) {
  const label = wrapper.findAll('label').find(candidate => candidate.text() === MAX_JOB_DURATION_LABEL)
  expect(label, `label ${MAX_JOB_DURATION_LABEL}`).toBeDefined()
  return wrapper.get(`[id="${present(label).attributes('for')}"]`)
}

async function enterMaxJobDuration(wrapper: VueWrapper, days: string) {
  await maxJobDurationInput(wrapper).setValue(days)
  await flushPromises()
}

function shownDays(wrapper: VueWrapper): string {
  return (maxJobDurationInput(wrapper).element as HTMLInputElement).value
}

enableAutoUnmount(afterEach)

beforeEach(() => {
  setActivePinia(createPinia())
  vi.spyOn(useAdminStore(), 'checkAccess').mockResolvedValue(false)
  storedDays = STORED_MAX_JOB_DURATION_DAYS
  savedBodies = []
  refuseSave = false
  serveSettings()
})

describe('Industry config panel max job duration', () => {
  it('shows the stored max job duration, saves the entered days and never sends under the minimum', async () => {
    const wrapper = await mountWithConfigPanelOpen()

    expect(shownDays(wrapper)).toBe('4.0')

    await enterMaxJobDuration(wrapper, String(ENTERED_MAX_JOB_DURATION_DAYS))
    await enterMaxJobDuration(wrapper, '0.1')

    expect(savedBodies).toEqual([
      { maxJobDurationDays: ENTERED_MAX_JOB_DURATION_DAYS },
      { maxJobDurationDays: MINIMUM_MAX_JOB_DURATION_DAYS },
    ])
    expect(shownDays(wrapper)).toBe('0.5')
  })

  it('shows a stored value with more than one decimal as stored', async () => {
    storedDays = 0.75

    expect(shownDays(await mountWithConfigPanelOpen())).toBe('0.75')
  })

  it('keeps the value through a reload of the page', async () => {
    await enterMaxJobDuration(await mountWithConfigPanelOpen(), String(ENTERED_MAX_JOB_DURATION_DAYS))
    setActivePinia(createPinia())
    vi.spyOn(useAdminStore(), 'checkAccess').mockResolvedValue(false)

    expect(shownDays(await mountWithConfigPanelOpen())).toBe('3.5')
  })

  it('shows the stored days again and says so when the save is refused', async () => {
    refuseSave = true
    const wrapper = await mountWithConfigPanelOpen()

    await enterMaxJobDuration(wrapper, '9999')

    expect(shownDays(wrapper)).toBe('4.0')
    expect(wrapper.get('[role="alert"]').text()).toBe(en.industry.config.maxJobDurationError)
  })

  it('renders its configuration through the IndustrySettings component shared with the settings page', async () => {
    const wrapper = await mountWithConfigPanelOpen()

    expect(wrapper.findComponent(IndustrySettings).exists()).toBe(true)
    expect(wrapper.findAll('label').filter(label => label.text() === MAX_JOB_DURATION_LABEL)).toHaveLength(1)
  })
})
