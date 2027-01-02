import { enableAutoUnmount, flushPromises, mount, type VueWrapper } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { createI18n } from 'vue-i18n'
import en from '@/i18n/locales/en.json'
import IndustrySettings from '@/components/industry/IndustrySettings.vue'
import { apiRequest, ValidationError } from '@/services/api'

vi.mock(import('@/services/api'), async importOriginal => ({
  ...(await importOriginal()),
  apiRequest: vi.fn(),
}))

enableAutoUnmount(afterEach)

const SETTINGS_URL = '/industry/settings'
const INPUT = '[data-testid="settings-safety-margin"]'
const ERROR = '[data-testid="settings-safety-margin-error"]'

let storedPercent = 5
let savedBodies: unknown[] = []
let refuseSave = false

function serveSettings(): void {
  vi.mocked(apiRequest).mockImplementation(async (url: string, options?: RequestInit) => {
    if (url !== SETTINGS_URL) return {}
    if (options?.method !== 'PATCH') return { maxJobDurationDays: 2, rawMaterialSafetyMarginPercent: storedPercent }
    if (refuseSave) {
      throw new ValidationError({ '@type': 'ConstraintViolationList', status: 422, violations: [], description: '', detail: '' })
    }
    const body = JSON.parse(String(options.body))
    savedBodies.push(body)
    storedPercent = body.rawMaterialSafetyMarginPercent
    return { maxJobDurationDays: 2, rawMaterialSafetyMarginPercent: storedPercent }
  })
}

async function mountSettings(): Promise<VueWrapper> {
  setActivePinia(createPinia())
  const wrapper = mount(IndustrySettings, {
    global: {
      plugins: [createI18n({ legacy: false, locale: 'en', messages: { en } })],
      stubs: { BlacklistConfig: true, StructureConfig: true, SkillsConfig: true, FeesConfig: true },
    },
  })
  await flushPromises()
  return wrapper
}

function shownValue(wrapper: VueWrapper): string {
  return (wrapper.get(INPUT).element as HTMLInputElement).value
}

beforeEach(() => {
  storedPercent = 5
  savedBodies = []
  refuseSave = false
  vi.mocked(apiRequest).mockReset()
  serveSettings()
})

describe('IndustrySettings raw material safety margin', () => {
  it('shows the stored account margin', async () => {
    expect(shownValue(await mountSettings())).toBe('5')
  })

  it('saves the typed margin bounded to 50 %', async () => {
    const wrapper = await mountSettings()

    await wrapper.get(INPUT).setValue('80')
    await flushPromises()

    expect(savedBodies).toEqual([{ rawMaterialSafetyMarginPercent: 50 }])
    expect(shownValue(wrapper)).toBe('50')
  })

  it('saves 0 when the field is emptied', async () => {
    const wrapper = await mountSettings()

    await wrapper.get(INPUT).setValue('')
    await flushPromises()

    expect(savedBodies).toEqual([{ rawMaterialSafetyMarginPercent: 0 }])
  })

  it('says the save failed and shows the stored margin back', async () => {
    refuseSave = true
    const wrapper = await mountSettings()

    await wrapper.get(INPUT).setValue('12')
    await flushPromises()

    expect(wrapper.get(ERROR).text()).toBe('The safety margin could not be saved.')
    expect(shownValue(wrapper)).toBe('5')
  })
})
