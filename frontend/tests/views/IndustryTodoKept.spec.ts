import { enableAutoUnmount, flushPromises, mount, RouterLinkStub, type VueWrapper } from '@vue/test-utils'
import { createPinia, setActivePinia, type Pinia } from 'pinia'
import { createI18n } from 'vue-i18n'
import en from '@/i18n/locales/en.json'
import ErrorBanner from '@/components/common/ErrorBanner.vue'
import { forgetAllAnswers, recallAnswer } from '@/services/keptAnswers'
import { useGroupPlaceActionsStore } from '@/stores/group-industry/placeActions'
import type { PlacedAction } from '@/stores/group-industry/types'
import IndustryTodo from '@/views/IndustryTodo.vue'
import { gatedBackend, type GatedRoutes } from '../gatedBackend'
import { rememberFromAnEarlierVisit } from '../keptFromAnEarlierVisit'
import { AZBEL_PLACE, IBIS_PROJECT_ID, JITA_PLACE, placedAction } from '../todoPlaceFixtures'

const ALL_PROJECTS_KEY = '/industry/place-actions'
const MARKER = '[data-testid="industry-todo-refreshing"]'
const SKELETON = '[data-testid="todo-loading"]'
const EMPTY = '[data-testid="todo-empty"]'
const ACTION_ROWS = '[data-testid="todo-action"]'

const LAUNCH_RAM = placedAction({ id: 'kept-1', code: 'launch_job', place: AZBEL_PLACE, typeId: 11_478, typeName: 'R.A.M.- Starship Tech', quantity: 5 })
const SOURCE_TRITANIUM = placedAction({ id: 'kept-2', code: 'source_material', place: JITA_PLACE, typeId: 34, typeName: 'Tritanium', quantity: 400 })
const SOURCE_ZYDRINE = placedAction({ id: 'kept-3', code: 'source_material', place: JITA_PLACE, projectId: IBIS_PROJECT_ID, projectName: 'Ibis run', typeId: 39, typeName: 'Zydrine', quantity: 50 })
const FRESH_ISOGEN = placedAction({ id: 'fresh-1', code: 'source_material', place: JITA_PLACE, typeId: 37, typeName: 'Isogen', quantity: 70 })
const KEPT_ACTIONS = [LAUNCH_RAM, SOURCE_TRITANIUM, SOURCE_ZYDRINE]
const FRESH_ACTIONS = [FRESH_ISOGEN]

const FRESH_READS: GatedRoutes = url => (url === `/api${ALL_PROJECTS_KEY}` ? { body: FRESH_ACTIONS } : undefined)
const EMPTY_READS: GatedRoutes = url => (url === `/api${ALL_PROJECTS_KEY}` ? { body: [] } : undefined)
const FAILING_READS: GatedRoutes = url => (url === `/api${ALL_PROJECTS_KEY}` ? { status: 500 } : undefined)

let backend: ReturnType<typeof gatedBackend>

function openTodo(): VueWrapper {
  return openTodoOn(createPinia())
}

function openTodoOn(pinia: Pinia): VueWrapper {
  setActivePinia(pinia)
  return mount(IndustryTodo, {
    global: {
      plugins: [pinia, createI18n({ legacy: false, locale: 'en', messages: { en } })],
      stubs: { MainLayout: { template: '<div><slot /></div>' }, IndustryModuleTabs: true, RouterLink: RouterLinkStub },
    },
  })
}

async function serve(routes: GatedRoutes): Promise<void> {
  backend.serve(routes)
  await flushPromises()
}

function squashed(text: string): string {
  return text.replace(/[\u00a0\u202f]/g, ' ').replace(/\s+/g, ' ').trim()
}

function shown(wrapper: VueWrapper) {
  return {
    actionRows: wrapper.findAll(ACTION_ROWS).length,
    summary: wrapper.findAll('span').map(span => squashed(span.text())).find(text => text.includes('grouped by place')) ?? null,
    marker: wrapper.find(MARKER).exists(),
    skeleton: wrapper.find(SKELETON).exists(),
    empty: wrapper.find(EMPTY).exists(),
  }
}

function idsOf(actions: PlacedAction[]): string[] {
  return actions.map(action => action.id)
}

enableAutoUnmount(afterEach)

beforeEach(() => {
  forgetAllAnswers()
  sessionStorage.clear()
  localStorage.clear()
  localStorage.setItem('jwt_token', 'token-a')
  backend = gatedBackend()
})

afterEach(async () => {
  await serve(() => ({ body: [] }))
  vi.unstubAllGlobals()
})

describe('IndustryTodo kept actions', () => {
  it('shows the kept actions with their summary, the marker and no skeleton while the server is silent, then the fresh ones without the marker', async () => {
    rememberFromAnEarlierVisit(ALL_PROJECTS_KEY, KEPT_ACTIONS)

    const wrapper = openTodo()
    await flushPromises()

    expect(shown(wrapper)).toEqual({
      actionRows: 3,
      summary: '3 actions across 2 projects, grouped by place',
      marker: true,
      skeleton: false,
      empty: false,
    })
    expect(wrapper.get(MARKER).text()).toBe('Updating…')

    await serve(FRESH_READS)

    expect(shown(wrapper)).toEqual({
      actionRows: 1,
      summary: '1 action across 1 project, grouped by place',
      marker: false,
      skeleton: false,
      empty: false,
    })
  })

  it('keeps the skeleton and never says nothing to do while the kept answer is empty, until the fresh read arrives', async () => {
    rememberFromAnEarlierVisit(ALL_PROJECTS_KEY, [])

    const wrapper = openTodo()
    await flushPromises()

    expect(shown(wrapper)).toMatchObject({ actionRows: 0, skeleton: true, empty: false })

    await serve(EMPTY_READS)

    expect(shown(wrapper)).toMatchObject({ actionRows: 0, marker: false, skeleton: false, empty: true })
  })

  it('shows the error without the kept actions when the read fails, and keeps nothing for the next visit', async () => {
    rememberFromAnEarlierVisit(ALL_PROJECTS_KEY, KEPT_ACTIONS)
    const wrapper = openTodo()
    await flushPromises()

    await serve(FAILING_READS)

    expect(wrapper.getComponent(ErrorBanner).props('message')).toBe('API error: 500')
    expect(useGroupPlaceActionsStore().actions).toEqual([])
    expect(recallAnswer(ALL_PROJECTS_KEY)).toBeUndefined()
    expect(shown(wrapper)).toMatchObject({ actionRows: 0, marker: false, empty: false })
  })

  it('shows the skeleton without the marker on a first visit', async () => {
    const wrapper = openTodo()
    await flushPromises()

    expect(shown(wrapper)).toEqual({ actionRows: 0, summary: null, marker: false, skeleton: true, empty: false })
  })

  it('does not show the kept answer of every project when a project is read', async () => {
    rememberFromAnEarlierVisit(ALL_PROJECTS_KEY, KEPT_ACTIONS)
    setActivePinia(createPinia())
    const store = useGroupPlaceActionsStore()
    store.showKeptAll()
    expect(idsOf(store.actions)).toEqual(['kept-1', 'kept-2', 'kept-3'])

    void store.fetchOfProject('project-ishtar-batch')
    await flushPromises()

    expect(store.actions).toEqual([])
    expect(store.isShowingKept).toBe(false)
  })

  it('takes the kept actions out of the store when the page closes before the fresh ones arrive, and keeps them for the next visit', async () => {
    rememberFromAnEarlierVisit(ALL_PROJECTS_KEY, KEPT_ACTIONS)
    const wrapper = openTodo()
    await flushPromises()
    const store = useGroupPlaceActionsStore()
    expect(idsOf(store.actions)).toEqual(['kept-1', 'kept-2', 'kept-3'])

    wrapper.unmount()

    expect(store.actions).toEqual([])
    expect(store.isShowingKept).toBe(false)
    expect(idsOf(recallAnswer<PlacedAction[]>(ALL_PROJECTS_KEY) ?? [])).toEqual(['kept-1', 'kept-2', 'kept-3'])
  })

  it('keeps the actions already read in memory over a different kept answer when the page is opened again', async () => {
    const pinia = createPinia()
    backend.serve(FRESH_READS)
    const firstVisit = openTodoOn(pinia)
    await flushPromises()
    firstVisit.unmount()
    backend.hold()
    rememberFromAnEarlierVisit(ALL_PROJECTS_KEY, KEPT_ACTIONS)

    const wrapper = openTodoOn(pinia)
    await flushPromises()

    expect(idsOf(useGroupPlaceActionsStore().actions)).toEqual(['fresh-1'])
    expect(shown(wrapper)).toMatchObject({ actionRows: 1, marker: false, skeleton: false, empty: false })
  })

  it('leaves the kept answer of every project untouched when a project read succeeds then fails', async () => {
    rememberFromAnEarlierVisit(ALL_PROJECTS_KEY, KEPT_ACTIONS)
    setActivePinia(createPinia())
    const store = useGroupPlaceActionsStore()
    const projectUrl = `/api/industry/projects/${IBIS_PROJECT_ID}/place-actions`

    backend.serve(url => (url === projectUrl ? { body: FRESH_ACTIONS } : undefined))
    await store.fetchOfProject(IBIS_PROJECT_ID)

    expect(idsOf(store.actions)).toEqual(['fresh-1'])
    expect(idsOf(recallAnswer<PlacedAction[]>(ALL_PROJECTS_KEY) ?? [])).toEqual(['kept-1', 'kept-2', 'kept-3'])

    backend.serve(url => (url === projectUrl ? { status: 500 } : undefined))
    await store.fetchOfProject(IBIS_PROJECT_ID)

    expect(store.error).toBe('API error: 500')
    expect(idsOf(recallAnswer<PlacedAction[]>(ALL_PROJECTS_KEY) ?? [])).toEqual(['kept-1', 'kept-2', 'kept-3'])
  })
})
