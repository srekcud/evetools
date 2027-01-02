import { enableAutoUnmount, mount, RouterLinkStub, type VueWrapper } from '@vue/test-utils'
import { createI18n } from 'vue-i18n'
import TodoPlaceGroup from '@/components/industry-todo/TodoPlaceGroup.vue'
import en from '@/i18n/locales/en.json'
import fr from '@/i18n/locales/fr.json'
import type { PlacedAction } from '@/stores/group-industry/types'
import type { PlaceGroup } from '@/utils/todoPlaces'
import { AZBEL_PLACE, placedAction } from '../../todoPlaceFixtures'

enableAutoUnmount(afterEach)

type SplitOverhead = NonNullable<PlacedAction['splitOverhead']>

const JOBS = [{ characterName: 'Alpha', runs: 1, count: 10 }]

const ONE_MATERIAL: SplitOverhead = {
  jobCount: 10,
  bomJobCount: 1,
  materials: [{ typeId: 101, typeName: 'Self-Harmonizing Power Core', extraQuantity: 3, bomQuantity: 27, coveredBySafetyMargin: false }],
}

const THREE_MATERIALS: SplitOverhead = {
  jobCount: 7,
  bomJobCount: 1,
  materials: [
    { typeId: 101, typeName: 'Self-Harmonizing Power Core', extraQuantity: 6, bomQuantity: 54, coveredBySafetyMargin: false },
    { typeId: 102, typeName: 'Fulleroferrocene Power Conduits', extraQuantity: 3, bomQuantity: 90, coveredBySafetyMargin: false },
    { typeId: 103, typeName: 'Electromechanical Interface Nexus', extraQuantity: 1, bomQuantity: 126, coveredBySafetyMargin: false },
  ],
}

function launchWith(splitOverhead: SplitOverhead | null): PlaceGroup {
  const action = placedAction({
    id: 'l1',
    code: 'launch_job',
    place: AZBEL_PLACE,
    typeId: 1,
    typeName: 'Legion Core - Augmented Antimatter Reactor',
    quantity: 10,
    jobs: JOBS,
    splitOverhead,
  })
  return { key: 'station:1', place: AZBEL_PLACE, here: null, actions: [action] }
}

function mountGroup(group: PlaceGroup, projectScoped = true, locale: 'en' | 'fr' = 'fr'): VueWrapper {
  return mount(TodoPlaceGroup, {
    props: { group, projectScoped },
    global: {
      plugins: [createI18n({ legacy: false, locale, messages: { en, fr } })],
      stubs: { RouterLink: RouterLinkStub },
    },
  })
}

describe('TodoPlaceGroup split overhead', () => {
  it('announces the jobs of the split and the extra units of each material', () => {
    const wrapper = mountGroup(launchWith(ONE_MATERIAL))

    expect(wrapper.get('[data-testid="todo-split-overhead-title"]').text()).toBe('Surcoût en 10 jobs au lieu de 1')
    const materials = wrapper.findAll('[data-testid="todo-split-overhead-material"]')
    expect(materials).toHaveLength(1)
    expect(materials[0].text()).toBe('+3 Self-Harmonizing Power Core (+11 %)')
  })

  it('lists one line per material in the order of the API, with the relative overhead rounded', () => {
    const lines = mountGroup(launchWith(THREE_MATERIALS)).findAll('[data-testid="todo-split-overhead-material"]').map(line => line.text())

    expect(lines).toEqual([
      '+6 Self-Harmonizing Power Core (+11 %)',
      '+3 Fulleroferrocene Power Conduits (+3 %)',
      '+1 Electromechanical Interface Nexus (+1 %)',
    ])
  })

  it('never shows a zero percent for an extra unit', () => {
    const lines = mountGroup(launchWith({ jobCount: 4, bomJobCount: 1, materials: [{ typeId: 104, typeName: 'Hull Plate', extraQuantity: 1, bomQuantity: 900, coveredBySafetyMargin: false }] }))
      .findAll('[data-testid="todo-split-overhead-material"]')

    expect(lines[0].text()).toBe('+1 Hull Plate (+1 %)')
  })

  it('is shown while the split table is folded in the project, and on the actions page', () => {
    expect(mountGroup(launchWith(ONE_MATERIAL), true).find('[data-testid="todo-job-split"]').exists()).toBe(false)
    expect(mountGroup(launchWith(ONE_MATERIAL), true).find('[data-testid="todo-split-overhead"]').exists()).toBe(true)
    expect(mountGroup(launchWith(ONE_MATERIAL), false).find('[data-testid="todo-split-overhead"]').exists()).toBe(true)
  })

  it('reads in English', () => {
    const wrapper = mountGroup(launchWith(ONE_MATERIAL), true, 'en')

    expect(wrapper.get('[data-testid="todo-split-overhead-title"]').text()).toBe('Extra in 10 jobs instead of 1')
    expect(wrapper.get('[data-testid="todo-split-overhead-material"]').text()).toBe('+3 Self-Harmonizing Power Core (+11%)')
  })

  it('shows nothing without an extra cost', () => {
    expect(mountGroup(launchWith(null)).find('[data-testid="todo-split-overhead"]').exists()).toBe(false)
  })

  it('marks the whole block covered when the safety margin covers every material', () => {
    const covered: SplitOverhead = { ...ONE_MATERIAL, materials: ONE_MATERIAL.materials.map(material => ({ ...material, coveredBySafetyMargin: true })) }
    const wrapper = mountGroup(launchWith(covered))

    expect(wrapper.get('[data-testid="todo-split-overhead-title"]').classes()).toContain('text-slate-400')
    expect(wrapper.get('[data-testid="todo-split-overhead-covered"]').text()).toBe('couvert par la marge de sécurité')
    expect(wrapper.find('[data-testid="todo-split-overhead-material-covered"]').exists()).toBe(false)
  })

  it('marks each covered material apart when the safety margin covers only some of them', () => {
    const partial: SplitOverhead = { ...THREE_MATERIALS, materials: THREE_MATERIALS.materials.map(material => ({ ...material, coveredBySafetyMargin: material.typeId !== 101 })) }
    const wrapper = mountGroup(launchWith(partial))

    expect(wrapper.get('[data-testid="todo-split-overhead-title"]').classes()).toContain('text-amber-400')
    expect(wrapper.find('[data-testid="todo-split-overhead-covered"]').exists()).toBe(false)
    expect(wrapper.findAll('[data-testid="todo-split-overhead-material"]').map(line => line.find('[data-testid="todo-split-overhead-material-covered"]').exists())).toEqual([false, true, true])
    expect(wrapper.findAll('[data-testid="todo-split-overhead-material-covered"]')[0].text()).toBe('couvert par la marge')
  })

  it('shows no covered mention without a safety margin', () => {
    const wrapper = mountGroup(launchWith(ONE_MATERIAL))

    expect(wrapper.find('[data-testid="todo-split-overhead-covered"]').exists()).toBe(false)
    expect(wrapper.find('[data-testid="todo-split-overhead-material-covered"]').exists()).toBe(false)
  })
})
