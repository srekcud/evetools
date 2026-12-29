import { defineComponent } from 'vue'
import { enableAutoUnmount, flushPromises, mount } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { useTodoItems, type TodoItems } from '@/composables/useTodoItems'
import { forgetAllAnswers, forgetAnswer, recallAnswer, rememberAnswer } from '@/services/keptAnswers'
import { useAuthStore } from '@/stores/auth'
import { gatedBackend, type GatedRoutes } from '../gatedBackend'
import { ACKNOWLEDGEMENTS_ENDPOINT, acknowledgement, planetaryStats, todoUser, TRIGGERED_MEXALLON_ALERT } from './todoSources'

const EXPIRED_EXTRACTORS = 2

const SOURCES_WITHOUT_ACKNOWLEDGEMENTS: GatedRoutes = url => {
  if (url === '/api/planetary/stats') return { body: planetaryStats({ expiredExtractors: EXPIRED_EXTRACTORS }) }
  if (url === '/api/market/alerts') return { body: [TRIGGERED_MEXALLON_ALERT] }
  return undefined
}

let backend: ReturnType<typeof gatedBackend>

async function openTodoItems(): Promise<TodoItems> {
  const pinia = createPinia()
  setActivePinia(pinia)
  const authStore = useAuthStore()
  authStore.token = 'token-a'
  authStore.user = todoUser()

  let todo: TodoItems | null = null
  mount(defineComponent({
    setup() {
      todo = useTodoItems()
      return () => null
    },
  }), { global: { plugins: [pinia] } })
  await flushPromises()

  return todo as unknown as TodoItems
}

function labelsAndCounts(todo: TodoItems): Array<[string, number | null]> {
  return todo.items.value.map(todoItem => [todoItem.labelKey, todoItem.count])
}

enableAutoUnmount(afterEach)

beforeEach(() => {
  forgetAllAnswers()
  localStorage.setItem('jwt_token', 'token-a')
  backend = gatedBackend()
  backend.serve(SOURCES_WITHOUT_ACKNOWLEDGEMENTS)
})

afterEach(() => {
  vi.unstubAllGlobals()
})

describe('useTodoItems acknowledgements', () => {
  it('shows no acknowledgeable line before the server answers the acknowledgements, whatever answer was left under their key, and keeps nothing of the answer', async () => {
    rememberAnswer(ACKNOWLEDGEMENTS_ENDPOINT, [])

    const todo = await openTodoItems()

    expect(todo.isLoading.value).toBe(true)
    expect(labelsAndCounts(todo)).toEqual([])

    forgetAnswer(ACKNOWLEDGEMENTS_ENDPOINT)
    backend.serve(url => (url === `/api${ACKNOWLEDGEMENTS_ENDPOINT}` ? { body: [acknowledgement('expiredExtractors', EXPIRED_EXTRACTORS)] } : SOURCES_WITHOUT_ACKNOWLEDGEMENTS(url)))
    await flushPromises()

    expect(labelsAndCounts(todo)).toEqual([['triggeredPriceAlerts', 1]])
    expect(recallAnswer(ACKNOWLEDGEMENTS_ENDPOINT)).toBeUndefined()
  })
})
