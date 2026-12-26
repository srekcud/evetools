import { enableAutoUnmount, flushPromises, mount, RouterLinkStub, type VueWrapper } from '@vue/test-utils'
import { createI18n } from 'vue-i18n'
import TodoPlaceGroup from '@/components/industry-todo/TodoPlaceGroup.vue'
import en from '@/i18n/locales/en.json'
import fr from '@/i18n/locales/fr.json'
import type { PlacedActionJob } from '@/stores/group-industry/types'
import type { PlaceGroup } from '@/utils/todoPlaces'
import { AZBEL_PLACE, placedAction } from '../../todoPlaceFixtures'

enableAutoUnmount(afterEach)

const SPREAD_JOBS: PlacedActionJob[] = [
  { characterName: 'Bravo', runs: 68, count: 3 },
  { characterName: 'Bravo', runs: 67, count: 7 },
  { characterName: 'Alpha', runs: 67, count: 10 },
  { characterName: null, runs: 100, count: 1 },
]

function groupOf(jobs: PlacedActionJob[], quantity = 3018): PlaceGroup {
  const action = placedAction({ id: 'l1', code: 'launch_job', place: AZBEL_PLACE, typeId: 16670, typeName: 'Crystallite Alloy', quantity, jobs })
  return { key: 'station:1', place: AZBEL_PLACE, here: null, actions: [action] }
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

  it('draws the grid under a row that is a button when the group is scoped to a project', () => {
    const wrapper = mountGroup(groupOf(SPREAD_JOBS), true)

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
