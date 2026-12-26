import { flushPromises, mount, type VueWrapper } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { createI18n } from 'vue-i18n'
import en from '@/i18n/locales/en.json'
import fr from '@/i18n/locales/fr.json'
import UnclaimedStockNotice from '@/components/group-industry/UnclaimedStockNotice.vue'
import { apiRequest } from '@/services/api'
import { useGroupProjectStore } from '@/stores/group-industry/project'
import type { BomItem, GroupMemberRole, GroupProject, UnclaimedStockLine } from '@/stores/group-industry/types'
import { present } from '../../present'

vi.mock(import('@/services/api'), async importOriginal => ({
  ...(await importOriginal()),
  apiRequest: vi.fn(),
}))

const PROJECT_ID = 'project-1771'
const ASSIGN_ALL = '[data-testid="unclaimed-stock-assign-all"]'
const DONATE_ALL = '[data-testid="unclaimed-stock-donate-all"]'
const PARTICIPANT = '[data-testid="allocate-all-participant"]'
const SUBMIT = '[data-testid="allocate-all-submit"]'
const ERROR = '[data-testid="allocate-all-error"]'
const SKIPPED = '[data-testid="unclaimed-stock-line-skipped"]'
const MEMBERS_ENDPOINT = `/industry/projects/${PROJECT_ID}/members`
const ALLOCATION_ENDPOINT = `/industry/projects/${PROJECT_ID}/unclaimed-stock/allocations`
const MEMBERS = [
  { id: 'participant-brann', characterName: 'Brann Holt', status: 'accepted', role: 'member' },
  { id: 'participant-dorn', characterName: 'Dorn Achar', status: 'pending', role: 'member' },
]
const LINES: UnclaimedStockLine[] = [
  { bomLineId: 'line-tritanium', typeId: 34, typeName: 'Tritanium', quantity: 50 },
  { bomLineId: 'line-pyerite', typeId: 35, typeName: 'Pyerite', quantity: 12 },
]

function bomLine(id: string, launchPrice: number | null): BomItem {
  return { id, launchPrice } as unknown as BomItem
}

function mountNoticeAs(role: GroupMemberRole | null, locale: 'en' | 'fr' = 'en'): VueWrapper {
  const projectStore = useGroupProjectStore()
  projectStore.currentProject = role === null
    ? null
    : { id: PROJECT_ID, name: 'Ishtar batch', status: 'in_progress', myRole: role, items: [] } as unknown as GroupProject
  projectStore.bomItems = [bomLine('line-tritanium', 5), bomLine('line-pyerite', null)]
  const i18n = createI18n({ legacy: false, locale, messages: { en, fr } })
  return mount(UnclaimedStockNotice, { props: { lines: LINES }, global: { plugins: [i18n] } })
}

function postedBody(): Record<string, unknown> {
  const posts = vi.mocked(apiRequest).mock.calls.filter(([endpoint, options]) => endpoint === ALLOCATION_ENDPOINT && options?.method === 'POST')
  expect(posts).toHaveLength(1)
  return JSON.parse(String(present(posts[0])[1]?.body))
}

async function click(wrapper: VueWrapper, selector: string): Promise<void> {
  await wrapper.find(selector).trigger('click')
  await flushPromises()
}

beforeEach(() => {
  setActivePinia(createPinia())
  vi.mocked(apiRequest).mockReset()
  vi.mocked(apiRequest).mockImplementation(((endpoint: string) =>
    Promise.resolve(endpoint === MEMBERS_ENDPOINT ? MEMBERS : [])) as typeof apiRequest)
})

describe('allocating all the unclaimed stock from the notice', () => {
  it('offers the owner to assign all or donate all', () => {
    const wrapper = mountNoticeAs('owner')

    expect([wrapper.find(ASSIGN_ALL).exists(), wrapper.find(DONATE_ALL).exists()]).toEqual([true, true])
  })

  it.each<GroupMemberRole | null>(['admin', 'member', null])('shows no bulk action to %s', (role) => {
    const wrapper = mountNoticeAs(role)

    expect([wrapper.find(ASSIGN_ALL).exists(), wrapper.find(DONATE_ALL).exists()]).toEqual([false, false])
  })

  it('donates everything in one request and reloads the distribution and the lines', async () => {
    const wrapper = mountNoticeAs('owner')

    await click(wrapper, DONATE_ALL)
    await click(wrapper, SUBMIT)

    expect(postedBody()).toEqual({ mode: 'donate' })
    const endpoints = vi.mocked(apiRequest).mock.calls.map(([endpoint]) => endpoint)
    expect(endpoints).toContain(`/industry/projects/${PROJECT_ID}/distribution`)
    expect(endpoints).toContain(`/industry/projects/${PROJECT_ID}/bom`)
  })

  it('assigns everything to the chosen accepted participant only', async () => {
    const wrapper = mountNoticeAs('owner')

    await click(wrapper, ASSIGN_ALL)
    const options = wrapper.findAll(`${PARTICIPANT} option`).map(option => option.text())
    expect(options.some(label => label.includes('Brann Holt'))).toBe(true)
    expect(options.some(label => label.includes('Dorn Achar'))).toBe(false)
    expect(wrapper.find<HTMLButtonElement>(SUBMIT).element.disabled).toBe(true)

    await wrapper.find(PARTICIPANT).setValue('participant-brann')
    await click(wrapper, SUBMIT)

    expect(postedBody()).toEqual({ mode: 'assign', participantId: 'participant-brann' })
  })

  it('shows the lines without a launch price as skipped by the assignment, never valued', () => {
    const wrapper = mountNoticeAs('owner')

    const skipped = wrapper.findAll(SKIPPED)
    expect(skipped).toHaveLength(1)
    expect(skipped[0]?.element.closest('li')?.textContent).toContain('Pyerite')
  })

  it('shows the error and reloads nothing when the allocation is refused', async () => {
    vi.mocked(apiRequest).mockImplementation(((endpoint: string) =>
      endpoint === ALLOCATION_ENDPOINT
        ? Promise.reject(new Error('The quantity exceeds the unclaimed stock of the line (10).'))
        : Promise.resolve(endpoint === MEMBERS_ENDPOINT ? MEMBERS : [])) as typeof apiRequest)
    const wrapper = mountNoticeAs('owner')

    await click(wrapper, DONATE_ALL)
    await click(wrapper, SUBMIT)

    expect(wrapper.find(ERROR).exists()).toBe(true)
    const endpoints = vi.mocked(apiRequest).mock.calls.map(([endpoint]) => endpoint)
    expect(endpoints).not.toContain(`/industry/projects/${PROJECT_ID}/distribution`)
  })

  it('words the actions in French too', () => {
    const wrapper = mountNoticeAs('owner', 'fr')

    expect(wrapper.get(DONATE_ALL).text()).toBe(fr.groupIndustry.distribution.allocateAll.donateAll)
    expect(wrapper.get(ASSIGN_ALL).text()).toBe(fr.groupIndustry.distribution.allocateAll.assignAll)
  })
})
