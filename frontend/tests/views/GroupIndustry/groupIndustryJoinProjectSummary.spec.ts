import { enableAutoUnmount, flushPromises, mount, type VueWrapper } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { reactive } from 'vue'
import { createI18n } from 'vue-i18n'
import en from '@/i18n/locales/en.json'
import fr from '@/i18n/locales/fr.json'
import IndustryModuleTabs from '@/components/industry-module/IndustryModuleTabs.vue'
import GroupIndustryJoin from '@/views/GroupIndustry/GroupIndustryJoin.vue'
import { ApiError, apiRequest } from '@/services/api'
import type { GroupProject } from '@/stores/group-industry/types'
import { messageOf, type TestLocale } from '../../localeTexts'

const SHORT_LINK_CODE = 'K7Q2MX'
const NOT_FOUND_STATUS = 404

const route = reactive<{ params: Record<string, string> }>({ params: { code: SHORT_LINK_CODE } })

vi.mock(import('vue-router'), async importOriginal => ({
  ...(await importOriginal()),
  useRoute: (() => route) as never,
  useRouter: (() => ({ push: vi.fn(), replace: vi.fn() })) as never,
}))

vi.mock(import('@/services/api'), async importOriginal => ({
  ...(await importOriginal()),
  apiRequest: vi.fn(),
}))

const PENDING_PROJECT = {
  id: 'project-219',
  name: 'Ishtar batch',
  shortLinkCode: SHORT_LINK_CODE,
  ownerCharacterName: 'Brann Holt',
  myStatus: 'pending',
  items: [
    { typeId: 12005, typeName: 'Ishtar', runs: 4 },
    { typeId: 12011, typeName: 'Hecate', runs: 2 },
  ],
} as unknown as GroupProject

const UNNAMED_PENDING_PROJECT = { ...PENDING_PROJECT, name: null } as GroupProject

async function mountJoin(answer: GroupProject | Error, locale: TestLocale = 'en'): Promise<VueWrapper> {
  if (answer instanceof Error) vi.mocked(apiRequest).mockRejectedValue(answer)
  else vi.mocked(apiRequest).mockResolvedValue(answer as never)
  const wrapper = mount(GroupIndustryJoin, {
    global: {
      plugins: [createI18n({ legacy: false, locale, messages: { en, fr } })],
      stubs: {
        MainLayout: { template: '<div><slot /></div>' },
        LoadingSpinner: true,
        IndustryModuleTabs: true,
        'router-link': { template: '<a><slot /></a>' },
      },
    },
  })
  await flushPromises()
  return wrapper
}

beforeEach(() => {
  setActivePinia(createPinia())
  vi.mocked(apiRequest).mockReset()
  route.params = { code: SHORT_LINK_CODE }
})

enableAutoUnmount(afterEach)

describe('GroupIndustryJoin once the request is pending', () => {
  it('names the project, its owner and its products', async () => {
    const wrapper = await mountJoin(PENDING_PROJECT)

    const summary = wrapper.get('[data-testid="join-project-summary"]').text()

    expect(summary).toContain('Ishtar batch')
    expect(summary).toContain('Brann Holt')
    expect(summary).toContain('Ishtar')
    expect(summary).toContain('Hecate')
  })

  it('labels an unnamed project by its products', async () => {
    const wrapper = await mountJoin(UNNAMED_PENDING_PROJECT)

    expect(wrapper.get('[data-testid="join-project-summary"]').text()).toContain('4x Ishtar +1')
  })

  it.each(['en', 'fr'] as const)('labels the owner and the products in %s', async locale => {
    const wrapper = await mountJoin(PENDING_PROJECT, locale)

    const summary = wrapper.get('[data-testid="join-project-summary"]').text()

    expect(summary).toContain(messageOf(locale, 'groupIndustry.join.ownerLabel'))
    expect(summary).toContain(messageOf(locale, 'groupIndustry.join.productsLabel'))
  })

  it('shows the tabs of the Industry module on its projects page', async () => {
    const wrapper = await mountJoin(PENDING_PROJECT)

    expect(wrapper.findComponent(IndustryModuleTabs).props('active')).toBe('projects')
  })
})

describe('GroupIndustryJoin once the join is refused', () => {
  it('shows the tabs of the Industry module and no project summary', async () => {
    const wrapper = await mountJoin(new ApiError('Project not found', NOT_FOUND_STATUS))

    expect(wrapper.findComponent(IndustryModuleTabs).props('active')).toBe('projects')
    expect(wrapper.find('[data-testid="join-project-summary"]').exists()).toBe(false)
  })
})
