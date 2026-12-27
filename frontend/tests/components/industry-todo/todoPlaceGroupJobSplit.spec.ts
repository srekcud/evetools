import { enableAutoUnmount, flushPromises, mount, RouterLinkStub, type VueWrapper } from '@vue/test-utils'
import { createI18n } from 'vue-i18n'
import TodoPlaceGroup from '@/components/industry-todo/TodoPlaceGroup.vue'
import en from '@/i18n/locales/en.json'
import fr from '@/i18n/locales/fr.json'
import type { PlacedAction, PlacedActionJob } from '@/stores/group-industry/types'
import type { PlaceGroup } from '@/utils/todoPlaces'
import { AZBEL_PLACE, placedAction } from '../../todoPlaceFixtures'

enableAutoUnmount(afterEach)

const SPREAD_JOBS: PlacedActionJob[] = [
  { characterName: 'Bravo', runs: 68, count: 3 },
  { characterName: 'Bravo', runs: 67, count: 7 },
  { characterName: 'Alpha', runs: 67, count: 10 },
  { characterName: null, runs: 100, count: 1 },
]

const FERMIONIC_JOBS: PlacedActionJob[] = [
  { characterName: 'Charlie', runs: 41, count: 2 },
  { characterName: 'Delta', runs: 39, count: 5 },
]

const LONG_PILOT_NAME = 'Maximilian Aurelius Vandermeer-Kashuken'

function launchOf(jobs: PlacedActionJob[], quantity: number, id = 'l1', typeId = 16670, typeName = 'Crystallite Alloy'): PlacedAction {
  return placedAction({ id, code: 'launch_job', place: AZBEL_PLACE, typeId, typeName, quantity, jobs })
}

function placeGroupOf(actions: PlacedAction[]): PlaceGroup {
  return { key: 'station:1', place: AZBEL_PLACE, here: null, actions }
}

function groupOf(jobs: PlacedActionJob[], quantity = 3018): PlaceGroup {
  return placeGroupOf([launchOf(jobs, quantity)])
}

function twoReactions(): PlaceGroup {
  return placeGroupOf([launchOf(SPREAD_JOBS, 3018), launchOf(FERMIONIC_JOBS, 277, 'l2', 16678, 'Fermionic Condensates')])
}

function splitToggles(wrapper: VueWrapper) {
  return wrapper.findAll('[data-testid="todo-job-split-toggle"]')
}

async function unfoldSplit(wrapper: VueWrapper, index = 0): Promise<void> {
  const toggle = splitToggles(wrapper)[index]
  expect(toggle, 'split toggle').toBeDefined()
  await toggle.trigger('click')
}

function splitTables(wrapper: VueWrapper) {
  return wrapper.findAll('[data-testid="todo-job-split"]')
}

function mountGroup(group: PlaceGroup, projectScoped = false, locale: 'en' | 'fr' = 'en'): VueWrapper {
  return mount(TodoPlaceGroup, {
    props: { group, projectScoped },
    global: {
      plugins: [createI18n({ legacy: false, locale, messages: { en, fr } })],
      stubs: { RouterLink: RouterLinkStub },
    },
  })
}

describe('TodoPlaceGroup job split grid', () => {
  it('draws one grid row per character with its jobs and runs per job', () => {
    const rows = mountGroup(groupOf(SPREAD_JOBS)).findAll('[data-testid="todo-job-split-row"]')

    expect(rows).toHaveLength(3)
    expect(rows[0].text()).toContain('Bravo')
    expect(rows[0].text()).toContain('3 × 68 + 7 × 67')
    expect(rows[1].text()).toContain('Alpha')
    expect(rows[1].text()).toContain('10 × 67')
  })

  it('shows the jobs without a character under a neutral label', () => {
    const rows = mountGroup(groupOf(SPREAD_JOBS)).findAll('[data-testid="todo-job-split-row"]')

    expect(rows[2].text()).toContain('Any pilot')
    expect(rows[2].text()).toContain('1 × 100')
  })

  it('words the neutral label in French', () => {
    const rows = mountGroup(groupOf(SPREAD_JOBS), false, 'fr').findAll('[data-testid="todo-job-split-row"]')

    expect(rows[2].text()).toContain('Pilote au choix')
  })

  it('no longer writes the split on the detail line of the action', () => {
    const detail = mountGroup(groupOf(SPREAD_JOBS)).get('[data-testid="todo-action"]').text()

    expect(detail).toContain('3,018 runs to launch')
    expect(detail).not.toContain('runs per job')
    expect(detail).not.toContain('Bravo')
  })

  it('keeps the grid out of the row, which is a link or a button', () => {
    const wrapper = mountGroup(groupOf(SPREAD_JOBS))

    expect(wrapper.get('[data-testid="todo-action"]').find('[data-testid="todo-job-split"]').exists()).toBe(false)
    expect(wrapper.find('[data-testid="todo-job-split"]').exists()).toBe(true)
  })

  it('draws the grid under a row that is a button when the group is scoped to a project', async () => {
    const wrapper = mountGroup(groupOf(SPREAD_JOBS), true)

    await unfoldSplit(wrapper)

    expect(wrapper.get('[data-testid="todo-action"]').element.tagName).toBe('BUTTON')
    expect(wrapper.findAll('[data-testid="todo-job-split-row"]')).toHaveLength(3)
  })

  it('copies what to type for the character of the row', async () => {
    const writeText = vi.fn().mockResolvedValue(undefined)
    vi.stubGlobal('navigator', { clipboard: { writeText } })
    const wrapper = mountGroup(groupOf(SPREAD_JOBS))

    await wrapper.findAll('[data-testid="todo-job-split-copy"]')[0].trigger('click')
    await flushPromises()

    expect(writeText).toHaveBeenCalledWith('3 × 68\n7 × 67')
    expect(wrapper.get('[data-testid="todo-job-split-feedback"]').text()).toBe('Copied')
    vi.unstubAllGlobals()
  })

  it('tells the player when the copy fails', async () => {
    vi.stubGlobal('navigator', { clipboard: { writeText: vi.fn().mockRejectedValue(new Error('denied')) } })
    const wrapper = mountGroup(groupOf(SPREAD_JOBS))

    await wrapper.findAll('[data-testid="todo-job-split-copy"]')[1].trigger('click')
    await flushPromises()

    expect(wrapper.find('[data-testid="todo-job-split-feedback"]').exists()).toBe(false)
    expect(wrapper.find('[data-testid="todo-job-split-error"]').exists()).toBe(true)
    vi.unstubAllGlobals()
  })

  it('draws no grid when the launch is one job', () => {
    const wrapper = mountGroup(groupOf([{ characterName: 'Alpha', runs: 5, count: 1 }], 5))

    expect(wrapper.find('[data-testid="todo-job-split"]').exists()).toBe(false)
  })

  it('draws no grid for an action that is not a launch', () => {
    const buy = placedAction({ id: 'b1', code: 'source_material', place: AZBEL_PLACE, typeId: 34, typeName: 'Tritanium', quantity: 100, jobs: SPREAD_JOBS })

    const wrapper = mountGroup({ key: 'station:1', place: AZBEL_PLACE, here: null, actions: [buy] })

    expect(wrapper.find('[data-testid="todo-job-split"]').exists()).toBe(false)
  })
})

describe('TodoPlaceGroup job split folded on a project page', () => {
  it('shows only a folded toggle counting every split row, the neutral one included', () => {
    const wrapper = mountGroup(groupOf(SPREAD_JOBS), true)

    const toggle = wrapper.get('[data-testid="todo-job-split-toggle"]')
    expect(toggle.text()).toContain('▸')
    expect(toggle.text()).toContain('Split across 3 pilots')
    expect(toggle.attributes('aria-expanded')).toBe('false')
    expect(splitTables(wrapper)).toHaveLength(0)
  })

  it('words the split toggle in French', () => {
    const wrapper = mountGroup(groupOf(SPREAD_JOBS), true, 'fr')

    expect(wrapper.get('[data-testid="todo-job-split-toggle"]').text()).toContain('Répartie sur 3 pilotes')
  })

  it('unfolds the table with its short header and folds it again', async () => {
    const wrapper = mountGroup(groupOf(SPREAD_JOBS), true)

    await unfoldSplit(wrapper)

    const toggle = wrapper.get('[data-testid="todo-job-split-toggle"]')
    expect(toggle.attributes('aria-expanded')).toBe('true')
    expect(toggle.text()).toContain('▾')
    expect(wrapper.findAll('[data-testid="todo-job-split-row"]')).toHaveLength(3)
    expect(wrapper.findAll('[data-testid="todo-job-split-row"]')[0].text()).toContain('3 × 68 + 7 × 67')
    expect(wrapper.findAll('[data-testid="todo-job-split-row"]').map(row => row.findAll('td')[2].text())).toEqual(['673', '670', '100'])
    expect(wrapper.get('[data-testid="todo-job-split"]').findAll('th').map(header => header.text())).toEqual(['Pilot', 'Jobs × runs', 'Runs', ''])

    await unfoldSplit(wrapper)

    expect(wrapper.get('[data-testid="todo-job-split-toggle"]').attributes('aria-expanded')).toBe('false')
    expect(splitTables(wrapper)).toHaveLength(0)
  })

  it('does not select the action from the toggle, while the row still does', async () => {
    const group = groupOf(SPREAD_JOBS)
    const wrapper = mountGroup(group, true)

    await unfoldSplit(wrapper)

    expect(wrapper.emitted('select-action')).toBeUndefined()

    await wrapper.get('[data-testid="todo-action"]').trigger('click')

    expect(wrapper.emitted('select-action')).toEqual([[group.actions[0]]])
  })

  it('unfolds each action on its own', async () => {
    const wrapper = mountGroup(twoReactions(), true)

    await unfoldSplit(wrapper, 0)

    expect(splitTables(wrapper)).toHaveLength(1)
    expect(splitTables(wrapper)[0].text()).toContain('Bravo')
    const secondRow = wrapper.findAll('[data-testid="todo-action"]')[1].element
    expect(splitTables(wrapper)[0].element.compareDocumentPosition(secondRow)).toBe(Node.DOCUMENT_POSITION_FOLLOWING)

    await unfoldSplit(wrapper, 1)

    expect(splitTables(wrapper)).toHaveLength(2)
    expect(splitTables(wrapper)[1].text()).toContain('Charlie')
    expect(splitTables(wrapper)[1].text()).toContain('2 × 41')
  })

  it('counts a single pilot in the singular', () => {
    const jobs: PlacedActionJob[] = [{ characterName: 'Echo', runs: 23, count: 1 }, { characterName: 'Echo', runs: 22, count: 1 }]

    const wrapper = mountGroup(groupOf(jobs, 45), true)

    const label = wrapper.get('[data-testid="todo-job-split-toggle"]').text()
    expect(label).toContain('Split across 1 pilot')
    expect(label).not.toContain('pilots')
  })

  it('leaves the To-do page table open, without a toggle and with its long header', () => {
    const wrapper = mountGroup(groupOf(SPREAD_JOBS))

    expect(splitToggles(wrapper)).toHaveLength(0)
    expect(wrapper.findAll('[data-testid="todo-job-split-row"]')).toHaveLength(3)
    expect(wrapper.get('[data-testid="todo-job-split"]').findAll('th')[1].text()).toBe('Jobs × runs per job')
  })

  it('offers neither toggle nor table when there is nothing to split', () => {
    const oneJob = launchOf([{ characterName: 'Alpha', runs: 5, count: 1 }], 5)
    const buy = placedAction({ id: 'b1', code: 'source_material', place: AZBEL_PLACE, typeId: 34, typeName: 'Tritanium', quantity: 100, jobs: SPREAD_JOBS })

    const wrapper = mountGroup(placeGroupOf([oneJob, buy]), true)

    expect(splitToggles(wrapper)).toHaveLength(0)
    expect(splitTables(wrapper)).toHaveLength(0)
  })

  it('gives every displayed line of grouped launches its own toggle and state', async () => {
    const wrapper = mountGroup(placeGroupOf([launchOf(SPREAD_JOBS, 3018, 'g1'), launchOf(SPREAD_JOBS, 3018, 'g2')]), true)

    expect(splitToggles(wrapper)).toHaveLength(1)
    await wrapper.get('[data-testid="todo-action-expand"]').trigger('click')
    expect(splitToggles(wrapper)).toHaveLength(3)

    await unfoldSplit(wrapper, 2)

    expect(splitToggles(wrapper).map(toggle => toggle.attributes('aria-expanded'))).toEqual(['false', 'false', 'true'])
    expect(splitTables(wrapper)).toHaveLength(1)
  })

  it('keeps the copy and its feedback in the unfolded table', async () => {
    const writeText = vi.fn().mockResolvedValueOnce(undefined).mockRejectedValueOnce(new Error('denied'))
    vi.stubGlobal('navigator', { clipboard: { writeText } })
    const wrapper = mountGroup(groupOf(SPREAD_JOBS), true)
    await unfoldSplit(wrapper)

    await wrapper.findAll('[data-testid="todo-job-split-copy"]')[0].trigger('click')
    await flushPromises()

    expect(writeText).toHaveBeenCalledWith('3 × 68\n7 × 67')
    expect(wrapper.get('[data-testid="todo-job-split-feedback"]').text()).toBe('Copied')

    await wrapper.findAll('[data-testid="todo-job-split-copy"]')[1].trigger('click')
    await flushPromises()

    expect(wrapper.get('[data-testid="todo-job-split-error"]').text()).toBe('The browser refused the copy')
    vi.unstubAllGlobals()
  })

  it('keeps the full name of a long pilot name in a tooltip', async () => {
    const wrapper = mountGroup(groupOf([{ characterName: LONG_PILOT_NAME, runs: 17, count: 4 }], 68), true)

    await unfoldSplit(wrapper)

    expect(wrapper.get('[data-testid="todo-job-split-row"] td').attributes('title')).toBe(LONG_PILOT_NAME)
  })
})
