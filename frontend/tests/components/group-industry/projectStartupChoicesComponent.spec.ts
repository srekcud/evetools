import { enableAutoUnmount, flushPromises, mount, RouterLinkStub, type VueWrapper } from '@vue/test-utils'
import { createI18n } from 'vue-i18n'
import ProjectStartupChoices from '@/components/group-industry/ProjectStartupChoices.vue'
import en from '@/i18n/locales/en.json'
import fr from '@/i18n/locales/fr.json'
import { apiRequest } from '@/services/api'
import type { ProjectWorkStations, SourcingDecisions } from '@/stores/group-industry/types'
import {
  COMPONENT_ROW,
  componentsType,
  projectWorkStations,
  REACTION_ALTERNATIVE_ID,
  REACTION_RECOMMENDED_ID,
  REACTION_ROW,
  reactionType,
  requestsOf,
  SETUP_PARTS,
  setupPlanReads,
  sourcingDecisions,
} from '../../projectSetupFixtures'

vi.mock(import('@/services/api'), async importOriginal => ({
  ...(await importOriginal()),
  apiRequest: vi.fn(),
}))

const PROJECT_ID = 'project-nyx-batch'
const PLAN_READS_PATH = `/industry/projects/${PROJECT_ID}/plan-reads?parts=${SETUP_PARTS}`

const OFF_RECOMMENDED_STATIONS = projectWorkStations([
  reactionType({ chosenStructureId: REACTION_ALTERNATIVE_ID, storedRecommendedStructureId: REACTION_RECOMMENDED_ID }),
  componentsType(),
])

const OFF_RECOMMENDED_SOURCING = sourcingDecisions(1000, [{ ...COMPONENT_ROW, chosen: 'jita', recommended: 'build' }, REACTION_ROW])

function answer(workStations: ProjectWorkStations | Error, decisions: SourcingDecisions | Error = OFF_RECOMMENDED_SOURCING): void {
  vi.mocked(apiRequest).mockImplementation((async (path: string) => {
    if (path !== PLAN_READS_PATH) throw new Error(`Unexpected read of ${path}`)
    return setupPlanReads({
      workStations: workStations instanceof Error ? null : workStations,
      sourcingDecisions: decisions instanceof Error ? null : decisions,
      errors: {
        ...(workStations instanceof Error ? { workStations: workStations.message } : {}),
        ...(decisions instanceof Error ? { sourcingDecisions: decisions.message } : {}),
      },
    })
  }) as never)
}

async function mountChoices(props: { status?: string; canEdit?: boolean } = {}): Promise<VueWrapper> {
  const wrapper = mount(ProjectStartupChoices, {
    props: { projectId: PROJECT_ID, status: props.status ?? 'in_progress', canEdit: props.canEdit ?? true },
    global: {
      plugins: [createI18n({ legacy: false, locale: 'en', messages: { en, fr } })],
      stubs: { RouterLink: RouterLinkStub },
    },
  })
  await flushPromises()
  return wrapper
}

function textOf(wrapper: VueWrapper, testId: string): string | null {
  const element = wrapper.find(`[data-testid="${testId}"]`)
  return element.exists() ? element.text() : null
}

enableAutoUnmount(afterEach)

beforeEach(() => {
  vi.mocked(apiRequest).mockReset()
})

describe('ProjectStartupChoices', () => {
  it('reads the stations and the sourcing decisions of the project in one request', async () => {
    answer(OFF_RECOMMENDED_STATIONS)

    await mountChoices()

    expect(requestsOf(vi.mocked(apiRequest)).map(request => request.path)).toEqual([PLAN_READS_PATH])
  })

  it('shows each station choice, the recommended one and the gap next to a choice that differs only', async () => {
    answer(OFF_RECOMMENDED_STATIONS)

    const wrapper = await mountChoices()

    expect({
      reactionStation: textOf(wrapper, 'startup-station-reaction'),
      reactionRecommended: textOf(wrapper, 'startup-station-recommended-reaction'),
      reactionGap: textOf(wrapper, 'startup-station-gap-reaction')?.includes('200'),
      componentsStation: textOf(wrapper, 'startup-station-components'),
      componentsRecommended: textOf(wrapper, 'startup-station-recommended-components'),
    }).toEqual({
      reactionStation: expect.stringContaining('Athanor Kaimon'),
      reactionRecommended: expect.stringContaining('Tatara Isanamo Reactions'),
      reactionGap: true,
      componentsStation: expect.stringContaining('Raitaru Jita Yard'),
      componentsRecommended: null,
    })
  })

  it('summarises the buy or build choices with the number off the recommended and their gap', async () => {
    answer(OFF_RECOMMENDED_STATIONS)

    const wrapper = await mountChoices()

    expect({
      offRecommended: textOf(wrapper, 'startup-sourcing-off')?.includes('1'),
      gap: textOf(wrapper, 'startup-sourcing-off')?.includes('300'),
      allOnRecommended: textOf(wrapper, 'startup-sourcing-on-recommended'),
    }).toEqual({ offRecommended: true, gap: true, allOnRecommended: null })
  })

  it('says every buy or build choice follows the recommended when none differs', async () => {
    answer(OFF_RECOMMENDED_STATIONS, sourcingDecisions(1000, [COMPONENT_ROW, REACTION_ROW]))

    const wrapper = await mountChoices()

    expect({ off: textOf(wrapper, 'startup-sourcing-off'), onRecommended: textOf(wrapper, 'startup-sourcing-on-recommended') !== null }).toEqual({
      off: null,
      onRecommended: true,
    })
  })

  it('links Edit stations to the stations only setup while nothing is locked', async () => {
    answer(OFF_RECOMMENDED_STATIONS)

    const wrapper = await mountChoices()

    expect(wrapper.findComponent(RouterLinkStub).props('to')).toEqual({
      name: 'industry-project-setup',
      params: { id: PROJECT_ID },
      query: { edit: 'stations' },
    })
  })

  it('hides Edit stations once a type of work is locked, for a reader who cannot edit, and when the plan has no station', async () => {
    const locked = projectWorkStations([reactionType({ locked: true, lockReason: 'job_launched' }), componentsType()])
    answer(locked)
    const lockedWrapper = await mountChoices()
    answer(OFF_RECOMMENDED_STATIONS)
    const readerWrapper = await mountChoices({ canEdit: false })
    answer(projectWorkStations([]))
    const emptyWrapper = await mountChoices()

    expect([lockedWrapper, readerWrapper, emptyWrapper].map(wrapper => wrapper.findComponent(RouterLinkStub).exists())).toEqual([false, false, false])
  })

  it('shows the error of a failed read and no invented station line', async () => {
    answer(new Error('The plan of the project cannot be computed'))

    const wrapper = await mountChoices()

    expect({
      error: textOf(wrapper, 'startup-choices-error'),
      stationLines: wrapper.findAll('[data-testid^="startup-station-"]').length,
      edit: wrapper.findComponent(RouterLinkStub).exists(),
    }).toEqual({ error: expect.stringContaining('The plan of the project cannot be computed'), stationLines: 0, edit: false })
  })

  it('keeps the station lines when only the sourcing part is in error', async () => {
    answer(OFF_RECOMMENDED_STATIONS, new Error('No reaction for the alloy'))

    const wrapper = await mountChoices()

    expect({
      sourcingError: textOf(wrapper, 'startup-sourcing-error'),
      stationsError: textOf(wrapper, 'startup-choices-error'),
      reactionStation: textOf(wrapper, 'startup-station-reaction'),
    }).toEqual({
      sourcingError: expect.stringContaining('No reaction for the alloy'),
      stationsError: null,
      reactionStation: expect.stringContaining('Athanor Kaimon'),
    })
  })

  it('shows the failure of the whole read on both parts', async () => {
    vi.mocked(apiRequest).mockRejectedValue(new Error('Server error'))

    const wrapper = await mountChoices()

    expect({
      stationsError: textOf(wrapper, 'startup-choices-error'),
      sourcingError: textOf(wrapper, 'startup-sourcing-error'),
    }).toEqual({
      stationsError: expect.stringContaining('Server error'),
      sourcingError: expect.stringContaining('Server error'),
    })
  })

  it('ignores a read answering after a more recent one', async () => {
    const pending: Array<(answer: unknown) => void> = []
    vi.mocked(apiRequest).mockImplementation((() => new Promise(resolve => pending.push(resolve))) as never)
    const wrapper = await mountChoices({ status: 'draft' })
    await wrapper.setProps({ status: 'in_progress' })
    expect(pending).toHaveLength(2)

    pending[1](setupPlanReads({ workStations: OFF_RECOMMENDED_STATIONS, sourcingDecisions: OFF_RECOMMENDED_SOURCING }))
    await flushPromises()
    pending[0](setupPlanReads({ errors: { workStations: 'Outdated refusal' } }))
    await flushPromises()

    expect({
      reactionStation: textOf(wrapper, 'startup-station-reaction'),
      stationsError: textOf(wrapper, 'startup-choices-error'),
    }).toEqual({ reactionStation: expect.stringContaining('Athanor Kaimon'), stationsError: null })
  })
})
