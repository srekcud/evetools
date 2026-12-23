import { enableAutoUnmount, flushPromises, mount, type VueWrapper } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { reactive } from 'vue'
import { createI18n } from 'vue-i18n'
import en from '@/i18n/locales/en.json'
import LineRentalModal from '@/components/group-industry/LineRentalModal.vue'
import GroupIndustryList from '@/views/GroupIndustry/GroupIndustryList.vue'
import { apiRequest } from '@/services/api'

const route = reactive<{ params: Record<string, string>; query: Record<string, string> }>({ params: {}, query: {} })

vi.mock(import('vue-router'), async importOriginal => ({
  ...(await importOriginal()),
  useRoute: (() => route) as never,
  useRouter: (() => ({ push: vi.fn(), replace: vi.fn() })) as never,
}))

vi.mock(import('@/services/api'), async importOriginal => ({
  ...(await importOriginal()),
  apiRequest: vi.fn(),
}))

const LINE_RENTAL_LABEL = 'Line rental'

function mountList(): VueWrapper {
  return mount(GroupIndustryList, {
    global: {
      plugins: [createI18n({ legacy: false, locale: 'en', messages: { en } })],
      stubs: {
        MainLayout: { template: '<div><slot /></div>' },
        IndustryModuleTabs: true,
        teleport: true,
        LoadingSpinner: true,
        ProjectSummaryBand: true,
        LineRentalModal: true,
        AvailableProjectCard: true,
        ProjectsOverviewTable: true,
      },
    },
  })
}

function lineRentalButton(wrapper: VueWrapper) {
  return wrapper.findAll('button').find(candidate => candidate.text() === LINE_RENTAL_LABEL)
}

enableAutoUnmount(afterEach)

beforeEach(() => {
  setActivePinia(createPinia())
  route.query = {}
  vi.mocked(apiRequest).mockReset()
  vi.mocked(apiRequest).mockResolvedValue([])
})

describe('GroupIndustryList line rental entry', () => {
  it('names the line rental rates with a text button instead of a bare gear icon', async () => {
    const wrapper = mountList()
    await flushPromises()

    expect(lineRentalButton(wrapper)).toBeDefined()
    expect(wrapper.find(`button[aria-label="${en.groupIndustry.modals.lineRental.title}"]`).exists()).toBe(false)
  })

  it('opens the line rental rates when the button is clicked', async () => {
    const wrapper = mountList()
    await flushPromises()
    expect(wrapper.findComponent(LineRentalModal).props('show')).toBe(false)

    await lineRentalButton(wrapper)?.trigger('click')

    expect(wrapper.findComponent(LineRentalModal).props('show')).toBe(true)
  })
})
