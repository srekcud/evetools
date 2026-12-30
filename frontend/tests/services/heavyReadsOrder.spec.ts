import { createPinia, setActivePinia } from 'pinia'
import { apiRequest } from '@/services/api'
import { deferred, type Deferred } from '../deferred'

const LIGHT_ENDPOINT = '/data-freshness'
const SLOTS_ENDPOINT = '/industry/slots'
const PLACE_ACTIONS_ENDPOINT = '/industry/place-actions'
const OPPORTUNITIES_ENDPOINT = '/industry/opportunities?market=all&sort=week'
const PROJECT_PLACE_ACTIONS_ENDPOINT = '/industry/projects/project-1/place-actions'
const MAX_WAIT_MS = 3000

let requested: string[]
let answers: Map<string, Deferred<Response>>

function answerOf(endpoint: string): Deferred<Response> {
  const answer = answers.get(`/api${endpoint}`)
  if (answer === undefined) throw new Error(`${endpoint} was not requested`)
  return answer
}

function answerWith(endpoint: string, status = 200): void {
  answerOf(endpoint).resolve(new Response('[]', { status }))
}

async function settle(): Promise<void> {
  for (let turn = 0; turn < 50; turn++) await Promise.resolve()
}

beforeEach(() => {
  setActivePinia(createPinia())
  localStorage.clear()
  requested = []
  answers = new Map()
  vi.stubGlobal('fetch', vi.fn((input: string) => {
    requested.push(input)
    const answer = deferred<Response>()
    answers.set(input, answer)
    return answer.promise
  }))
})

afterEach(async () => {
  vi.useRealTimers()
  answers.forEach(answer => answer.resolve(new Response('[]', { status: 200 })))
  await settle()
  vi.unstubAllGlobals()
})

describe('heavy reads wait behind the light reads', () => {
  it('starts the slot tracker read once the light read has answered', async () => {
    void apiRequest(LIGHT_ENDPOINT)
    void apiRequest(SLOTS_ENDPOINT)
    await settle()

    expect(requested).toEqual([`/api${LIGHT_ENDPOINT}`])

    answerWith(LIGHT_ENDPOINT)
    await settle()

    expect(requested).toEqual([`/api${LIGHT_ENDPOINT}`, `/api${SLOTS_ENDPOINT}`])
  })

  it('starts the place actions read once the light read has answered', async () => {
    void apiRequest(LIGHT_ENDPOINT)
    void apiRequest(PLACE_ACTIONS_ENDPOINT)
    await settle()

    expect(requested).toEqual([`/api${LIGHT_ENDPOINT}`])

    answerWith(LIGHT_ENDPOINT)
    await settle()

    expect(requested).toEqual([`/api${LIGHT_ENDPOINT}`, `/api${PLACE_ACTIONS_ENDPOINT}`])
  })

  it('starts the production opportunities read, query included, once the light read has answered', async () => {
    void apiRequest(LIGHT_ENDPOINT)
    void apiRequest(OPPORTUNITIES_ENDPOINT)
    await settle()

    expect(requested).toEqual([`/api${LIGHT_ENDPOINT}`])

    answerWith(LIGHT_ENDPOINT)
    await settle()

    expect(requested).toEqual([`/api${LIGHT_ENDPOINT}`, `/api${OPPORTUNITIES_ENDPOINT}`])
  })

  it('does not make the slot tracker read wait for the production opportunities read', async () => {
    void apiRequest(OPPORTUNITIES_ENDPOINT)
    await settle()
    void apiRequest(SLOTS_ENDPOINT)
    await settle()

    expect(requested).toEqual([`/api${OPPORTUNITIES_ENDPOINT}`, `/api${SLOTS_ENDPOINT}`])
  })

  it('lets light reads asked in the same tick go first', async () => {
    void apiRequest(SLOTS_ENDPOINT)
    void apiRequest(LIGHT_ENDPOINT)
    await settle()

    expect(requested).toEqual([`/api${LIGHT_ENDPOINT}`])
  })

  it('starts after a light read that failed', async () => {
    const failed = apiRequest(LIGHT_ENDPOINT).catch(() => undefined)
    void apiRequest(SLOTS_ENDPOINT)
    await settle()

    answerWith(LIGHT_ENDPOINT, 500)
    await failed
    await settle()

    expect(requested).toEqual([`/api${LIGHT_ENDPOINT}`, `/api${SLOTS_ENDPOINT}`])
  })

  it('starts when no light read is pending', async () => {
    void apiRequest(SLOTS_ENDPOINT)
    void apiRequest(PLACE_ACTIONS_ENDPOINT)
    await settle()

    expect(requested).toEqual([`/api${SLOTS_ENDPOINT}`, `/api${PLACE_ACTIONS_ENDPOINT}`])
  })

  it('does not count a heavy read in flight as a light read', async () => {
    void apiRequest(SLOTS_ENDPOINT)
    await settle()
    void apiRequest(PLACE_ACTIONS_ENDPOINT)
    await settle()

    expect(requested).toEqual([`/api${SLOTS_ENDPOINT}`, `/api${PLACE_ACTIONS_ENDPOINT}`])
  })

  it('stops waiting for a light read that never answers', async () => {
    vi.useFakeTimers()
    void apiRequest(LIGHT_ENDPOINT)
    void apiRequest(SLOTS_ENDPOINT)
    await vi.advanceTimersByTimeAsync(MAX_WAIT_MS - 1)

    expect(requested).toEqual([`/api${LIGHT_ENDPOINT}`])

    await vi.advanceTimersByTimeAsync(1)

    expect(requested).toEqual([`/api${LIGHT_ENDPOINT}`, `/api${SLOTS_ENDPOINT}`])
  })

  it('still resolves with the answer of the heavy read', async () => {
    void apiRequest(LIGHT_ENDPOINT)
    const slots = apiRequest<string[]>(SLOTS_ENDPOINT)
    await settle()
    answerWith(LIGHT_ENDPOINT)
    await settle()
    answerOf(SLOTS_ENDPOINT).resolve(new Response('["slot"]', { status: 200 }))

    await expect(slots).resolves.toEqual(['slot'])
  })

  it('does not hold back the place actions of one project', async () => {
    void apiRequest(LIGHT_ENDPOINT)
    void apiRequest(PROJECT_PLACE_ACTIONS_ENDPOINT)
    await settle()

    expect(requested).toEqual([`/api${LIGHT_ENDPOINT}`, `/api${PROJECT_PLACE_ACTIONS_ENDPOINT}`])
  })
})
