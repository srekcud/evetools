import { enableAutoUnmount, flushPromises, mount, type VueWrapper } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { defineComponent, h } from 'vue'
import { createI18n } from 'vue-i18n'
import en from '@/i18n/locales/en.json'
import ContributionTable from '@/components/group-industry/ContributionTable.vue'
import PendingRequestsTable from '@/components/group-industry/PendingRequestsTable.vue'
import { useProjectJobActions } from '@/components/group-industry/useProjectJobActions'
import { useToast } from '@/composables/useToast'
import { useAnnouncer } from '@/composables/useAnnouncer'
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
  walletBackedQuantity: null,
  estimatedValueSource: null,
  valueSource: null,
  awaitingQuantity: 0,
  switchableToJitaPrice: false,
  editableByViewer: false,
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

function outcome() {
  const { politeMessage, assertiveMessage } = useAnnouncer()
  return { toasts: useToast().toasts.value.length, polite: politeMessage.value, assertive: assertiveMessage.value }
}

function buttonLabelled(wrapper: VueWrapper, label: string) {
  return present(wrapper.findAll('button').find(button => button.text() === label), `button ${label}`)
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
  useAnnouncer().politeMessage.value = ''
  useAnnouncer().assertiveMessage.value = ''
})

afterEach(() => {
  useToast().toasts.value = []
})

describe('group project contribution announcements', () => {
  it('confirms an approval with a screen reader announcement and no toast', async () => {
    const wrapper = await mountContributionTable()
    vi.mocked(apiRequest).mockResolvedValueOnce({ ...PENDING_CONTRIBUTION, status: 'approved' })

    await buttonLabelled(wrapper, en.groupIndustry.contributions.table.approve).trigger('click')
    await flushPromises()

    expect(outcome()).toEqual({ toasts: 0, polite: 'Contribution approved', assertive: '' })
  })

  it('confirms a refusal with a screen reader announcement and no toast', async () => {
    const wrapper = await mountContributionTable()
    vi.mocked(apiRequest).mockResolvedValueOnce({ ...PENDING_CONTRIBUTION, status: 'rejected' })

    await buttonLabelled(wrapper, en.groupIndustry.contributions.table.reject).trigger('click')
    await flushPromises()

    expect(outcome()).toEqual({ toasts: 0, polite: 'Contribution rejected', assertive: '' })
  })

  it('announces one summary after approve all', async () => {
    const wrapper = await mountContributionTable()
    vi.mocked(apiRequest).mockResolvedValueOnce({ ...PENDING_CONTRIBUTION, status: 'approved' })

    await present(wrapper.findAll('button').find(button => button.text().startsWith('Approve all'))).trigger('click')
    await flushPromises()

    expect(outcome()).toEqual({ toasts: 0, polite: 'Contributions approved', assertive: '' })
  })

  it('announces the failure assertively and shows no toast when the approval fails', async () => {
    const wrapper = await mountContributionTable()
    vi.mocked(apiRequest).mockRejectedValueOnce(new Error('The wallet is not synced yet'))

    await buttonLabelled(wrapper, en.groupIndustry.contributions.table.approve).trigger('click')
    await flushPromises()

    expect(outcome()).toEqual({ toasts: 0, polite: '', assertive: 'The wallet is not synced yet' })
  })
})

describe('group project membership announcements', () => {
  it('confirms an accepted request with a screen reader announcement and no toast', async () => {
    const wrapper = mountPendingRequests()
    vi.mocked(apiRequest).mockResolvedValueOnce({ ...PENDING_MEMBER, status: 'accepted' })

    await buttonLabelled(wrapper, en.groupIndustry.members.acceptRequest).trigger('click')
    await flushPromises()

    expect(outcome()).toEqual({ toasts: 0, polite: 'Member accepted', assertive: '' })
  })

  it('confirms a rejected request with a screen reader announcement and no toast', async () => {
    const wrapper = mountPendingRequests()
    vi.mocked(apiRequest).mockResolvedValueOnce(undefined)

    await buttonLabelled(wrapper, en.groupIndustry.members.rejectRequest).trigger('click')
    await flushPromises()

    expect(outcome()).toEqual({ toasts: 0, polite: 'Request rejected', assertive: '' })
  })

  it('announces the failure assertively when accepting a request fails', async () => {
    const wrapper = mountPendingRequests()
    vi.mocked(apiRequest).mockRejectedValueOnce(new Error('The project is full'))

    await buttonLabelled(wrapper, en.groupIndustry.members.acceptRequest).trigger('click')
    await flushPromises()

    expect(outcome()).toEqual({ toasts: 0, polite: '', assertive: 'The project is full' })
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

describe('group project job linking announcements', () => {
  it('confirms a linked job with a screen reader announcement and no toast', async () => {
    const actions = await openedLinkScreen()
    vi.spyOn(useGroupProjectStore(), 'linkJob').mockResolvedValue(undefined)

    await actions.linkJob(PROJECT_ID, 9_001)

    expect(outcome()).toEqual({ toasts: 0, polite: 'Job linked', assertive: '' })
  })

  it('confirms an unlinked job with a screen reader announcement and no toast', async () => {
    const actions = mountJobActions()
    vi.spyOn(useGroupProjectStore(), 'unlinkJob').mockResolvedValue(undefined)

    await actions.unlinkJob(PROJECT_ID, 'match-1')

    expect(outcome()).toEqual({ toasts: 0, polite: 'Job unlinked', assertive: '' })
  })

  it('announces the failure message assertively when linking fails', async () => {
    const actions = await openedLinkScreen()
    vi.spyOn(useGroupProjectStore(), 'linkJob').mockRejectedValue(new Error('ESI refused the job'))

    await actions.linkJob(PROJECT_ID, 9_001)

    expect(outcome()).toEqual({ toasts: 0, polite: '', assertive: 'ESI refused the job' })
  })

  it('announces the failure message assertively when unlinking fails', async () => {
    const actions = mountJobActions()
    vi.spyOn(useGroupProjectStore(), 'unlinkJob').mockRejectedValue(new Error('The match is already gone'))

    await actions.unlinkJob(PROJECT_ID, 'match-1')

    expect(outcome()).toEqual({ toasts: 0, polite: '', assertive: 'The match is already gone' })
  })
})
