import { enableAutoUnmount, flushPromises, type VueWrapper } from '@vue/test-utils'
import { apiRequest } from '@/services/api'
import type { BomItem, GroupMemberRole } from '@/stores/group-industry/types'
import { present } from '../../present'
import { callsTo, mountProductionJobRows } from '../../productionJobRows'
import { BOM_LINE_DEFAULTS, JOB_MATCH_DEFAULTS } from '../../bomLineDefaults'

vi.mock(import('@/services/api'), async importOriginal => ({
  ...(await importOriginal()),
  apiRequest: vi.fn(),
}))

const PROJECT_ID = 'project-ishtar-batch'
const BOM_URL = `/industry/projects/${PROJECT_ID}/bom`
const AVAILABLE_JOBS_URL = `/industry/projects/${PROJECT_ID}/available-jobs`
const ISHTAR_LINE_ID = 'job-ishtar'
const LINK_JOB_URL = `/industry/projects/${PROJECT_ID}/bom/${ISHTAR_LINE_ID}/link-job`
const UNLINK_ARIA_URL = `/industry/projects/${PROJECT_ID}/job-matches/match-aria`
const OPEN_LINK_SCREEN = '[data-testid="link-job-open"]'
const AVAILABLE_JOB = '[data-testid="available-job"]'
const AVAILABLE_JOB_LINKED = '[data-testid="available-job-linked"]'
const AVAILABLE_JOB_LINK = '[data-testid="available-job-link"]'
const JOB_MATCH = '[data-testid="job-match"]'
const JOB_MATCH_UNLINK = '[data-testid="job-match-unlink"]'
const JOB_LINK_ERROR = '[data-testid="job-link-error"]'
const UNLINK_REFUSED = 'Job match belongs to a delivered job'

const ISHTAR_JOB: BomItem = {
  ...BOM_LINE_DEFAULTS,
  id: ISHTAR_LINE_ID,
  typeId: 12005,
  typeName: 'Ishtar',
  requiredQuantity: 10,
  fulfilledQuantity: 0,
  remainingQuantity: 10,
  fulfillmentPercent: 0,
  estimatedPrice: null,
  estimatedTotal: null,
  isJob: true,
  jobGroup: 'final',
  activityType: 'manufacturing',
  parentTypeId: null,
  meLevel: 10,
  teLevel: 20,
  runs: 10,
  isFulfilled: false,
  matchedRuns: 5,
  purchases: [],
  purchasedQuantity: 0,
  reservations: [],
  pendingContributions: [],
  reservedQuantity: 0,
  freeQuantity: 0,
  jobMatches: [
    {
      ...JOB_MATCH_DEFAULTS,
      id: 'match-aria',
      bomLineId: ISHTAR_LINE_ID,
      esiJobId: 480012,
      cost: 1_250_000,
      status: 'active',
      endDate: '2026-11-07T10:00:00+00:00',
      runs: 3,
      characterName: 'Aria Solberg',
      matchedAt: '2026-11-06T08:00:00+00:00',
      facilityId: 60003760,
      facilityName: 'Jita IV - Moon 4',
      manual: false,
    },
    {
      ...JOB_MATCH_DEFAULTS,
      id: 'match-brann',
      bomLineId: ISHTAR_LINE_ID,
      esiJobId: 480013,
      cost: 830_000,
      status: 'delivered',
      endDate: '2026-11-05T22:00:00+00:00',
      runs: 2,
      characterName: 'Brann Holt',
      matchedAt: '2026-11-06T08:00:00+00:00',
      facilityId: null,
      facilityName: null,
      manual: true,
    },
  ],
}

const AVAILABLE_JOBS = [
  {
    esiJobId: 9001,
    blueprintTypeId: 12006,
    productTypeId: 12005,
    productTypeName: 'Ishtar',
    runs: 4,
    cost: 910_000,
    status: 'active',
    startDate: '2026-11-06T06:00:00+00:00',
    endDate: '2026-11-07T06:00:00+00:00',
    characterName: 'Cyra Lune',
    linkedToBomLineId: null,
    linkedToBomLineName: null,
    matchId: null,
    linkedRuns: 0,
    remainingRuns: 4,
    linkableBomLineIds: [ISHTAR_LINE_ID],
    linkedToAnotherProject: false,
  },
  {
    esiJobId: 9002,
    blueprintTypeId: 12007,
    productTypeId: 12005,
    productTypeName: 'Ishtar',
    runs: 6,
    cost: 1_340_000,
    status: 'delivered',
    startDate: '2026-11-04T06:00:00+00:00',
    endDate: '2026-11-05T06:00:00+00:00',
    characterName: 'Dax Orlan',
    linkedToBomLineId: 'job-vexor',
    linkedToBomLineName: 'Vexor',
    matchId: 'match-dax',
    linkedRuns: 6,
    remainingRuns: 0,
    linkableBomLineIds: [ISHTAR_LINE_ID],
    linkedToAnotherProject: false,
  },
]

function mountRows(myRole: GroupMemberRole): Promise<VueWrapper> {
  return mountProductionJobRows({ lines: [ISHTAR_JOB], projectId: PROJECT_ID, role: myRole, answers: { [AVAILABLE_JOBS_URL]: AVAILABLE_JOBS } })
}

function rowOf(wrapper: VueWrapper, selector: string, text: string) {
  const row = wrapper.findAll(selector).find(candidate => candidate.text().includes(text))
  expect(row, `${selector} containing ${text}`).toBeDefined()
  return present(row)
}

enableAutoUnmount(afterEach)

beforeEach(() => {
  vi.mocked(apiRequest).mockReset()
})

describe('Production job row manual job link', () => {
  it('lists the available jobs of the project, flags the one already linked and links job 9001 to the line', async () => {
    const wrapper = await mountRows('owner')

    await wrapper.get(OPEN_LINK_SCREEN).trigger('click')
    await flushPromises()

    expect(callsTo(AVAILABLE_JOBS_URL)).toBe(1)
    expect(wrapper.findAll(AVAILABLE_JOB)).toHaveLength(2)
    expect(rowOf(wrapper, AVAILABLE_JOB, 'Cyra Lune').find(AVAILABLE_JOB_LINKED).exists()).toBe(false)
    expect(rowOf(wrapper, AVAILABLE_JOB, 'Dax Orlan').get(AVAILABLE_JOB_LINKED).text()).toContain('Vexor')

    await rowOf(wrapper, AVAILABLE_JOB, 'Cyra Lune').get(AVAILABLE_JOB_LINK).trigger('click')
    await flushPromises()

    expect(apiRequest).toHaveBeenCalledWith(LINK_JOB_URL, { method: 'POST', body: JSON.stringify({ esiJobId: 9001 }) })
    expect(callsTo(BOM_URL)).toBe(1)
  })

  it('unlinks a job from the line then reloads the BOM, and shows the message of a refused unlink', async () => {
    const wrapper = await mountRows('owner')

    await rowOf(wrapper, JOB_MATCH, 'Aria Solberg').get(JOB_MATCH_UNLINK).trigger('click')
    await flushPromises()

    expect(apiRequest).toHaveBeenCalledWith(UNLINK_ARIA_URL, { method: 'DELETE' })
    expect(callsTo(BOM_URL)).toBe(1)
    expect(wrapper.find(JOB_LINK_ERROR).exists()).toBe(false)

    vi.mocked(apiRequest).mockRejectedValue(new Error(UNLINK_REFUSED))
    await rowOf(wrapper, JOB_MATCH, 'Aria Solberg').get(JOB_MATCH_UNLINK).trigger('click')
    await flushPromises()

    expect(wrapper.get(JOB_LINK_ERROR).text()).toBe(UNLINK_REFUSED)
    expect(wrapper.get(JOB_LINK_ERROR).attributes('role')).toBe('alert')
    expect(callsTo(BOM_URL)).toBe(1)
  })

  it('offers the link action to every participant, the unlink action to the owner only, and keeps the linked jobs visible to everyone', async () => {
    const actionsOf = async (myRole: GroupMemberRole) => {
      const wrapper = await mountRows(myRole)
      return { link: wrapper.findAll(OPEN_LINK_SCREEN).length, unlink: wrapper.findAll(JOB_MATCH_UNLINK).length, linkedJobs: wrapper.findAll(JOB_MATCH).length }
    }

    expect({ owner: await actionsOf('owner'), admin: await actionsOf('admin'), member: await actionsOf('member') }).toEqual({
      owner: { link: 1, unlink: 2, linkedJobs: 2 },
      admin: { link: 1, unlink: 0, linkedJobs: 2 },
      member: { link: 1, unlink: 0, linkedJobs: 2 },
    })
  })
})
