import { enableAutoUnmount, flushPromises, mount, type VueWrapper } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { defineComponent, h } from 'vue'
import { createI18n } from 'vue-i18n'
import en from '@/i18n/locales/en.json'
import fr from '@/i18n/locales/fr.json'
import ContributionTable from '@/components/group-industry/ContributionTable.vue'
import PendingRequestsTable from '@/components/group-industry/PendingRequestsTable.vue'
import ProjectCourier from '@/components/group-industry/ProjectCourier.vue'
import { useProjectJobActions } from '@/components/group-industry/useProjectJobActions'
import { useToast } from '@/composables/useToast'
import { apiRequest } from '@/services/api'
import { useGroupDistributionStore } from '@/stores/group-industry/distribution'
import { useGroupProjectStore } from '@/stores/group-industry/project'
import type { BomItem, GroupContribution, GroupMember, JobMatch } from '@/stores/group-industry/types'
import { LINKED_IN_TRANSIT, readyCourier } from '../../courierFixtures'
import { present } from '../../present'

vi.mock(import('@/services/api'), async importOriginal => ({
  ...(await importOriginal()),
  apiRequest: vi.fn(),
}))

const PROJECT_ID = 'project-1584'
const LINE_ID = 'line-1584'
const COURIER_PATH = `/industry/projects/${PROJECT_ID}/courier`
const COURIER_LINK_PATH = `/industry/projects/${PROJECT_ID}/courier-contract`
const UNDO_LABEL = 'Undo'

const PENDING_MEMBER: GroupMember = {
  id: 'member-1584',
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

const PENDING_CONTRIBUTION: GroupContribution = {
  id: 'contribution-1584',
  memberCharacterName: 'Aria Solberg',
  memberId: 'member-aria',
  bomItemId: LINE_ID,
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

const JOB_MATCH = {
  id: 'match-1584',
  bomLineId: LINE_ID,
  esiJobId: 9_001,
  runs: 3,
} as JobMatch

const LINE_WITH_JOB = { id: LINE_ID, typeName: 'Ferox', jobMatches: [JOB_MATCH] } as BomItem

function i18nPlugin() {
  return createI18n({ legacy: false, locale: 'en', messages: { en, fr } })
}

function shownToasts() {
  return useToast().toasts.value
}

function openedConfirmation(wrapper: VueWrapper) {
  return present(wrapper.findAllComponents({ name: 'ConfirmModal' }).find(modal => modal.props('show')), 'opened confirmation')
}

function confirmationShown(wrapper: VueWrapper): boolean {
  return wrapper.findAllComponents({ name: 'ConfirmModal' }).some(modal => modal.props('show'))
}

function textOf(confirmation: ReturnType<typeof openedConfirmation>): string {
  return `${confirmation.props('title')} ${confirmation.props('subtitle') ?? ''} ${confirmation.props('message') ?? ''}`
}

function buttonLabelled(wrapper: VueWrapper, label: string) {
  return present(wrapper.findAll('button').find(button => button.text() === label), `button ${label}`)
}

function mountPendingRequests(): VueWrapper {
  useGroupDistributionStore().members = [PENDING_MEMBER]
  return mount(PendingRequestsTable, { global: { plugins: [i18nPlugin()] }, props: { projectId: PROJECT_ID, isAdmin: true } })
}

async function mountContributionTable(): Promise<VueWrapper> {
  vi.mocked(apiRequest).mockResolvedValueOnce([PENDING_CONTRIBUTION])
  const wrapper = mount(ContributionTable, { global: { plugins: [i18nPlugin()] }, props: { projectId: PROJECT_ID, isAdmin: true } })
  await flushPromises()
  return wrapper
}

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

async function mountLinkedCourier(): Promise<VueWrapper> {
  const linked = readyCourier(PROJECT_ID, { contract: LINKED_IN_TRANSIT })
  const unlinked = readyCourier(PROJECT_ID)
  let reads = 0
  vi.mocked(apiRequest).mockImplementation(async (path: string) => {
    if (path === COURIER_PATH) {
      reads += 1
      return reads === 1 ? linked : unlinked
    }
    return undefined
  })
  const wrapper = mount(ProjectCourier, { props: { projectId: PROJECT_ID }, global: { plugins: [i18nPlugin()] } })
  await flushPromises()
  return wrapper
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

describe('refusing a join request', () => {
  it('names the pilot and sends nothing until the refusal is confirmed', async () => {
    const wrapper = mountPendingRequests()
    vi.mocked(apiRequest).mockResolvedValue(undefined)

    await buttonLabelled(wrapper, en.groupIndustry.members.rejectRequest).trigger('click')

    expect(textOf(openedConfirmation(wrapper))).toContain('Ilse Varga')
    expect(apiRequest).not.toHaveBeenCalled()

    openedConfirmation(wrapper).vm.$emit('confirm')
    await flushPromises()

    expect(apiRequest).toHaveBeenCalledTimes(1)
    expect(confirmationShown(wrapper)).toBe(false)
  })

  it('keeps the request when the confirmation is cancelled', async () => {
    const wrapper = mountPendingRequests()

    await buttonLabelled(wrapper, en.groupIndustry.members.rejectRequest).trigger('click')
    openedConfirmation(wrapper).vm.$emit('cancel')
    await flushPromises()

    expect(confirmationShown(wrapper)).toBe(false)
    expect(apiRequest).not.toHaveBeenCalled()
    expect(shownToasts()).toEqual([])
  })
})

describe('refusing a contribution', () => {
  it('names the pilot and the item and sends nothing until the refusal is confirmed', async () => {
    const wrapper = await mountContributionTable()
    vi.mocked(apiRequest).mockClear()
    vi.mocked(apiRequest).mockResolvedValueOnce({ ...PENDING_CONTRIBUTION, status: 'rejected' })

    await buttonLabelled(wrapper, en.groupIndustry.contributions.table.reject).trigger('click')

    const text = textOf(openedConfirmation(wrapper))
    expect(text).toContain('Aria Solberg')
    expect(text).toContain('Tritanium')
    expect(apiRequest).not.toHaveBeenCalled()

    openedConfirmation(wrapper).vm.$emit('confirm')
    await flushPromises()

    expect(apiRequest).toHaveBeenCalledWith(
      `/industry/projects/${PROJECT_ID}/contributions/${PENDING_CONTRIBUTION.id}`,
      { method: 'PATCH', body: JSON.stringify({ status: 'rejected' }) },
    )
    expect(confirmationShown(wrapper)).toBe(false)
  })

  it('keeps the contribution pending when the confirmation is cancelled', async () => {
    const wrapper = await mountContributionTable()
    vi.mocked(apiRequest).mockClear()

    await buttonLabelled(wrapper, en.groupIndustry.contributions.table.reject).trigger('click')
    openedConfirmation(wrapper).vm.$emit('cancel')
    await flushPromises()

    expect(confirmationShown(wrapper)).toBe(false)
    expect(apiRequest).not.toHaveBeenCalled()
  })
})

describe('unlinking a job', () => {
  it('offers an undo on the success toast that links the same job to the same line again', async () => {
    const actions = mountJobActions()
    const projectStore = useGroupProjectStore()
    projectStore.bomItems = [LINE_WITH_JOB]
    vi.spyOn(projectStore, 'unlinkJob').mockResolvedValue(undefined)
    const link = vi.spyOn(projectStore, 'linkJob').mockResolvedValue(undefined)

    await actions.unlinkJob(PROJECT_ID, JOB_MATCH.id)

    const toast = present(shownToasts()[0], 'unlink toast')
    expect({ message: toast.message, type: toast.type, action: toast.action?.label }).toEqual({ message: 'Job unlinked', type: 'success', action: UNDO_LABEL })

    await toast.action?.run()

    expect(link).toHaveBeenCalledWith(PROJECT_ID, LINE_ID, 9_001, 3)
    expect(shownToasts().map(({ message, type }) => ({ message, type }))).toContainEqual({ message: 'Job linked', type: 'success' })
  })

  it('shows the failure as an error toast when the undo is refused', async () => {
    const actions = mountJobActions()
    const projectStore = useGroupProjectStore()
    projectStore.bomItems = [LINE_WITH_JOB]
    vi.spyOn(projectStore, 'unlinkJob').mockResolvedValue(undefined)
    vi.spyOn(projectStore, 'linkJob').mockRejectedValue(new Error('The job is already linked elsewhere'))

    await actions.unlinkJob(PROJECT_ID, JOB_MATCH.id)
    await shownToasts()[0].action?.run()

    expect(shownToasts().map(({ message, type }) => ({ message, type }))).toContainEqual({ message: 'The job is already linked elsewhere', type: 'error' })
  })

  it('offers no undo when the unlinked match is not in the loaded lines', async () => {
    const actions = mountJobActions()
    const projectStore = useGroupProjectStore()
    projectStore.bomItems = []
    vi.spyOn(projectStore, 'unlinkJob').mockResolvedValue(undefined)

    await actions.unlinkJob(PROJECT_ID, 'match-unknown')

    expect(shownToasts().map(toast => ({ message: toast.message, action: toast.action }))).toEqual([{ message: 'Job unlinked', action: undefined }])
  })

  it('offers no undo when the unlinking fails', async () => {
    const actions = mountJobActions()
    const projectStore = useGroupProjectStore()
    projectStore.bomItems = [LINE_WITH_JOB]
    vi.spyOn(projectStore, 'unlinkJob').mockRejectedValue(new Error('The match is already gone'))

    await actions.unlinkJob(PROJECT_ID, JOB_MATCH.id)

    expect(shownToasts().map(toast => ({ message: toast.message, type: toast.type, action: toast.action }))).toEqual([
      { message: 'The match is already gone', type: 'error', action: undefined },
    ])
  })
})

describe('unlinking the courier contract', () => {
  it('unlinks at once without a modal and offers an undo that links the same contract again', async () => {
    const wrapper = await mountLinkedCourier()

    await wrapper.get('[data-testid="courier-unlink"]').trigger('click')
    await flushPromises()

    expect(confirmationShown(wrapper)).toBe(false)
    expect(apiRequest).toHaveBeenCalledWith(COURIER_LINK_PATH, { method: 'DELETE' })
    const toast = present(shownToasts()[0], 'unlink toast')
    expect({ message: toast.message, type: toast.type, action: toast.action?.label }).toEqual({ message: 'Courier contract unlinked', type: 'success', action: UNDO_LABEL })

    await toast.action?.run()
    await flushPromises()

    expect(apiRequest).toHaveBeenCalledWith(COURIER_LINK_PATH, { method: 'POST', body: JSON.stringify({ contractId: LINKED_IN_TRANSIT.contractId }) })
    expect(shownToasts().map(({ message, type }) => ({ message, type }))).toContainEqual({ message: 'Courier contract linked', type: 'success' })
  })

  it('shows the failure as an error toast and offers no undo when the unlinking is refused', async () => {
    const wrapper = await mountLinkedCourier()
    vi.mocked(apiRequest).mockImplementation(async (path: string, options?: RequestInit) => {
      if (path === COURIER_LINK_PATH && options?.method === 'DELETE') throw new Error('The contract is locked')
      return readyCourier(PROJECT_ID, { contract: LINKED_IN_TRANSIT })
    })

    await wrapper.get('[data-testid="courier-unlink"]').trigger('click')
    await flushPromises()

    expect(shownToasts().map(toast => ({ message: toast.message, type: toast.type, action: toast.action }))).toEqual([
      { message: 'The contract is locked', type: 'error', action: undefined },
    ])
  })
})
