import { createPinia, setActivePinia } from 'pinia'
import { apiRequest, authFetch } from '@/services/api'
import { deferred, type Deferred } from '../deferred'

let answers: Deferred<Response>[]

function answerWith(index: number, body: unknown): void {
  answers[index]!.resolve(new Response(JSON.stringify(body), { status: 200 }))
}

beforeEach(() => {
  setActivePinia(createPinia())
  localStorage.clear()
  answers = []
  vi.stubGlobal('fetch', vi.fn(() => {
    const answer = deferred<Response>()
    answers.push(answer)
    return answer.promise
  }))
})

afterEach(() => {
  vi.unstubAllGlobals()
})

describe('identical reads in flight', () => {
  it('sends one request and gives each caller its own copy of the answer', async () => {
    const first = apiRequest<{ slots: number[] }>('/industry/slots')
    const second = apiRequest<{ slots: number[] }>('/industry/slots')
    answerWith(0, { slots: [1] })

    const [mine, theirs] = await Promise.all([first, second])

    expect(answers).toHaveLength(1)
    expect(mine).toEqual(theirs)
    expect(mine).not.toBe(theirs)
  })

  it('fails every caller sharing a failed request', async () => {
    const first = apiRequest('/industry/slots')
    const second = apiRequest('/industry/slots')
    answers[0]!.resolve(new Response('{"error":"nope"}', { status: 500 }))

    await expect(first).rejects.toThrow('nope')
    await expect(second).rejects.toThrow('nope')
  })

  it('asks again once the request has resolved', async () => {
    const first = apiRequest('/industry/slots')
    answerWith(0, {})
    await first

    void apiRequest('/industry/slots')

    expect(answers).toHaveLength(2)
  })

  it('keeps different queries and users apart', () => {
    void apiRequest('/assets?page=1')
    void apiRequest('/assets?page=2')
    localStorage.setItem('jwt_token', 'other')
    void apiRequest('/assets?page=1')

    expect(answers).toHaveLength(3)
  })

  it('leaves a read with its own abort signal alone', () => {
    void apiRequest('/assets', { signal: new AbortController().signal })
    void apiRequest('/assets', { signal: new AbortController().signal })

    expect(answers).toHaveLength(2)
  })

  it.each([
    ['apiRequest', () => apiRequest('/industry/projects', { method: 'POST' })],
    ['authFetch', () => authFetch('/api/industry/projects', { method: 'POST' })],
  ])('does not serve a read started before a write made through %s', async (_name, write) => {
    void apiRequest('/industry/projects')
    const written = write()

    void apiRequest('/industry/projects')
    expect(answers).toHaveLength(3)

    answerWith(1, {})
    await written
    void apiRequest('/industry/projects')

    expect(answers).toHaveLength(4)
  })
})
