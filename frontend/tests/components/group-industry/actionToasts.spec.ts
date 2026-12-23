import { enableAutoUnmount, flushPromises, mount, type VueWrapper } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { defineComponent, h } from 'vue'
import { createI18n } from 'vue-i18n'
import en from '@/i18n/locales/en.json'
import ContributionTable from '@/components/group-industry/ContributionTable.vue'
import PendingRequestsTable from '@/components/group-industry/PendingRequestsTable.vue'
import { useProjectJobActions } from '@/components/group-industry/useProjectJobActions'
import { useToast } from '@/composables/useToast'
import { apiRequest } from '@/services/api'
import { useGroupDistributionStore } from '@/stores/group-industry/distribution'
import { useGroupProjectStore } from '@/stores/group-industry/project'
import type { BomItem, GroupContribution, GroupMember } from '@/stores/group-industry/types'
import { present } from '../../present'

vi.mock(import('@/services/api'), async importOriginal => ({
  ...(await importOriginal()),
  apiRequest: vi.fn(),
}))

const PROJECT_ID = 'project-1560'

const PENDING_CONTRIBUTION: GroupContribution = {
  id: 'contribution-1560',
  memberCharacterName: 'Aria Solberg',
  memberId: 'member-aria',
  bomItemId: 'bom-line',
  bomItemTypeName: 'Tritanium',
  type: 'material',
  quantity: 100,
  estimatedValue: 500,
  status: 'pending',
  isAutoDetected: false,
  isVerified: false,
  valuedAtJitaPrice: false,
  reopenable: false,
  duplicatesDerived: false,
  reviewedByCharacterName: null,
  reviewedAt: null,
  note: null,
  createdAt: '2026-12-23T09:00:00+00:00',
  reviewableByViewer: true,
}

const PENDING_MEMBER: GroupMember = {
  id: 'member-1560',
  characterName: 'Ilse Varga',
  characterId: 2_119_000_217,
  corporationId: 98_000_217,
  corporationName: 'Varga Haulage',
  role: 'member',
  status: 'pending',
  totalContributionValue: 0,
  contributionCount: 0,
  joinedAt: '2026-12-21T09:30:00+00:00',
}

function i18nPlugin() {
  return createI18n({ legacy: false, locale: 'en', messages: { en } })
}

function shownToasts() {
  return useToast().toasts.value.map(({ message, type }) => ({ message, type }))
}

function buttonLabelled(wrapper: VueWrapper, label: string) {
  return present(wrapper.findAll('button').find(button => button.text() === label), `button ${label}`)
}

function openedConfirmation(wrapper: VueWrapper) {
  return present(wrapper.findAllComponents({ name: 'ConfirmModal' }).find(modal => modal.props('show')), 'opened confirmation')
}

async function mountContributionTable(): Promise<VueWrapper> {
  vi.mocked(apiRequest).mockResolvedValueOnce([PENDING_CONTRIBUTION])
  const wrapper = mount(ContributionTable, { global: { plugins: [i18nPlugin()] }, props: { projectId: PROJECT_ID, isAdmin: true } })
  await flushPromises()
  return wrapper
}

function mountPendingRequests(): VueWrapper {
  useGroupDistributionStore().members = [PENDING_MEMBER]
  return mount(PendingRequestsTable, { global: { plugins: [i18nPlugin()] }, props: { projectId: PROJECT_ID, isAdmin: true } })
}

enableAutoUnmount(afterEach)

beforeEach(() => {
  setActivePinia(createPinia())
  vi.mocked(apiRequest).mockReset()
  useToast().toasts.value = []
})

afterEach(() => {
  useToast().toasts.value = []
})

describe('group project contribution toasts', () => {
  it('confirms an approval with a success toast', async () => {
    const wrapper = await mountContributionTable()
    vi.mocked(apiRequest).mockResolvedValueOnce({ ...PENDING_CONTRIBUTION, status: 'approved' })

    await buttonLabelled(wrapper, en.groupIndustry.contributions.table.approve).trigger('click')
    await flushPromises()

    expect(shownToasts()).toEqual([{ message: 'Contribution approved', type: 'success' }])
  })

  it('confirms a refusal with a success toast', async () => {
    const wrapper = await mountContributionTable()
    vi.mocked(apiRequest).mockResolvedValueOnce({ ...PENDING_CONTRIBUTION, status: 'rejected' })

    await buttonLabelled(wrapper, en.groupIndustry.contributions.table.reject).trigger('click')
    openedConfirmation(wrapper).vm.$emit('confirm')
    await flushPromises()

    expect(shownToasts()).toEqual([{ message: 'Contribution rejected', type: 'success' }])
  })

  it('shows one summary toast after approve all', async () => {
    const wrapper = await mountContributionTable()
    vi.mocked(apiRequest).mockResolvedValueOnce({ ...PENDING_CONTRIBUTION, status: 'approved' })

    await present(wrapper.findAll('button').find(button => button.text().startsWith('Approve all'))).trigger('click')
    await flushPromises()

    expect(shownToasts()).toEqual([{ message: 'Contributions approved', type: 'success' }])
  })

  it('shows the failure as an error toast and no success toast when the approval fails', async () => {
    const wrapper = await mountContributionTable()
    vi.mocked(apiRequest).mockRejectedValueOnce(new Error('The wallet is not synced yet'))

    await buttonLabelled(wrapper, en.groupIndustry.contributions.table.approve).trigger('click')
    await flushPromises()

    expect(shownToasts()).toEqual([{ message: 'The wallet is not synced yet', type: 'error' }])
  })
})

describe('group project membership toasts', () => {
  it('confirms an accepted request with a success toast', async () => {
    const wrapper = mountPendingRequests()
    vi.mocked(apiRequest).mockResolvedValueOnce({ ...PENDING_MEMBER, status: 'accepted' })

    await buttonLabelled(wrapper, en.groupIndustry.members.acceptRequest).trigger('click')
    await flushPromises()

    expect(shownToasts()).toEqual([{ message: 'Member accepted', type: 'success' }])
  })

  it('confirms a rejected request with a success toast', async () => {
    const wrapper = mountPendingRequests()
    vi.mocked(apiRequest).mockResolvedValueOnce(undefined)

    await buttonLabelled(wrapper, en.groupIndustry.members.rejectRequest).trigger('click')
    openedConfirmation(wrapper).vm.$emit('confirm')
    await flushPromises()

    expect(shownToasts()).toEqual([{ message: 'Request rejected', type: 'success' }])
  })

  it('shows the failure as an error toast when accepting a request fails', async () => {
    const wrapper = mountPendingRequests()
    vi.mocked(apiRequest).mockRejectedValueOnce(new Error('The project is full'))

    await buttonLabelled(wrapper, en.groupIndustry.members.acceptRequest).trigger('click')
    await flushPromises()

    expect(shownToasts()).toEqual([{ message: 'The project is full', type: 'error' }])
  })
})

const BOM_LINE = { id: 'line-1560', typeName: 'Ferox' } as BomItem

function mountJobActions() {
  let actions!: ReturnType<typeof useProjectJobActions>
  mount(defineComponent({
    setup() {
      actions = useProjectJobActions()
      return () => h('div')
    },
  }), { global: { plugins: [i18nPlugin()] } })
  return actions
}

async function openedLinkScreen() {
  const actions = mountJobActions()
  vi.spyOn(useGroupProjectStore(), 'fetchAvailableJobs').mockResolvedValue([])
  await actions.openLinkScreen(PROJECT_ID, BOM_LINE)
  return actions
}

describe('group project job linking toasts', () => {
  it('confirms a linked job with a success toast', async () => {
    const actions = await openedLinkScreen()
    vi.spyOn(useGroupProjectStore(), 'linkJob').mockResolvedValue(undefined)

    await actions.linkJob(PROJECT_ID, 9_001)

    expect(shownToasts()).toEqual([{ message: 'Job linked', type: 'success' }])
  })

  it('confirms an unlinked job with a success toast', async () => {
    const actions = mountJobActions()
    vi.spyOn(useGroupProjectStore(), 'unlinkJob').mockResolvedValue(undefined)

    await actions.unlinkJob(PROJECT_ID, 'match-1')

    expect(shownToasts()).toEqual([{ message: 'Job unlinked', type: 'success' }])
  })

  it('shows an error toast carrying the failure message when linking fails', async () => {
    const actions = await openedLinkScreen()
    vi.spyOn(useGroupProjectStore(), 'linkJob').mockRejectedValue(new Error('ESI refused the job'))

    await actions.linkJob(PROJECT_ID, 9_001)

    expect(shownToasts()).toEqual([{ message: 'ESI refused the job', type: 'error' }])
  })

  it('shows an error toast carrying the failure message when unlinking fails', async () => {
    const actions = mountJobActions()
    vi.spyOn(useGroupProjectStore(), 'unlinkJob').mockRejectedValue(new Error('The match is already gone'))

    await actions.unlinkJob(PROJECT_ID, 'match-1')

    expect(shownToasts()).toEqual([{ message: 'The match is already gone', type: 'error' }])
  })
})
