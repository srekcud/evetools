import { mount, type VueWrapper } from '@vue/test-utils'
import { createI18n } from 'vue-i18n'
import GroupCompanion from '@/components/group-industry/GroupCompanion.vue'
import type { CompanionTasks } from '@/components/group-industry/companionTasks'
import en from '@/i18n/locales/en.json'
import fr from '@/i18n/locales/fr.json'
import { bomLine, companionTasksOf } from './companionFixtures'

const MINE_LINE = '[data-testid="companion-mine-line"]'
const FREE_LINE = '[data-testid="companion-free-line"]'

function mountCompanion(tasks: CompanionTasks, locale: 'en' | 'fr' = 'en'): VueWrapper {
  return mount(GroupCompanion, {
    props: { tasks, projectName: 'Ishtar batch', size: 'column', errorMessage: null },
    global: { plugins: [createI18n({ legacy: false, locale, messages: { en, fr } })] },
  })
}

function subtitlesOf(wrapper: VueWrapper, selector: string): string[] {
  return wrapper.findAll(selector).map(line => line.find('p.font-mono').text().replace(/\s+/g, ' '))
}

describe('GroupCompanion job lines of the deliver tab', () => {
  it('shows the activity, the runs and then the quantity of a job line, as the assign tab shows the activity and the runs', () => {
    const manufacturing = bomLine({ id: 'bom-manufacturing', typeId: 20, typeName: 'Hull', isJob: true, activityType: 'manufacturing', runs: 4, freeQuantity: 40 })
    const reaction = bomLine({ id: 'bom-reaction', typeId: 21, typeName: 'Carbonide', isJob: true, activityType: 'reaction', runs: 1, freeQuantity: 12 })

    const wrapper = mountCompanion(companionTasksOf({
      free: [manufacturing],
      mine: [{ item: manufacturing, quantity: 40 }, { item: reaction, quantity: 12 }],
    }))

    expect({
      assign: subtitlesOf(wrapper, FREE_LINE),
      deliver: subtitlesOf(wrapper, MINE_LINE),
    }).toEqual({
      assign: ['Manufacturing · 4 runs'],
      deliver: ['Reaction · 1 run · ×12', 'Manufacturing · 4 runs · ×40'],
    })
  })

  it('writes the runs in French', () => {
    const manufacturing = bomLine({ id: 'bom-manufacturing', typeId: 20, typeName: 'Hull', isJob: true, activityType: 'manufacturing', runs: 4, freeQuantity: 40 })

    const wrapper = mountCompanion(companionTasksOf({ mine: [{ item: manufacturing, quantity: 40 }] }), 'fr')

    expect(subtitlesOf(wrapper, MINE_LINE)).toEqual(['Fabrication · 4 runs · ×40'])
  })

  it('shows the unknown marker for the activity or the runs a job line does not carry, never a default', () => {
    const unknownActivity = bomLine({ id: 'bom-unknown-activity', typeId: 22, typeName: 'Mystery', isJob: true, activityType: null, runs: 2, freeQuantity: 5 })
    const unknownRuns = bomLine({ id: 'bom-unknown-runs', typeId: 23, typeName: 'Hull', isJob: true, activityType: 'manufacturing', runs: null, freeQuantity: 5 })

    const wrapper = mountCompanion(companionTasksOf({ mine: [{ item: unknownActivity, quantity: 5 }, { item: unknownRuns, quantity: 5 }] }))

    expect({
      lines: wrapper.findAll(MINE_LINE).length,
      unknownMarkers: wrapper.findAll(`${MINE_LINE} [data-unknown="true"]`).length,
    }).toEqual({ lines: 2, unknownMarkers: 2 })
  })

  it('keeps the quantity alone on a purchase line', () => {
    const material = bomLine({ id: 'bom-material', typeId: 30, typeName: 'Morphite', freeQuantity: 1250, estimatedPrice: 2 })

    const wrapper = mountCompanion(companionTasksOf({ mine: [{ item: material, quantity: 1250 }] }))

    expect(subtitlesOf(wrapper, MINE_LINE)).toEqual(['×1,250'])
  })
})
