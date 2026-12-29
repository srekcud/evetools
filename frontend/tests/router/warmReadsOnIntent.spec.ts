import { createMemoryHistory, createRouter, type Router } from 'vue-router'

const view = { template: '<div />' }

const WORKSHOP_READS = [
  '/industry/actions',
  '/industry/slots',
  '/industry/projects',
  '/industry/stockpile-status',
  '/industry/workshop-projects',
]
const DASHBOARD_READS = ['/me/wallets', '/me/net-worth']
const PLANETARY_READS = ['/planetary', '/planetary/stats', '/planetary/slots']

const apiRequest = vi.fn()

vi.mock('@/services/api', () => ({ apiRequest: (endpoint: string) => apiRequest(endpoint) }))

let router: Router
let stop: () => void
let recallAnswer: <T>(key: string) => T | undefined

function linkTo(markup: string): HTMLElement {
  document.body.innerHTML = markup
  return document.body.querySelector('[data-target]') as HTMLElement
}

function hover(path: string, event = 'pointerover'): void {
  linkTo(`<a data-target href="${path}">link</a>`).dispatchEvent(new Event(event, { bubbles: true }))
}

function requestedEndpoints(): string[] {
  return apiRequest.mock.calls.map(call => call[0] as string)
}

beforeEach(async () => {
  vi.resetModules()
  apiRequest.mockReset()
  apiRequest.mockImplementation((endpoint: string) => Promise.resolve({ endpoint }))
  localStorage.setItem('jwt_token', 'token-a')
  router = createRouter({
    history: createMemoryHistory(),
    routes: [
      { path: '/', component: view },
      { path: '/industry', name: 'industry', component: view },
      { path: '/dashboard', name: 'dashboard', component: view },
      { path: '/planetary', name: 'planetary', component: view },
      { path: '/characters', name: 'characters', component: view },
    ],
  })
  const { prefetchRouteChunksOnIntent } = await import('@/router/prefetchOnIntent')
  ;({ recallAnswer } = await import('@/services/keptAnswers'))
  stop = prefetchRouteChunksOnIntent(router)
})

afterEach(() => {
  stop()
  document.body.innerHTML = ''
})

describe('main read warm-up on intent', () => {
  it.each([
    ['the Industry workshop', '/industry', WORKSHOP_READS],
    ['the dashboard', '/dashboard', DASHBOARD_READS],
    ['planetary', '/planetary?tab=colonies', PLANETARY_READS],
  ])('reads what %s shows first when its link is hovered', (_name, path, endpoints) => {
    hover(path)

    expect(requestedEndpoints().sort()).toEqual([...endpoints].sort())
  })

  it('reads on focus as well as on hover', () => {
    hover('/dashboard', 'focusin')

    expect(requestedEndpoints().sort()).toEqual([...DASHBOARD_READS].sort())
  })

  it('keeps each answer under its endpoint so the page shows it at once', async () => {
    hover('/dashboard')

    await vi.waitFor(() => expect(recallAnswer('/me/wallets')).toEqual({ endpoint: '/me/wallets' }))
    expect(recallAnswer('/me/net-worth')).toEqual({ endpoint: '/me/net-worth' })
  })

  it('reads nothing for a page that keeps no first answer', () => {
    hover('/characters')

    expect(apiRequest).not.toHaveBeenCalled()
  })

  it('reads nothing without a session', () => {
    localStorage.removeItem('jwt_token')

    hover('/dashboard')

    expect(apiRequest).not.toHaveBeenCalled()
  })

  it('does not reread the page that is already shown', async () => {
    await router.push('/dashboard')

    hover('/dashboard')

    expect(apiRequest).not.toHaveBeenCalled()
  })

  it('reads once while the pointer keeps crossing the same link', () => {
    hover('/dashboard')
    hover('/dashboard')
    hover('/dashboard', 'focusin')

    expect(apiRequest).toHaveBeenCalledTimes(DASHBOARD_READS.length)
  })

  it('keeps nothing and logs when a read fails', async () => {
    const warning = vi.spyOn(console, 'warn').mockImplementation(() => {})
    apiRequest.mockImplementation((endpoint: string) => endpoint === '/me/wallets'
      ? Promise.reject(new Error('boom'))
      : Promise.resolve({ endpoint }))

    hover('/dashboard')

    await vi.waitFor(() => expect(warning).toHaveBeenCalled())
    await vi.waitFor(() => expect(recallAnswer('/me/net-worth')).toBeDefined())
    expect(recallAnswer('/me/wallets')).toBeUndefined()
  })

  it('keeps nothing when the answer is empty', async () => {
    apiRequest.mockImplementation(() => Promise.resolve(null))

    hover('/dashboard')

    await vi.waitFor(() => expect(apiRequest).toHaveBeenCalledTimes(DASHBOARD_READS.length))
    await Promise.resolve()
    expect(recallAnswer('/me/wallets')).toBeUndefined()
  })
})
