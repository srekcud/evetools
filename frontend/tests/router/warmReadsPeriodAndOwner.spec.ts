import { createMemoryHistory, createRouter, type Router } from 'vue-router'
import type { User } from '@/types'

const view = { template: '<div />' }

const USER_ID = 'user-1'
const MAIN_ID = 'char-main'
const ALT_ID = 'char-alt'

const miningReads = (days: number) => [
  `/ledger/mining/entries?days=${days}`,
  `/ledger/mining/stats?days=${days}`,
  `/ledger/mining/stats/grid?days=${days}`,
]
const pveReads = (days: number) => [`/pve/stats/grid?days=${days}`]
const assetsReads = (characterId: string) => [`/me/characters/${characterId}/assets/locations`]

const apiRequest = vi.fn()

vi.mock('@/services/api', () => ({ apiRequest: (endpoint: string) => apiRequest(endpoint) }))

let router: Router
let stop: () => void
let recallAnswer: <T>(key: string) => T | undefined
let setUser: (characters: { id: string, isMain: boolean }[] | null) => void

function hover(path: string): void {
  document.body.innerHTML = `<a data-target href="${path}">link</a>`
  document.body.querySelector('[data-target]')?.dispatchEvent(new Event('pointerover', { bubbles: true }))
}

function requestedEndpoints(): string[] {
  return apiRequest.mock.calls.map(call => call[0] as string)
}

beforeEach(async () => {
  vi.resetModules()
  apiRequest.mockReset()
  apiRequest.mockImplementation((endpoint: string) => Promise.resolve({ endpoint }))
  localStorage.clear()
  localStorage.setItem('jwt_token', 'token-a')
  router = createRouter({
    history: createMemoryHistory(),
    routes: [
      { path: '/', component: view },
      { path: '/mining/my-mining', name: 'mining-my-mining', component: view },
      { path: '/pve/revenue', name: 'pve-revenue', component: view },
      { path: '/assets', name: 'assets', component: view },
      { path: '/characters', name: 'characters', component: view },
    ],
  })
  const pinia = await import('pinia')
  pinia.setActivePinia(pinia.createPinia())
  const { useAuthStore } = await import('@/stores/auth')
  const authStore = useAuthStore()
  setUser = (characters) => {
    authStore.user = characters === null ? null : { id: USER_ID, characters } as unknown as User
  }
  setUser([{ id: ALT_ID, isMain: false }, { id: MAIN_ID, isMain: true }])
  const { prefetchRouteChunksOnIntent } = await import('@/router/prefetchOnIntent')
  ;({ recallAnswer } = await import('@/services/keptAnswers'))
  stop = prefetchRouteChunksOnIntent(router)
})

afterEach(() => {
  stop()
  document.body.innerHTML = ''
})

describe('warm-up of the reads that depend on a period or an owner', () => {
  describe('mining', () => {
    it('reads the three mining reads for the default period', () => {
      hover('/mining/my-mining')

      expect(requestedEndpoints().sort()).toEqual(miningReads(30).sort())
    })

    it('reads them for the period the page remembers', () => {
      localStorage.setItem('ledgerSelectedDays', '60')

      hover('/mining/my-mining')

      expect(requestedEndpoints().sort()).toEqual(miningReads(60).sort())
    })

    it('keeps each answer under the key the page shows at once', async () => {
      localStorage.setItem('ledgerSelectedDays', '60')

      hover('/mining/my-mining')

      await vi.waitFor(() => expect(recallAnswer('/ledger/mining/stats?days=60')).toEqual({ endpoint: '/ledger/mining/stats?days=60' }))
    })

    it('reads nothing when the season tab opens instead of the ledger', () => {
      hover('/mining/my-mining?tab=season')

      expect(apiRequest).not.toHaveBeenCalled()
    })

    it('reads nothing when the remembered period is not a number', () => {
      localStorage.setItem('ledgerSelectedDays', 'abc')

      hover('/mining/my-mining')

      expect(apiRequest).not.toHaveBeenCalled()
    })

    it('reads once while the pointer keeps crossing the same link', () => {
      hover('/mining/my-mining')
      hover('/mining/my-mining')

      expect(apiRequest).toHaveBeenCalledTimes(miningReads(30).length)
    })
  })

  describe('PVE', () => {
    it('reads the revenue grid for the default period', () => {
      hover('/pve/revenue')

      expect(requestedEndpoints()).toEqual(pveReads(30))
    })

    it('reads it for the period the page remembers', () => {
      localStorage.setItem('ledgerSelectedDays', '14')

      hover('/pve/revenue')

      expect(requestedEndpoints()).toEqual(pveReads(14))
    })

    it('reads nothing when the remembered period is not a number', () => {
      localStorage.setItem('ledgerSelectedDays', 'abc')

      hover('/pve/revenue')

      expect(apiRequest).not.toHaveBeenCalled()
    })

    it('does not reread the page that is already shown', async () => {
      await router.push('/pve/revenue')

      hover('/pve/revenue')

      expect(apiRequest).not.toHaveBeenCalled()
    })
  })

  describe('assets', () => {
    it('reads the locations of the main character by default', () => {
      hover('/assets')

      expect(requestedEndpoints()).toEqual(assetsReads(MAIN_ID))
    })

    it('reads the character the link names', () => {
      hover(`/assets?character=${ALT_ID}`)

      expect(requestedEndpoints()).toEqual(assetsReads(ALT_ID))
    })

    it('reads the character last used when the link names none', () => {
      localStorage.setItem(`assetsLastCharacterId:${USER_ID}`, ALT_ID)

      hover('/assets')

      expect(requestedEndpoints()).toEqual(assetsReads(ALT_ID))
    })

    it('ignores a character the user does not own', () => {
      hover('/assets?character=someone-else')

      expect(requestedEndpoints()).toEqual(assetsReads(MAIN_ID))
    })

    it('reads the corporation locations for the corporation view', () => {
      hover('/assets?view=corporation')

      expect(requestedEndpoints()).toEqual(['/me/corporation/assets/locations'])
    })

    it('keeps the answer under the key the page shows at once', async () => {
      hover('/assets')

      await vi.waitFor(() => expect(recallAnswer(`/me/characters/${MAIN_ID}/assets/locations`)).toEqual({ endpoint: `/me/characters/${MAIN_ID}/assets/locations` }))
    })

    it('reads nothing while the user is not known', () => {
      setUser(null)

      hover('/assets')

      expect(apiRequest).not.toHaveBeenCalled()
    })

    it('reads nothing for a user without a character', () => {
      setUser([])

      hover('/assets')

      expect(apiRequest).not.toHaveBeenCalled()
    })

    it('reads nothing when a division filters the summary', () => {
      hover('/assets?division=Hangar')

      expect(apiRequest).not.toHaveBeenCalled()
    })

    it('reads nothing when the link opens the former contracts tab', () => {
      hover('/assets?tab=contracts')

      expect(apiRequest).not.toHaveBeenCalled()
    })

    it('reads once while the pointer keeps crossing the same link', () => {
      hover('/assets')
      hover('/assets')

      expect(apiRequest).toHaveBeenCalledTimes(1)
    })
  })
})
