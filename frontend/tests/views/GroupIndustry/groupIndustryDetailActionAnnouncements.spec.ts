import { enableAutoUnmount, flushPromises, mount, type VueWrapper } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { reactive } from 'vue'
import { createI18n } from 'vue-i18n'
import en from '@/i18n/locales/en.json'
import GroupIndustryDetail from '@/views/GroupIndustry/GroupIndustryDetail.vue'
import { useToast } from '@/composables/useToast'
import { useAnnouncer } from '@/composables/useAnnouncer'
import { apiRequest } from '@/services/api'
import { useGroupProjectStore } from '@/stores/group-industry/project'
import type { GroupProject } from '@/stores/group-industry/types'
import { present } from '../../present'

const route = reactive<{ params: Record<string, string>; query: Record<string, string> }>({ params: { id: 'project-ferox-toasts' }, query: {} })
const routerPush = vi.fn()

vi.mock(import('vue-router'), async importOriginal => ({
  ...(await importOriginal()),
  useRoute: (() => route) as never,
  useRouter: (() => ({ push: routerPush, replace: vi.fn() })) as never,
}))

vi.mock(import('@/services/api'), async importOriginal => ({
  ...(await importOriginal()),
  apiRequest: vi.fn(),
}))

const PROJECT_ID = 'project-ferox-toasts'

const FEROX_BATCH: GroupProject = {
  id: PROJECT_ID,
  name: 'Ferox batch',
  status: 'draft',
  shortLinkCode: 'ferox318',
  containerNames: [],
  ownerCharacterName: 'Brann Holt',
  ownerCorporationId: 98_000_003,
  membersCount: 1,
  contributionsCount: 0,
  items: [{ typeId: 16_227, typeName: 'Ferox', meLevel: 6, teLevel: 12, runs: 8 }],
  totalBomValue: 215_000_000,
  fulfillmentPercent: 0,
  approvedContributionValue: 0,
  brokerFeePercent: 3.1,
  salesTaxPercent: 3.6,
  lineRentalRatesOverride: null,
  blacklistGroupIds: [],
  blacklistTypeIds: [],
  createdAt: '2026-12-20T09:15:00+00:00',
  myRole: 'owner',
  myStatus: 'accepted',
  private: true,
  notes: null,
  acceptsOutsideFavoriteSystem: false,
  excludesInvention: false,
  minimumOutsideSaving: 5,
  maxJobDurationDays: null,
  rawMaterialSafetyMarginPercent: null,
  effectiveRawMaterialSafetyMarginPercent: null,
  fixedRuns: false,
  sellStructureId: null,
  sellStructureName: null,
  planStatus: 'ready',
  planError: null,
  personalUse: false,
  solo: false,
  workStations: {},
  producerCharacterIds: null,
  pendingContributionCount: null,
}

async function mountDetail(): Promise<VueWrapper> {
  const projectStore = useGroupProjectStore()
  vi.spyOn(projectStore, 'fetchProjectDetail').mockResolvedValue(undefined as never)
  vi.spyOn(projectStore, 'fetchBom').mockResolvedValue(undefined as never)
  vi.spyOn(projectStore, 'fetchCockpit').mockResolvedValue(undefined as never)
  projectStore.currentProject = FEROX_BATCH
  const wrapper = mount(GroupIndustryDetail, {
    global: {
      plugins: [createI18n({ legacy: false, locale: 'en', messages: { en } })],
      stubs: {
        MainLayout: { template: '<div><slot /></div>' },
        IndustryModuleTabs: true,
        teleport: true,
        BomTable: true,
        ContainerBanner: true,
        ProjectCourier: true,
        ContributeModal: true,
        ContributionTable: true,
        FinancialSummary: true,
        DistributionTable: true,
        MemberTable: true,
        PendingRequestsTable: true,
        ShareLinkCard: true,
        LoadingSpinner: true,
      },
    },
  })
  await flushPromises()
  return wrapper
}

function buttonLabelled(wrapper: VueWrapper, label: string) {
  return present(wrapper.findAll('button').find(button => button.text() === label), `button ${label}`)
}

function outcome() {
  const { politeMessage, assertiveMessage } = useAnnouncer()
  return { toasts: useToast().toasts.value.length, polite: politeMessage.value, assertive: assertiveMessage.value }
}

async function confirmDeletion(wrapper: VueWrapper): Promise<void> {
  await wrapper.get(`button[aria-label="${en.groupIndustry.detail.delete}"]`).trigger('click')
  await flushPromises()
  await buttonLabelled(wrapper, en.common.actions.delete).trigger('click')
  await flushPromises()
}

enableAutoUnmount(afterEach)

beforeEach(() => {
  setActivePinia(createPinia())
  routerPush.mockReset()
  vi.mocked(apiRequest).mockReset()
  vi.mocked(apiRequest).mockImplementation(async () => ({}))
  useToast().toasts.value = []
  useAnnouncer().politeMessage.value = ''
  useAnnouncer().assertiveMessage.value = ''
})

afterEach(() => {
  useToast().toasts.value = []
})

describe('group project detail action announcements', () => {
  it('confirms a saved edit with a screen reader announcement and no toast', async () => {
    const wrapper = await mountDetail()
    await wrapper.get(`button[aria-label="${en.groupIndustry.detail.edit}"]`).trigger('click')
    await flushPromises()

    await buttonLabelled(wrapper, en.common.actions.save).trigger('click')
    await flushPromises()

    expect(outcome()).toEqual({ toasts: 0, polite: 'Project saved', assertive: '' })
  })

  it('announces the failure assertively and shows no toast when the edit fails', async () => {
    const wrapper = await mountDetail()
    await wrapper.get(`button[aria-label="${en.groupIndustry.detail.edit}"]`).trigger('click')
    await flushPromises()
    vi.mocked(apiRequest).mockRejectedValueOnce(new Error('The name is already taken'))

    await buttonLabelled(wrapper, en.common.actions.save).trigger('click')
    await flushPromises()

    expect(outcome()).toEqual({ toasts: 0, polite: '', assertive: 'The name is already taken' })
  })

  it('confirms a deletion with a screen reader announcement, no toast, and goes back to the project list', async () => {
    const wrapper = await mountDetail()

    await confirmDeletion(wrapper)

    expect({ announced: outcome(), navigated: routerPush.mock.calls.length }).toEqual({
      announced: { toasts: 0, polite: 'Project deleted', assertive: '' },
      navigated: 1,
    })
  })

  it('announces the failure assertively and stays on the page when the deletion fails', async () => {
    const wrapper = await mountDetail()
    vi.mocked(apiRequest).mockImplementation(async (_endpoint, options) => {
      if (options?.method === 'DELETE') throw new Error('Only an empty project can be deleted')
      return {}
    })

    await confirmDeletion(wrapper)

    expect({ announced: outcome(), navigated: routerPush.mock.calls.length }).toEqual({
      announced: { toasts: 0, polite: '', assertive: 'Only an empty project can be deleted' },
      navigated: 0,
    })
  })
})
