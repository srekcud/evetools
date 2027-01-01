import { enableAutoUnmount, flushPromises, mount, type VueWrapper } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { createI18n } from 'vue-i18n'
import en from '@/i18n/locales/en.json'
import fr from '@/i18n/locales/fr.json'
import ProjectSourcingBody from '@/components/group-industry/detail/ProjectSourcingBody.vue'
import { useGroupContainerStationsStore, type ProjectContainerStation } from '@/stores/group-industry/containerStations'
import type { GroupProject } from '@/stores/group-industry/types'

const i18n = createI18n({ legacy: false, locale: 'en', messages: { en, fr } })

const AWAITING_STATION: ProjectContainerStation = {
  structureId: 'structure-a4b',
  structureName: 'A4B-V5',
  locationId: 1_042_000_000_001,
  solarSystemId: 30_000_001,
  container: null,
  proposedNames: ['1_Srek A4B-V5'],
  awaitsContainer: true,
}

const PROJECT = {
  id: 'project-nyx',
  status: 'in_progress',
  items: [],
  blacklistGroupIds: [],
  blacklistTypeIds: [],
  excludesInvention: false,
  containerNames: ['Nyx cans'],
} as unknown as GroupProject

function mountBody(): VueWrapper {
  return mount(ProjectSourcingBody, {
    shallow: true,
    attachTo: document.body,
    props: {
      project: PROJECT,
      projectId: PROJECT.id,
      updated: false,
      isOwner: true,
      isOwnerOrAdmin: true,
      isAcceptedMember: true,
      isCompleted: false,
      showSettlementBlock: false,
      purchasesToDeliverCount: null,
      purchasesToDeliverUnknownCount: null,
      cockpitAnswered: true,
      startupChoicesRevision: 0,
    },
    global: {
      plugins: [i18n],
      stubs: { SourcingAnchors: false, SourcingFoldPanel: false, CollapsibleSourcing: false, ProjectPrepareBlock: false },
    },
  })
}

function isOpen(wrapper: VueWrapper, anchorId: string): boolean {
  return wrapper.find(`[data-testid="sourcing-panel-toggle-${anchorId}"]`).attributes('aria-expanded') === 'true'
}

async function jump(wrapper: VueWrapper, anchorId: string): Promise<void> {
  await wrapper.find(`[data-testid="sourcing-anchor-${anchorId}"]`).trigger('click')
  await flushPromises()
}

enableAutoUnmount(afterEach)

beforeEach(() => {
  localStorage.clear()
  setActivePinia(createPinia())
  Element.prototype.scrollIntoView = vi.fn()
})

describe('sourcing section anchors and folding blocks', () => {
  it('offers one anchor per block, the materials first, with the count of what needs an action on the containers', async () => {
    useGroupContainerStationsStore().stations = [AWAITING_STATION]

    const wrapper = mountBody()

    const anchors = wrapper.findAll('[data-testid^="sourcing-anchor-"]').map(anchor => anchor.text())
    expect(anchors).toEqual(['Materials to Source0', 'Where to buy the materials', 'Courier contract', 'Containers1'])
  })

  it('opens a folded block when its anchor is clicked and leaves the other blocks as they were', async () => {
    const wrapper = mountBody()
    const before = ['sourcing-where-to-buy', 'sourcing-courier'].map(id => isOpen(wrapper, id))

    await jump(wrapper, 'sourcing-courier')

    expect({ before, whereToBuy: isOpen(wrapper, 'sourcing-where-to-buy'), courier: isOpen(wrapper, 'sourcing-courier') }).toEqual({ before: [false, false], whereToBuy: false, courier: true })
    expect(Element.prototype.scrollIntoView).toHaveBeenCalled()
  })

  it('lets several blocks stay open at once', async () => {
    const wrapper = mountBody()

    await jump(wrapper, 'sourcing-courier')
    await jump(wrapper, 'sourcing-where-to-buy')

    expect([isOpen(wrapper, 'sourcing-where-to-buy'), isOpen(wrapper, 'sourcing-courier')]).toEqual([true, true])
  })

  it('highlights the anchor that was clicked', async () => {
    const wrapper = mountBody()

    await jump(wrapper, 'sourcing-courier')

    expect(wrapper.find('[data-testid="sourcing-anchor-sourcing-courier"]').attributes('aria-current')).toBe('location')
    expect(wrapper.find('[data-testid="sourcing-anchor-sourcing-where-to-buy"]').attributes('aria-current')).toBeUndefined()
  })

  it('opens the containers block by default only when a station awaits its container', async () => {
    const quiet = mountBody()
    const quietOpen = isOpen(quiet, 'sourcing-containers')
    quiet.unmount()
    useGroupContainerStationsStore().stations = [AWAITING_STATION]

    const awaiting = mountBody()

    expect({ quietOpen, awaitingOpen: isOpen(awaiting, 'sourcing-containers') }).toEqual({ quietOpen: false, awaitingOpen: true })
    expect(awaiting.find('[data-testid="sourcing-panel-summary-sourcing-containers"]').text()).toBe('1 station without a project container')
  })

  it('puts the to act block first, then the prepare block, then the anchors', async () => {
    useGroupContainerStationsStore().stations = [AWAITING_STATION]

    const wrapper = mountBody()
    const html = wrapper.html()

    expect(html.indexOf('sourcing-to-act-block-stub')).toBeGreaterThanOrEqual(0)
    expect(html.indexOf('sourcing-to-act-block-stub')).toBeLessThan(html.indexOf('project-startup-choices-stub'))
    expect(html.indexOf('project-startup-choices-stub')).toBeLessThan(html.indexOf('sourcing-anchors'))
  })
})
