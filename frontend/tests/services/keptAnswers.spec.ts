import { createPinia, setActivePinia } from 'pinia'
import { apiRequest } from '@/services/api'
import { forgetKeptMemory, recallAnswer, rememberAnswer } from '@/services/keptAnswers'
import { useAuthStore } from '@/stores/auth'
import { FailedAnswer, stubBackend } from '../backendStub'

vi.mock('@/router', () => ({ default: { push: vi.fn(() => Promise.resolve()) } }))

const KEY = 'industry/projects'
const OTHER_KEY = 'industry/slots'
const ANSWER = [{ id: 'sabre' }, { id: 'widow' }]

function refusingStorage(): Storage {
  const refuse = () => {
    throw new DOMException('Quota exceeded', 'QuotaExceededError')
  }
  return { length: 0, key: refuse, getItem: refuse, setItem: refuse, removeItem: refuse, clear: refuse }
}

function keepTwoAnswers(): void {
  rememberAnswer(KEY, ANSWER)
  rememberAnswer(OTHER_KEY, ANSWER)
}

function keptAfterwards() {
  return { stored: sessionStorage.length, first: recallAnswer(KEY), second: recallAnswer(OTHER_KEY) }
}

const NOTHING_KEPT = { stored: 0, first: undefined, second: undefined }

beforeEach(() => {
  localStorage.setItem('jwt_token', 'token-a')
})

afterEach(() => {
  vi.unstubAllGlobals()
})

describe('kept answers', () => {
  it('survive a page reload and are never read under another token', () => {
    rememberAnswer(KEY, ANSWER)
    forgetKeptMemory()

    expect(recallAnswer(KEY)).toEqual(ANSWER)
    localStorage.setItem('jwt_token', 'token-b')
    expect(recallAnswer(KEY)).toBeUndefined()
    forgetKeptMemory()
    expect(recallAnswer(KEY)).toBeUndefined()
  })

  it('are served from memory without any error when sessionStorage refuses every access', () => {
    vi.stubGlobal('sessionStorage', refusingStorage())

    rememberAnswer(KEY, ANSWER)

    expect(recallAnswer(KEY)).toEqual(ANSWER)
  })

  it('ignore and erase a stored entry that is not valid JSON', () => {
    rememberAnswer(KEY, ANSWER)
    expect(sessionStorage.length).toBe(1)
    sessionStorage.setItem(sessionStorage.key(0) as string, '{not json')
    forgetKeptMemory()

    expect(recallAnswer(KEY)).toBeUndefined()
    expect(sessionStorage.length).toBe(0)
  })

  it('are all erased on logout', () => {
    setActivePinia(createPinia())
    keepTwoAnswers()
    expect(sessionStorage.length).toBe(2)

    useAuthStore().logout()

    localStorage.setItem('jwt_token', 'token-a')
    expect(keptAfterwards()).toEqual(NOTHING_KEPT)
  })

  it('are all erased when the server answers 401', async () => {
    setActivePinia(createPinia())
    keepTwoAnswers()
    expect(sessionStorage.length).toBe(2)
    stubBackend({ 'GET /api/me': new FailedAnswer(401) })

    await expect(apiRequest('/me')).rejects.toThrow()

    localStorage.setItem('jwt_token', 'token-a')
    expect(keptAfterwards()).toEqual(NOTHING_KEPT)
  })

  it('are copied on the way in and on the way out so the displayed state never shares them', () => {
    const answer = [{ id: 'sabre', lines: [{ typeId: 34 }] }]
    rememberAnswer(KEY, answer)
    answer[0].lines[0].typeId = 35

    const recalled = recallAnswer<typeof answer>(KEY) as typeof answer
    expect(recalled[0].lines[0].typeId).toBe(34)
    recalled[0].lines[0].typeId = 36
    recalled.push({ id: 'widow', lines: [] })

    expect(recallAnswer(KEY)).toEqual([{ id: 'sabre', lines: [{ typeId: 34 }] }])
  })
})
