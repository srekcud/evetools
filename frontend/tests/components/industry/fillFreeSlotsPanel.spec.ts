import { enableAutoUnmount, mount, type VueWrapper } from '@vue/test-utils'
import { createI18n } from 'vue-i18n'
import en from '@/i18n/locales/en.json'
import fr from '@/i18n/locales/fr.json'
import FillFreeSlotsPanel from '@/components/industry/FillFreeSlotsPanel.vue'
import type { PlacedAction } from '@/stores/group-industry/types'
import type { SlotTrackerCharacter } from '@/stores/industry/types'
import { AZBEL_PLACE, placedAction } from '../../todoPlaceFixtures'

enableAutoUnmount(afterEach)

function character(name: string, slots: Partial<SlotTrackerCharacter['slots']>, freeSlots: SlotTrackerCharacter['freeSlots'] = []): SlotTrackerCharacter {
  return {
    characterId: name.length,
    characterName: name,
    isMain: false,
    slots: { manufacturing: { used: 5, max: 5 }, reaction: { used: 5, max: 5 }, science: { used: 5, max: 5 }, ...slots },
    skillsUnknown: false,
    jobsStale: false,
    jobs: [],
    freeSlots,
  }
}

function launch(id: string, characterName: string | null, count = 1): PlacedAction {
  return placedAction({
    id,
    code: 'launch_job',
    place: AZBEL_PLACE,
    typeId: 11_176,
    typeName: `Nomad ${id}`,
    quantity: 10,
    projectId: `p-${id}`,
    projectName: `Project ${id}`,
    jobs: [{ characterName, runs: 5, count }],
  })
}

function mountPanel(props: { characters?: SlotTrackerCharacter[]; actions?: PlacedAction[]; loading?: boolean; error?: string | null }, locale: 'en' | 'fr' = 'en'): VueWrapper {
  return mount(FillFreeSlotsPanel, {
    props: { characters: [], actions: [], loading: false, error: null, ...props },
    global: { plugins: [createI18n({ legacy: false, locale, messages: { en, fr } })] },
  })
}

describe('FillFreeSlotsPanel', () => {
  it('shows per character the free slots and the launch lines spread to them', () => {
    const wrapper = mountPanel({
      characters: [character('Alpha', { manufacturing: { used: 2, max: 5 } })],
      actions: [launch('a', 'Alpha', 2)],
    })

    const block = wrapper.get('[data-testid="fill-free-slots-character"]')
    expect(block.text()).toContain('Alpha')
    expect(block.text()).toContain('Manufacturing 3')
    expect(block.text()).toContain('Nomad a')
    expect(block.text()).toContain('Project a')
    expect(block.text()).toContain('Azbel')
    expect(block.text()).toContain('2 × 5')
  })

  it('warns about a character given more jobs than free slots', () => {
    const wrapper = mountPanel({
      characters: [character('Alpha', { manufacturing: { used: 4, max: 5 } })],
      actions: [launch('a', 'Alpha', 3)],
    })

    expect(wrapper.get('[data-testid="fill-free-slots-overbooked"]').text()).toBe('3 jobs spread for 1 free slot')
  })

  it('does not warn when the jobs fit the free slots', () => {
    const wrapper = mountPanel({ characters: [character('Alpha', { manufacturing: { used: 2, max: 5 } })], actions: [launch('a', 'Alpha', 2)] })

    expect(wrapper.find('[data-testid="fill-free-slots-overbooked"]').exists()).toBe(false)
  })

  it('shows the suggestion of the slot tracker', () => {
    const wrapper = mountPanel({
      characters: [character('Delta', { science: { used: 3, max: 5 } }, [{ activityType: 'science', count: 2, suggestion: { typeId: 12_005, typeName: 'Ishtar', reason: null, project: null, runs: 77 } }])],
    })

    expect(wrapper.get('[data-testid="fill-free-slots-suggestion"]').text()).toContain('Ishtar')
    expect(wrapper.get('[data-testid="fill-free-slots-suggestion"]').text()).toContain('77')
  })

  it('lists the launches without a character apart', () => {
    const wrapper = mountPanel({ characters: [character('Alpha', { manufacturing: { used: 0, max: 5 } })], actions: [launch('u', null)] })

    expect(wrapper.get('[data-testid="fill-free-slots-unassigned"]').text()).toContain('Nomad u')
  })

  it('says when there is nothing to launch', () => {
    const wrapper = mountPanel({ characters: [character('Alpha', { manufacturing: { used: 0, max: 5 } })], actions: [] })

    expect(wrapper.get('[data-testid="fill-free-slots-empty"]').text()).toBe('No ready launch line')
  })

  it('shows the loading and the error of the read', () => {
    expect(mountPanel({ loading: true }).find('[data-testid="fill-free-slots-loading"]').exists()).toBe(true)
    expect(mountPanel({ error: 'Down' }).get('[data-testid="fill-free-slots-error"]').text()).toContain('Down')
  })

  it('tells its parent when the slot tracker is asked for', async () => {
    const wrapper = mountPanel({})

    await wrapper.get('[data-testid="fill-free-slots-open-tracker"]').trigger('click')

    expect(wrapper.emitted('open-slot-tracker')).toHaveLength(1)
  })

  it('words the panel in French', () => {
    const wrapper = mountPanel({ characters: [character('Alpha', { manufacturing: { used: 2, max: 5 } })], actions: [launch('a', 'Alpha')] }, 'fr')

    expect(wrapper.get('[data-testid="fill-free-slots"]').text()).toContain('Remplir les slots libres')
    expect(wrapper.get('[data-testid="fill-free-slots-character"]').text()).toContain('Fabrication 3')
  })
})
