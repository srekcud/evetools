import { enableAutoUnmount, mount } from '@vue/test-utils'
import { createI18n } from 'vue-i18n'
import en from '@/i18n/locales/en.json'
import fr from '@/i18n/locales/fr.json'
import ProjectFlowActions from '@/components/group-industry/ProjectFlowActions.vue'
import { placedAction, unknownPlace } from '../../todoPlaceFixtures'

enableAutoUnmount(afterEach)

const BUY_NOWHERE = placedAction({ id: 'a1', code: 'source_material', place: unknownPlace('market_not_chosen'), typeId: 34, typeName: 'Tritanium', quantity: 400 })

function mountActions(props: Record<string, unknown>) {
  return mount(ProjectFlowActions, {
    props: { actions: [BUY_NOWHERE], loading: false, error: null, ...props },
    global: { plugins: [createI18n({ legacy: false, locale: 'en', messages: { en, fr } })] },
  })
}

describe('ProjectFlowActions market choice', () => {
  it('passes the choice of the group on to its parent', async () => {
    const wrapper = mountActions({ canChooseMarkets: true })

    await wrapper.get('[data-testid="todo-choose-market-jita"]').trigger('click')

    expect(wrapper.emitted('choose-market')).toEqual([[{ market: 'jita', typeIds: [34] }]])
  })

  it('offers no choice unless the parent allows it', () => {
    expect(mountActions({}).find('[data-testid="todo-choose-market"]').exists()).toBe(false)
  })

  it('hands the state of the write to the group', () => {
    const wrapper = mountActions({ canChooseMarkets: true, choosingMarkets: true, marketChoiceError: 'Forbidden' })

    expect(wrapper.get('[data-testid="todo-choose-market-jita"]').attributes('disabled')).toBeDefined()
    expect(wrapper.get('[data-testid="todo-choose-market-error"]').text()).toContain('Forbidden')
  })
})
