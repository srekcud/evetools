import { enableAutoUnmount, flushPromises, mount, type VueWrapper } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { createI18n } from 'vue-i18n'
import en from '@/i18n/locales/en.json'
import Industry from '@/views/Industry.vue'
import { useAdminStore } from '@/stores/admin'

vi.mock(import('vue-router'), async importOriginal => ({
  ...(await importOriginal()),
  useRoute: vi.fn(() => ({ query: {} })) as never,
  useRouter: vi.fn(() => ({ replace: vi.fn(), push: vi.fn() })) as never,
}))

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
  IndustrySlotsSection: {
    emits: ['open-config'],
    template: '<button type="button" data-testid="open-skills-config" @click="$emit(\'open-config\', \'skills\')">skills</button>',
  },
  ProfitMarginTab: true,
  BatchScanTab: true,
  BuyVsBuildTab: true,
  PivotAdvisorTab: true,
}

async function mountIndustry(): Promise<VueWrapper> {
  const i18n = createI18n({ legacy: false, locale: 'en', messages: { en } })
  const wrapper = mount(Industry, {
    props: { page: 'production' },
    global: { plugins: [i18n], stubs: stubbedChildren },
    attachTo: document.body,
  })
  await flushPromises()
  return wrapper
}

function openConfigButton(wrapper: VueWrapper) {
  return wrapper.get('[data-testid="open-skills-config"]')
}

function configDialog(wrapper: VueWrapper) {
  return wrapper.find('[role="dialog"]')
}

enableAutoUnmount(afterEach)

beforeEach(() => {
  setActivePinia(createPinia())
  vi.spyOn(useAdminStore(), 'checkAccess').mockResolvedValue(false)
})

afterEach(() => {
  document.body.style.overflow = ''
})

describe('Industry configuration drawer', () => {
  it('opens as a modal drawer labelled by the configuration title', async () => {
    const wrapper = await mountIndustry()
    expect(configDialog(wrapper).exists()).toBe(false)

    await openConfigButton(wrapper).trigger('click')

    const dialog = configDialog(wrapper)
    expect(dialog.exists()).toBe(true)
    expect(dialog.attributes('aria-modal')).toBe('true')
    const heading = wrapper.get(`#${dialog.attributes('aria-labelledby')}`)
    expect(heading.text()).toBe(en.industry.tabs.config)
    expect(dialog.classes()).toContain('border-l')
    expect(dialog.classes()).toContain('right-0')
  })

  it('moves the focus into the drawer and locks the page scroll', async () => {
    const wrapper = await mountIndustry()

    await openConfigButton(wrapper).trigger('click')
    await flushPromises()

    const dialog = configDialog(wrapper).element
    expect(dialog.contains(document.activeElement)).toBe(true)
    expect(document.body.style.overflow).toBe('hidden')
  })

  it('closes on Escape wherever the focus is, and gives the focus back to the button that opened it', async () => {
    const wrapper = await mountIndustry()
    const opener = openConfigButton(wrapper)
    ;(opener.element as HTMLElement).focus()
    await opener.trigger('click')
    await flushPromises()

    document.body.dispatchEvent(new KeyboardEvent('keydown', { key: 'Escape', bubbles: true, cancelable: true }))
    await flushPromises()

    expect(configDialog(wrapper).exists()).toBe(false)
    expect(document.activeElement).toBe(opener.element)
  })

  it('closes from its single labelled close button', async () => {
    const wrapper = await mountIndustry()
    await openConfigButton(wrapper).trigger('click')

    const closeButtons = configDialog(wrapper).findAll(`button[aria-label="${en.common.actions.close}"]`)
    expect(closeButtons).toHaveLength(1)
    await closeButtons[0].trigger('click')

    expect(configDialog(wrapper).exists()).toBe(false)
  })

  it('slides in from the right with the original sticky header', async () => {
    const wrapper = await mountIndustry()
    await openConfigButton(wrapper).trigger('click')

    const dialog = configDialog(wrapper)
    expect(dialog.classes()).toContain('drawer-panel')
    const heading = wrapper.get(`#${dialog.attributes('aria-labelledby')}`)
    expect(heading.element.tagName).toBe('H3')
    expect(heading.classes()).toEqual(expect.arrayContaining(['text-lg', 'font-semibold', 'text-white']))
    expect(heading.element.parentElement?.className.split(' ')).toEqual(expect.arrayContaining(['sticky', 'top-0', 'bg-slate-900', 'border-b']))
  })
})
